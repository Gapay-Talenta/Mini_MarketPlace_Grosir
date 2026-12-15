<?php

use App\Models\CommissionRate;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Store;
use App\Models\StoreAdmin;
use App\Models\StoreShippingRate;
use App\Models\SubOrder;
use App\Models\User;
use App\Modules\Ordering\Data\ShippingAddressData;
use App\Modules\Ordering\Events\OrderStatusUpdated;
use App\Modules\Ordering\Exceptions\SubOrderTransitionException;
use App\Modules\Ordering\OrderingServiceProvider;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use App\Modules\Ordering\Services\SubOrderFulfillmentService;
use App\Modules\Payments\Services\PaymentService;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * @return array{
 *     buyer: User,
 *     storeA: Store,
 *     storeB: Store,
 *     adminA: User,
 *     adminB: User,
 *     order: Order,
 *     subOrderA: SubOrder,
 *     subOrderB: SubOrder
 * }
 */
function seedPaidTwoStoreOrder(): array
{
    $buyer = User::factory()->create(['role' => 'customer']);
    $adminA = User::factory()->create(['role' => 'tenant']);
    $adminB = User::factory()->create(['role' => 'tenant']);

    $stores = [];
    $admins = [$adminA, $adminB];

    foreach (['Toko Grosir Timur', 'Toko Grosir Barat'] as $idx => $name) {
        $store = Store::query()->create([
            'name' => $name,
            'slug' => 'toko-ful-'.fake()->unique()->slug(2),
            'status' => 'aktif',
        ]);

        StoreAdmin::query()->create([
            'store_id' => $store->id,
            'user_id' => $admins[$idx]->id,
            'role' => 'owner',
        ]);

        StoreShippingRate::query()->withoutGlobalScope('tenant')->create([
            'store_id' => $store->id,
            'rate_per_kg' => 5000,
        ]);

        CommissionRate::query()->withoutGlobalScope('tenant')->create([
            'store_id' => $store->id,
            'rate_percent' => '10.00',
            'valid_from' => now()->subMonth(),
            'valid_to' => null,
        ]);

        $product = Product::query()->withoutGlobalScope('tenant')->create([
            'store_id' => $store->id,
            'name' => 'Produk '.$name,
            'category' => 'bahan_pangan',
            'sales_unit' => 'kardus',
            'description' => 'Produk uji pengiriman',
            'weight_gram' => 1000,
            'stock' => 30,
            'status' => 'aktif',
        ]);

        ProductPrice::query()->withoutGlobalScope('tenant')->create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price_type' => 'normal',
            'amount' => 100000,
            'min_qty' => null,
        ]);

        app(CartService::class)->add($buyer, $product->id, 2);
        $stores[] = $store;
    }

    $order = app(CheckoutService::class)->checkout(
        user: $buyer,
        address: ShippingAddressData::fromArray([
            'receiver_name' => 'Pembeli Fulfillment',
            'phone' => '081234567890',
            'address_line' => 'Jl. Basuki Rahmat No. 99, Surabaya',
            'city' => 'Surabaya',
            'postal_code' => '60271',
        ]),
        idempotencyKey: (string) Str::uuid(),
    )->order;

    $payment = app(PaymentService::class)->initiate($order);
    app(PaymentService::class)->simulateSandboxSettlement($payment);

    $order->refresh();

    $subOrderA = SubOrder::query()
        ->withoutGlobalScope('tenant')
        ->where('order_id', $order->id)
        ->where('store_id', $stores[0]->id)
        ->firstOrFail();

    $subOrderB = SubOrder::query()
        ->withoutGlobalScope('tenant')
        ->where('order_id', $order->id)
        ->where('store_id', $stores[1]->id)
        ->firstOrFail();

    return [
        'buyer' => $buyer,
        'storeA' => $stores[0],
        'storeB' => $stores[1],
        'adminA' => $adminA,
        'adminB' => $adminB,
        'order' => $order,
        'subOrderA' => $subOrderA,
        'subOrderB' => $subOrderB,
    ];
}

afterEach(function (): void {
    $cart = app(CartService::class);

    foreach (User::query()->pluck('id') as $userId) {
        Redis::del($cart->keyForUser((int) $userId));
    }
});

test('state machine pengiriman sub-order berjalan paid -> processing -> shipped -> completed dan melengkapi order induk', function (): void {
    Event::fake([OrderStatusUpdated::class]);

    [
        'buyer' => $buyer,
        'storeA' => $storeA,
        'storeB' => $storeB,
        'order' => $order,
        'subOrderA' => $subOrderA,
        'subOrderB' => $subOrderB,
    ] = seedPaidTwoStoreOrder();

    $service = app(SubOrderFulfillmentService::class);

    // Toko A: paid -> processing -> shipped -> completed
    $subOrderA = $service->markProcessing($subOrderA);
    expect($subOrderA->status)->toBe('processing');

    $subOrderA = $service->markShipped($subOrderA, 3);
    expect($subOrderA->status)->toBe('shipped')
        ->and($subOrderA->shipped_at)->not->toBeNull()
        ->and($subOrderA->estimate_days)->toBe(3);

    $subOrderA = $service->markCompleted($subOrderA);
    expect($subOrderA->status)->toBe('completed')
        ->and($subOrderA->completed_at)->not->toBeNull()
        // Order induk masih paid karena sub-order toko B belum selesai.
        ->and($order->fresh()->status)->toBe('paid');

    // Toko B: paid -> processing -> shipped, lalu pembeli konfirmasi terima
    $subOrderB = $service->markProcessing($subOrderB);
    $subOrderB = $service->markShipped($subOrderB, 2);

    $this->actingAs($buyer)
        ->post(route('orders.sub-orders.confirm-receipt', [
            'order' => $order->id,
            'subOrderId' => $subOrderB->id,
        ]))
        ->assertRedirect(route('orders.show', ['order' => $order->id]));

    expect($subOrderB->fresh()->status)->toBe('completed')
        ->and($order->fresh()->status)->toBe('completed');

    Event::assertDispatched(OrderStatusUpdated::class, function (OrderStatusUpdated $event) use ($order, $subOrderA, $storeA, $buyer): bool {
        if ($event->subOrderId !== $subOrderA->id || $event->status !== 'shipped') {
            return false;
        }

        $channelNames = array_map(fn ($ch) => $ch->name, $event->broadcastOn());
        $payload = $event->broadcastWith();

        return $event->broadcastAs() === 'OrderStatusUpdated'
            && $channelNames === ["private-tenant.{$storeA->id}.orders", "private-user.{$buyer->id}"]
            && array_keys($payload) === ['order_id', 'sub_order_id', 'status', 'updated_at']
            && $payload['order_id'] === $order->id
            && $payload['sub_order_id'] === $subOrderA->id
            && $payload['status'] === 'shipped';
    });

    Event::assertDispatched(OrderStatusUpdated::class, fn (OrderStatusUpdated $e): bool => $e->subOrderId === $subOrderB->id && $e->storeId === $storeB->id && $e->status === 'completed');
});

test('transisi state machine sub-order yang tidak sah ditolak dengan SubOrderTransitionException', function (): void {
    ['subOrderA' => $subOrderA] = seedPaidTwoStoreOrder();
    $service = app(SubOrderFulfillmentService::class);

    // Lompat paid -> shipped ditolak
    expect(fn () => $service->markShipped($subOrderA, 2))
        ->toThrow(SubOrderTransitionException::class);

    // Lompat paid -> completed ditolak
    expect(fn () => $service->markCompleted($subOrderA))
        ->toThrow(SubOrderTransitionException::class);

    // Estimasi hari di luar rentang 1..30 ditolak
    $processing = $service->markProcessing($subOrderA);
    expect(fn () => $service->markShipped($processing, 0))
        ->toThrow(SubOrderTransitionException::class)
        ->and(fn () => $service->markShipped($processing, 31))
        ->toThrow(SubOrderTransitionException::class);

    // Mundur processing -> processing ditolak
    expect(fn () => $service->markProcessing($processing))
        ->toThrow(SubOrderTransitionException::class);
});

test('panel pesanan toko Livewire terisolasi ketat per tenant dan menolak akses lintas toko', function (): void {
    [
        'storeA' => $storeA,
        'adminA' => $adminA,
        'adminB' => $adminB,
        'subOrderA' => $subOrderA,
        'subOrderB' => $subOrderB,
    ] = seedPaidTwoStoreOrder();

    // Admin toko B tidak boleh membuka halaman pesanan toko A
    $this->actingAs($adminB)
        ->get(route('tenant.orders.index', ['tenant' => $storeA]))
        ->assertForbidden();

    // Admin toko A dapat membuka panel pesanan toko A & memproses sub-order miliknya
    $this->actingAs($adminA)
        ->get(route('tenant.orders.index', ['tenant' => $storeA]))
        ->assertOk()
        ->assertSeeLivewire('ordering::tenant-orders');

    Livewire::actingAs($adminA)
        ->test('ordering::tenant-orders', ['storeId' => $storeA->id])
        ->assertSee('Produk Toko Grosir Timur')
        ->assertDontSee('Produk Toko Grosir Barat')
        ->call('startProcessing', $subOrderA->id)
        ->set("estimateDays.{$subOrderA->id}", 4)
        ->call('shipOrder', $subOrderA->id)
        ->call('completeOrder', $subOrderA->id);

    expect($subOrderA->fresh()->status)->toBe('completed')
        ->and($subOrderA->fresh()->estimate_days)->toBe(4);

    // Admin toko A mencoba memproses sub-order milik toko B → ditolak oleh BelongsToTenant (404)
    Livewire::actingAs($adminA)
        ->test('ordering::tenant-orders', ['storeId' => $storeA->id])
        ->call('startProcessing', $subOrderB->id)
        ->assertNotFound();

    expect($subOrderB->fresh()->status)->toBe('paid');
});

test('pembeli lain ditolak 403 saat mencoba mengonfirmasi penerimaan sub-order milik orang lain', function (): void {
    ['order' => $order, 'subOrderA' => $subOrderA] = seedPaidTwoStoreOrder();
    $otherBuyer = User::factory()->create(['role' => 'customer']);

    $service = app(SubOrderFulfillmentService::class);
    $subOrderA = $service->markProcessing($subOrderA);
    $subOrderA = $service->markShipped($subOrderA, 2);

    $this->actingAs($otherBuyer)
        ->post(route('orders.sub-orders.confirm-receipt', [
            'order' => $order->id,
            'subOrderId' => $subOrderA->id,
        ]))
        ->assertForbidden();

    expect($subOrderA->fresh()->status)->toBe('shipped');
});

test('otorisasi private channel Reverb memisahkan channel user.{id} dan tenant.{storeId}.orders secara ketat', function (): void {
    [
        'buyer' => $buyerA,
        'storeA' => $storeA,
        'storeB' => $storeB,
        'adminA' => $adminA,
    ] = seedPaidTwoStoreOrder();

    config()->set('broadcasting.default', 'reverb');
    config()->set('broadcasting.connections.reverb.key', 'test-reverb-key');
    config()->set('broadcasting.connections.reverb.secret', 'test-reverb-secret');
    config()->set('broadcasting.connections.reverb.app_id', 'test-app-id');
    Broadcast::purge('reverb');
    OrderingServiceProvider::registerBroadcastChannels();

    $buyerB = User::factory()->create(['role' => 'customer']);

    // Pembeli A boleh subscribe user.{buyerA}, ditolak di user.{buyerB} dan tenant.{storeA}.orders
    $this->actingAs($buyerA)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-user.{$buyerA->id}",
        ])
        ->assertOk();

    $this->actingAs($buyerA)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-user.{$buyerB->id}",
        ])
        ->assertForbidden();

    $this->actingAs($buyerA)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-tenant.{$storeA->id}.orders",
        ])
        ->assertForbidden();

    // Admin Toko A boleh subscribe tenant.{storeA}.orders, ditolak di tenant.{storeB}.orders
    $this->actingAs($adminA)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-tenant.{$storeA->id}.orders",
        ])
        ->assertOk();

    $this->actingAs($adminA)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-tenant.{$storeB->id}.orders",
        ])
        ->assertForbidden();

    // Toko nonaktif ditolak subscribe channel tenant-nya
    $storeA->update(['status' => 'nonaktif']);

    $this->actingAs($adminA)
        ->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-tenant.{$storeA->id}.orders",
        ])
        ->assertForbidden();
});

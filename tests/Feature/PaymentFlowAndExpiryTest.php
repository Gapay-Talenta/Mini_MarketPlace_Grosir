<?php

use App\Models\CommissionRate;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StoreShippingRate;
use App\Models\SubOrder;
use App\Models\User;
use App\Modules\Ordering\Data\ShippingAddressData;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\PaymentChargeRequest;
use App\Modules\Payments\Data\QrisCharge;
use App\Modules\Payments\Data\VerifiedWebhookEvent;
use App\Modules\Payments\Exceptions\GatewayUnavailableException;
use App\Modules\Payments\Exceptions\PaymentException;
use App\Modules\Payments\Services\PaymentService;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * @return array{buyer: User, order: Order, product: Product}
 */
function createPendingOrderForPaymentFlow(int $initialStock = 15, int $qty = 3): array
{
    $buyer = User::factory()->create(['role' => 'customer']);
    $store = Store::query()->create([
        'name' => 'Toko Grosir Pembayaran',
        'slug' => 'toko-pay-'.fake()->unique()->slug(2),
        'status' => 'aktif',
    ]);

    StoreShippingRate::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $store->id,
        'rate_per_kg' => 6000,
    ]);

    CommissionRate::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $store->id,
        'rate_percent' => '10.00',
        'valid_from' => now()->subMonth(),
        'valid_to' => null,
    ]);

    $product = Product::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $store->id,
        'name' => 'Beras Grosir 25kg',
        'category' => 'bahan_pangan',
        'sales_unit' => 'karung',
        'description' => 'Produk uji alur pembayaran QRIS',
        'weight_gram' => 2000,
        'stock' => $initialStock,
        'status' => 'aktif',
    ]);

    ProductPrice::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $store->id,
        'product_id' => $product->id,
        'price_type' => 'normal',
        'amount' => 100000,
        'min_qty' => null,
    ]);

    app(CartService::class)->add($buyer, $product->id, $qty);

    $order = app(CheckoutService::class)->checkout(
        user: $buyer,
        address: ShippingAddressData::fromArray([
            'receiver_name' => 'Pembeli QRIS',
            'phone' => '081234567890',
            'address_line' => 'Jl. Diponegoro No. 45, Surabaya',
            'city' => 'Surabaya',
            'postal_code' => '60241',
        ]),
        idempotencyKey: (string) Str::uuid(),
    )->order;

    return [
        'buyer' => $buyer,
        'order' => $order,
        'product' => $product,
    ];
}

afterEach(function (): void {
    $cart = app(CartService::class);

    foreach (User::query()->pluck('id') as $userId) {
        Redis::del($cart->keyForUser((int) $userId));
    }
});

test('auth & policy gate melindungi halaman pembayaran QRIS dan pembatalan order', function (): void {
    ['buyer' => $owner, 'order' => $order] = createPendingOrderForPaymentFlow();
    $otherBuyer = User::factory()->create(['role' => 'customer']);

    $this->get(route('orders.pay', ['order' => $order->id]))->assertRedirect(route('login'));
    $this->post(route('orders.cancel', ['order' => $order->id]))->assertRedirect(route('login'));

    $this->actingAs($otherBuyer)
        ->get(route('orders.pay', ['order' => $order->id]))
        ->assertForbidden();

    $this->actingAs($otherBuyer)
        ->post(route('orders.cancel', ['order' => $order->id]))
        ->assertForbidden();

    $this->actingAs($owner)
        ->get(route('orders.pay', ['order' => $order->id]))
        ->assertOk()
        ->assertSeeLivewire('payments::order-payment');
});

test('PaymentService::initiate idempoten dan tidak menggandakan payment atau attempt saat diulang', function (): void {
    ['order' => $order] = createPendingOrderForPaymentFlow();

    $first = app(PaymentService::class)->initiate($order);
    $second = app(PaymentService::class)->initiate($order->fresh());

    expect($first->id)->toBe($second->id)
        ->and($first->amount)->toBe($order->grand_total)
        ->and(Payment::query()->where('order_id', $order->id)->count())->toBe(1)
        ->and(PaymentAttempt::query()->where('payment_id', $first->id)->count())->toBe(1);
});

test('PaymentService mencoba ulang hingga 3 kali saat GatewayUnavailableException terjadi', function (): void {
    ['order' => $order] = createPendingOrderForPaymentFlow();

    $attempts = 0;

    $flakyGateway = new class($attempts) implements PaymentGateway
    {
        public function __construct(public int &$attempts) {}

        public function createQrisCharge(PaymentChargeRequest $request): QrisCharge
        {
            $this->attempts++;

            if ($this->attempts < 3) {
                throw new GatewayUnavailableException('Temporary timeout');
            }

            return new QrisCharge(
                providerReference: $request->reference,
                qrPayload: '0002010102125303360540633600063041234',
                expiresAt: now()->addMinutes(15),
            );
        }

        public function verifyWebhook(string $rawBody, array $headers): VerifiedWebhookEvent
        {
            throw new LogicException('Not used');
        }

        public function name(): string
        {
            return 'fake';
        }

        public function isSandbox(): bool
        {
            return true;
        }
    };

    app()->instance(PaymentGateway::class, $flakyGateway);

    $payment = app(PaymentService::class)->initiate($order);

    expect($attempts)->toBe(3)
        ->and($payment->status)->toBe('pending')
        ->and($order->fresh()->status)->toBe('pending_payment');

    // Jika selalu gagal 3x, lempar PaymentException aman & order tidak pernah menjadi paid.
    ['order' => $secondOrder] = createPendingOrderForPaymentFlow();
    config()->set('services.payments.driver', 'fake');
    config()->set('services.payments.fake_unavailable', true);
    app()->forgetInstance(PaymentGateway::class);

    expect(fn () => app(PaymentService::class)->initiate($secondOrder))
        ->toThrow(PaymentException::class);

    expect($secondOrder->fresh()->status)->toBe('pending_payment')
        ->and(Payment::query()->where('order_id', $secondOrder->id)->count())->toBe(0);
});

test('Livewire order-payment menginisiasi QRIS dan simulasi bayar sukses men-settle order dan sub-order', function (): void {
    ['buyer' => $buyer, 'order' => $order] = createPendingOrderForPaymentFlow();

    $this->actingAs($buyer);

    Livewire::test('payments::order-payment', ['orderId' => $order->id])
        ->assertSee('Scan QRIS untuk Membayar')
        ->assertSee('5303360')
        ->assertSee('Simulasi Bayar Sukses')
        ->call('simulateSuccess')
        ->assertSee('Pembayaran QRIS Terverifikasi');

    $order->refresh();
    $subOrder = SubOrder::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->firstOrFail();

    expect($order->status)->toBe('paid')
        ->and($subOrder->status)->toBe('paid')
        ->and($order->payment?->status)->toBe('settled');
});

test('pembeli dapat membatalkan order pending_payment dan stok dikembalikan via stock_movements release_cancel', function (): void {
    ['buyer' => $buyer, 'order' => $order, 'product' => $product] = createPendingOrderForPaymentFlow(initialStock: 15, qty: 4);

    // Setelah checkout 4 unit, stok tersisa 11.
    expect($product->fresh()->stock)->toBe(11);

    app(PaymentService::class)->initiate($order);

    $this->actingAs($buyer)
        ->post(route('orders.cancel', ['order' => $order->id]))
        ->assertRedirect(route('orders.show', ['order' => $order->id]));

    $order->refresh();
    $subOrder = SubOrder::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->firstOrFail();

    expect($order->status)->toBe('cancelled')
        ->and($order->cancelled_at)->not->toBeNull()
        ->and($subOrder->status)->toBe('cancelled')
        ->and($product->fresh()->stock)->toBe(15)
        ->and(StockMovement::query()
            ->withoutGlobalScope('tenant')
            ->where('product_id', $product->id)
            ->where('movement_type', 'release_cancel')
            ->where('qty_delta', 4)
            ->count())->toBe(1);

    // Pembatalan ulang tidak mengembalikan stok dua kali.
    $this->actingAs($buyer)
        ->post(route('orders.cancel', ['order' => $order->id]))
        ->assertRedirect(route('orders.show', ['order' => $order->id]));

    expect($product->fresh()->stock)->toBe(15)
        ->and(StockMovement::query()
            ->withoutGlobalScope('tenant')
            ->where('product_id', $product->id)
            ->where('movement_type', 'release_cancel')
            ->count())->toBe(1);
});

test('lazy expiry menandai order kedaluwarsa dan mengembalikan stok tepat sekali saat halaman dibuka lewat expires_at', function (): void {
    ['buyer' => $buyer, 'order' => $order, 'product' => $product] = createPendingOrderForPaymentFlow(initialStock: 10, qty: 3);

    expect($product->fresh()->stock)->toBe(7);

    $payment = app(PaymentService::class)->initiate($order);

    // Paksa expires_at melewati waktu sekarang.
    PaymentAttempt::query()
        ->where('payment_id', $payment->id)
        ->update(['expires_at' => now()->subMinutes(2)]);

    // Membuka detail order memicu lazy expiry secara otomatis.
    $this->actingAs($buyer)
        ->get(route('orders.show', ['order' => $order->id]))
        ->assertOk()
        ->assertSee('Pesanan Kedaluwarsa');

    $order->refresh();
    $subOrder = SubOrder::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->firstOrFail();

    expect($order->status)->toBe('expired')
        ->and($subOrder->status)->toBe('expired')
        ->and($payment->fresh()->status)->toBe('expired')
        ->and($payment->latestAttempt()->first()?->status)->toBe('expired')
        ->and($product->fresh()->stock)->toBe(10)
        ->and(StockMovement::query()
            ->withoutGlobalScope('tenant')
            ->where('product_id', $product->id)
            ->where('movement_type', 'release_expired')
            ->where('qty_delta', 3)
            ->count())->toBe(1);

    // Membuka halaman pembayaran lagi tidak menggandakan pelepasan stok.
    $this->actingAs($buyer)
        ->get(route('orders.pay', ['order' => $order->id]))
        ->assertOk()
        ->assertSee('Tagihan QRIS Kedaluwarsa');

    expect($product->fresh()->stock)->toBe(10)
        ->and(StockMovement::query()
            ->withoutGlobalScope('tenant')
            ->where('product_id', $product->id)
            ->where('movement_type', 'release_expired')
            ->count())->toBe(1);
});

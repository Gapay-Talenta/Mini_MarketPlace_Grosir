<?php

use App\Models\CommissionRate;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Store;
use App\Models\StoreShippingRate;
use App\Models\User;
use App\Modules\Ordering\Data\ShippingAddressData;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * @param  array<int, array{min_qty: int, amount: int}>  $tiers
 */
function seedCheckoutFlowProduct(
    string $storeName,
    int $normalPrice = 100000,
    int $stock = 20,
    array $tiers = [],
): Product {
    $store = Store::query()->create([
        'name' => $storeName,
        'slug' => 'toko-'.fake()->unique()->slug(2),
        'status' => 'aktif',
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
        'name' => 'Grosir '.$storeName,
        'category' => 'bahan_pangan',
        'sales_unit' => 'kardus',
        'description' => 'Produk uji alur checkout',
        'weight_gram' => 2000,
        'stock' => $stock,
        'status' => 'aktif',
    ]);

    ProductPrice::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $store->id,
        'product_id' => $product->id,
        'price_type' => 'normal',
        'amount' => $normalPrice,
        'min_qty' => null,
    ]);

    foreach ($tiers as $tier) {
        ProductPrice::query()->withoutGlobalScope('tenant')->create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price_type' => 'grosir',
            'amount' => $tier['amount'],
            'min_qty' => $tier['min_qty'],
        ]);
    }

    return $product;
}

afterEach(function (): void {
    $cart = app(CartService::class);

    foreach (User::query()->pluck('id') as $userId) {
        Redis::del($cart->keyForUser((int) $userId));
    }
});

test('guest diarahkan ke login saat mengakses halaman checkout, riwayat pesanan, dan detail pesanan', function (): void {
    $owner = User::factory()->create(['role' => 'customer']);
    $product = seedCheckoutFlowProduct('Toko Auth Gate');

    app(CartService::class)->add($owner, $product->id, 1);
    $order = app(CheckoutService::class)->checkout(
        $owner,
        ShippingAddressData::fromArray([
            'receiver_name' => 'Pemilik Order',
            'phone' => '081234567890',
            'address_line' => 'Jl. Merdeka Selatan No. 10, Jakarta',
            'city' => 'Jakarta',
            'postal_code' => '10110',
        ]),
        (string) Str::uuid(),
    )->order;

    $this->get(route('checkout.index'))->assertRedirect(route('login'));
    $this->get(route('orders.index'))->assertRedirect(route('login'));
    $this->get(route('orders.show', ['order' => $order->id]))->assertRedirect(route('login'));
});

test('OrderPolicy hanya mengizinkan pemilik melihat detail order dan menolak pembeli lain dengan 403', function (): void {
    $owner = User::factory()->create(['role' => 'customer']);
    $otherBuyer = User::factory()->create(['role' => 'customer']);
    $product = seedCheckoutFlowProduct('Toko Policy Order');

    app(CartService::class)->add($owner, $product->id, 2);
    $order = app(CheckoutService::class)->checkout(
        $owner,
        ShippingAddressData::fromArray([
            'receiver_name' => 'Pembeli Asli',
            'phone' => '081234567890',
            'address_line' => 'Jl. Ahmad Yani No. 88, Surabaya',
            'city' => 'Surabaya',
            'postal_code' => '60234',
        ]),
        (string) Str::uuid(),
    )->order;

    expect(Gate::forUser($owner)->allows('view', $order))->toBeTrue()
        ->and(Gate::forUser($otherBuyer)->denies('view', $order))->toBeTrue();

    $this->actingAs($otherBuyer)
        ->get(route('orders.show', ['order' => $order->id]))
        ->assertForbidden();

    $this->actingAs($owner)
        ->get(route('orders.show', ['order' => $order->id]))
        ->assertSee('ORD-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT))
        ->assertSee('Pembeli Asli');
});

test('komponen Livewire checkout memvalidasi alamat pengiriman dan tidak membuat order bila input tidak valid', function (): void {
    $buyer = User::factory()->create(['role' => 'customer']);
    $product = seedCheckoutFlowProduct('Toko Validasi Form');

    $this->actingAs($buyer);
    app(CartService::class)->add($buyer, $product->id, 1);

    Livewire::test('ordering::checkout')
        ->set('receiverName', '')
        ->set('phone', 'abc')
        ->set('addressLine', 'pendek')
        ->set('city', '')
        ->set('postalCode', '12')
        ->call('placeOrder')
        ->assertHasErrors(['receiverName', 'phone', 'addressLine', 'city', 'postalCode']);

    expect(Order::query()->count())->toBe(0);
});

test('pembeli login dapat checkout via Livewire, diarahkan ke detail pesanan, melihat riwayat, dan keranjang dikosongkan', function (): void {
    $buyer = User::factory()->create([
        'role' => 'customer',
        'name' => 'Siti Aminah',
        'phone' => '081299988877',
    ]);
    $product = seedCheckoutFlowProduct('Toko Alur Checkout', 100000, 15, [
        ['min_qty' => 5, 'amount' => 90000],
    ]);

    $this->actingAs($buyer);
    app(CartService::class)->add($buyer, $product->id, 5);

    $this->get(route('checkout.index'))
        ->assertOk()
        ->assertSeeLivewire('ordering::checkout')
        ->assertSee('450.000');

    $component = Livewire::test('ordering::checkout')
        ->assertSet('receiverName', 'Siti Aminah')
        ->assertSet('phone', '081299988877')
        ->set('addressLine', 'Jl. Basuki Rahmat No. 15, Ruko Blok B')
        ->set('city', 'Malang')
        ->set('postalCode', '65119')
        ->set('notes', 'Kirim sebelum jam 15.00')
        ->call('placeOrder')
        ->assertDispatched('cart-updated');

    $order = Order::query()->firstOrFail();
    $orderCode = 'ORD-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT);

    $component->assertRedirect(route('orders.show', ['order' => $order->id]));

    expect(app(CartService::class)->totalQuantity($buyer))->toBe(0);

    $this->get(route('orders.show', ['order' => $order->id]))
        ->assertSee($orderCode)
        ->assertSee('Siti Aminah')
        ->assertSee('Jl. Basuki Rahmat No. 15, Ruko Blok B')
        ->assertSee('Grosir Toko Alur Checkout')
        ->assertSee('Tier Grosir')
        ->assertSee('500.000'); // 450.000 + (10 kg x 5.000 = 50.000)

    $this->get(route('orders.index'))
        ->assertSee($orderCode)
        ->assertSee('500.000');
});

test('klik ganda submit checkout Livewire dengan idempotencyKey sama hanya menghasilkan satu order', function (): void {
    $buyer = User::factory()->create(['role' => 'customer']);
    $product = seedCheckoutFlowProduct('Toko Klik Ganda', 80000, 10);

    $this->actingAs($buyer);
    app(CartService::class)->add($buyer, $product->id, 2);

    $component = Livewire::test('ordering::checkout')
        ->set('receiverName', 'Pembeli Ganda')
        ->set('phone', '081234567890')
        ->set('addressLine', 'Jl. Sudirman No. 25, Bandung')
        ->set('city', 'Bandung')
        ->set('postalCode', '40111');

    $component->call('placeOrder');
    $component->call('placeOrder');

    $product->refresh();
    expect(Order::query()->count())->toBe(1)
        ->and($product->stock)->toBe(8);
});

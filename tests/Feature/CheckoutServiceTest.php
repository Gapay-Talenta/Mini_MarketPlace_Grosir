<?php

use App\Models\CommissionRate;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ShippingAddress;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StoreShippingRate;
use App\Models\SubOrder;
use App\Models\User;
use App\Modules\Admin\Services\ChangeCommissionSchedule;
use App\Modules\Ordering\Data\ShippingAddressData;
use App\Modules\Ordering\Exceptions\CheckoutException;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/**
 * @param  array<string, mixed>  $productAttrs
 * @param  array<int, array{min_qty: int, amount: int}>  $tiers
 * @return array{0: Store, 1: Product}
 */
function makeCheckoutStoreAndProduct(
    string $storeName,
    int $normalPrice = 100000,
    ?int $ratePerKg = 5000,
    ?string $commissionPercent = '10.00',
    array $productAttrs = [],
    array $tiers = [],
): array {
    $store = Store::query()->create([
        'name' => $storeName,
        'slug' => 'toko-'.fake()->unique()->slug(2),
        'status' => 'aktif',
    ]);

    if ($ratePerKg !== null) {
        StoreShippingRate::query()->withoutGlobalScope('tenant')->create([
            'store_id' => $store->id,
            'rate_per_kg' => $ratePerKg,
        ]);
    }

    if ($commissionPercent !== null) {
        CommissionRate::query()->withoutGlobalScope('tenant')->create([
            'store_id' => $store->id,
            'rate_percent' => $commissionPercent,
            'valid_from' => now()->subMonth(),
            'valid_to' => null,
        ]);
    }

    $product = Product::query()->withoutGlobalScope('tenant')->create(array_merge([
        'store_id' => $store->id,
        'name' => 'Produk '.$storeName,
        'category' => 'bahan_pangan',
        'sales_unit' => 'kardus',
        'description' => 'Produk grosir uji checkout',
        'weight_gram' => 1000,
        'stock' => 20,
        'status' => 'aktif',
    ], $productAttrs));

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

    return [$store, $product];
}

function makeCheckoutAddress(): ShippingAddressData
{
    return ShippingAddressData::fromArray([
        'receiver_name' => 'Budi Santoso',
        'phone' => '081234567890',
        'address_line' => 'Jl. Raya Industri Grosir No. 42, Kec. Rungkut',
        'city' => 'Surabaya',
        'postal_code' => '60293',
        'notes' => 'Bongkar muat pintu gudang belakang',
    ]);
}

afterEach(function (): void {
    $cart = app(CartService::class);

    foreach (User::query()->pluck('id') as $userId) {
        Redis::del($cart->keyForUser((int) $userId));
    }
});

test('membuat order multi-toko, alamat kirim, snapshot tier grosir, komisi subtotal, stock movements, dan mengosongkan cart', function (): void {
    $buyer = User::factory()->create(['role' => 'customer']);

    // Toko A: 5 x 90.000 (tier grosir >= 5) = 450.000; berat 5 x 600g = 3000g (3 kg) x 5.000 = 15.000; komisi 10% = 45.000
    [$storeA, $prodA] = makeCheckoutStoreAndProduct(
        storeName: 'Sembako Jaya',
        normalPrice: 100000,
        ratePerKg: 5000,
        commissionPercent: '10.00',
        productAttrs: ['weight_gram' => 600, 'stock' => 25],
        tiers: [['min_qty' => 5, 'amount' => 90000]],
    );

    // Toko B: 2 x 40.000 (normal) = 80.000; berat 2 x 400g = 800g -> min 1 kg x 8.000 = 8.000; komisi 12.50% = 10.000
    [$storeB, $prodB] = makeCheckoutStoreAndProduct(
        storeName: 'Plastik Makmur',
        normalPrice: 40000,
        ratePerKg: 8000,
        commissionPercent: '12.50',
        productAttrs: ['weight_gram' => 400, 'stock' => 10, 'sales_unit' => 'pack'],
    );

    $cart = app(CartService::class);
    $cart->add($buyer, $prodA->id, 5);
    $cart->add($buyer, $prodB->id, 2);

    $result = app(CheckoutService::class)->checkout($buyer, makeCheckoutAddress(), (string) Str::uuid());
    $order = $result->order;

    expect($result->isReplay)->toBeFalse()
        ->and($order->user_id)->toBe($buyer->id)
        ->and($order->status)->toBe('pending_payment')
        ->and($order->subtotal)->toBe(530000)
        ->and($order->shipping_total)->toBe(23000)
        ->and($order->grand_total)->toBe(553000);

    $address = $order->shippingAddress()->firstOrFail();
    expect($address->receiver_name)->toBe('Budi Santoso')
        ->and($address->city)->toBe('Surabaya')
        ->and($address->postal_code)->toBe('60293')
        ->and($address->notes)->toBe('Bongkar muat pintu gudang belakang');

    $subOrderA = SubOrder::query()->withoutGlobalScope('tenant')
        ->where('order_id', $order->id)
        ->where('store_id', $storeA->id)
        ->firstOrFail();

    expect($subOrderA->status)->toBe('pending_payment')
        ->and($subOrderA->subtotal)->toBe(450000)
        ->and($subOrderA->shipping_fee)->toBe(15000)
        ->and($subOrderA->total_weight_gram)->toBe(3000)
        ->and($subOrderA->rate_per_kg)->toBe(5000)
        ->and($subOrderA->commission_rate_percent)->toBe('10.00')
        ->and($subOrderA->commission_amount)->toBe(45000)
        ->and($subOrderA->total)->toBe(465000);

    $subOrderB = SubOrder::query()->withoutGlobalScope('tenant')
        ->where('order_id', $order->id)
        ->where('store_id', $storeB->id)
        ->firstOrFail();

    expect($subOrderB->subtotal)->toBe(80000)
        ->and($subOrderB->shipping_fee)->toBe(8000)
        ->and($subOrderB->total_weight_gram)->toBe(800)
        ->and($subOrderB->rate_per_kg)->toBe(8000)
        ->and($subOrderB->commission_rate_percent)->toBe('12.50')
        ->and($subOrderB->commission_amount)->toBe(10000)
        ->and($subOrderB->total)->toBe(88000);

    $itemA = OrderItem::query()->withoutGlobalScope('tenant')->where('sub_order_id', $subOrderA->id)->firstOrFail();
    expect($itemA->product_name)->toBe($prodA->name)
        ->and($itemA->price_amount)->toBe(90000)
        ->and($itemA->price_type)->toBe('grosir')
        ->and($itemA->min_qty)->toBe(5)
        ->and($itemA->qty)->toBe(5)
        ->and($itemA->sales_unit)->toBe('kardus')
        ->and($itemA->weight_gram)->toBe(600)
        ->and($itemA->line_total)->toBe(450000);

    $prodA->refresh();
    $prodB->refresh();
    expect($prodA->stock)->toBe(20)
        ->and($prodB->stock)->toBe(8);

    expect(StockMovement::query()->withoutGlobalScope('tenant')->where('movement_type', 'checkout')->count())->toBe(2);
    expect(StockMovement::query()->withoutGlobalScope('tenant')
        ->where('product_id', $prodA->id)
        ->where('reference_type', SubOrder::class)
        ->where('reference_id', $subOrderA->id)
        ->value('qty_delta'))->toBe(-5);

    expect(Redis::exists($cart->keyForUser($buyer)))->toBe(0);
});

test('snapshot pesanan kebal terhadap perubahan harga produk, ongkir, dan tarif komisi di masa depan', function (): void {
    $buyer = User::factory()->create(['role' => 'customer']);
    [$store, $product] = makeCheckoutStoreAndProduct(
        storeName: 'Toko Snapshot',
        normalPrice: 120000,
        ratePerKg: 6000,
        commissionPercent: '8.00',
        productAttrs: ['name' => 'Gula Pasir 50kg', 'weight_gram' => 2000, 'stock' => 10],
    );

    app(CartService::class)->add($buyer, $product->id, 2);
    $order = app(CheckoutService::class)->checkout($buyer, makeCheckoutAddress(), (string) Str::uuid())->order;

    // Ubah seluruh master data setelah transaksi tersimpan
    $product->update(['name' => 'Gula Pasir Baru 50kg']);
    ProductPrice::query()->withoutGlobalScope('tenant')->where('product_id', $product->id)->update(['amount' => 150000]);
    StoreShippingRate::query()->withoutGlobalScope('tenant')->where('store_id', $store->id)->update(['rate_per_kg' => 12000]);
    CommissionRate::query()->withoutGlobalScope('tenant')->where('store_id', $store->id)->update(['rate_percent' => '20.00']);

    $subOrder = SubOrder::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->firstOrFail();
    $item = OrderItem::query()->withoutGlobalScope('tenant')->where('sub_order_id', $subOrder->id)->firstOrFail();

    expect($item->product_name)->toBe('Gula Pasir 50kg')
        ->and($item->price_amount)->toBe(120000)
        ->and($item->line_total)->toBe(240000)
        ->and($subOrder->rate_per_kg)->toBe(6000)
        ->and($subOrder->shipping_fee)->toBe(24000)
        ->and($subOrder->commission_rate_percent)->toBe('8.00')
        ->and($subOrder->commission_amount)->toBe(19200);
});

test('checkout pada batas pergantian tarif komisi selalu memilih tarif aktif yang tepat tanpa celah', function (): void {
    $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
    $buyer = User::factory()->create(['role' => 'customer']);

    [$store, $product] = makeCheckoutStoreAndProduct(
        storeName: 'Toko Batas Waktu',
        normalPrice: 100000,
        ratePerKg: 5000,
        commissionPercent: '10.00',
        productAttrs: ['stock' => 10],
    );

    $switchAt = CarbonImmutable::now()->addDay()->startOfSecond();
    $this->actingAs($admin);
    app(ChangeCommissionSchedule::class)->handle($store, '15.00', $switchAt);

    foreach ([[-1, '10.00', 10000], [0, '15.00', 15000]] as [$offsetSeconds, $expectedRate, $expectedCommission]) {
        $this->travelTo($switchAt->addSeconds($offsetSeconds));
        app(CartService::class)->add($buyer, $product->id, 1);

        $order = app(CheckoutService::class)->checkout($buyer, makeCheckoutAddress(), (string) Str::uuid())->order;
        $subOrder = SubOrder::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->firstOrFail();

        expect($subOrder->commission_rate_percent)->toBe($expectedRate)
            ->and($subOrder->commission_amount)->toBe($expectedCommission);
    }
});

test('idempotency checkout mengembalikan order yang sama saat retry dan menolak pemakaian key milik user lain', function (): void {
    $buyerA = User::factory()->create(['role' => 'customer']);
    $buyerB = User::factory()->create(['role' => 'customer']);
    [, $product] = makeCheckoutStoreAndProduct('Toko Idempoten', 50000, 5000, '10.00', ['stock' => 10]);

    app(CartService::class)->add($buyerA, $product->id, 3);
    $key = (string) Str::uuid();

    $first = app(CheckoutService::class)->checkout($buyerA, makeCheckoutAddress(), $key);
    $second = app(CheckoutService::class)->checkout($buyerA, makeCheckoutAddress(), $key);

    expect($first->isReplay)->toBeFalse()
        ->and($second->isReplay)->toBeTrue()
        ->and($second->order->id)->toBe($first->order->id)
        ->and(Order::query()->count())->toBe(1);

    $product->refresh();
    expect($product->stock)->toBe(7);

    // User B mencoba mengirim key milik User A -> ditolak
    expect(fn () => app(CheckoutService::class)->checkout($buyerB, makeCheckoutAddress(), $key))
        ->toThrow(CheckoutException::class, 'sudah digunakan oleh transaksi lain');
});

test('mencegah oversell pada stok terakhir sehingga hanya satu pembeli berhasil dan transaksi gagal tidak meninggalkan order parsial', function (): void {
    $buyerA = User::factory()->create(['role' => 'customer']);
    $buyerB = User::factory()->create(['role' => 'customer']);
    [, $product] = makeCheckoutStoreAndProduct('Toko Stok Terakhir', 75000, 5000, '10.00', ['stock' => 1]);

    $cart = app(CartService::class);
    $cart->add($buyerA, $product->id, 1);
    $cart->add($buyerB, $product->id, 1);

    // Pembeli A menang atas stok terakhir
    $resultA = app(CheckoutService::class)->checkout($buyerA, makeCheckoutAddress(), (string) Str::uuid());
    expect($resultA->order->status)->toBe('pending_payment');

    // Pembeli B gagal terkontrol saat checkout
    expect(fn () => app(CheckoutService::class)->checkout($buyerB, makeCheckoutAddress(), (string) Str::uuid()))
        ->toThrow(CheckoutException::class);

    $product->refresh();
    expect($product->stock)->toBe(0)
        ->and(Order::query()->count())->toBe(1)
        ->and(SubOrder::query()->withoutGlobalScope('tenant')->count())->toBe(1)
        ->and(StockMovement::query()->withoutGlobalScope('tenant')->count())->toBe(1)
        ->and(Redis::exists($cart->keyForUser($buyerB)))->toBe(1);
});

test('rollback atomik mengembalikan seluruh perubahan termasuk stok toko pertama jika toko kedua gagal', function (): void {
    $buyer = User::factory()->create(['role' => 'customer']);

    [, $prodValid] = makeCheckoutStoreAndProduct('Toko Valid', 60000, 5000, '10.00', ['stock' => 10]);
    [, $prodNoCommission] = makeCheckoutStoreAndProduct('Toko Tanpa Komisi', 50000, 5000, null, ['stock' => 10]);

    $cart = app(CartService::class);
    $cart->add($buyer, $prodValid->id, 2);
    $cart->add($buyer, $prodNoCommission->id, 1);

    expect(fn () => app(CheckoutService::class)->checkout($buyer, makeCheckoutAddress(), (string) Str::uuid()))
        ->toThrow(CheckoutException::class, 'Tarif komisi aktif');

    $prodValid->refresh();
    expect($prodValid->stock)->toBe(10)
        ->and(Order::query()->count())->toBe(0)
        ->and(ShippingAddress::query()->count())->toBe(0)
        ->and(SubOrder::query()->withoutGlobalScope('tenant')->count())->toBe(0)
        ->and(OrderItem::query()->withoutGlobalScope('tenant')->count())->toBe(0)
        ->and(StockMovement::query()->withoutGlobalScope('tenant')->count())->toBe(0)
        ->and(Redis::exists($cart->keyForUser($buyer)))->toBe(1);
});

test('menolak idempotency key tidak valid, keranjang kosong, dan item yang menjadi arsip', function (): void {
    $buyer = User::factory()->create(['role' => 'customer']);
    [, $product] = makeCheckoutStoreAndProduct('Toko Validasi Checkout', 50000, 5000, '10.00', ['stock' => 5]);

    $service = app(CheckoutService::class);
    $address = makeCheckoutAddress();

    expect(fn () => $service->checkout($buyer, $address, '   '))
        ->toThrow(CheckoutException::class, 'Kunci transaksi checkout tidak valid');

    expect(fn () => $service->checkout($buyer, $address, str_repeat('a', 81)))
        ->toThrow(CheckoutException::class, 'Kunci transaksi checkout tidak valid');

    expect(fn () => $service->checkout($buyer, $address, (string) Str::uuid()))
        ->toThrow(CheckoutException::class, 'Keranjang belanja kosong');

    app(CartService::class)->add($buyer, $product->id, 1);
    $product->update(['status' => 'arsip']);

    expect(fn () => $service->checkout($buyer, $address, (string) Str::uuid()))
        ->toThrow(CheckoutException::class, 'Ada item bermasalah');

    expect(Order::query()->count())->toBe(0);
});

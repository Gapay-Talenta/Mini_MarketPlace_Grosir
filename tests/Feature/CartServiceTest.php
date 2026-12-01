<?php

use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Store;
use App\Models\StoreShippingRate;
use App\Models\User;
use App\Modules\Ordering\Exceptions\CartException;
use App\Modules\Ordering\Services\CartService;
use Illuminate\Support\Facades\Redis;

/**
 * @param  array<string, mixed>  $productAttrs
 * @param  array<int, array{min_qty: int, amount: int}>  $tiers
 * @return array{0: Store, 1: Product}
 */
function makeCartStoreAndProduct(
    string $storeName,
    int $normalPrice = 100000,
    ?int $ratePerKg = 5000,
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

    $product = Product::query()->withoutGlobalScope('tenant')->create(array_merge([
        'store_id' => $store->id,
        'name' => 'Produk '.$storeName,
        'category' => 'bahan_pangan',
        'sales_unit' => 'kardus',
        'description' => 'Produk grosir uji keranjang',
        'weight_gram' => 2500,
        'stock' => 50,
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

afterEach(function (): void {
    $cart = app(CartService::class);

    foreach (User::query()->pluck('id') as $userId) {
        Redis::del($cart->keyForUser((int) $userId));
    }
});

test('menyimpan item di Redis dengan TTL eksplisit, menggabungkan qty produk sama, dan naik otomatis ke tier grosir', function (): void {
    $user = User::factory()->create();
    [, $product] = makeCartStoreAndProduct('Sembako A', 100000, 4000, [], [
        ['min_qty' => 5, 'amount' => 90000],
        ['min_qty' => 10, 'amount' => 85000],
    ]);

    $cart = app(CartService::class);
    $cart->add($user, $product->id, 3);
    $cart->add($user, $product->id, 2);

    $redisKey = $cart->keyForUser($user);
    expect(Redis::exists($redisKey))->toBe(1);
    expect(Redis::ttl($redisKey))->toBeGreaterThan(1800);

    $view = $cart->view($user);
    expect($view->isOrderable())->toBeTrue();
    expect($view->lineCount())->toBe(1);
    expect($view->totalQuantity)->toBe(5);
    expect($view->lines[0]->unitPrice)->toBe(90000);
    expect($view->lines[0]->isWholesale())->toBeTrue();
    expect($view->lines[0]->appliedMinQty)->toBe(5);
    expect($view->subtotal)->toBe(450000);
});

test('mengelompokkan keranjang multi-toko dengan perhitungan berat dan ongkir per toko yang akurat', function (): void {
    $user = User::factory()->create();
    [, $prodA] = makeCartStoreAndProduct('Toko A', 50000, 4000, ['weight_gram' => 600]); // 2x600g = 1200g -> 2kg -> 8000
    [, $prodB] = makeCartStoreAndProduct('Toko B', 75000, 6000, ['weight_gram' => 400]); // 1x400g = 400g -> min 1kg -> 6000

    $cart = app(CartService::class);
    $cart->add($user, $prodA->id, 2);
    $cart->add($user, $prodB->id, 1);

    $view = $cart->view($user);

    expect($view->storeCount())->toBe(2);
    expect($view->subtotal)->toBe(175000);
    expect($view->shippingTotal)->toBe(14000);
    expect($view->grandTotal())->toBe(189000);
    expect($view->storeGroups[0]->billableKg)->toBe(2);
    expect($view->storeGroups[0]->shippingFee)->toBe(8000);
    expect($view->storeGroups[1]->billableKg)->toBe(1);
    expect($view->storeGroups[1]->shippingFee)->toBe(6000);
});

test('mengisolasi keranjang antar akun pembeli sehingga user A tidak bocor ke user B', function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();
    [, $product] = makeCartStoreAndProduct('Toko Isolasi', 80000);

    $cart = app(CartService::class);
    $cart->add($userA, $product->id, 4);

    expect($cart->view($userA)->totalQuantity)->toBe(4);
    expect($cart->view($userB)->isEmpty())->toBeTrue();
    expect($cart->totalQuantity($userB))->toBe(0);
});

test('menolak penambahan produk arsip, stok habis, toko nonaktif, atau qty melebihi stok', function (): void {
    $user = User::factory()->create();
    [$store, $product] = makeCartStoreAndProduct('Toko Validasi', 50000, 5000, ['stock' => 3]);

    $cart = app(CartService::class);

    expect(fn () => $cart->add($user, $product->id, 0))->toThrow(CartException::class);
    expect(fn () => $cart->add($user, $product->id, 4))->toThrow(CartException::class);

    $product->update(['stock' => 0, 'status' => 'habis']);
    expect(fn () => $cart->add($user, $product->id, 1))->toThrow(CartException::class);

    $product->update(['stock' => 10, 'status' => 'arsip']);
    expect(fn () => $cart->add($user, $product->id, 1))->toThrow(CartException::class);

    $product->update(['status' => 'aktif']);
    $store->update(['status' => 'nonaktif']);
    expect(fn () => $cart->add($user, $product->id, 1))->toThrow(CartException::class);
});

test('merevalidasi perubahan harga dari MariaDB dan menandai price_changed tanpa mempercayai nilai Redis', function (): void {
    $user = User::factory()->create();
    [, $product] = makeCartStoreAndProduct('Toko Harga', 100000);

    $cart = app(CartService::class);
    $cart->add($user, $product->id, 2);

    // Admin toko mengubah harga normal di DB setelah masuk keranjang
    ProductPrice::query()
        ->withoutGlobalScope('tenant')
        ->where('product_id', $product->id)
        ->where('price_type', 'normal')
        ->update(['amount' => 125000]);

    $view = $cart->view($user);
    $line = $view->lines[0];

    expect($line->available)->toBeTrue();
    expect($line->priceChanged())->toBeTrue();
    expect($line->unitPriceAtAdd)->toBe(100000);
    expect($line->unitPrice)->toBe(125000);
    expect($view->subtotal)->toBe(250000);
    expect($view->isOrderable())->toBeTrue();
});

test('menandai stok kurang, produk tidak tersedia, dan ongkir kosong sebagai blocking issue', function (): void {
    $user = User::factory()->create();
    [$storeA, $prodA] = makeCartStoreAndProduct('Toko Stok', 60000, 5000, ['stock' => 10]);
    [, $prodB] = makeCartStoreAndProduct('Toko Tanpa Ongkir', 40000, null, ['stock' => 10]);

    $cart = app(CartService::class);
    $cart->add($user, $prodA->id, 5);
    $cart->add($user, $prodB->id, 2);

    // Stok turun di bawah qty keranjang
    $prodA->update(['stock' => 2]);

    $view = $cart->view($user);
    expect($view->hasBlockingIssues)->toBeTrue();
    expect($view->isOrderable())->toBeFalse();
    expect($view->subtotal)->toBe(0);
    expect($view->lines[0]->hasIssue('insufficient_stock'))->toBeTrue();
    expect($view->lines[1]->hasIssue('shipping_rate_missing'))->toBeTrue();

    // Toko dinonaktifkan -> product_unavailable
    $storeA->update(['status' => 'nonaktif']);
    $viewAfterDeactivate = $cart->view($user);
    expect($viewAfterDeactivate->lines[0]->hasIssue('product_unavailable'))->toBeTrue();
});

test('menghapus baris saat setQuantity 0 dan menghapus key Redis saat keranjang kosong', function (): void {
    $user = User::factory()->create();
    [, $product] = makeCartStoreAndProduct('Toko Bersih', 45000);

    $cart = app(CartService::class);
    $cart->add($user, $product->id, 2);
    expect(Redis::exists($cart->keyForUser($user)))->toBe(1);

    $cart->setQuantity($user, $product->id, 0);
    expect($cart->view($user)->isEmpty())->toBeTrue();
    expect(Redis::exists($cart->keyForUser($user)))->toBe(0);

    $cart->add($user, $product->id, 1);
    $cart->clear($user);
    expect($cart->view($user)->isEmpty())->toBeTrue();
    expect(Redis::exists($cart->keyForUser($user)))->toBe(0);
});

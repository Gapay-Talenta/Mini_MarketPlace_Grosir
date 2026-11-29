<?php

use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Store;
use App\Modules\Catalog\Services\WholesalePriceResolver;

/**
 * Helper membuat produk lengkap dengan 1 harga normal dan beberapa tier grosir.
 *
 * @param  array<int, array{min_qty: int, amount: int}>  $tiers
 */
function makeProductWithTiers(int $normalPrice, array $tiers = []): Product
{
    $store = Store::query()->create([
        'name' => 'Toko Grosir Uji',
        'slug' => 'toko-grosir-uji-'.uniqid(),
        'status' => 'aktif',
    ]);

    $product = Product::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $store->id,
        'name' => 'Beras Ramos 50kg',
        'category' => 'bahan_pangan',
        'sales_unit' => 'karung',
        'weight_gram' => 50000,
        'stock' => 100,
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

    return $product->load(['prices' => fn ($query) => $query->withoutGlobalScope('tenant')]);
}

test('qty di bawah tier terendah memakai harga normal', function (): void {
    $product = makeProductWithTiers(650000, [
        ['min_qty' => 5, 'amount' => 630000],
        ['min_qty' => 20, 'amount' => 610000],
    ]);

    $resolved = app(WholesalePriceResolver::class)->resolve($product, 4);

    expect($resolved->unitPrice)->toBe(650000)
        ->and($resolved->priceType)->toBe('normal')
        ->and($resolved->appliedMinQty)->toBeNull()
        ->and($resolved->salesUnit)->toBe('karung')
        ->and($resolved->subtotal())->toBe(2600000);
});

test('qty tepat di min_qty, di antara dua tier, dan di atas tier tertinggi memilih tier yang benar', function (): void {
    $product = makeProductWithTiers(650000, [
        ['min_qty' => 5, 'amount' => 630000],
        ['min_qty' => 20, 'amount' => 610000],
        ['min_qty' => 50, 'amount' => 590000],
    ]);

    $resolver = app(WholesalePriceResolver::class);

    // Tepat di min_qty tier pertama
    $exactTier1 = $resolver->resolve($product, 5);
    expect($exactTier1->unitPrice)->toBe(630000)
        ->and($exactTier1->priceType)->toBe('grosir')
        ->and($exactTier1->appliedMinQty)->toBe(5);

    // Di antara tier 5 dan tier 20
    $betweenTiers = $resolver->resolve($product, 19);
    expect($betweenTiers->unitPrice)->toBe(630000)
        ->and($betweenTiers->appliedMinQty)->toBe(5);

    // Di atas tier tertinggi (50)
    $aboveHighest = $resolver->resolve($product, 120);
    expect($aboveHighest->unitPrice)->toBe(590000)
        ->and($aboveHighest->appliedMinQty)->toBe(50)
        ->and($aboveHighest->subtotal())->toBe(70800000);
});

test('snapshot tier harga bersifat immutable meski harga produk diubah kemudian', function (): void {
    $product = makeProductWithTiers(180000, [
        ['min_qty' => 10, 'amount' => 175000],
    ]);

    $snapshot = app(WholesalePriceResolver::class)->resolve($product, 12)->toSnapshot();

    // Admin toko mengubah harga grosir di database setelah snapshot terbentuk
    ProductPrice::query()->withoutGlobalScope('tenant')
        ->where('product_id', $product->id)
        ->where('price_type', 'grosir')
        ->update(['amount' => 195000]);

    expect($snapshot)->toBe([
        'unit_price' => 175000,
        'price_type' => 'grosir',
        'applied_min_qty' => 10,
        'sales_unit' => 'karung',
        'qty' => 12,
        'subtotal' => 2100000,
    ]);
});

test('resolver menolak qty kurang dari 1 dan produk tanpa harga normal', function (): void {
    $product = makeProductWithTiers(50000);
    $resolver = app(WholesalePriceResolver::class);

    expect(fn () => $resolver->resolve($product, 0))
        ->toThrow(InvalidArgumentException::class);

    ProductPrice::query()->withoutGlobalScope('tenant')
        ->where('product_id', $product->id)
        ->delete();
    $product->unsetRelation('prices');

    expect(fn () => $resolver->resolve($product, 1))
        ->toThrow(DomainException::class);
});

test('validasi tier menolak lebih dari 4 tier, min_qty < 2, dan min_qty duplikat', function (): void {
    $resolver = app(WholesalePriceResolver::class);

    // > 4 tier ditolak
    expect(fn () => $resolver->normalizeAndValidateTiers(10000, [
        ['min_qty' => 2, 'amount' => 9500],
        ['min_qty' => 5, 'amount' => 9000],
        ['min_qty' => 10, 'amount' => 8500],
        ['min_qty' => 20, 'amount' => 8000],
        ['min_qty' => 50, 'amount' => 7500],
    ]))->toThrow(InvalidArgumentException::class);

    // min_qty < 2 ditolak
    expect(fn () => $resolver->normalizeAndValidateTiers(10000, [
        ['min_qty' => 1, 'amount' => 9500],
    ]))->toThrow(InvalidArgumentException::class);

    // min_qty duplikat ditolak
    expect(fn () => $resolver->normalizeAndValidateTiers(10000, [
        ['min_qty' => 5, 'amount' => 9500],
        ['min_qty' => 5, 'amount' => 9000],
    ]))->toThrow(InvalidArgumentException::class);

    // Valid & terurut otomatis menaik
    $valid = $resolver->normalizeAndValidateTiers(10000, [
        ['min_qty' => 20, 'amount' => 8500],
        ['min_qty' => 5, 'amount' => 9200],
    ]);

    expect($valid)->toBe([
        ['min_qty' => 5, 'amount' => 9200],
        ['min_qty' => 20, 'amount' => 8500],
    ]);
});

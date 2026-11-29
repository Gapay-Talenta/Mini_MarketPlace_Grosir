<?php

use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Store;
use App\Modules\Catalog\Services\PublicCatalogQuery;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $attrs
 * @param  array<int, array{min_qty: int, amount: int}>  $tiers
 */
function seedPublicProduct(Store $store, string $name, int $normalPrice = 100000, array $attrs = [], array $tiers = []): Product
{
    $product = Product::query()->withoutGlobalScope('tenant')->create(array_merge([
        'store_id' => $store->id,
        'name' => $name,
        'category' => 'bahan_pangan',
        'sales_unit' => 'kardus',
        'description' => 'Produk grosir uji',
        'weight_gram' => 5000,
        'stock' => 50,
        'status' => 'aktif',
    ], $attrs));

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

test('katalog publik dapat diakses tanpa login dan menyembunyikan produk arsip serta toko non-aktif', function (): void {
    $activeStore = Store::query()->create(['name' => 'Toko Aktif', 'slug' => 'toko-aktif', 'status' => 'aktif']);
    $suspendedStore = Store::query()->create(['name' => 'Toko Suspend', 'slug' => 'toko-suspend', 'status' => 'suspended']);

    seedPublicProduct($activeStore, 'Beras Super Aktif');
    seedPublicProduct($activeStore, 'Minyak Sedang Habis', 150000, ['status' => 'habis', 'stock' => 0]);
    seedPublicProduct($activeStore, 'Produk Arsip Rahasia', 100000, ['status' => 'arsip']);
    seedPublicProduct($suspendedStore, 'Produk Toko Suspend');

    $this->get(route('catalog.index'))
        ->assertOk()
        ->assertSee('Beras Super Aktif')
        ->assertSee('Minyak Sedang Habis')
        ->assertSee('HABIS')
        ->assertDontSee('Produk Arsip Rahasia')
        ->assertDontSee('Produk Toko Suspend');
});

test('pencarian, filter kategori, dan filter toko bekerja di komponen public-catalog', function (): void {
    $storeA = Store::query()->create(['name' => 'Grosir Pangan', 'slug' => 'grosir-pangan', 'status' => 'aktif']);
    $storeB = Store::query()->create(['name' => 'Grosir ATK', 'slug' => 'grosir-atk', 'status' => 'aktif']);

    seedPublicProduct($storeA, 'Gula Kristal 50kg', 700000, ['category' => 'bahan_pangan']);
    seedPublicProduct($storeB, 'Kertas HVS A4 1 Rim', 55000, ['category' => 'alat_tulis']);

    Livewire::test('catalog::public-catalog')
        ->set('search', 'Kertas')
        ->assertSee('Kertas HVS A4 1 Rim')
        ->assertDontSee('Gula Kristal 50kg')
        ->set('search', '')
        ->set('category', 'bahan_pangan')
        ->assertSee('Gula Kristal 50kg')
        ->assertDontSee('Kertas HVS A4 1 Rim')
        ->set('category', '')
        ->set('storeId', $storeB->id)
        ->assertSee('Kertas HVS A4 1 Rim')
        ->assertDontSee('Gula Kristal 50kg');
});

test('etalase per toko hanya menampilkan produk milik toko tersebut', function (): void {
    $storeA = Store::query()->create(['name' => 'Toko A', 'slug' => 'toko-a', 'status' => 'aktif']);
    $storeB = Store::query()->create(['name' => 'Toko B', 'slug' => 'toko-b', 'status' => 'aktif']);

    seedPublicProduct($storeA, 'Produk Khusus A');
    seedPublicProduct($storeB, 'Produk Khusus B');

    $this->get(route('customer.home', ['store' => $storeA->slug]))
        ->assertOk()
        ->assertSee('Produk Khusus A')
        ->assertDontSee('Produk Khusus B');
});

test('PublicCatalogQuery::browse bebas dari query N+1', function (): void {
    $store = Store::query()->create(['name' => 'Toko Skala Besar', 'slug' => 'toko-skala-besar', 'status' => 'aktif']);

    for ($i = 1; $i <= 20; $i++) {
        seedPublicProduct($store, "Produk Grosir {$i}", 50000 + $i, [], [
            ['min_qty' => 10, 'amount' => 45000],
        ]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    $paginator = app(PublicCatalogQuery::class)->browse();
    $paginator->each(function (Product $product): void {
        $product->store->name;
        $product->prices->count();
    });

    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queryCount)->toBeLessThanOrEqual(6);
});

test('detail produk menampilkan kalkulator tier grosir dan menolak 404 untuk produk arsip atau toko non-aktif', function (): void {
    $activeStore = Store::query()->create(['name' => 'Toko Detail', 'slug' => 'toko-detail', 'status' => 'aktif']);
    $suspendedStore = Store::query()->create(['name' => 'Toko Nonaktif', 'slug' => 'toko-nonaktif', 'status' => 'suspended']);

    $activeProduct = seedPublicProduct($activeStore, 'Tepung Terigu 25kg', 250000, [], [
        ['min_qty' => 5, 'amount' => 235000],
        ['min_qty' => 20, 'amount' => 220000],
    ]);
    $archivedProduct = seedPublicProduct($activeStore, 'Produk Lama', 100000, ['status' => 'arsip']);
    $suspendedProduct = seedPublicProduct($suspendedStore, 'Produk Suspend', 100000);

    $this->get(route('catalog.show', ['product' => $activeProduct->id]))
        ->assertOk()
        ->assertSee('Tepung Terigu 25kg')
        ->assertSeeLivewire('catalog::product-detail');

    Livewire::test('catalog::product-detail', ['productId' => $activeProduct->id])
        ->assertSee('250.000')
        ->set('qty', 5)
        ->assertSee('235.000')
        ->set('qty', 20)
        ->assertSee('220.000');

    $this->get(route('catalog.show', ['product' => $archivedProduct->id]))->assertNotFound();
    $this->get(route('catalog.show', ['product' => $suspendedProduct->id]))->assertNotFound();
});

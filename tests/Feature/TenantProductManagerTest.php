<?php

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StoreAdmin;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * @return array{0: Store, 1: User}
 */
function makeStoreWithAdmin(string $slugSuffix = ''): array
{
    $suffix = $slugSuffix !== '' ? $slugSuffix : uniqid();
    $store = Store::query()->create([
        'name' => 'Toko Grosir '.$suffix,
        'slug' => 'toko-grosir-'.$suffix,
        'status' => 'aktif',
    ]);

    $user = User::factory()->create([
        'role' => 'tenant',
        'status' => 'active',
        'email_verified_at' => now(),
    ]);

    StoreAdmin::query()->create([
        'store_id' => $store->id,
        'user_id' => $user->id,
        'role' => 'owner',
    ]);

    return [$store, $user];
}

test('halaman product manager portal tenant merender komponen catalog::product-manager', function (): void {
    [$store, $user] = makeStoreWithAdmin('render');

    $this->actingAs($user)
        ->get(route('tenant.products.manager', ['tenant' => $store->slug]))
        ->assertOk()
        ->assertSee('Produk & Tier Harga Grosir')
        ->assertSeeLivewire('catalog::product-manager');
});

test('admin toko dapat membuat produk dengan foto WebP dan tier grosir menggunakan store_id dari context', function (): void {
    Storage::fake('public');
    [$store, $user] = makeStoreWithAdmin('create');

    $photo = UploadedFile::fake()->image('beras.jpg', 1200, 900);

    Livewire::actingAs($user)
        ->test('catalog::product-manager', ['storeId' => $store->id])
        ->set('name', 'Beras Pandan Wangi 25kg')
        ->set('category', 'bahan_pangan')
        ->set('salesUnit', 'karung')
        ->set('description', 'Beras premium siap kulakan.')
        ->set('weightGram', 25000)
        ->set('stock', 80)
        ->set('normalPrice', 340000)
        ->set('photo', $photo)
        ->set('tiers', [
            ['min_qty' => 5, 'amount' => 330000],
            ['min_qty' => 20, 'amount' => 315000],
        ])
        ->call('saveProduct')
        ->assertHasNoErrors();

    $product = Product::query()->withoutGlobalScope('tenant')
        ->where('name', 'Beras Pandan Wangi 25kg')
        ->firstOrFail();

    expect($product->store_id)->toBe($store->id)
        ->and($product->photo_path)->toStartWith("products/{$store->id}/")
        ->and($product->photo_path)->toEndWith('.webp');

    Storage::disk('public')->assertExists((string) $product->photo_path);

    $prices = ProductPrice::query()->withoutGlobalScope('tenant')
        ->where('product_id', $product->id)
        ->get();

    expect($prices->where('price_type', 'normal')->first()?->amount)->toBe(340000)
        ->and($prices->where('price_type', 'grosir')->count())->toBe(2);

    expect(AuditLog::query()->where('subject_id', $product->id)->where('action', 'product.created')->exists())
        ->toBeTrue();
});

test('validasi menolak tier grosir dengan min_qty duplikat', function (): void {
    [$store, $user] = makeStoreWithAdmin('dup');

    Livewire::actingAs($user)
        ->test('catalog::product-manager', ['storeId' => $store->id])
        ->set('name', 'Gula Pasir 1 Dus')
        ->set('category', 'bahan_pangan')
        ->set('salesUnit', 'kardus')
        ->set('weightGram', 12000)
        ->set('stock', 30)
        ->set('normalPrice', 200000)
        ->set('tiers', [
            ['min_qty' => 5, 'amount' => 195000],
            ['min_qty' => 5, 'amount' => 190000],
        ])
        ->call('saveProduct')
        ->assertHasErrors(['tiers']);
});

test('admin toko dapat toggle habis, restock atomik, dan arsipkan produk', function (): void {
    [$store, $user] = makeStoreWithAdmin('ops');

    $product = Product::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $store->id,
        'name' => 'Sabun Cuci 1 Dus',
        'category' => 'kebersihan',
        'sales_unit' => 'kardus',
        'weight_gram' => 8000,
        'stock' => 10,
        'status' => 'aktif',
    ]);

    Livewire::actingAs($user)
        ->test('catalog::product-manager', ['storeId' => $store->id])
        ->call('toggleStatus', $product->id)
        ->call('restock', $product->id, 15)
        ->call('archive', $product->id);

    $product->refresh();

    expect($product->stock)->toBe(25)
        ->and($product->status)->toBe('arsip')
        ->and(StockMovement::query()->withoutGlobalScope('tenant')->where('product_id', $product->id)->count())->toBe(1)
        ->and(AuditLog::query()->where('subject_id', $product->id)->count())->toBe(3);
});

test('tampered storeId untuk bukan anggota toko ditolak 403', function (): void {
    [$storeA, $userA] = makeStoreWithAdmin('alpha');
    [$storeB] = makeStoreWithAdmin('beta');

    Livewire::actingAs($userA)
        ->test('catalog::product-manager', ['storeId' => $storeB->id])
        ->assertForbidden();
});

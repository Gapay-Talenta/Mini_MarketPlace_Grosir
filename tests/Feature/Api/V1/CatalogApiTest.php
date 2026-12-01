<?php

use App\Models\Product;
use App\Models\Store;
use App\Models\StoreAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createStoreWithOperator(string $slug, string $status = 'aktif'): array
{
    $store = Store::query()->create([
        'slug' => $slug,
        'name' => ucwords(str_replace('-', ' ', $slug)),
        'status' => $status,
    ]);

    $user = User::factory()->create([
        'role' => 'tenant',
        'status' => 'active',
        'email_verified_at' => now(),
    ]);

    StoreAdmin::query()->create([
        'store_id' => $store->id,
        'user_id' => $user->id,
        'role' => 'operator',
    ]);

    return [$store, $user, $user->createToken('tenant_token')->plainTextToken];
}

test('operator toko dapat melakukan CRUD lengkap pada produk tokonya sendiri', function (): void {
    [$store, $operator, $token] = createStoreWithOperator('sembako-berkah');

    // Create
    $createResponse = $this->withToken($token)->postJson("/api/v1/tenant/{$store->slug}/products", [
        'name' => 'Beras Ramos 25kg',
        'category' => 'bahan_pangan',
        'sales_unit' => 'karung',
        'description' => 'Beras pulen kualitas super.',
        'weight_gram' => 25000,
        'stock' => 40,
    ]);

    $createResponse->assertCreated()
        ->assertJsonPath('data.store_id', $store->id)
        ->assertJsonPath('data.name', 'Beras Ramos 25kg')
        ->assertJsonPath('data.status', 'aktif');

    $productId = $createResponse->json('data.id');

    // Index
    $this->withToken($token)
        ->getJson("/api/v1/tenant/{$store->slug}/products")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $productId);

    // Show
    $this->withToken($token)
        ->getJson("/api/v1/tenant/{$store->slug}/products/{$productId}")
        ->assertOk()
        ->assertJsonPath('data.sales_unit', 'karung');

    // Update
    $this->withToken($token)
        ->putJson("/api/v1/tenant/{$store->slug}/products/{$productId}", [
            'stock' => 25,
            'status' => 'habis',
        ])
        ->assertOk()
        ->assertJsonPath('data.stock', 25)
        ->assertJsonPath('data.status', 'habis');

    // Delete
    $this->withToken($token)
        ->deleteJson("/api/v1/tenant/{$store->slug}/products/{$productId}")
        ->assertOk()
        ->assertJson(['message' => 'Produk berhasil dihapus.']);

    $this->assertDatabaseMissing('products', ['id' => $productId]);
});

test('isolasi multi-tenant API menolak akses lintas toko dan guest', function (): void {
    [$storeA, $operatorA, $tokenA] = createStoreWithOperator('toko-alpha');
    [$storeB, $operatorB, $tokenB] = createStoreWithOperator('toko-beta');

    $productA = Product::query()->create([
        'store_id' => $storeA->id,
        'name' => 'Gula Pasir 1kg',
        'category' => 'bahan_pangan',
        'sales_unit' => 'kg',
        'weight_gram' => 1000,
        'stock' => 50,
        'status' => 'aktif',
    ]);

    $productB = Product::query()->create([
        'store_id' => $storeB->id,
        'name' => 'Kertas A4 1 Rim',
        'category' => 'alat_tulis',
        'sales_unit' => 'rim',
        'weight_gram' => 2500,
        'stock' => 20,
        'status' => 'aktif',
    ]);

    // Guest ditolak 401
    $this->getJson("/api/v1/tenant/{$storeA->slug}/products")->assertUnauthorized();

    // Operator A hanya melihat produk A pada index
    $this->withToken($tokenA)
        ->getJson("/api/v1/tenant/{$storeA->slug}/products")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $productA->id);

    // Operator A ditolak 403 saat membuka endpoint milik Toko B
    $this->withToken($tokenA)
        ->getJson("/api/v1/tenant/{$storeB->slug}/products")
        ->assertForbidden();

    // Operator A ditolak 404 (scopeBindings) saat mencoba akses/ubah/hapus produk B lewat URL Toko A
    $this->withToken($tokenA)
        ->getJson("/api/v1/tenant/{$storeA->slug}/products/{$productB->id}")
        ->assertNotFound();

    $this->withToken($tokenA)
        ->putJson("/api/v1/tenant/{$storeA->slug}/products/{$productB->id}", ['name' => 'Dibajak'])
        ->assertNotFound();

    $this->withToken($tokenA)
        ->deleteJson("/api/v1/tenant/{$storeA->slug}/products/{$productB->id}")
        ->assertNotFound();

    // Pastikan produk B tetap utuh
    $this->assertDatabaseHas('products', [
        'id' => $productB->id,
        'name' => 'Kertas A4 1 Rim',
    ]);
});

test('validasi pembuatan produk tenant menolak kategori atau satuan tidak valid', function (): void {
    [$store, $operator, $token] = createStoreWithOperator('toko-validasi');

    $this->withToken($token)
        ->postJson("/api/v1/tenant/{$store->slug}/products", [
            'name' => 'Produk Invalid',
            'category' => 'elektronik_liar',
            'sales_unit' => 'truk',
            'weight_gram' => 0,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['category', 'sales_unit', 'weight_gram']);
});

test('katalog publik API hanya menampilkan produk aktif milik toko aktif', function (): void {
    [$activeStore] = createStoreWithOperator('toko-publik-aktif', 'aktif');
    [$inactiveStore] = createStoreWithOperator('toko-publik-nonaktif', 'nonaktif');

    $visibleProduct = Product::query()->create([
        'store_id' => $activeStore->id,
        'name' => 'Minyak Goreng 1 Kardus',
        'category' => 'bahan_pangan',
        'sales_unit' => 'kardus',
        'weight_gram' => 12000,
        'stock' => 15,
        'status' => 'aktif',
    ]);

    $archivedProduct = Product::query()->create([
        'store_id' => $activeStore->id,
        'name' => 'Produk Arsip',
        'category' => 'bahan_pangan',
        'sales_unit' => 'pcs',
        'weight_gram' => 500,
        'stock' => 5,
        'status' => 'arsip',
    ]);

    $inactiveStoreProduct = Product::query()->create([
        'store_id' => $inactiveStore->id,
        'name' => 'Produk Toko Nonaktif',
        'category' => 'minuman',
        'sales_unit' => 'kardus',
        'weight_gram' => 5000,
        'stock' => 10,
        'status' => 'aktif',
    ]);

    // Index publik hanya menampilkan produk aktif dari toko aktif
    $this->getJson('/api/v1/products')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $visibleProduct->id)
        ->assertJsonPath('data.0.store.slug', $activeStore->slug);

    // Filter kategori bekerja
    $this->getJson('/api/v1/products?category=minuman')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // Detail produk aktif -> 200
    $this->getJson("/api/v1/products/{$visibleProduct->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $visibleProduct->id);

    // Detail produk arsip atau toko nonaktif -> 404
    $this->getJson("/api/v1/products/{$archivedProduct->id}")->assertNotFound();
    $this->getJson("/api/v1/products/{$inactiveStoreProduct->id}")->assertNotFound();
});

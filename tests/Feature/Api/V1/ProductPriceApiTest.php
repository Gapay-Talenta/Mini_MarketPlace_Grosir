<?php

use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Store;
use App\Models\StoreAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * @return array{0: Store, 1: Product, 2: string}
 */
function createStoreProductWithToken(string $slug): array
{
    $store = Store::query()->create([
        'slug' => $slug,
        'name' => ucwords(str_replace('-', ' ', $slug)),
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
        'role' => 'operator',
    ]);

    $product = Product::query()->create([
        'store_id' => $store->id,
        'name' => 'Beras Ramos 25kg',
        'category' => 'bahan_pangan',
        'sales_unit' => 'karung',
        'weight_gram' => 25000,
        'stock' => 40,
        'status' => 'aktif',
    ]);

    return [$store, $product, $user->createToken('tenant_price_token')->plainTextToken];
}

test('operator toko dapat melakukan CRUD lengkap pada harga normal dan tier grosir produknya', function (): void {
    [$store, $product, $token] = createStoreProductWithToken('grosir-harga-utama');

    // Create harga normal
    $normalResponse = $this->withToken($token)->postJson("/api/v1/tenant/{$store->slug}/products/{$product->id}/prices", [
        'price_type' => 'normal',
        'amount' => 320000,
    ]);

    $normalResponse->assertCreated()
        ->assertJsonPath('data.store_id', $store->id)
        ->assertJsonPath('data.product_id', $product->id)
        ->assertJsonPath('data.price_type', 'normal')
        ->assertJsonPath('data.amount', 320000)
        ->assertJsonPath('data.min_qty', null);

    // Create tier grosir
    $tierResponse = $this->withToken($token)->postJson("/api/v1/tenant/{$store->slug}/products/{$product->id}/prices", [
        'price_type' => 'grosir',
        'amount' => 305000,
        'min_qty' => 5,
    ]);

    $tierResponse->assertCreated()
        ->assertJsonPath('data.price_type', 'grosir')
        ->assertJsonPath('data.amount', 305000)
        ->assertJsonPath('data.min_qty', 5);

    $tierId = $tierResponse->json('data.id');

    // Index: harga normal selalu pertama, diikuti tier grosir terurut min_qty
    $this->withToken($token)
        ->getJson("/api/v1/tenant/{$store->slug}/products/{$product->id}/prices")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.price_type', 'normal')
        ->assertJsonPath('data.1.id', $tierId);

    // Show
    $this->withToken($token)
        ->getJson("/api/v1/tenant/{$store->slug}/products/{$product->id}/prices/{$tierId}")
        ->assertOk()
        ->assertJsonPath('data.amount', 305000)
        ->assertJsonPath('data.min_qty', 5);

    // Update
    $this->withToken($token)
        ->putJson("/api/v1/tenant/{$store->slug}/products/{$product->id}/prices/{$tierId}", [
            'amount' => 295000,
            'min_qty' => 10,
        ])
        ->assertOk()
        ->assertJsonPath('data.amount', 295000)
        ->assertJsonPath('data.min_qty', 10);

    // Delete
    $this->withToken($token)
        ->deleteJson("/api/v1/tenant/{$store->slug}/products/{$product->id}/prices/{$tierId}")
        ->assertOk()
        ->assertJson(['message' => 'Harga produk berhasil dihapus.']);

    $this->assertDatabaseMissing('product_prices', ['id' => $tierId]);
});

test('validasi aturan bisnis harga produk menolak duplikat normal, duplikat min_qty, dan lebih dari 4 tier grosir', function (): void {
    [$store, $product, $token] = createStoreProductWithToken('grosir-harga-validasi');
    $baseUrl = "/api/v1/tenant/{$store->slug}/products/{$product->id}/prices";

    // Harga normal tidak boleh punya min_qty
    $this->withToken($token)
        ->postJson($baseUrl, [
            'price_type' => 'normal',
            'amount' => 100000,
            'min_qty' => 2,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['min_qty']);

    // Buat 1 harga normal valid
    $this->withToken($token)
        ->postJson($baseUrl, [
            'price_type' => 'normal',
            'amount' => 100000,
        ])
        ->assertCreated();

    // Duplikat harga normal ditolak
    $this->withToken($token)
        ->postJson($baseUrl, [
            'price_type' => 'normal',
            'amount' => 105000,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['price_type']);

    // Grosir wajib min_qty
    $this->withToken($token)
        ->postJson($baseUrl, [
            'price_type' => 'grosir',
            'amount' => 95000,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['min_qty']);

    // Buat 4 tier grosir (batas maksimal)
    foreach ([5, 10, 20, 50] as $index => $minQty) {
        $this->withToken($token)
            ->postJson($baseUrl, [
                'price_type' => 'grosir',
                'amount' => 95000 - ($index * 5000),
                'min_qty' => $minQty,
            ])
            ->assertCreated();
    }

    // Tier grosir ke-5 dan min_qty duplikat ditolak
    $this->withToken($token)
        ->postJson($baseUrl, [
            'price_type' => 'grosir',
            'amount' => 70000,
            'min_qty' => 20,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['price_type', 'min_qty']);
});

test('isolasi multi-tenant dan scopeBindings menolak akses lintas toko dan lintas produk pada harga produk', function (): void {
    [$storeA, $productA1, $tokenA] = createStoreProductWithToken('toko-harga-alpha');
    [$storeB, $productB, $tokenB] = createStoreProductWithToken('toko-harga-beta');

    $productA2 = Product::query()->create([
        'store_id' => $storeA->id,
        'name' => 'Gula Pasir 50kg',
        'category' => 'bahan_pangan',
        'sales_unit' => 'karung',
        'weight_gram' => 50000,
        'stock' => 15,
        'status' => 'aktif',
    ]);

    $priceA2 = ProductPrice::query()->create([
        'store_id' => $storeA->id,
        'product_id' => $productA2->id,
        'price_type' => 'normal',
        'amount' => 650000,
        'min_qty' => null,
    ]);

    $priceB = ProductPrice::query()->create([
        'store_id' => $storeB->id,
        'product_id' => $productB->id,
        'price_type' => 'normal',
        'amount' => 200000,
        'min_qty' => null,
    ]);

    // Guest ditolak 401
    $this->getJson("/api/v1/tenant/{$storeA->slug}/products/{$productA1->id}/prices")
        ->assertUnauthorized();

    // Operator A ditolak 403 di URL Toko B
    $this->withToken($tokenA)
        ->getJson("/api/v1/tenant/{$storeB->slug}/products/{$productB->id}/prices")
        ->assertForbidden();

    // Operator A ditolak 404 saat akses harga produk milik Toko B lewat URL Toko A
    $this->withToken($tokenA)
        ->getJson("/api/v1/tenant/{$storeA->slug}/products/{$productB->id}/prices")
        ->assertNotFound();

    // Operator A ditolak 404 saat akses price milik productA2 lewat URL productA1 (scopeBindings)
    $this->withToken($tokenA)
        ->getJson("/api/v1/tenant/{$storeA->slug}/products/{$productA1->id}/prices/{$priceA2->id}")
        ->assertNotFound();

    $this->withToken($tokenA)
        ->deleteJson("/api/v1/tenant/{$storeA->slug}/products/{$productA1->id}/prices/{$priceB->id}")
        ->assertNotFound();

    // Pastikan data tetap utuh
    $this->assertDatabaseHas('product_prices', ['id' => $priceA2->id]);
    $this->assertDatabaseHas('product_prices', ['id' => $priceB->id]);
});

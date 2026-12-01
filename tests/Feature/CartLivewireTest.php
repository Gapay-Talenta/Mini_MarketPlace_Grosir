<?php

use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Store;
use App\Models\StoreShippingRate;
use App\Models\User;
use App\Modules\Ordering\Services\CartService;
use Illuminate\Support\Facades\Redis;
use Livewire\Livewire;

/**
 * @param  array<int, array{min_qty: int, amount: int}>  $tiers
 */
function seedLivewireCartProduct(string $storeName, int $normalPrice = 100000, int $stock = 20, array $tiers = []): Product
{
    $store = Store::query()->create([
        'name' => $storeName,
        'slug' => 'toko-'.fake()->unique()->slug(2),
        'status' => 'aktif',
    ]);

    StoreShippingRate::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $store->id,
        'rate_per_kg' => 5000,
    ]);

    $product = Product::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $store->id,
        'name' => 'Grosir '.$storeName,
        'category' => 'bahan_pangan',
        'sales_unit' => 'kardus',
        'description' => 'Produk uji Livewire cart',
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

test('guest ditolak mengakses halaman keranjang dan aksi addToCart diarahkan ke login', function (): void {
    $product = seedLivewireCartProduct('Toko Gate');

    $this->get(route('cart.index'))->assertRedirect(route('login'));

    Livewire::test('catalog::product-detail', ['productId' => $product->id])
        ->set('qty', 2)
        ->call('addToCart')
        ->assertRedirect(route('login'));

    Livewire::test('catalog::public-catalog')
        ->call('addToCart', $product->id)
        ->assertRedirect(route('login'));
});

test('pembeli login dapat menambah produk dari detail produk dan badge keranjang menampilkan jumlah terbaru', function (): void {
    $user = User::factory()->create();
    $product = seedLivewireCartProduct('Toko Detail Cart', 100000, 30, [
        ['min_qty' => 5, 'amount' => 90000],
    ]);

    $this->actingAs($user);

    Livewire::test('catalog::product-detail', ['productId' => $product->id])
        ->set('qty', 5)
        ->call('addToCart')
        ->assertDispatched('cart-updated')
        ->assertSee('Berhasil menambahkan 5 kardus');

    Livewire::test('ordering::cart-badge')
        ->assertSee('5');

    $this->get(route('cart.index'))
        ->assertOk()
        ->assertSeeLivewire('ordering::cart')
        ->assertSee('Grosir Toko Detail Cart')
        ->assertSee('450.000');
});

test('pembeli login dapat mengubah qty, menyesuaikan stok turun, menghapus item, dan mengosongkan keranjang', function (): void {
    $user = User::factory()->create();
    $product = seedLivewireCartProduct('Toko Kelola Cart', 50000, 10);

    $this->actingAs($user);
    app(CartService::class)->add($user, $product->id, 2);

    Livewire::test('ordering::cart')
        ->assertSee('100.000')
        ->call('increment', $product->id)
        ->assertDispatched('cart-updated')
        ->assertSee('150.000')
        ->call('decrement', $product->id)
        ->assertSee('100.000');

    // Simulasikan stok turun menjadi 1
    $product->update(['stock' => 1]);

    Livewire::test('ordering::cart')
        ->assertSee('Stok tidak mencukupi')
        ->call('updateQty', $product->id, 1)
        ->assertSee('50.000')
        ->call('remove', $product->id)
        ->assertSee('Keranjang Belanja Kosong');

    app(CartService::class)->add($user, $product->id, 1);

    Livewire::test('ordering::cart')
        ->call('clearCart')
        ->assertSee('Keranjang Belanja Kosong');
});

test('tombol cepat addToCart di public-catalog menambahkan 1 satuan ke keranjang dan memancarkan cart-updated', function (): void {
    $user = User::factory()->create();
    $product = seedLivewireCartProduct('Toko Katalog Cepat', 75000, 10);

    $this->actingAs($user);

    Livewire::test('catalog::public-catalog')
        ->call('addToCart', $product->id)
        ->assertDispatched('cart-updated')
        ->assertSee('Produk berhasil ditambahkan ke keranjang.');

    expect(app(CartService::class)->totalQuantity($user))->toBe(1);
});

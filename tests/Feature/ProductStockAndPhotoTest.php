<?php

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Modules\Catalog\Services\ProductPhotoStore;
use App\Modules\Catalog\Services\ProductStockService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function makeStockTestProduct(int $stock = 20, string $status = 'aktif'): Product
{
    $store = Store::query()->create([
        'name' => 'Toko Stok Uji',
        'slug' => 'toko-stok-uji-'.uniqid(),
        'status' => 'aktif',
    ]);

    return Product::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $store->id,
        'name' => 'Minyak Goreng 1 Dus',
        'category' => 'bahan_pangan',
        'sales_unit' => 'kardus',
        'weight_gram' => 12000,
        'stock' => $stock,
        'status' => $status,
    ]);
}

test('adjust stok memperbarui stock, menulis stock_movements, dan mencatat audit_logs secara atomik', function (): void {
    $actor = User::factory()->create();
    $product = makeStockTestProduct(stock: 15);

    $updated = app(ProductStockService::class)->adjust($product, 10, 'Restock gudang pagi', $actor->id);

    expect($updated->stock)->toBe(25);

    $movement = StockMovement::query()->withoutGlobalScope('tenant')
        ->where('product_id', $product->id)
        ->first();

    expect($movement)->not->toBeNull()
        ->and($movement->qty_delta)->toBe(10)
        ->and($movement->movement_type)->toBe('adjustment')
        ->and($movement->store_id)->toBe($product->store_id);

    $audit = AuditLog::query()
        ->where('subject_type', Product::class)
        ->where('subject_id', $product->id)
        ->where('action', 'product.stock_adjusted')
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->before)->toBe(['stock' => 15])
        ->and($audit->after)->toBe(['stock' => 25, 'qty_delta' => 10])
        ->and($audit->note)->toBe('Restock gudang pagi');
});

test('adjust stok menolak delta nol dan stok akhir negatif tanpa menulis movement', function (): void {
    $actor = User::factory()->create();
    $product = makeStockTestProduct(stock: 5);
    $service = app(ProductStockService::class);

    expect(fn () => $service->adjust($product, 0, null, $actor->id))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $service->adjust($product, -6, null, $actor->id))
        ->toThrow(InvalidArgumentException::class);

    expect(StockMovement::query()->withoutGlobalScope('tenant')->where('product_id', $product->id)->count())
        ->toBe(0);
    expect($product->fresh()->stock)->toBe(5);
});

test('toggleAvailability dan archive mengubah status produk dan mencatat audit log', function (): void {
    $actor = User::factory()->create();
    $product = makeStockTestProduct(stock: 10, status: 'aktif');
    $service = app(ProductStockService::class);

    $service->toggleAvailability($product, $actor->id);
    expect($product->fresh()->status)->toBe('habis');

    $service->toggleAvailability($product->fresh(), $actor->id);
    expect($product->fresh()->status)->toBe('aktif');

    $service->archive($product->fresh(), $actor->id);
    expect($product->fresh()->status)->toBe('arsip');

    expect(AuditLog::query()->where('subject_id', $product->id)->count())->toBe(3);
});

test('ProductPhotoStore mengonversi foto menjadi WebP maks 800px di disk public dan bisa dihapus', function (): void {
    Storage::fake('public');

    $file = UploadedFile::fake()->image('produk.jpg', 1600, 1200);
    $photoStore = app(ProductPhotoStore::class);

    $path = $photoStore->store($file, 42);

    expect($path)->toStartWith('products/42/')
        ->and($path)->toEndWith('.webp');

    Storage::disk('public')->assertExists($path);

    $dimensions = getimagesizefromstring((string) Storage::disk('public')->get($path));
    expect($dimensions)->not->toBeFalse()
        ->and($dimensions[0])->toBeLessThanOrEqual(800)
        ->and($dimensions[1])->toBeLessThanOrEqual(800)
        ->and($dimensions['mime'])->toBe('image/webp');

    $photoStore->delete($path);
    Storage::disk('public')->assertMissing($path);
});

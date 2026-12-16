<?php

namespace App\Modules\Catalog\Services;

use App\Models\Product;
use App\Models\StockMovement;
use App\Modules\Admin\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Service perubahan stok dan status produk secara atomik & teraudit.
 *
 * Setiap penyesuaian stok:
 * 1. Mengunci baris produk (lockForUpdate) dalam transaksi.
 * 2. Menolak hasil stok negatif atau delta = 0.
 * 3. Menulis baris append-only ke stock_movements.
 * 4. Mencatat jejak perubahan di audit_logs.
 */
final class ProductStockService
{
    public const MAX_STOCK = 1_000_000;

    public function __construct(
        private AuditLogger $audit,
    ) {}

    /**
     * Menyesuaikan stok produk secara atomik (restock/koreksi manual admin toko).
     */
    public function adjust(
        Product $product,
        int $qtyDelta,
        ?string $reason = null,
        ?int $userId = null,
    ): Product {
        if ($qtyDelta === 0) {
            throw new InvalidArgumentException('Perubahan stok tidak boleh bernilai 0.');
        }

        $rawActorId = $userId ?? Auth::id();

        if (! is_int($rawActorId) && ! is_numeric($rawActorId)) {
            throw new RuntimeException('Penyesuaian stok membutuhkan aktor yang terautentikasi.');
        }

        $actorId = (int) $rawActorId;

        return DB::transaction(function () use ($product, $qtyDelta, $reason, $actorId): Product {
            /** @var Product $locked */
            $locked = Product::query()
                ->withoutGlobalScope('tenant')
                ->lockForUpdate()
                ->findOrFail($product->id);

            $beforeStock = $locked->stock;
            $newStock = $beforeStock + $qtyDelta;

            if ($newStock < 0) {
                throw new InvalidArgumentException("Stok akhir tidak boleh negatif (stok saat ini: {$beforeStock}).");
            }

            if ($newStock > self::MAX_STOCK) {
                throw new InvalidArgumentException('Stok akhir melebihi batas maksimal ('.self::MAX_STOCK.').');
            }

            StockMovement::query()->withoutGlobalScope('tenant')->create([
                'store_id' => $locked->store_id,
                'product_id' => $locked->id,
                'qty_delta' => $qtyDelta,
                'movement_type' => 'adjustment',
                'reference_type' => 'user',
                'reference_id' => $actorId,
                'created_at' => now(),
            ]);

            $locked->forceFill(['stock' => $newStock])->save();

            $this->audit->record(
                action: 'product.stock_adjusted',
                subjectType: Product::class,
                subjectId: $locked->id,
                before: ['stock' => $beforeStock],
                after: ['stock' => $newStock, 'qty_delta' => $qtyDelta],
                note: $reason,
                userId: $actorId,
            );

            return $locked;
        });
    }

    /**
     * Sakelar cepat ketersediaan produk (aktif <-> habis).
     */
    public function toggleAvailability(Product $product, ?int $userId = null): Product
    {
        $beforeStatus = $product->status;
        $nextStatus = $beforeStatus === 'aktif' ? 'habis' : 'aktif';

        $product->forceFill(['status' => $nextStatus])->save();

        $this->audit->record(
            action: 'product.status_toggled',
            subjectType: Product::class,
            subjectId: $product->id,
            before: ['status' => $beforeStatus],
            after: ['status' => $nextStatus],
            userId: $userId,
        );

        return $product;
    }

    /**
     * Mengarsipkan produk agar tidak tampil di katalog publik tanpa menghapus riwayat transaksi.
     */
    public function archive(Product $product, ?int $userId = null): Product
    {
        $beforeStatus = $product->status;

        $product->forceFill(['status' => 'arsip'])->save();

        $this->audit->record(
            action: 'product.archived',
            subjectType: Product::class,
            subjectId: $product->id,
            before: ['status' => $beforeStatus],
            after: ['status' => 'arsip'],
            userId: $userId,
        );

        return $product;
    }
}

<?php

namespace App\Modules\Ordering\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\SubOrder;
use App\Modules\Ordering\Exceptions\CheckoutException;
use Illuminate\Support\Facades\DB;

/**
 * Mengelola pembatalan order belum bayar dan lazy expiry (Opsi 4A) secara atomik.
 *
 * - Penguncian baris deterministik (`orders` → `products` diurutkan per ID) mencegah
 *   double-release stok dan meminimalkan potensi deadlock.
 * - Setiap pengembalian stok dicatat append-only di `stock_movements` (`release_cancel` / `release_expired`).
 */
final class OrderCancellationService
{
    private const TRANSACTION_ATTEMPTS = 5;

    /**
     * Pembatalan eksplisit oleh pembeli saat pesanan masih `pending_payment`.
     *
     * @throws CheckoutException
     */
    public function cancelByBuyer(Order $order): Order
    {
        return DB::transaction(function () use ($order): Order {
            $locked = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'pending_payment') {
                throw CheckoutException::orderNotCancellable();
            }

            $now = now();

            $locked->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => $now,
            ])->save();

            SubOrder::query()
                ->withoutGlobalScope('tenant')
                ->where('order_id', $locked->id)
                ->update(['status' => 'cancelled']);

            $payment = Payment::query()
                ->where('order_id', $locked->id)
                ->lockForUpdate()
                ->first();

            if ($payment instanceof Payment && $payment->status === 'pending') {
                $payment->forceFill(['status' => 'failed'])->save();

                PaymentAttempt::query()
                    ->where('payment_id', $payment->id)
                    ->where('status', 'active')
                    ->update(['status' => 'cancelled']);
            }

            $this->releaseOrderStock($locked->id, 'release_cancel');

            return $locked->refresh();
        }, attempts: self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Menandai order belum bayar sebagai kedaluwarsa (`expired`) dan mengembalikan stok secara idempoten.
     * Aman dipanggil berulang dari lazy expiry maupun webhook expire/deny — order yang sudah `paid`,
     * `completed`, `cancelled`, atau `expired` tidak akan disentuh ulang.
     */
    public function expireOrder(Order $order, string $paymentStatus = 'expired'): Order
    {
        return DB::transaction(function () use ($order, $paymentStatus): Order {
            $locked = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'pending_payment') {
                return $locked;
            }

            $locked->forceFill([
                'status' => 'expired',
            ])->save();

            SubOrder::query()
                ->withoutGlobalScope('tenant')
                ->where('order_id', $locked->id)
                ->update(['status' => 'expired']);

            $payment = Payment::query()
                ->where('order_id', $locked->id)
                ->lockForUpdate()
                ->first();

            if ($payment instanceof Payment && $payment->status === 'pending') {
                $resolvedPaymentStatus = in_array($paymentStatus, ['expired', 'failed'], true)
                    ? $paymentStatus
                    : 'expired';

                $payment->forceFill(['status' => $resolvedPaymentStatus])->save();

                PaymentAttempt::query()
                    ->where('payment_id', $payment->id)
                    ->where('status', 'active')
                    ->update(['status' => 'expired']);
            }

            $this->releaseOrderStock($locked->id, 'release_expired');

            return $locked->refresh();
        }, attempts: self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Lazy expiry: memeriksa apakah attempt aktif order sudah melewati `expires_at`,
     * atau (bila pembeli belum pernah membuka halaman bayar) apakah `orders.created_at`
     * sudah melewati jendela kedaluwarsa tagihan QRIS.
     */
    public function expireIfPastDue(Order $order): Order
    {
        if ($order->status !== 'pending_payment') {
            return $order;
        }

        $payment = Payment::query()
            ->where('order_id', $order->id)
            ->with('latestAttempt')
            ->first();

        $attempt = $payment?->latestAttempt;

        if ($attempt instanceof PaymentAttempt && $attempt->status === 'active' && $attempt->isExpired()) {
            return $this->expireOrder($order, 'expired');
        }

        if (! $attempt instanceof PaymentAttempt && $order->created_at !== null) {
            $expirySeconds = max(60, (int) config('services.payments.expiry_seconds', 900));

            if ($order->created_at->copy()->addSeconds($expirySeconds)->isPast()) {
                return $this->expireOrder($order, 'expired');
            }
        }

        return $order;
    }

    /**
     * Sweep berkala seluruh order `pending_payment` yang sudah lewat masa berlaku
     * (untuk mencegah stock hoarding bila pembeli tidak pernah membuka halaman bayar).
     */
    public function expireAllPastDue(): int
    {
        $expiredCount = 0;

        Order::query()
            ->where('status', 'pending_payment')
            ->orderBy('id')
            ->chunkById(100, function ($orders) use (&$expiredCount): void {
                foreach ($orders as $order) {
                    $updated = $this->expireIfPastDue($order);

                    if ($updated->status === 'expired') {
                        $expiredCount++;
                    }
                }
            });

        return $expiredCount;
    }

    /**
     * Mengembalikan seluruh stok item order secara deterministik dan mencatat `stock_movements`.
     */
    private function releaseOrderStock(int $orderId, string $movementType): void
    {
        $subOrderIds = SubOrder::query()
            ->withoutGlobalScope('tenant')
            ->where('order_id', $orderId)
            ->pluck('id')
            ->all();

        if ($subOrderIds === []) {
            return;
        }

        $items = OrderItem::query()
            ->withoutGlobalScope('tenant')
            ->whereIn('sub_order_id', $subOrderIds)
            ->orderBy('product_id')
            ->get();

        if ($items->isEmpty()) {
            return;
        }

        $productIds = $items->pluck('product_id')->unique()->sort()->values()->all();

        // Kunci baris produk secara berurutan agar terhindar dari deadlock saat pelepasan stok paralel.
        Product::query()
            ->withoutGlobalScope('tenant')
            ->whereIn('id', $productIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $now = now();

        foreach ($items as $item) {
            Product::query()
                ->withoutGlobalScope('tenant')
                ->where('id', $item->product_id)
                ->where('store_id', $item->store_id)
                ->increment('stock', $item->qty);

            StockMovement::query()->withoutGlobalScope('tenant')->create([
                'store_id' => $item->store_id,
                'product_id' => $item->product_id,
                'qty_delta' => $item->qty,
                'movement_type' => $movementType,
                'reference_type' => SubOrder::class,
                'reference_id' => $item->sub_order_id,
                'created_at' => $now,
            ]);
        }
    }
}

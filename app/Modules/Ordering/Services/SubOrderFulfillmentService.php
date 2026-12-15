<?php

namespace App\Modules\Ordering\Services;

use App\Models\Order;
use App\Models\SubOrder;
use App\Modules\Ordering\Events\OrderStatusUpdated;
use App\Modules\Ordering\Exceptions\SubOrderTransitionException;
use Illuminate\Support\Facades\DB;

/**
 * State machine pengiriman sub-order toko (paid → processing → shipped → completed).
 *
 * Prinsip arsitektur:
 * - Setiap transisi mengunci baris `sub_orders` (dan `orders` induk saat completion)
 *   di dalam `DB::transaction()` agar aman dari klik ganda / race condition.
 * - Order induk otomatis berubah menjadi `completed` ketika SELURUH sub-ordernya `completed`.
 * - Setiap perubahan status yang sah memancarkan 1 event Reverb (`OrderStatusUpdated`)
 *   yang mengimplementasikan `ShouldDispatchAfterCommit`.
 */
final class SubOrderFulfillmentService
{
    private const TRANSACTION_ATTEMPTS = 5;

    /**
     * Transisi `paid → processing` oleh operator toko.
     *
     * @throws SubOrderTransitionException
     */
    public function markProcessing(SubOrder $subOrder): SubOrder
    {
        return DB::transaction(function () use ($subOrder): SubOrder {
            $locked = SubOrder::query()
                ->withoutGlobalScope('tenant')
                ->whereKey($subOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'paid') {
                throw SubOrderTransitionException::invalidTransition($locked->status, 'processing');
            }

            $locked->forceFill([
                'status' => 'processing',
            ])->save();

            $order = Order::query()->findOrFail($locked->order_id);

            OrderStatusUpdated::dispatch(
                orderId: (int) $order->id,
                subOrderId: (int) $locked->id,
                storeId: (int) $locked->store_id,
                userId: (int) $order->user_id,
                status: 'processing',
                updatedAt: ($locked->updated_at ?? now())->toIso8601String(),
            );

            return $locked->refresh();
        }, attempts: self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Transisi `processing → shipped` oleh operator toko dengan estimasi hari kirim.
     *
     * @throws SubOrderTransitionException
     */
    public function markShipped(SubOrder $subOrder, int $estimateDays): SubOrder
    {
        if ($estimateDays < 1 || $estimateDays > 30) {
            throw SubOrderTransitionException::invalidEstimateDays();
        }

        return DB::transaction(function () use ($subOrder, $estimateDays): SubOrder {
            $locked = SubOrder::query()
                ->withoutGlobalScope('tenant')
                ->whereKey($subOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'processing') {
                throw SubOrderTransitionException::invalidTransition($locked->status, 'shipped');
            }

            $locked->forceFill([
                'status' => 'shipped',
                'shipped_at' => now(),
                'estimate_days' => $estimateDays,
            ])->save();

            $order = Order::query()->findOrFail($locked->order_id);

            OrderStatusUpdated::dispatch(
                orderId: (int) $order->id,
                subOrderId: (int) $locked->id,
                storeId: (int) $locked->store_id,
                userId: (int) $order->user_id,
                status: 'shipped',
                updatedAt: ($locked->updated_at ?? now())->toIso8601String(),
            );

            return $locked->refresh();
        }, attempts: self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Transisi `shipped → completed` oleh pembeli (konfirmasi terima) atau admin toko.
     * Otomatis menandai order induk `completed` jika semua sub-ordernya telah `completed`.
     *
     * @throws SubOrderTransitionException
     */
    public function markCompleted(SubOrder $subOrder): SubOrder
    {
        return DB::transaction(function () use ($subOrder): SubOrder {
            $lockedOrder = Order::query()
                ->whereKey($subOrder->order_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedSubOrder = SubOrder::query()
                ->withoutGlobalScope('tenant')
                ->whereKey($subOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSubOrder->status !== 'shipped') {
                throw SubOrderTransitionException::invalidTransition($lockedSubOrder->status, 'completed');
            }

            $lockedSubOrder->forceFill([
                'status' => 'completed',
                'completed_at' => now(),
            ])->save();

            $hasIncompleteSiblings = SubOrder::query()
                ->withoutGlobalScope('tenant')
                ->where('order_id', $lockedOrder->id)
                ->where('status', '!=', 'completed')
                ->exists();

            if (! $hasIncompleteSiblings && $lockedOrder->status === 'paid') {
                $lockedOrder->forceFill([
                    'status' => 'completed',
                ])->save();
            }

            OrderStatusUpdated::dispatch(
                orderId: (int) $lockedOrder->id,
                subOrderId: (int) $lockedSubOrder->id,
                storeId: (int) $lockedSubOrder->store_id,
                userId: (int) $lockedOrder->user_id,
                status: 'completed',
                updatedAt: ($lockedSubOrder->updated_at ?? now())->toIso8601String(),
            );

            return $lockedSubOrder->refresh();
        }, attempts: self::TRANSACTION_ATTEMPTS);
    }
}

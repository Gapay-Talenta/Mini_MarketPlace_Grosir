<?php

namespace App\Modules\Payments\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentEvent;
use App\Models\SubOrder;
use App\Modules\Ordering\Services\OrderCancellationService;
use App\Modules\Payments\Events\PaymentSettled;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Menangani perubahan status pembayaran secara ATOMIK, MONOTONIK, dan IDEMPOTEN.
 *
 * - Deduplikasi mutlak dijaga oleh unique constraint `payment_events.provider_event_id`.
 * - Settlement mengubah `payments` → `settled`, `payment_attempts` → `settled`,
 *   `orders` → `paid`, dan seluruh `sub_orders` → `paid` dalam satu `DB::transaction()`.
 * - Event `PaymentSettled` (`ShouldDispatchAfterCommit`) hanya dipancarkan setelah commit.
 * - Transisi status bersifat monotonik: order `paid`/`completed` tidak pernah di-downgrade.
 */
final class PaymentSettlementService
{
    private const TRANSACTION_ATTEMPTS = 5;

    public function __construct(
        private readonly OrderCancellationService $cancellation,
    ) {}

    /**
     * Memproses settlement pembayaran secara idempoten.
     *
     * @param  array<string, mixed>  $payload
     * @return bool `true` bila event baru diproses; `false` bila duplikat `provider_event_id`.
     */
    public function settle(
        Payment $payment,
        string $providerEventId,
        array $payload,
        string $eventType = 'payment.settled',
    ): bool {
        try {
            return DB::transaction(function () use ($payment, $providerEventId, $payload, $eventType): bool {
                $lockedPayment = Payment::query()
                    ->whereKey($payment->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedOrder = Order::query()
                    ->whereKey($lockedPayment->order_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (PaymentEvent::query()->where('provider_event_id', $providerEventId)->exists()) {
                    return false;
                }

                $now = now();
                $isLateSettlement = $lockedPayment->status !== 'settled' && $lockedOrder->status !== 'pending_payment';

                PaymentEvent::query()->create([
                    'payment_id' => $lockedPayment->id,
                    'provider_event_id' => $providerEventId,
                    'event_type' => $isLateSettlement ? 'payment.late_settlement' : $eventType,
                    'payload' => $payload,
                    'status' => 'processed',
                    'created_at' => $now,
                ]);

                if ($isLateSettlement) {
                    Log::critical('Late settlement diterima untuk order non-pending; memerlukan rekonsiliasi/refund manual.', [
                        'payment_id' => $lockedPayment->id,
                        'order_id' => $lockedOrder->id,
                        'order_status' => $lockedOrder->status,
                        'provider_event_id' => $providerEventId,
                        'amount' => (int) $lockedPayment->amount,
                    ]);

                    return true;
                }

                if ($lockedPayment->status === 'settled') {
                    return true;
                }

                $lockedPayment->forceFill([
                    'status' => 'settled',
                    'settled_at' => $now,
                ])->save();

                PaymentAttempt::query()
                    ->where('payment_id', $lockedPayment->id)
                    ->where('status', 'active')
                    ->update(['status' => 'settled']);

                $lockedOrder->forceFill([
                    'status' => 'paid',
                ])->save();

                SubOrder::query()
                    ->withoutGlobalScope('tenant')
                    ->where('order_id', $lockedOrder->id)
                    ->where('status', 'pending_payment')
                    ->update(['status' => 'paid']);

                PaymentSettled::dispatch(
                    paymentId: $lockedPayment->id,
                    orderId: $lockedOrder->id,
                    amount: (int) $lockedPayment->amount,
                );

                return true;
            }, attempts: self::TRANSACTION_ATTEMPTS);
        } catch (UniqueConstraintViolationException) {
            // Balapan paralel dengan provider_event_id identik: perlakukan sebagai duplikat aman.
            return false;
        }
    }

    /**
     * Memproses webhook kedaluwarsa (`expired`) atau gagal/ditolak (`failed`) secara idempoten.
     *
     * @param  array<string, mixed>  $payload
     * @return bool `true` bila event baru diproses; `false` bila duplikat `provider_event_id`.
     */
    public function handleExpiryOrFailure(
        Payment $payment,
        string $providerEventId,
        array $payload,
        string $status,
    ): bool {
        $normalizedStatus = $status === 'failed' ? 'failed' : 'expired';
        $eventType = 'payment.'.$normalizedStatus;

        try {
            return DB::transaction(function () use ($payment, $providerEventId, $payload, $normalizedStatus, $eventType): bool {
                $lockedPayment = Payment::query()
                    ->whereKey($payment->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedOrder = Order::query()
                    ->whereKey($lockedPayment->order_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (PaymentEvent::query()->where('provider_event_id', $providerEventId)->exists()) {
                    return false;
                }

                PaymentEvent::query()->create([
                    'payment_id' => $lockedPayment->id,
                    'provider_event_id' => $providerEventId,
                    'event_type' => $eventType,
                    'payload' => $payload,
                    'status' => 'processed',
                    'created_at' => now(),
                ]);

                // Guard monotonik: pembayaran yang sudah settled tidak boleh di-downgrade.
                if ($lockedPayment->status === 'settled' || $lockedOrder->status !== 'pending_payment') {
                    return true;
                }

                $this->cancellation->expireOrder($lockedOrder, $normalizedStatus);

                return true;
            }, attempts: self::TRANSACTION_ATTEMPTS);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    /**
     * Mencatat event webhook non-terminal atau gagal validasi (mis. amount mismatch / pending)
     * secara append-only tanpa mengubah status pembayaran menjadi settled.
     *
     * @param  array<string, mixed>  $payload
     */
    public function recordIgnoredEvent(
        Payment $payment,
        string $providerEventId,
        string $eventType,
        array $payload,
        string $eventStatus = 'failed',
    ): bool {
        try {
            return DB::transaction(function () use ($payment, $providerEventId, $eventType, $payload, $eventStatus): bool {
                if (PaymentEvent::query()->where('provider_event_id', $providerEventId)->exists()) {
                    return false;
                }

                PaymentEvent::query()->create([
                    'payment_id' => $payment->id,
                    'provider_event_id' => $providerEventId,
                    'event_type' => $eventType,
                    'payload' => $payload,
                    'status' => $eventStatus,
                    'created_at' => now(),
                ]);

                return true;
            }, attempts: self::TRANSACTION_ATTEMPTS);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
}

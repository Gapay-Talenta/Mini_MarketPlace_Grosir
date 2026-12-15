<?php

namespace App\Modules\Payments\Services;

use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentEvent;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\WebhookHandleResult;
use App\Modules\Payments\Exceptions\WebhookVerificationException;
use Illuminate\Support\Facades\Log;

/**
 * Pipeline pemrosesan webhook pembayaran QRIS (publik, tanpa sesi/CSRF).
 *
 * Urutan pertahanan:
 * 1. Verifikasi signature kriptografis & struktur payload melalui adapter `PaymentGateway` (fail-closed).
 * 2. Pencarian `payment_attempts.provider_reference` yang sah.
 * 3. Deduplikasi event melalui `payment_events.provider_event_id` (UNIQUE).
 * 4. Verifikasi kecocokan nominal (`event.amount === payment.amount`).
 * 5. Transisi status atomik & monotonik melalui `PaymentSettlementService`.
 */
final class ProcessPaymentWebhook
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly PaymentSettlementService $settlement,
    ) {}

    /**
     * @param  array<string, string|list<string>|null>  $headers
     */
    public function handle(string $rawBody, array $headers): WebhookHandleResult
    {
        try {
            $event = $this->gateway->verifyWebhook($rawBody, $headers);
        } catch (WebhookVerificationException $e) {
            Log::warning('Webhook pembayaran ditolak pada verifikasi awal.', [
                'provider' => $this->gateway->name(),
                'reason' => $e->reason,
            ]);

            return new WebhookHandleResult($e->reason, $e->httpStatus);
        }

        $attempt = PaymentAttempt::query()
            ->where('provider_reference', $event->providerReference)
            ->with('payment')
            ->first();

        $payment = $attempt?->payment;

        if (! $payment instanceof Payment) {
            return new WebhookHandleResult('not_found', 404);
        }

        if (PaymentEvent::query()->where('provider_event_id', $event->providerEventId)->exists()) {
            return new WebhookHandleResult('duplicate', 200);
        }

        if ($event->amount !== (int) $payment->amount) {
            Log::warning('Nominal webhook tidak cocok dengan tagihan pembayaran.', [
                'provider' => $this->gateway->name(),
                'payment_id' => $payment->id,
                'provider_event_id' => $event->providerEventId,
                'expected_amount' => (int) $payment->amount,
                'received_amount' => $event->amount,
            ]);

            $this->settlement->recordIgnoredEvent(
                payment: $payment,
                providerEventId: $event->providerEventId,
                eventType: 'payment.amount_mismatch',
                payload: $event->payload,
                eventStatus: 'failed',
            );

            return new WebhookHandleResult('amount_mismatch', 422);
        }

        if ($event->status === 'settled') {
            $applied = $this->settlement->settle(
                payment: $payment,
                providerEventId: $event->providerEventId,
                payload: $event->payload,
                eventType: 'payment.settled',
            );

            return new WebhookHandleResult($applied ? 'settled' : 'duplicate', 200);
        }

        if ($event->status === 'expired' || $event->status === 'failed') {
            $applied = $this->settlement->handleExpiryOrFailure(
                payment: $payment,
                providerEventId: $event->providerEventId,
                payload: $event->payload,
                status: $event->status,
            );

            return new WebhookHandleResult($applied ? $event->status : 'duplicate', 200);
        }

        $recorded = $this->settlement->recordIgnoredEvent(
            payment: $payment,
            providerEventId: $event->providerEventId,
            eventType: 'payment.pending',
            payload: $event->payload,
            eventStatus: 'processed',
        );

        return new WebhookHandleResult($recorded ? 'pending_ignored' : 'duplicate', 200);
    }
}

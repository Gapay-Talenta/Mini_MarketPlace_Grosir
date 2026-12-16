<?php

namespace App\Modules\Payments\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\SubOrder;
use App\Modules\Ordering\Services\OrderCancellationService;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\PaymentChargeRequest;
use App\Modules\Payments\Exceptions\GatewayUnavailableException;
use App\Modules\Payments\Exceptions\PaymentException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Orkestrasi inisiasi tagihan QRIS dinamis dan simulator mode sandbox.
 *
 * Prinsip arsitektur:
 * - Satu `payments` per order (`payments.order_id` UNIQUE): inisiasi ulang atau refresh halaman
 *   selalu mengembalikan tagihan aktif yang sama tanpa panggilan gateway ganda.
 * - Panggilan HTTP gateway dijalankan DI LUAR transaksi database dengan retry terbatas (3×)
 *   hanya untuk `GatewayUnavailableException`.
 * - Nominal selalu bersumber dari `orders.grand_total` di database (tidak pernah dari browser).
 */
final class PaymentService
{
    private const GATEWAY_RETRY_ATTEMPTS = 3;

    private const GATEWAY_RETRY_DELAY_MS = 100;

    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly PaymentSettlementService $settlement,
        private readonly OrderCancellationService $cancellation,
    ) {}

    /**
     * Memastikan order memiliki tagihan QRIS aktif (idempoten).
     *
     * @throws PaymentException
     */
    public function initiate(Order $order): Payment
    {
        $order = $this->cancellation->expireIfPastDue($order);

        $existing = Payment::query()
            ->where('order_id', $order->id)
            ->with('latestAttempt')
            ->first();

        if ($existing instanceof Payment) {
            if ($existing->latestAttempt instanceof PaymentAttempt && $existing->latestAttempt->isActive()) {
                return $existing;
            }

            if ($existing->status !== 'pending' || $order->status !== 'pending_payment') {
                return $existing;
            }
        }

        if ($order->status !== 'pending_payment') {
            throw PaymentException::orderNotPayable();
        }

        $subOrders = SubOrder::query()
            ->withoutGlobalScope('tenant')
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get();

        $splits = [];
        foreach ($subOrders as $subOrder) {
            $splits[] = [
                'store_id' => (int) $subOrder->store_id,
                'subtotal' => (int) $subOrder->subtotal,
                'shipping_fee' => (int) $subOrder->shipping_fee,
                'commission_amount' => (int) $subOrder->commission_amount,
                'total' => (int) $subOrder->total,
            ];
        }

        $nextAttemptNo = $existing instanceof Payment
            ? ((int) $existing->attempts()->max('attempt_no')) + 1
            : 1;

        $reference = sprintf('HTG-%s-A%d', $order->orderCode(), $nextAttemptNo);
        $expirySeconds = max(60, min(900, (int) config('services.payments.expiry_seconds', 900)));

        $chargeRequest = new PaymentChargeRequest(
            reference: $reference,
            orderCode: $order->orderCode(),
            amount: (int) $order->grand_total,
            expiresInSeconds: $expirySeconds,
            splits: $splits,
        );

        try {
            $charge = retry(
                times: self::GATEWAY_RETRY_ATTEMPTS,
                callback: fn () => $this->gateway->createQrisCharge($chargeRequest),
                sleepMilliseconds: self::GATEWAY_RETRY_DELAY_MS,
                when: fn (Throwable $e): bool => $e instanceof GatewayUnavailableException,
            );
        } catch (GatewayUnavailableException) {
            throw PaymentException::gatewayUnavailable();
        }

        try {
            return DB::transaction(function () use ($order, $charge, $nextAttemptNo): Payment {
                $lockedOrder = Order::query()
                    ->whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $payment = Payment::query()
                    ->where('order_id', $lockedOrder->id)
                    ->lockForUpdate()
                    ->first();

                if ($payment instanceof Payment) {
                    $existingAttempt = $payment->latestAttempt()->first();

                    if ($existingAttempt instanceof PaymentAttempt && $existingAttempt->isActive()) {
                        return $payment->setRelation('latestAttempt', $existingAttempt);
                    }
                }

                if ($lockedOrder->status !== 'pending_payment') {
                    throw PaymentException::orderNotPayable();
                }

                if (! $payment instanceof Payment) {
                    $payment = Payment::query()->create([
                        'order_id' => $lockedOrder->id,
                        'provider' => $this->gateway->name(),
                        'amount' => (int) $lockedOrder->grand_total,
                        'status' => 'pending',
                    ]);
                }

                $attempt = PaymentAttempt::query()->create([
                    'payment_id' => $payment->id,
                    'attempt_no' => $nextAttemptNo,
                    'provider_reference' => $charge->providerReference,
                    'qr_payload' => $charge->qrPayload,
                    'status' => 'active',
                    'expires_at' => $charge->expiresAt,
                ]);

                return $payment->setRelation('latestAttempt', $attempt);
            });
        } catch (UniqueConstraintViolationException) {
            return Payment::query()
                ->where('order_id', $order->id)
                ->with('latestAttempt')
                ->firstOrFail();
        }
    }

    /**
     * Tentukan apakah tombol & aksi simulator sandbox diizinkan aktif.
     *
     * Pada environment production, simulator dinonaktifkan secara fail-closed kecuali
     * `PAYMENT_ALLOW_SIMULATOR=true` disetel eksplisit (mis. untuk sesi demo penilaian).
     */
    public function canSimulateSandbox(): bool
    {
        if (! $this->gateway->isSandbox()) {
            return false;
        }

        if (app()->isProduction()) {
            return (bool) config('services.payments.allow_simulator', false);
        }

        return true;
    }

    /**
     * Simulasi pembayaran sukses pada mode sandbox melalui jalur settlement idempoten yang sama.
     *
     * @throws PaymentException
     */
    public function simulateSandboxSettlement(Payment $payment): Payment
    {
        if (! $this->canSimulateSandbox()) {
            throw PaymentException::sandboxOnly();
        }

        $order = Order::query()->findOrFail($payment->order_id);
        $order = $this->cancellation->expireIfPastDue($order);
        $payment->refresh();

        if ($payment->isSettled()) {
            return $payment->load('latestAttempt');
        }

        if ($order->status !== 'pending_payment') {
            throw PaymentException::attemptExpired();
        }

        $attempt = $payment->latestAttempt()->first();

        if ($attempt instanceof PaymentAttempt && $attempt->isExpired()) {
            $this->cancellation->expireOrder($order, 'expired');

            throw PaymentException::attemptExpired();
        }

        $this->settlement->settle(
            payment: $payment,
            providerEventId: 'sandbox:settle:payment-'.$payment->id,
            payload: [
                'simulated' => true,
                'provider' => $this->gateway->name(),
                'provider_reference' => $attempt?->provider_reference,
                'amount' => (int) $payment->amount,
                'status' => 'settled',
            ],
            eventType: 'payment.settled',
        );

        return $payment->refresh()->load('latestAttempt');
    }

    /**
     * Simulasi tagihan kedaluwarsa pada mode sandbox (melepas stok atomik via `release_expired`).
     *
     * @throws PaymentException
     */
    public function simulateSandboxExpiry(Payment $payment): Payment
    {
        if (! $this->canSimulateSandbox()) {
            throw PaymentException::sandboxOnly();
        }

        $payment->refresh();

        if ($payment->isSettled()) {
            return $payment->load('latestAttempt');
        }

        $attempt = $payment->latestAttempt()->first();

        $this->settlement->handleExpiryOrFailure(
            payment: $payment,
            providerEventId: 'sandbox:expire:payment-'.$payment->id,
            payload: [
                'simulated' => true,
                'provider' => $this->gateway->name(),
                'provider_reference' => $attempt?->provider_reference,
                'amount' => (int) $payment->amount,
                'status' => 'expired',
            ],
            status: 'expired',
        );

        return $payment->refresh()->load('latestAttempt');
    }
}

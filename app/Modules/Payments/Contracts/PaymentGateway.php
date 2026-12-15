<?php

namespace App\Modules\Payments\Contracts;

use App\Modules\Payments\Data\PaymentChargeRequest;
use App\Modules\Payments\Data\QrisCharge;
use App\Modules\Payments\Data\VerifiedWebhookEvent;
use App\Modules\Payments\Exceptions\GatewayUnavailableException;
use App\Modules\Payments\Exceptions\PaymentException;
use App\Modules\Payments\Exceptions\WebhookVerificationException;

/**
 * Kontrak tunggal gateway pembayaran QRIS (provider-neutral).
 *
 * Domain dan modul lain hanya bergantung pada antarmuka ini — bukan pada adapter
 * maupun detail SDK/HTTP vendor. Hanya satu implementasi yang di-bind di container
 * pada satu waktu melalui PaymentsServiceProvider (`fake` atau `midtrans`).
 */
interface PaymentGateway
{
    /**
     * Membuat tagihan QRIS dinamis baru untuk sebuah order.
     *
     * @throws GatewayUnavailableException
     * @throws PaymentException
     */
    public function createQrisCharge(PaymentChargeRequest $request): QrisCharge;

    /**
     * Memverifikasi signature dan menormalisasi payload webhook mentah dari provider.
     *
     * @param  array<string, string|list<string>|null>  $headers
     *
     * @throws WebhookVerificationException
     */
    public function verifyWebhook(string $rawBody, array $headers): VerifiedWebhookEvent;

    /**
     * Identifier ringkas provider ('fake' atau 'midtrans') yang disimpan di kolom `payments.provider`.
     */
    public function name(): string;

    /**
     * Menandakan mode sandbox (mengizinkan simulator pembayaran lokal pada UI).
     */
    public function isSandbox(): bool;
}

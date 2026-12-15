<?php

namespace App\Modules\Payments\Support;

/**
 * Verifier kriptografis webhook (timing-safe via `hash_equals` dan fail-closed).
 *
 * - Mode Fake/Lokal: HMAC-SHA256 atas raw body (`X-Qris-Signature`).
 * - Mode Midtrans: SHA-512 atas `order_id + status_code + gross_amount + server_key` (`signature_key`).
 */
final class WebhookSignatureVerifier
{
    public function verifyHmac(string $rawBody, ?string $signature, string $secret): bool
    {
        if ($secret === '' || $signature === null || $signature === '') {
            return false;
        }

        $expected = $this->signHmac($rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    public function signHmac(string $rawBody, string $secret): string
    {
        return hash_hmac('sha256', $rawBody, $secret);
    }

    public function verifyMidtransSha512(
        string $orderId,
        string $statusCode,
        string $grossAmount,
        ?string $signatureKey,
        string $serverKey,
    ): bool {
        if ($serverKey === '' || $signatureKey === null || $signatureKey === '') {
            return false;
        }

        $expected = $this->signMidtransSha512($orderId, $statusCode, $grossAmount, $serverKey);

        return hash_equals($expected, strtolower($signatureKey));
    }

    public function signMidtransSha512(
        string $orderId,
        string $statusCode,
        string $grossAmount,
        string $serverKey,
    ): string {
        return hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);
    }
}

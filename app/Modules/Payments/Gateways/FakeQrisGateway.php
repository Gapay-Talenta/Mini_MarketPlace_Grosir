<?php

namespace App\Modules\Payments\Gateways;

use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\PaymentChargeRequest;
use App\Modules\Payments\Data\QrisCharge;
use App\Modules\Payments\Data\VerifiedWebhookEvent;
use App\Modules\Payments\Exceptions\GatewayUnavailableException;
use App\Modules\Payments\Exceptions\WebhookVerificationException;
use App\Modules\Payments\Support\WebhookSignatureVerifier;
use InvalidArgumentException;

/**
 * Adapter QRIS tiruan untuk lingkungan lokal, demo, dan pengujian otomatis.
 *
 * - Menghasilkan payload EMVCo QRIS dinamis valid (termasuk CRC16-CCITT) tanpa akses internet.
 * - Verifikasi webhook memakai HMAC-SHA256 atas raw body (header `X-Qris-Signature`, fail-closed).
 */
final class FakeQrisGateway implements PaymentGateway
{
    public function __construct(
        private readonly bool $unavailable = false,
        private readonly string $webhookSecret = '',
        private readonly WebhookSignatureVerifier $verifier = new WebhookSignatureVerifier,
    ) {}

    public function createQrisCharge(PaymentChargeRequest $request): QrisCharge
    {
        if ($this->unavailable) {
            throw new GatewayUnavailableException('Gateway QRIS sandbox lokal sedang tidak merespons.');
        }

        if ($request->amount <= 0) {
            throw new InvalidArgumentException('Nominal tagihan QRIS harus lebih besar dari nol.');
        }

        if ($request->splits !== [] && array_sum(array_column($request->splits, 'total')) !== $request->amount) {
            throw new InvalidArgumentException('Total rincian split toko tidak sama dengan nominal tagihan.');
        }

        $payload = $this->buildEmvcoPayload($request->amount, $request->reference);

        return new QrisCharge(
            providerReference: $request->reference,
            qrPayload: $payload,
            expiresAt: now()->addSeconds($request->expiresInSeconds),
        );
    }

    public function verifyWebhook(string $rawBody, array $headers): VerifiedWebhookEvent
    {
        $signature = $this->extractHeader($headers, 'x-qris-signature');

        if (! $this->verifier->verifyHmac($rawBody, $signature, $this->webhookSecret)) {
            throw WebhookVerificationException::invalidSignature();
        }

        $data = json_decode($rawBody, true);

        if (! is_array($data)) {
            throw WebhookVerificationException::malformedPayload('Body webhook harus berupa JSON valid.');
        }

        $eventId = $data['event_id'] ?? null;
        $providerReference = $data['provider_reference'] ?? null;
        $status = $data['status'] ?? null;
        $rawAmount = $data['amount'] ?? null;

        if (! is_string($eventId) || trim($eventId) === '' || strlen($eventId) > 80) {
            throw WebhookVerificationException::malformedPayload('Field event_id tidak valid.');
        }

        if (! is_string($providerReference) || trim($providerReference) === '' || strlen($providerReference) > 80) {
            throw WebhookVerificationException::malformedPayload('Field provider_reference tidak valid.');
        }

        if (! is_string($status) || ! in_array($status, ['settled', 'expired', 'failed', 'pending'], true)) {
            throw WebhookVerificationException::malformedPayload('Field status webhook tidak dikenali.');
        }

        $amount = $this->parsePositiveIntegerAmount($rawAmount);

        if ($amount === null) {
            throw WebhookVerificationException::malformedPayload('Field amount webhook harus berupa integer Rupiah positif.');
        }

        /** @var array<string, mixed> $normalizedPayload */
        $normalizedPayload = $data;

        return new VerifiedWebhookEvent(
            providerEventId: trim($eventId),
            providerReference: trim($providerReference),
            status: $status,
            amount: $amount,
            payload: $normalizedPayload,
        );
    }

    public function name(): string
    {
        return 'fake';
    }

    public function isSandbox(): bool
    {
        return true;
    }

    /**
     * Menyusun string EMVCo QRIS dinamis + CRC16-CCITT (tag 63).
     */
    private function buildEmvcoPayload(int $amount, string $reference): string
    {
        $fields = $this->tlv('00', '01')
            .$this->tlv('01', '12')
            .$this->tlv('52', '5411')
            .$this->tlv('53', '360')
            .$this->tlv('54', (string) $amount)
            .$this->tlv('58', 'ID')
            .$this->tlv('59', 'HUB TOKO GROSIR')
            .$this->tlv('60', 'SURABAYA')
            .$this->tlv('62', $this->tlv('05', substr($reference, 0, 25)));

        $withCrcTag = $fields.'6304';

        return $withCrcTag.$this->crc16($withCrcTag);
    }

    private function tlv(string $id, string $value): string
    {
        return $id.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
    }

    /**
     * CRC16-CCITT (FALSE): poly 0x1021, init 0xFFFF sesuai standar EMVCo QRIS.
     */
    private function crc16(string $data): string
    {
        $crc = 0xFFFF;

        foreach (str_split($data) as $char) {
            $crc ^= ord($char) << 8;

            for ($i = 0; $i < 8; $i++) {
                $crc = ($crc & 0x8000) !== 0
                    ? (($crc << 1) ^ 0x1021)
                    : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    /**
     * @param  array<string, string|list<string>|null>  $headers
     */
    private function extractHeader(array $headers, string $needle): ?string
    {
        $target = strtolower($needle);

        foreach ($headers as $key => $value) {
            if (strtolower($key) !== $target) {
                continue;
            }

            if (is_array($value)) {
                $first = $value[0] ?? null;

                return is_string($first) ? $first : null;
            }

            return $value;
        }

        return null;
    }

    private function parsePositiveIntegerAmount(mixed $raw): ?int
    {
        if (is_int($raw)) {
            return $raw > 0 ? $raw : null;
        }

        if (is_string($raw) && preg_match('/^\d+(\.00)?$/', trim($raw)) === 1) {
            $parsed = (int) floor((float) trim($raw));

            return $parsed > 0 ? $parsed : null;
        }

        return null;
    }
}

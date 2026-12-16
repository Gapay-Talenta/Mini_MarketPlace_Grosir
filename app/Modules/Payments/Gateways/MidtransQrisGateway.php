<?php

namespace App\Modules\Payments\Gateways;

use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\PaymentChargeRequest;
use App\Modules\Payments\Data\QrisCharge;
use App\Modules\Payments\Data\VerifiedWebhookEvent;
use App\Modules\Payments\Exceptions\GatewayUnavailableException;
use App\Modules\Payments\Exceptions\PaymentException;
use App\Modules\Payments\Exceptions\WebhookVerificationException;
use App\Modules\Payments\Support\WebhookSignatureVerifier;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Throwable;

/**
 * Adapter Midtrans Core API QRIS (Sandbox & Production) menggunakan Laravel HTTP Client.
 *
 * - Autentikasi Basic Auth memakai `server_key` sebagai username.
 * - Timeout koneksi & total dibatasi secara eksplisit; error jaringan/5xx/429 dipetakan
 *   ke `GatewayUnavailableException` agar bisa di-retry terbatas di luar transaksi DB.
 * - Verifikasi webhook memakai SHA-512 resmi Midtrans (`order_id + status_code + gross_amount + server_key`).
 */
final class MidtransQrisGateway implements PaymentGateway
{
    public function __construct(
        private readonly string $serverKey,
        private readonly string $baseUrl = 'https://api.sandbox.midtrans.com',
        private readonly bool $isProduction = false,
        private readonly int $timeoutSeconds = 10,
        private readonly int $connectTimeoutSeconds = 3,
        private readonly WebhookSignatureVerifier $verifier = new WebhookSignatureVerifier,
        private readonly string $signatureSecretKey = '',
    ) {}

    public function createQrisCharge(PaymentChargeRequest $request): QrisCharge
    {
        if (trim($this->serverKey) === '') {
            throw PaymentException::invalidConfiguration('MIDTRANS_SERVER_KEY belum dikonfigurasi.');
        }

        if ($request->amount <= 0) {
            throw new InvalidArgumentException('Nominal tagihan QRIS harus lebih besar dari nol.');
        }

        if ($request->splits !== [] && array_sum(array_column($request->splits, 'total')) !== $request->amount) {
            throw new InvalidArgumentException('Total rincian split toko tidak sama dengan nominal tagihan.');
        }

        $expiryMinutes = max(1, (int) ceil($request->expiresInSeconds / 60));
        $endpoint = rtrim($this->baseUrl, '/').'/v2/charge';

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withBasicAuth($this->serverKey, '')
                ->connectTimeout($this->connectTimeoutSeconds)
                ->timeout($this->timeoutSeconds)
                ->post($endpoint, [
                    'payment_type' => 'qris',
                    'transaction_details' => [
                        'order_id' => $request->reference,
                        'gross_amount' => $request->amount,
                    ],
                    'qris' => [
                        'acquirer' => 'gopay',
                    ],
                    'custom_expiry' => [
                        'expiry_duration' => $expiryMinutes,
                        'unit' => 'minute',
                    ],
                ]);
        } catch (ConnectionException $e) {
            throw new GatewayUnavailableException('Midtrans QRIS tidak dapat dihubungi.', previous: $e);
        }

        if ($response->serverError() || $response->status() === 429) {
            throw new GatewayUnavailableException('Midtrans QRIS mengembalikan status sementara '.$response->status().'.');
        }

        if ($response->failed()) {
            throw PaymentException::gatewayUnavailable();
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new GatewayUnavailableException('Respons Midtrans QRIS bukan JSON yang valid.');
        }

        $statusCode = (string) ($data['status_code'] ?? '');

        if (! in_array($statusCode, ['200', '201'], true)) {
            if (str_starts_with($statusCode, '5')) {
                throw new GatewayUnavailableException('Midtrans QRIS mengalami gangguan internal.');
            }

            throw PaymentException::gatewayUnavailable();
        }

        if (isset($data['gross_amount'])) {
            $returnedAmount = $this->parsePositiveIntegerAmount($data['gross_amount']);

            if ($returnedAmount === null || $returnedAmount !== $request->amount) {
                throw PaymentException::gatewayUnavailable();
            }
        }

        $qrPayload = $this->extractQrPayload($data);

        if ($qrPayload === null) {
            throw new GatewayUnavailableException('Payload QRIS tidak ditemukan pada respons Midtrans.');
        }

        $providerReference = is_string($data['order_id'] ?? null) && trim($data['order_id']) !== ''
            ? trim($data['order_id'])
            : $request->reference;

        $expiresAt = $this->parseExpiryTime($data['expiry_time'] ?? null, $request->expiresInSeconds);

        return new QrisCharge(
            providerReference: $providerReference,
            qrPayload: $qrPayload,
            expiresAt: $expiresAt,
        );
    }

    public function verifyWebhook(string $rawBody, array $headers): VerifiedWebhookEvent
    {
        $data = json_decode($rawBody, true);

        if (! is_array($data)) {
            throw WebhookVerificationException::malformedPayload('Body webhook Midtrans harus berupa JSON valid.');
        }

        $orderId = $data['order_id'] ?? null;
        $statusCode = $data['status_code'] ?? null;
        $grossAmount = $data['gross_amount'] ?? null;
        $signatureKey = $data['signature_key'] ?? null;
        $transactionStatus = $data['transaction_status'] ?? null;
        $transactionId = $data['transaction_id'] ?? null;
        $fraudStatus = is_string($data['fraud_status'] ?? null)
            ? strtolower(trim($data['fraud_status']))
            : '';

        if (
            ! is_string($orderId) || trim($orderId) === ''
            || ! is_string($statusCode) || trim($statusCode) === ''
            || ! is_string($grossAmount) || trim($grossAmount) === ''
        ) {
            throw WebhookVerificationException::malformedPayload('Payload webhook Midtrans tidak lengkap.');
        }

        $signature = is_string($signatureKey) ? $signatureKey : null;
        $signingSecret = trim($this->signatureSecretKey) !== ''
            ? $this->signatureSecretKey
            : $this->serverKey;

        if (! $this->verifier->verifyMidtransSha512($orderId, $statusCode, $grossAmount, $signature, $signingSecret)) {
            throw WebhookVerificationException::invalidSignature();
        }

        if (
            ! is_string($transactionStatus) || trim($transactionStatus) === ''
            || ! is_string($transactionId) || trim($transactionId) === ''
        ) {
            throw WebhookVerificationException::malformedPayload('Payload webhook Midtrans tidak lengkap.');
        }

        $amount = $this->parsePositiveIntegerAmount($grossAmount);

        if ($amount === null) {
            throw WebhookVerificationException::malformedPayload('Nilai gross_amount webhook Midtrans tidak valid.');
        }

        $rawStatus = strtolower(trim($transactionStatus));

        $normalizedStatus = match ($rawStatus) {
            'settlement' => 'settled',
            'capture' => match ($fraudStatus) {
                'deny' => 'failed',
                'challenge' => 'pending',
                default => 'settled',
            },
            'expire' => 'expired',
            'deny', 'cancel', 'failure' => 'failed',
            'pending' => 'pending',
            default => throw WebhookVerificationException::malformedPayload('Status transaksi Midtrans tidak dikenali.'),
        };

        $providerEventId = substr('midtrans:'.trim($transactionId).':'.strtolower(trim($transactionStatus)), 0, 80);

        /** @var array<string, mixed> $normalizedPayload */
        $normalizedPayload = $data;

        return new VerifiedWebhookEvent(
            providerEventId: $providerEventId,
            providerReference: trim($orderId),
            status: $normalizedStatus,
            amount: $amount,
            payload: $normalizedPayload,
        );
    }

    public function name(): string
    {
        return 'midtrans';
    }

    public function isSandbox(): bool
    {
        return ! $this->isProduction;
    }

    /**
     * Prioritaskan URL gambar QRIS resmi Midtrans (`actions[name=generate-qr-code].url`)
     * yang terverifikasi host HTTPS-nya agar dapat langsung dipindai / dibayar via simulator
     * Midtrans Sandbox; fallback ke `qr_string` bila actions tidak tersedia.
     *
     * @param  array<mixed, mixed>  $data
     */
    private function extractQrPayload(array $data): ?string
    {
        $actions = $data['actions'] ?? null;

        if (is_array($actions)) {
            foreach ($actions as $action) {
                if (
                    is_array($action)
                    && ($action['name'] ?? null) === 'generate-qr-code'
                    && is_string($action['url'] ?? null)
                    && $this->isAllowedMidtransQrUrl(trim($action['url']))
                ) {
                    return trim($action['url']);
                }
            }
        }

        if (is_string($data['qr_string'] ?? null) && trim($data['qr_string']) !== '') {
            return trim($data['qr_string']);
        }

        return null;
    }

    private function isAllowedMidtransQrUrl(string $url): bool
    {
        if ($url === '') {
            return false;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($scheme) || strtolower($scheme) !== 'https' || ! is_string($host)) {
            return false;
        }

        $allowedHosts = $this->isProduction
            ? ['api.midtrans.com']
            : ['api.sandbox.midtrans.com', 'api.midtrans.com'];

        return in_array(strtolower($host), $allowedHosts, true);
    }

    private function parseExpiryTime(mixed $rawExpiryTime, int $fallbackSeconds): CarbonImmutable
    {
        if (is_string($rawExpiryTime) && trim($rawExpiryTime) !== '') {
            try {
                // Midtrans Core API mengembalikan expiry_time dalam zona WIB (Asia/Jakarta).
                return CarbonImmutable::parse(trim($rawExpiryTime), 'Asia/Jakarta')->utc();
            } catch (Throwable) {
                // Fallback ke durasi standar bila format provider berubah.
            }
        }

        return CarbonImmutable::now()->addSeconds($fallbackSeconds);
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

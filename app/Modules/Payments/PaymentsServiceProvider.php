<?php

namespace App\Modules\Payments;

use App\Modules\ModuleServiceProvider;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Gateways\FakeQrisGateway;
use App\Modules\Payments\Gateways\MidtransQrisGateway;
use App\Modules\Payments\Support\WebhookSignatureVerifier;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * Modul: Payments (alias `payments`).
 * Tanggung jawab: Kontrak PaymentGateway (Midtrans QRIS Sandbox + Fake), halaman QRIS,
 * webhook tanpa CSRF dengan verifikasi signature & rate limiter, serta settlement pesanan.
 */
final class PaymentsServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(WebhookSignatureVerifier::class);

        // Hanya SATU adapter PaymentGateway yang di-bind aktif melalui konfigurasi `services.payments.driver`.
        $this->app->bind(PaymentGateway::class, function ($app): PaymentGateway {
            $driver = strtolower(trim((string) config('services.payments.driver', 'fake')));
            /** @var WebhookSignatureVerifier $verifier */
            $verifier = $app->make(WebhookSignatureVerifier::class);

            if ($driver === 'midtrans') {
                $isProduction = (bool) config('services.midtrans.is_production', false);
                $defaultBaseUrl = $isProduction
                    ? 'https://api.midtrans.com'
                    : 'https://api.sandbox.midtrans.com';

                return new MidtransQrisGateway(
                    serverKey: (string) config('services.midtrans.server_key', ''),
                    baseUrl: (string) config('services.midtrans.base_url', $defaultBaseUrl),
                    isProduction: $isProduction,
                    timeoutSeconds: (int) config('services.midtrans.timeout_seconds', 5),
                    connectTimeoutSeconds: (int) config('services.midtrans.connect_timeout_seconds', 2),
                    verifier: $verifier,
                    signatureSecretKey: (string) config('services.midtrans.signature_secret_key', ''),
                );
            }

            if ($driver === 'fake') {
                $allowSimulator = (bool) config('services.payments.allow_simulator', false);

                if ($app->environment('production') && ! $allowSimulator) {
                    throw new RuntimeException('FakeQrisGateway tidak diizinkan pada environment production tanpa PAYMENT_ALLOW_SIMULATOR=true.');
                }

                return new FakeQrisGateway(
                    unavailable: (bool) config('services.payments.fake_unavailable', false),
                    webhookSecret: (string) config('services.payments.webhook_secret', ''),
                    verifier: $verifier,
                );
            }

            throw new RuntimeException("Driver payment gateway [{$driver}] tidak dikenal.");
        });
    }

    public function boot(): void
    {
        parent::boot();

        // Pengecualian CSRF dibatasi ketat hanya untuk endpoint callback server-to-server `webhooks/qris`.
        PreventRequestForgery::except('webhooks/qris');

        RateLimiter::for('qris-webhook', function (Request $request): Limit {
            return Limit::perMinute(60)->by($request->ip() ?: 'qris-webhook');
        });
    }

    protected function moduleAlias(): string
    {
        return 'payments';
    }
}

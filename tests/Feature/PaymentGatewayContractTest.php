<?php

use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\PaymentChargeRequest;
use App\Modules\Payments\Exceptions\GatewayUnavailableException;
use App\Modules\Payments\Exceptions\PaymentException;
use App\Modules\Payments\Exceptions\WebhookVerificationException;
use App\Modules\Payments\Gateways\FakeQrisGateway;
use App\Modules\Payments\Gateways\MidtransQrisGateway;
use App\Modules\Payments\Support\WebhookSignatureVerifier;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Helper pembangun adapter + payload webhook bertanda tangan sesuai kontrak masing-masing provider.
 *
 * @return array{
 *     gateway: PaymentGateway,
 *     buildSignedWebhook: callable(string, string, int, string): array{body: string, headers: array<string, string>}
 * }
 */
function makeContractGateway(string $driver, bool $unavailable = false): array
{
    $verifier = new WebhookSignatureVerifier;

    if ($driver === 'midtrans') {
        $serverKey = 'SB-Mid-server-contract-key';

        Http::preventStrayRequests();
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => $unavailable
                ? Http::response(['status_code' => '503', 'status_message' => 'Service Unavailable'], 503)
                : Http::response([
                    'status_code' => '201',
                    'status_message' => 'QRIS transaction is created',
                    'transaction_id' => 'tx-midtrans-001',
                    'order_id' => 'HTG-ORD-000010-A1',
                    'gross_amount' => '150000.00',
                    'payment_type' => 'qris',
                    'transaction_status' => 'pending',
                    'qr_string' => '00020101021226620014ID.CO.MIDTRANS52045411530336054061500005802ID6304ABCD',
                    'expiry_time' => now('Asia/Jakarta')->addMinutes(15)->format('Y-m-d H:i:s'),
                ], 200),
        ]);

        $gateway = new MidtransQrisGateway(
            serverKey: $serverKey,
            baseUrl: 'https://api.sandbox.midtrans.com',
            isProduction: false,
            verifier: $verifier,
        );

        return [
            'gateway' => $gateway,
            'buildSignedWebhook' => function (string $eventSeed, string $reference, int $amount, string $status) use ($serverKey, $verifier): array {
                $midtransStatus = match ($status) {
                    'settled' => 'settlement',
                    'expired' => 'expire',
                    'failed' => 'deny',
                    default => 'pending',
                };
                $statusCode = $midtransStatus === 'settlement' ? '200' : '202';
                $grossAmount = number_format($amount, 2, '.', '');
                $signature = $verifier->signMidtransSha512($reference, $statusCode, $grossAmount, $serverKey);

                $body = json_encode([
                    'transaction_id' => $eventSeed,
                    'order_id' => $reference,
                    'status_code' => $statusCode,
                    'gross_amount' => $grossAmount,
                    'transaction_status' => $midtransStatus,
                    'signature_key' => $signature,
                ], JSON_THROW_ON_ERROR);

                return [
                    'body' => $body,
                    'headers' => ['Content-Type' => 'application/json'],
                ];
            },
        ];
    }

    $secret = 'fake-contract-webhook-secret';
    $gateway = new FakeQrisGateway(
        unavailable: $unavailable,
        webhookSecret: $secret,
        verifier: $verifier,
    );

    return [
        'gateway' => $gateway,
        'buildSignedWebhook' => function (string $eventSeed, string $reference, int $amount, string $status) use ($secret, $verifier): array {
            $body = json_encode([
                'event_id' => $eventSeed,
                'provider_reference' => $reference,
                'amount' => $amount,
                'status' => $status,
            ], JSON_THROW_ON_ERROR);

            return [
                'body' => $body,
                'headers' => [
                    'Content-Type' => 'application/json',
                    'X-Qris-Signature' => $verifier->signHmac($body, $secret),
                ],
            ];
        },
    ];
}

dataset('payment_gateways', [
    'FakeQrisGateway' => ['fake'],
    'MidtransQrisGateway' => ['midtrans'],
]);

test('contract: kedua adapter membuat charge QRIS dinamis yang valid', function (string $driver): void {
    ['gateway' => $gateway] = makeContractGateway($driver);

    expect($gateway->name())->toBe($driver)
        ->and($gateway->isSandbox())->toBeTrue();

    $charge = $gateway->createQrisCharge(new PaymentChargeRequest(
        reference: 'HTG-ORD-000010-A1',
        orderCode: 'ORD-000010',
        amount: 150000,
        expiresInSeconds: 900,
        splits: [
            ['store_id' => 1, 'subtotal' => 140000, 'shipping_fee' => 10000, 'commission_amount' => 14000, 'total' => 150000],
        ],
    ));

    expect($charge->providerReference)->toBe('HTG-ORD-000010-A1')
        ->and($charge->qrPayload)->not->toBeEmpty()
        ->and($charge->expiresAt->isFuture())->toBeTrue();
})->with('payment_gateways');

test('contract: kedua adapter melempar GatewayUnavailableException saat provider tidak tersedia', function (string $driver): void {
    ['gateway' => $gateway] = makeContractGateway($driver, unavailable: true);

    expect(fn () => $gateway->createQrisCharge(new PaymentChargeRequest(
        reference: 'HTG-ORD-000010-A1',
        orderCode: 'ORD-000010',
        amount: 150000,
    )))->toThrow(GatewayUnavailableException::class);
})->with('payment_gateways');

test('contract: kedua adapter memverifikasi webhook sah dan menormalisasi status settled, expired, dan failed', function (string $driver): void {
    ['gateway' => $gateway, 'buildSignedWebhook' => $build] = makeContractGateway($driver);

    foreach (['settled', 'expired', 'failed'] as $expectedStatus) {
        $signed = $build('evt-'.$expectedStatus, 'HTG-ORD-000010-A1', 150000, $expectedStatus);
        $event = $gateway->verifyWebhook($signed['body'], $signed['headers']);

        expect($event->providerReference)->toBe('HTG-ORD-000010-A1')
            ->and($event->amount)->toBe(150000)
            ->and($event->status)->toBe($expectedStatus)
            ->and($event->providerEventId)->not->toBeEmpty();
    }
})->with('payment_gateways');

test('contract: kedua adapter menolak webhook dengan payload diubah atau signature salah', function (string $driver): void {
    ['gateway' => $gateway, 'buildSignedWebhook' => $build] = makeContractGateway($driver);

    $signed = $build('evt-tamper', 'HTG-ORD-000010-A1', 150000, 'settled');
    $tamperedBody = str_replace('150000', '150001', $signed['body']);

    expect(fn () => $gateway->verifyWebhook($tamperedBody, $signed['headers']))
        ->toThrow(WebhookVerificationException::class);
})->with('payment_gateways');

test('FakeQrisGateway menghasilkan payload EMVCo QRIS IDR dengan CRC16-CCITT yang valid', function (): void {
    $gateway = new FakeQrisGateway(webhookSecret: 'secret');
    $charge = $gateway->createQrisCharge(new PaymentChargeRequest(
        reference: 'HTG-ORD-000099-A1',
        orderCode: 'ORD-000099',
        amount: 425000,
    ));

    $payload = $charge->qrPayload;
    $body = substr($payload, 0, -4);
    $crc = substr($payload, -4);

    // Hitung ulang CRC16-CCITT (poly 0x1021, init 0xFFFF)
    $computed = 0xFFFF;
    foreach (str_split($body) as $char) {
        $computed ^= ord($char) << 8;
        for ($i = 0; $i < 8; $i++) {
            $computed = ($computed & 0x8000) !== 0 ? (($computed << 1) ^ 0x1021) : ($computed << 1);
            $computed &= 0xFFFF;
        }
    }
    $expectedCrc = strtoupper(str_pad(dechex($computed), 4, '0', STR_PAD_LEFT));

    expect($payload)->toStartWith('000201')
        ->and($payload)->toContain('5303360')
        ->and($payload)->toContain('5406425000')
        ->and($body)->toEndWith('6304')
        ->and($crc)->toBe($expectedCrc);
});

test('MidtransQrisGateway mengirim Basic Auth dan mendukung fallback actions generate-qr-code', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
            'status_code' => '201',
            'order_id' => 'HTG-ORD-000020-A1',
            'gross_amount' => '275000.00',
            'actions' => [
                [
                    'name' => 'generate-qr-code',
                    'method' => 'GET',
                    'url' => 'https://api.sandbox.midtrans.com/v2/qris/tx-20/qr-code',
                ],
            ],
            'expiry_time' => now('Asia/Jakarta')->addMinutes(15)->format('Y-m-d H:i:s'),
        ], 200),
    ]);

    $gateway = new MidtransQrisGateway(
        serverKey: 'SB-Mid-server-secret-20',
        baseUrl: 'https://api.sandbox.midtrans.com',
    );

    $charge = $gateway->createQrisCharge(new PaymentChargeRequest(
        reference: 'HTG-ORD-000020-A1',
        orderCode: 'ORD-000020',
        amount: 275000,
    ));

    expect($charge->qrPayload)->toBe('https://api.sandbox.midtrans.com/v2/qris/tx-20/qr-code');

    Http::assertSent(function (Request $request): bool {
        $expectedAuth = 'Basic '.base64_encode('SB-Mid-server-secret-20:');

        return $request->url() === 'https://api.sandbox.midtrans.com/v2/charge'
            && $request->header('Authorization')[0] === $expectedAuth
            && $request['payment_type'] === 'qris'
            && $request['transaction_details']['order_id'] === 'HTG-ORD-000020-A1'
            && $request['transaction_details']['gross_amount'] === 275000;
    });
});

test('MidtransQrisGateway fail-fast bila server_key kosong dan container binding mengikuti config driver', function (): void {
    $emptyKeyGateway = new MidtransQrisGateway(serverKey: '');

    expect(fn () => $emptyKeyGateway->createQrisCharge(new PaymentChargeRequest(
        reference: 'HTG-ORD-000030-A1',
        orderCode: 'ORD-000030',
        amount: 10000,
    )))->toThrow(PaymentException::class);

    config()->set('services.payments.driver', 'fake');
    expect(app(PaymentGateway::class))->toBeInstanceOf(FakeQrisGateway::class);

    config()->set('services.payments.driver', 'midtrans');
    config()->set('services.midtrans.server_key', 'SB-Mid-server-test');
    expect(app(PaymentGateway::class))->toBeInstanceOf(MidtransQrisGateway::class);
});

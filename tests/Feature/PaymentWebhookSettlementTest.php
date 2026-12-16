<?php

use App\Models\CommissionRate;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StoreShippingRate;
use App\Models\SubOrder;
use App\Models\User;
use App\Modules\Ordering\Data\ShippingAddressData;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use App\Modules\Payments\Events\PaymentSettled;
use App\Modules\Payments\Services\PaymentService;
use App\Modules\Payments\Support\WebhookSignatureVerifier;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/**
 * @return array{order: Order, payment: Payment, products: list<Product>}
 */
function createPendingMultiStorePayment(int $stock = 20): array
{
    $buyer = User::factory()->create(['role' => 'customer']);
    $products = [];

    foreach (['Toko Grosir Alpha', 'Toko Grosir Beta'] as $index => $storeName) {
        $store = Store::query()->create([
            'name' => $storeName,
            'slug' => 'toko-wh-'.fake()->unique()->slug(2),
            'status' => 'aktif',
        ]);

        StoreShippingRate::query()->withoutGlobalScope('tenant')->create([
            'store_id' => $store->id,
            'rate_per_kg' => 5000,
        ]);

        CommissionRate::query()->withoutGlobalScope('tenant')->create([
            'store_id' => $store->id,
            'rate_percent' => '10.00',
            'valid_from' => now()->subMonth(),
            'valid_to' => null,
        ]);

        $product = Product::query()->withoutGlobalScope('tenant')->create([
            'store_id' => $store->id,
            'name' => 'Produk '.$storeName,
            'category' => 'bahan_pangan',
            'sales_unit' => 'kardus',
            'description' => 'Produk uji webhook settlement',
            'weight_gram' => 1000,
            'stock' => $stock,
            'status' => 'aktif',
        ]);

        ProductPrice::query()->withoutGlobalScope('tenant')->create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price_type' => 'normal',
            'amount' => ($index + 1) * 50000,
            'min_qty' => null,
        ]);

        app(CartService::class)->add($buyer, $product->id, 2);
        $products[] = $product;
    }

    $order = app(CheckoutService::class)->checkout(
        user: $buyer,
        address: ShippingAddressData::fromArray([
            'receiver_name' => 'Pembeli Webhook',
            'phone' => '081234567890',
            'address_line' => 'Jl. Raya Darmo No. 12, Surabaya',
            'city' => 'Surabaya',
            'postal_code' => '60264',
        ]),
        idempotencyKey: (string) Str::uuid(),
    )->order;

    $payment = app(PaymentService::class)->initiate($order);

    return [
        'order' => $order,
        'payment' => $payment,
        'products' => $products,
    ];
}

afterEach(function (): void {
    $cart = app(CartService::class);

    foreach (User::query()->pluck('id') as $userId) {
        Redis::del($cart->keyForUser((int) $userId));
    }

    RateLimiter::clear('qris-webhook:127.0.0.1');
});

test('endpoint webhook QRIS dikecualikan dari CSRF dan dilindungi throttle qris-webhook', function (): void {
    $excludedPaths = app(PreventRequestForgery::class)->getExcludedPaths();
    $route = app('router')->getRoutes()->getByName('webhooks.qris');

    expect($excludedPaths)->toContain('webhooks/qris')
        ->and($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->toContain('throttle:qris-webhook');
});

test('webhook valid menyelesaikan payment, order, seluruh sub-order, dan idempoten saat provider_event_id diputar ulang', function (): void {
    config()->set('services.payments.driver', 'fake');
    config()->set('services.payments.webhook_secret', 'wh-secret-test');

    Event::fake([PaymentSettled::class]);

    ['order' => $order, 'payment' => $payment] = createPendingMultiStorePayment();
    $attempt = $payment->latestAttempt;
    expect($attempt)->not->toBeNull();

    $payload = json_encode([
        'event_id' => 'evt-settle-001',
        'provider_reference' => $attempt->provider_reference,
        'amount' => $payment->amount,
        'status' => 'settled',
    ], JSON_THROW_ON_ERROR);

    $signature = app(WebhookSignatureVerifier::class)->signHmac($payload, 'wh-secret-test');

    // Pengiriman pertama → settled
    $this->call('POST', route('webhooks.qris'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_QRIS_SIGNATURE' => $signature,
    ], $payload)
        ->assertOk()
        ->assertJson(['status' => 'settled']);

    $payment->refresh();
    $order->refresh();
    $subOrders = SubOrder::query()->withoutGlobalScope('tenant')->where('order_id', $order->id)->get();

    expect($payment->status)->toBe('settled')
        ->and($payment->settled_at)->not->toBeNull()
        ->and($order->status)->toBe('paid')
        ->and($subOrders)->toHaveCount(2)
        ->and($subOrders->every(fn (SubOrder $subOrder): bool => $subOrder->status === 'paid'))->toBeTrue()
        ->and($payment->latestAttempt()->first()?->status)->toBe('settled')
        ->and(PaymentEvent::query()->where('provider_event_id', 'evt-settle-001')->count())->toBe(1);

    // Replay event_id sama → 200 duplicate tanpa side-effect kedua
    $this->call('POST', route('webhooks.qris'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_QRIS_SIGNATURE' => $signature,
    ], $payload)
        ->assertOk()
        ->assertJson(['status' => 'duplicate']);

    expect(PaymentEvent::query()->where('provider_event_id', 'evt-settle-001')->count())->toBe(1);
    Event::assertDispatchedTimes(PaymentSettled::class, 1);
});

test('webhook Midtrans SHA-512 yang valid men-settle order secara penuh dan menolak replay', function (): void {
    config()->set('services.payments.driver', 'fake');
    ['order' => $order, 'payment' => $payment] = createPendingMultiStorePayment();
    $attempt = $payment->latestAttempt;

    // Beralih ke driver midtrans untuk memverifikasi jalur callback SHA-512 Midtrans.
    config()->set('services.payments.driver', 'midtrans');
    config()->set('services.midtrans.server_key', 'SB-Mid-server-webhook-key');

    $grossAmount = number_format($payment->amount, 2, '.', '');
    $signatureKey = app(WebhookSignatureVerifier::class)->signMidtransSha512(
        orderId: $attempt->provider_reference,
        statusCode: '200',
        grossAmount: $grossAmount,
        serverKey: 'SB-Mid-server-webhook-key',
    );

    $body = json_encode([
        'transaction_id' => 'midtrans-tx-991',
        'order_id' => $attempt->provider_reference,
        'status_code' => '200',
        'gross_amount' => $grossAmount,
        'transaction_status' => 'settlement',
        'signature_key' => $signatureKey,
    ], JSON_THROW_ON_ERROR);

    $this->call('POST', route('webhooks.qris'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
    ], $body)
        ->assertOk()
        ->assertJson(['status' => 'settled']);

    expect($order->fresh()->status)->toBe('paid')
        ->and($payment->fresh()->status)->toBe('settled');

    $this->call('POST', route('webhooks.qris'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
    ], $body)
        ->assertOk()
        ->assertJson(['status' => 'duplicate']);
});

test('webhook dengan signature tidak valid atau secret kosong ditolak 401 tanpa efek samping', function (): void {
    config()->set('services.payments.driver', 'fake');
    config()->set('services.payments.webhook_secret', 'wh-secret-test');

    ['order' => $order, 'payment' => $payment] = createPendingMultiStorePayment();
    $attempt = $payment->latestAttempt;

    $payload = json_encode([
        'event_id' => 'evt-invalid-sig',
        'provider_reference' => $attempt->provider_reference,
        'amount' => $payment->amount,
        'status' => 'settled',
    ], JSON_THROW_ON_ERROR);

    $this->call('POST', route('webhooks.qris'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_QRIS_SIGNATURE' => 'forged-signature',
    ], $payload)
        ->assertUnauthorized()
        ->assertJson(['status' => 'invalid_signature']);

    // Fail-closed saat secret kosong
    config()->set('services.payments.webhook_secret', '');

    $this->call('POST', route('webhooks.qris'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_QRIS_SIGNATURE' => 'anything',
    ], $payload)
        ->assertUnauthorized();

    expect($payment->fresh()->status)->toBe('pending')
        ->and($order->fresh()->status)->toBe('pending_payment')
        ->and(PaymentEvent::query()->count())->toBe(0);
});

test('webhook dengan nominal tidak cocok ditolak 422 dan tidak mengubah status order menjadi paid', function (): void {
    config()->set('services.payments.driver', 'fake');
    config()->set('services.payments.webhook_secret', 'wh-secret-test');

    ['order' => $order, 'payment' => $payment] = createPendingMultiStorePayment();
    $attempt = $payment->latestAttempt;

    $payload = json_encode([
        'event_id' => 'evt-wrong-amount',
        'provider_reference' => $attempt->provider_reference,
        'amount' => $payment->amount - 1000,
        'status' => 'settled',
    ], JSON_THROW_ON_ERROR);

    $signature = app(WebhookSignatureVerifier::class)->signHmac($payload, 'wh-secret-test');

    $this->call('POST', route('webhooks.qris'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_QRIS_SIGNATURE' => $signature,
    ], $payload)
        ->assertUnprocessable()
        ->assertJson(['status' => 'amount_mismatch']);

    expect($payment->fresh()->status)->toBe('pending')
        ->and($order->fresh()->status)->toBe('pending_payment')
        ->and(PaymentEvent::query()->where('provider_event_id', 'evt-wrong-amount')->value('status'))->toBe('failed');
});

test('webhook expired menandai order expired dan mengembalikan stok melalui stock_movements release_expired', function (): void {
    config()->set('services.payments.driver', 'fake');
    config()->set('services.payments.webhook_secret', 'wh-secret-test');

    ['order' => $order, 'payment' => $payment, 'products' => $products] = createPendingMultiStorePayment(stock: 20);
    $attempt = $payment->latestAttempt;

    // Setelah checkout 2 unit per produk, stok tersisa 18.
    expect($products[0]->fresh()->stock)->toBe(18)
        ->and($products[1]->fresh()->stock)->toBe(18);

    $payload = json_encode([
        'event_id' => 'evt-expire-001',
        'provider_reference' => $attempt->provider_reference,
        'amount' => $payment->amount,
        'status' => 'expired',
    ], JSON_THROW_ON_ERROR);

    $signature = app(WebhookSignatureVerifier::class)->signHmac($payload, 'wh-secret-test');

    $this->call('POST', route('webhooks.qris'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_QRIS_SIGNATURE' => $signature,
    ], $payload)
        ->assertOk()
        ->assertJson(['status' => 'expired']);

    expect($order->fresh()->status)->toBe('expired')
        ->and($payment->fresh()->status)->toBe('expired')
        ->and($products[0]->fresh()->stock)->toBe(20)
        ->and($products[1]->fresh()->stock)->toBe(20)
        ->and(StockMovement::query()->withoutGlobalScope('tenant')->where('movement_type', 'release_expired')->count())->toBe(2);
});

test('webhook expired yang datang terlambat tidak men-downgrade order yang sudah paid', function (): void {
    config()->set('services.payments.driver', 'fake');
    config()->set('services.payments.webhook_secret', 'wh-secret-test');

    ['order' => $order, 'payment' => $payment, 'products' => $products] = createPendingMultiStorePayment(stock: 20);
    $attempt = $payment->latestAttempt;
    $verifier = app(WebhookSignatureVerifier::class);

    $settleBody = json_encode([
        'event_id' => 'evt-settle-first',
        'provider_reference' => $attempt->provider_reference,
        'amount' => $payment->amount,
        'status' => 'settled',
    ], JSON_THROW_ON_ERROR);

    $this->call('POST', route('webhooks.qris'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_QRIS_SIGNATURE' => $verifier->signHmac($settleBody, 'wh-secret-test'),
    ], $settleBody)->assertOk();

    $lateExpireBody = json_encode([
        'event_id' => 'evt-expire-late',
        'provider_reference' => $attempt->provider_reference,
        'amount' => $payment->amount,
        'status' => 'expired',
    ], JSON_THROW_ON_ERROR);

    $this->call('POST', route('webhooks.qris'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_QRIS_SIGNATURE' => $verifier->signHmac($lateExpireBody, 'wh-secret-test'),
    ], $lateExpireBody)->assertOk();

    expect($order->fresh()->status)->toBe('paid')
        ->and($payment->fresh()->status)->toBe('settled')
        ->and($products[0]->fresh()->stock)->toBe(18);
});

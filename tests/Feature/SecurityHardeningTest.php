<?php

use App\Livewire\Settings\DeleteUserForm;
use App\Models\CommissionRate;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Store;
use App\Models\StoreAdmin;
use App\Models\StoreApplication;
use App\Models\StoreBankAccount;
use App\Models\StoreShippingRate;
use App\Models\SubOrder;
use App\Models\User;
use App\Modules\Catalog\Services\ProductPhotoStore;
use App\Modules\Ordering\Data\ShippingAddressData;
use App\Modules\Ordering\Exceptions\CheckoutException;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use App\Modules\Ordering\Services\OrderCancellationService;
use App\Modules\Ordering\Services\SalesSummaryService;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\PaymentChargeRequest;
use App\Modules\Payments\Gateways\MidtransQrisGateway;
use App\Modules\Payments\Support\WebhookSignatureVerifier;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

test('panel admin mengamankan dialog konfirmasi dari stored XSS via data-confirm', function (): void {
    $admin = User::factory()->create([
        'role' => 'admin',
        'status' => 'active',
    ]);

    $store = Store::query()->create([
        'slug' => 'toko-xss-test',
        'name' => "Toko');alert(1);//",
        'status' => 'aktif',
    ]);

    $owner = User::factory()->create([
        'name' => "Owner');alert(2);//",
        'role' => 'tenant',
        'status' => 'active',
    ]);

    StoreAdmin::query()->create([
        'store_id' => $store->id,
        'user_id' => $owner->id,
        'role' => 'owner',
    ]);

    $this->actingAs($admin);

    $indexHtml = $this->get(route('admin.stores.index'))->assertOk()->getContent();
    expect($indexHtml)
        ->toContain('onsubmit="return confirm(this.dataset.confirm)"')
        ->not->toContain("onsubmit=\"return confirm('Nonaktifkan");

    $editHtml = $this->get(route('admin.stores.edit', $store))->assertOk()->getContent();
    expect($editHtml)
        ->toContain('onsubmit="return confirm(this.dataset.confirm)"')
        ->not->toContain("onsubmit=\"return confirm('Cabut peran");
});

test('model rekening bank dan pengajuan mitra menyembunyikan nomor rekening terenkripsi saat serialisasi', function (): void {
    $store = Store::query()->create([
        'slug' => 'toko-bank-hidden',
        'name' => 'Toko Bank Hidden',
        'status' => 'aktif',
    ]);

    $bankAccount = StoreBankAccount::query()->create([
        'store_id' => $store->id,
        'bank_name' => 'BCA',
        'account_number_encrypted' => '1234567890',
        'account_last4' => '7890',
        'account_holder_name' => 'PT Grosir Aman',
        'status' => 'verified',
    ]);

    $application = StoreApplication::query()->create([
        'store_name' => 'Toko Pengajuan Aman',
        'store_slug' => 'toko-pengajuan-aman',
        'pic_name' => 'Budi',
        'pic_email' => 'budi.aman@example.com',
        'pic_phone' => '081234567890',
        'bank_name' => 'BRI',
        'account_holder_name' => 'Budi',
        'account_number_encrypted' => '9876543210',
        'account_last4' => '3210',
        'status' => 'pending',
    ]);

    expect($bankAccount->toArray())->not->toHaveKey('account_number_encrypted')
        ->and($bankAccount->toJson())->not->toContain('1234567890')
        ->and($application->toArray())->not->toHaveKey('account_number_encrypted')
        ->and($application->toJson())->not->toContain('9876543210');
});

test('akun yang dinonaktifkan segera ditolak dan dikeluarkan dari sesi aktif', function (): void {
    $user = User::factory()->create([
        'role' => 'customer',
        'status' => 'inactive',
    ]);

    $this->actingAs($user);

    $this->get(route('orders.index'))
        ->assertRedirect(route('login'));

    expect(auth()->check())->toBeFalse();
});

test('BelongsToTenant memaksa store_id mengikuti TenantContext dan memblokir mutasi lintas tenant', function (): void {
    $storeA = Store::query()->create([
        'slug' => 'toko-lock-a',
        'name' => 'Toko Lock A',
        'status' => 'aktif',
    ]);

    $storeB = Store::query()->create([
        'slug' => 'toko-lock-b',
        'name' => 'Toko Lock B',
        'status' => 'aktif',
    ]);

    app(TenantContext::class)->set($storeA);

    $product = Product::query()->create([
        'store_id' => $storeB->id,
        'name' => 'Beras 25kg',
        'category' => 'bahan_pangan',
        'sales_unit' => 'karung',
        'weight_gram' => 25000,
        'stock' => 20,
        'status' => 'aktif',
    ]);

    expect($product->store_id)->toBe($storeA->id);

    expect(function () use ($product, $storeB): void {
        $product->forceFill(['store_id' => $storeB->id])->save();
    })->toThrow(RuntimeException::class);

    app(TenantContext::class)->clear();
});

test('MidtransQrisGateway memprioritaskan URL gambar QRIS resmi Midtrans dan memverifikasi fraud_status capture', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
            'status_code' => '201',
            'order_id' => 'HTG-ORD-000500-A1',
            'gross_amount' => '125000.00',
            'qr_string' => '000201010212FALLBACK',
            'actions' => [
                [
                    'name' => 'generate-qr-code',
                    'method' => 'GET',
                    'url' => 'https://api.sandbox.midtrans.com/v2/qris/tx-500/qr-code',
                ],
            ],
            'expiry_time' => now('Asia/Jakarta')->addMinutes(15)->format('Y-m-d H:i:s'),
        ], 200),
    ]);

    $verifier = new WebhookSignatureVerifier;
    $serverKey = 'SB-Mid-server-priority-test';
    $gateway = new MidtransQrisGateway(
        serverKey: $serverKey,
        baseUrl: 'https://api.sandbox.midtrans.com',
        isProduction: false,
        verifier: $verifier,
    );

    $charge = $gateway->createQrisCharge(new PaymentChargeRequest(
        reference: 'HTG-ORD-000500-A1',
        orderCode: 'ORD-000500',
        amount: 125000,
    ));

    expect($charge->qrPayload)->toBe('https://api.sandbox.midtrans.com/v2/qris/tx-500/qr-code');

    $signature = $verifier->signMidtransSha512('HTG-ORD-000500-A1', '200', '125000.00', $serverKey);
    $denyPayload = json_encode([
        'transaction_id' => 'tx-deny-500',
        'order_id' => 'HTG-ORD-000500-A1',
        'status_code' => '200',
        'gross_amount' => '125000.00',
        'transaction_status' => 'capture',
        'fraud_status' => 'deny',
        'signature_key' => $signature,
    ], JSON_THROW_ON_ERROR);

    $verified = $gateway->verifyWebhook($denyPayload, []);

    expect($verified->status)->toBe('failed');

    // Verifikasi arsitektur Midtrans terbaru (Signature Secret Key terpisah dari Server Key)
    $dedicatedSecret = 'SB-Mid-signature-secret-dedicated';
    $gatewayWithDedicatedSecret = new MidtransQrisGateway(
        serverKey: $serverKey,
        baseUrl: 'https://api.sandbox.midtrans.com',
        isProduction: false,
        verifier: $verifier,
        signatureSecretKey: $dedicatedSecret,
    );
    $dedicatedSig = $verifier->signMidtransSha512('HTG-ORD-000500-A1', '200', '125000.00', $dedicatedSecret);
    $dedicatedPayload = json_encode([
        'transaction_id' => 'tx-settled-500',
        'order_id' => 'HTG-ORD-000500-A1',
        'status_code' => '200',
        'gross_amount' => '125000.00',
        'transaction_status' => 'settlement',
        'signature_key' => $dedicatedSig,
    ], JSON_THROW_ON_ERROR);

    expect($gatewayWithDedicatedSecret->verifyWebhook($dedicatedPayload, [])->status)->toBe('settled');
});

test('PaymentsServiceProvider menolak driver tidak dikenal secara fail-closed', function (): void {
    config()->set('services.payments.driver', 'unknown-driver');

    expect(fn () => app(PaymentGateway::class))->toThrow(RuntimeException::class);
});

test('ProductPhotoStore menolak gambar berdimensi ekstrem dan mengabaikan path tidak valid saat delete', function (): void {
    Storage::fake('public');
    $photoStore = new ProductPhotoStore;

    // Buat file PNG 5000x10 valid secara cepat dengan GD
    $img = imagecreatetruecolor(5000, 10);
    expect($img)->not->toBeFalse();
    $tmpPath = tempnam(sys_get_temp_dir(), 'bomb_');
    expect($tmpPath)->not->toBeFalse();
    imagepng($img, (string) $tmpPath);
    imagedestroy($img);

    $uploaded = new UploadedFile((string) $tmpPath, 'too-wide.png', 'image/png', null, true);

    expect(fn () => $photoStore->store($uploaded, 1))->toThrow(RuntimeException::class);

    @unlink((string) $tmpPath);

    Storage::disk('public')->put('products/2/11111111-1111-4111-8111-111111111111.webp', 'dummy');
    $photoStore->delete('products/2/11111111-1111-4111-8111-111111111111.webp', expectedStoreId: 1);
    Storage::disk('public')->assertExists('products/2/11111111-1111-4111-8111-111111111111.webp');
});

test('SalesSummaryService menetralkan edge-case CSV Formula Injection dengan whitespace dan newline', function (): void {
    $service = app(SalesSummaryService::class);

    expect($service->sanitizeCsvCell(' =CMD()'))->toStartWith("'")
        ->and($service->sanitizeCsvCell("\n=1+1"))->toStartWith("'")
        ->and($service->sanitizeCsvCell('|calc'))->toStartWith("'")
        ->and($service->sanitizeCsvCell('Toko Grosir Aman'))->toBe('Toko Grosir Aman');
});

test('OrderCancellationService meng-expire order pending tanpa PaymentAttempt dan CheckoutService membatasi order pending per user', function (): void {
    $buyer = User::factory()->create(['role' => 'customer', 'status' => 'active']);
    $store = Store::query()->create([
        'slug' => 'toko-hoarding-guard',
        'name' => 'Toko Hoarding Guard',
        'status' => 'aktif',
    ]);

    StoreShippingRate::query()->create(['store_id' => $store->id, 'rate_per_kg' => 5000]);
    CommissionRate::query()->create([
        'store_id' => $store->id,
        'rate_percent' => 5.00,
        'valid_from' => now()->subDay(),
        'valid_to' => null,
    ]);

    $product = Product::query()->create([
        'store_id' => $store->id,
        'name' => 'Minyak Goreng 1 Dus',
        'category' => 'bahan_pangan',
        'sales_unit' => 'kardus',
        'weight_gram' => 1000,
        'stock' => 50,
        'status' => 'aktif',
    ]);

    ProductPrice::query()->create([
        'store_id' => $store->id,
        'product_id' => $product->id,
        'price_type' => 'normal',
        'min_qty' => null,
        'amount' => 100000,
    ]);

    $address = new ShippingAddressData(
        receiverName: 'Pembeli Uji',
        phone: '081234567890',
        addressLine: 'Jl. Merdeka No. 10, Surabaya',
        city: 'Surabaya',
        postalCode: '60111',
        notes: null,
    );

    $cart = app(CartService::class);
    $checkout = app(CheckoutService::class);

    // 1. Uji order pending tanpa PaymentAttempt yang lewat batas waktu → dilepas otomatis
    $cart->add($buyer, $product->id, 2);
    $first = $checkout->checkout($buyer, $address, (string) Str::uuid());
    $first->order->forceFill(['created_at' => now()->subHours(2)])->save();

    $expiredCount = app(OrderCancellationService::class)->expireAllPastDue();
    expect($expiredCount)->toBe(1)
        ->and($first->order->refresh()->status)->toBe('expired')
        ->and($product->refresh()->stock)->toBe(50);

    // 2. Uji batas maksimal MAX_PENDING_ORDERS_PER_USER
    for ($i = 0; $i < CheckoutService::MAX_PENDING_ORDERS_PER_USER; $i++) {
        $cart->add($buyer, $product->id, 1);
        $checkout->checkout($buyer, $address, (string) Str::uuid());
    }

    $cart->add($buyer, $product->id, 1);

    expect(fn () => $checkout->checkout($buyer, $address, (string) Str::uuid()))
        ->toThrow(CheckoutException::class);

    Redis::del($cart->keyForUser((int) $buyer->id));
});

test('DeleteUserForm menolak penghapusan akun Admin Hub dan owner tunggal toko', function (): void {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $this->actingAs($admin);

    Livewire::test(DeleteUserForm::class)
        ->set('password', 'password')
        ->call('deleteUser')
        ->assertHasErrors(['password']);

    expect($admin->fresh())->not->toBeNull();

    $owner = User::factory()->create(['role' => 'tenant', 'status' => 'active']);
    $store = Store::query()->create([
        'slug' => 'toko-owner-tunggal',
        'name' => 'Toko Owner Tunggal',
        'status' => 'aktif',
    ]);
    StoreAdmin::query()->create([
        'store_id' => $store->id,
        'user_id' => $owner->id,
        'role' => 'owner',
    ]);

    $this->actingAs($owner);

    Livewire::test(DeleteUserForm::class)
        ->set('password', 'password')
        ->call('deleteUser')
        ->assertHasErrors(['password']);

    expect($owner->fresh())->not->toBeNull();

    // Uji user yang memiliki order juga ditolak hapus permanen
    $buyer = User::factory()->create(['role' => 'customer', 'status' => 'active']);
    $order = Order::query()->create([
        'user_id' => $buyer->id,
        'status' => 'pending_payment',
        'subtotal' => 10000,
        'shipping_total' => 5000,
        'grand_total' => 15000,
        'checkout_idempotency_key' => (string) Str::uuid(),
    ]);
    $sub = SubOrder::query()->create([
        'order_id' => $order->id,
        'store_id' => $store->id,
        'status' => 'pending_payment',
        'subtotal' => 10000,
        'total_weight_gram' => 1000,
        'rate_per_kg' => 5000,
        'shipping_fee' => 5000,
        'total' => 15000,
        'commission_rate_percent' => 5.00,
        'commission_amount' => 500,
    ]);
    $product = Product::query()->create([
        'store_id' => $store->id,
        'name' => 'Produk Riwayat',
        'category' => 'lainnya',
        'sales_unit' => 'pcs',
        'weight_gram' => 1000,
        'stock' => 5,
        'status' => 'aktif',
    ]);
    OrderItem::query()->create([
        'sub_order_id' => $sub->id,
        'store_id' => $store->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'price_type' => 'normal',
        'min_qty' => null,
        'price_amount' => 10000,
        'qty' => 1,
        'sales_unit' => 'pcs',
        'weight_gram' => 1000,
        'line_total' => 10000,
        'created_at' => now(),
    ]);

    $this->actingAs($buyer);

    Livewire::test(DeleteUserForm::class)
        ->set('password', 'password')
        ->call('deleteUser')
        ->assertHasErrors(['password']);

    expect($buyer->fresh())->not->toBeNull();
});

test('response web menyertakan Content-Security-Policy yang aman', function (): void {
    $response = $this->get('/');
    $csp = (string) $response->headers->get('Content-Security-Policy');

    expect($csp)
        ->toContain("default-src 'self'")
        ->toContain("object-src 'none'")
        ->toContain("frame-ancestors 'self'")
        ->toContain('https://api.sandbox.midtrans.com');
});

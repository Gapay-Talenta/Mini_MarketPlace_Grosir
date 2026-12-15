<?php

use App\Models\CommissionRate;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Store;
use App\Models\StoreAdmin;
use App\Models\StoreShippingRate;
use App\Models\SubOrder;
use App\Models\User;
use App\Modules\Ordering\Data\ShippingAddressData;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use App\Modules\Ordering\Services\OrderCancellationService;
use App\Modules\Ordering\Services\SalesSummaryService;
use App\Modules\Payments\Services\PaymentService;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/**
 * @return array{
 *     adminHub: User,
 *     adminA: User,
 *     adminB: User,
 *     buyer: User,
 *     storeA: Store,
 *     storeB: Store,
 *     productA: Product,
 *     productB: Product
 * }
 */
function seedSalesReportContext(): array
{
    $adminHub = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $adminA = User::factory()->create(['role' => 'tenant', 'status' => 'active']);
    $adminB = User::factory()->create(['role' => 'tenant', 'status' => 'active']);
    $buyer = User::factory()->create(['role' => 'customer', 'status' => 'active']);

    $storeA = Store::query()->create([
        'name' => 'Grosir Sumber Makmur',
        'slug' => 'grosir-makmur-'.fake()->unique()->numberBetween(100, 999),
        'status' => 'aktif',
    ]);
    StoreAdmin::query()->create(['store_id' => $storeA->id, 'user_id' => $adminA->id, 'role' => 'owner']);
    StoreShippingRate::query()->withoutGlobalScope('tenant')->create(['store_id' => $storeA->id, 'rate_per_kg' => 5000]);
    CommissionRate::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $storeA->id,
        'rate_percent' => '10.00',
        'valid_from' => now()->subMonth(),
        'valid_to' => null,
    ]);
    $productA = Product::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $storeA->id,
        'name' => 'Minyak Goreng 18L',
        'category' => 'bahan_pangan',
        'sales_unit' => 'kardus',
        'description' => 'Produk toko A',
        'weight_gram' => 2000,
        'stock' => 50,
        'status' => 'aktif',
    ]);
    ProductPrice::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $storeA->id,
        'product_id' => $productA->id,
        'price_type' => 'normal',
        'amount' => 100000,
        'min_qty' => null,
    ]);

    $storeB = Store::query()->create([
        'name' => '=Grosir Berkah Jaya', // Uji proteksi CSV Formula Injection
        'slug' => 'grosir-berkah-'.fake()->unique()->numberBetween(100, 999),
        'status' => 'aktif',
    ]);
    StoreAdmin::query()->create(['store_id' => $storeB->id, 'user_id' => $adminB->id, 'role' => 'owner']);
    StoreShippingRate::query()->withoutGlobalScope('tenant')->create(['store_id' => $storeB->id, 'rate_per_kg' => 8000]);
    CommissionRate::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $storeB->id,
        'rate_percent' => '5.00',
        'valid_from' => now()->subMonth(),
        'valid_to' => null,
    ]);
    $productB = Product::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $storeB->id,
        'name' => 'Air Mineral Dus',
        'category' => 'minuman',
        'sales_unit' => 'kardus',
        'description' => 'Produk toko B',
        'weight_gram' => 1000,
        'stock' => 50,
        'status' => 'aktif',
    ]);
    ProductPrice::query()->withoutGlobalScope('tenant')->create([
        'store_id' => $storeB->id,
        'product_id' => $productB->id,
        'price_type' => 'normal',
        'amount' => 200000,
        'min_qty' => null,
    ]);

    return compact('adminHub', 'adminA', 'adminB', 'buyer', 'storeA', 'storeB', 'productA', 'productB');
}

function defaultReportAddress(): ShippingAddressData
{
    return ShippingAddressData::fromArray([
        'receiver_name' => 'Pembeli Laporan',
        'phone' => '081234567890',
        'address_line' => 'Jl. Tunjungan No. 10, Surabaya',
        'city' => 'Surabaya',
        'postal_code' => '60275',
    ]);
}

afterEach(function (): void {
    $cart = app(CartService::class);

    foreach (User::query()->pluck('id') as $userId) {
        Redis::del($cart->keyForUser((int) $userId));
    }
});

test('KPI ringkasan penjualan tenant dan platform akurat sesuai snapshot sub-order berbayar saja', function (): void {
    [
        'buyer' => $buyer,
        'storeA' => $storeA,
        'storeB' => $storeB,
        'productA' => $productA,
        'productB' => $productB,
    ] = seedSalesReportContext();

    // Order 1 (PAID): Toko A (2 unit x 100.000 = 200.000, berat 4 kg -> ongkir 20.000, komisi 10% = 20.000, total 220.000, net 200.000)
    //                 Toko B (1 unit x 200.000 = 200.000, berat 1 kg -> ongkir 8.000, komisi 5% = 10.000, total 208.000, net 198.000)
    app(CartService::class)->add($buyer, $productA->id, 2);
    app(CartService::class)->add($buyer, $productB->id, 1);
    $paidOrder = app(CheckoutService::class)->checkout($buyer, defaultReportAddress(), (string) Str::uuid())->order;
    $payment = app(PaymentService::class)->initiate($paidOrder);
    app(PaymentService::class)->simulateSandboxSettlement($payment);

    // Order 2 (PENDING_PAYMENT) → TIDAK boleh masuk KPI!
    app(CartService::class)->add($buyer, $productA->id, 3);
    app(CheckoutService::class)->checkout($buyer, defaultReportAddress(), (string) Str::uuid());

    // Order 3 (CANCELLED) → TIDAK boleh masuk KPI!
    app(CartService::class)->add($buyer, $productA->id, 2);
    $cancelledOrder = app(CheckoutService::class)->checkout($buyer, defaultReportAddress(), (string) Str::uuid())->order;
    app(OrderCancellationService::class)->cancelByBuyer($cancelledOrder);

    $sales = app(SalesSummaryService::class);

    $summaryA = $sales->summarizeForStore($storeA);
    expect($summaryA->totalSubOrders)->toBe(1)
        ->and($summaryA->readyToShipCount)->toBe(1)
        ->and($summaryA->productSubtotal)->toBe(200000)
        ->and($summaryA->shippingTotal)->toBe(20000)
        ->and($summaryA->grossRevenue)->toBe(220000)
        ->and($summaryA->commissionTotal)->toBe(20000)
        ->and($summaryA->netRevenue)->toBe(200000);

    $summaryB = $sales->summarizeForStore($storeB);
    expect($summaryB->totalSubOrders)->toBe(1)
        ->and($summaryB->grossRevenue)->toBe(208000)
        ->and($summaryB->commissionTotal)->toBe(10000)
        ->and($summaryB->netRevenue)->toBe(198000);

    $platformSummary = $sales->summarizePlatform();
    expect($platformSummary->totalSubOrders)->toBe(2)
        ->and($platformSummary->grossRevenue)->toBe(428000)
        ->and($platformSummary->commissionTotal)->toBe(30000)
        ->and($platformSummary->netRevenue)->toBe(398000);
});

test('dashboard & ekspor CSV tenant hanya menampilkan data toko sendiri dan menolak akses lintas toko', function (): void {
    [
        'adminA' => $adminA,
        'adminB' => $adminB,
        'buyer' => $buyer,
        'storeA' => $storeA,
        'storeB' => $storeB,
        'productA' => $productA,
        'productB' => $productB,
    ] = seedSalesReportContext();

    app(CartService::class)->add($buyer, $productA->id, 2);
    app(CartService::class)->add($buyer, $productB->id, 1);
    $order = app(CheckoutService::class)->checkout($buyer, defaultReportAddress(), (string) Str::uuid())->order;
    $payment = app(PaymentService::class)->initiate($order);
    app(PaymentService::class)->simulateSandboxSettlement($payment);

    $subOrderA = SubOrder::query()->withoutGlobalScope('tenant')->where('store_id', $storeA->id)->firstOrFail();
    $subOrderB = SubOrder::query()->withoutGlobalScope('tenant')->where('store_id', $storeB->id)->firstOrFail();

    // Dashboard toko A menampilkan KPI nyata
    $this->actingAs($adminA)
        ->get(route('tenant.dashboard', ['tenant' => $storeA]))
        ->assertOk()
        ->assertSee('220.000')
        ->assertSee('200.000')
        ->assertSee('Ekspor CSV Penjualan');

    // Ekspor CSV toko A hanya memuat sub-order toko A (bukan toko B)
    $response = $this->actingAs($adminA)
        ->get(route('tenant.reports.csv', ['tenant' => $storeA]))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $csv = $response->streamedContent();
    $lines = array_values(array_filter(preg_split("/\r\n|\n|\r/", trim($csv)) ?: []));

    expect($lines)->toHaveCount(2)
        ->and($csv)->toContain('Kode Pesanan')
        ->and($csv)->toContain(','.$subOrderA->id.',')
        ->and($csv)->toContain('220000,10.00,20000,200000')
        ->and($csv)->not->toContain(','.$subOrderB->id.',')
        ->and($csv)->not->toContain('208000');

    // Admin toko B dan customer ditolak 403 saat mengakses CSV toko A
    $this->actingAs($adminB)
        ->get(route('tenant.reports.csv', ['tenant' => $storeA]))
        ->assertForbidden();

    $this->actingAs($buyer)
        ->get(route('tenant.reports.csv', ['tenant' => $storeA]))
        ->assertForbidden();
});

test('dashboard & ekspor CSV admin menampilkan data lintas toko, filter toko, dan mengamankan CSV formula injection', function (): void {
    [
        'adminHub' => $adminHub,
        'adminA' => $adminA,
        'buyer' => $buyer,
        'storeA' => $storeA,
        'storeB' => $storeB,
        'productA' => $productA,
        'productB' => $productB,
    ] = seedSalesReportContext();

    app(CartService::class)->add($buyer, $productA->id, 2);
    app(CartService::class)->add($buyer, $productB->id, 1);
    $order = app(CheckoutService::class)->checkout($buyer, defaultReportAddress(), (string) Str::uuid())->order;
    $payment = app(PaymentService::class)->initiate($order);
    app(PaymentService::class)->simulateSandboxSettlement($payment);

    // Non-admin ditolak 403
    $this->actingAs($adminA)
        ->get(route('admin.reports.csv'))
        ->assertForbidden();

    // Dashboard admin menampilkan KPI GMV & komisi platform
    $this->actingAs($adminHub)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('428.000')
        ->assertSee('30.000')
        ->assertSee('398.000');

    // Ekspor CSV platform memuat kedua toko & men-sanitize nama toko berawalan '='
    $allCsv = $this->actingAs($adminHub)
        ->get(route('admin.reports.csv'))
        ->assertOk()
        ->streamedContent();

    expect($allCsv)->toContain('Grosir Sumber Makmur')
        ->and($allCsv)->toContain("'=Grosir Berkah Jaya")
        ->and($allCsv)->toContain('220000,10.00,20000,200000')
        ->and($allCsv)->toContain('208000,5.00,10000,198000');

    // Filter satu toko pada CSV admin
    $filteredCsv = $this->actingAs($adminHub)
        ->get(route('admin.reports.csv', ['store_id' => $storeA->id]))
        ->assertOk()
        ->streamedContent();

    expect($filteredCsv)->toContain('Grosir Sumber Makmur')
        ->and($filteredCsv)->not->toContain('Berkah Jaya');

    // Filter rentang tanggal yang tidak mencakup transaksi menghasilkan header tanpa baris data
    $emptyRangeCsv = $this->actingAs($adminHub)
        ->get(route('admin.reports.csv', [
            'from' => '2020-01-01',
            'to' => '2020-01-31',
        ]))
        ->assertOk()
        ->streamedContent();

    expect($emptyRangeCsv)->toContain('Kode Pesanan')
        ->and($emptyRangeCsv)->not->toContain('Grosir Sumber Makmur');
});

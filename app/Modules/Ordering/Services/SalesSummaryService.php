<?php

namespace App\Modules\Ordering\Services;

use App\Models\Store;
use App\Models\SubOrder;
use App\Modules\Ordering\Data\SalesSummary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Menghitung KPI ringkasan penjualan & mengekspor CSV langsung (streamed download)
 * bersumber langsung dari snapshot `sub_orders` berstatus bayar (`paid`, `processing`, `shipped`, `completed`).
 *
 * Rumus bisnis (Opsi 1A + 3B):
 * - Omzet Kotor (Gross)  = SUM(subtotal + shipping_fee) = SUM(total)
 * - Komisi Platform      = SUM(commission_amount)  [dari subtotal produk saja]
 * - Omzet Bersih Toko    = SUM(total - commission_amount)
 */
final class SalesSummaryService
{
    /** @var list<string> */
    public const PAID_STATUSES = ['paid', 'processing', 'shipped', 'completed'];

    /**
     * Mem-parsing filter tanggal `Y-m-d` (WIB) menjadi rentang UTC opsional.
     *
     * @return array{from: ?CarbonImmutable, to: ?CarbonImmutable, fromInput: string, toInput: string}
     */
    public function parseDateRange(?string $fromRaw, ?string $toRaw): array
    {
        $from = $this->parseDateBoundary($fromRaw, isEnd: false);
        $to = $this->parseDateBoundary($toRaw, isEnd: true);

        if ($from !== null && $to !== null && $from->greaterThan($to)) {
            [$from, $to] = [
                $to->timezone('Asia/Jakarta')->startOfDay()->utc(),
                $from->timezone('Asia/Jakarta')->endOfDay()->utc(),
            ];
        }

        return [
            'from' => $from,
            'to' => $to,
            'fromInput' => $from !== null ? $from->timezone('Asia/Jakarta')->format('Y-m-d') : '',
            'toInput' => $to !== null ? $to->timezone('Asia/Jakarta')->format('Y-m-d') : '',
        ];
    }

    /**
     * Ringkasan KPI penjualan khusus satu toko (tenant-scoped).
     */
    public function summarizeForStore(Store $store, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): SalesSummary
    {
        return $this->aggregate(storeId: (int) $store->id, from: $from, to: $to);
    }

    /**
     * Ringkasan KPI penjualan lintas toko untuk Admin Hub (opsional filter satu toko).
     */
    public function summarizePlatform(?CarbonImmutable $from = null, ?CarbonImmutable $to = null, ?int $storeId = null): SalesSummary
    {
        return $this->aggregate(storeId: $storeId, from: $from, to: $to);
    }

    /**
     * Mengembalikan unduhan CSV langsung (_streamed download_) tanpa queue job.
     *
     * - Jika `$store` diberikan: terisolasi penuh ke toko tersebut (portal tenant).
     * - Jika `$store === null`: lintas toko / opsional filter `$filterStoreId` (portal admin).
     */
    public function streamCsv(
        ?Store $store,
        ?CarbonImmutable $from = null,
        ?CarbonImmutable $to = null,
        ?int $filterStoreId = null,
    ): StreamedResponse {
        $scopedStoreId = $store instanceof Store ? (int) $store->id : $filterStoreId;
        $includeStoreColumn = ! $store instanceof Store;

        $rawSlug = $store instanceof Store ? $store->slug : 'platform';
        $slugPart = preg_replace('/[^a-z0-9\-]/i', '', $rawSlug) ?: 'platform';
        $filename = sprintf('laporan-penjualan-%s-%s.csv', $slugPart, now('Asia/Jakarta')->format('Ymd-His'));

        $baseQuery = $this->paidSubOrdersQuery($scopedStoreId, $from, $to)
            ->with(['store:id,name,slug', 'order:id,created_at']);

        return response()->streamDownload(function () use ($baseQuery, $includeStoreColumn): void {
            $handle = fopen('php://output', 'wb');

            if ($handle === false) {
                return;
            }

            // UTF-8 BOM agar Microsoft Excel membaca karakter UTF-8 dengan benar.
            fwrite($handle, "\xEF\xBB\xBF");

            $headers = [
                'Kode Pesanan',
                'Sub-Order ID',
            ];

            if ($includeStoreColumn) {
                $headers[] = 'Nama Toko';
            }

            array_push(
                $headers,
                'Tanggal (WIB)',
                'Status',
                'Subtotal Produk (Rp)',
                'Ongkir (Rp)',
                'Omzet Kotor (Rp)',
                'Tarif Komisi (%)',
                'Komisi Platform (Rp)',
                'Omzet Bersih Toko (Rp)',
            );

            fputcsv($handle, $headers);

            foreach ($baseQuery->lazyById(200) as $subOrder) {
                /** @var SubOrder $subOrder */
                $orderCode = 'ORD-'.str_pad((string) $subOrder->order_id, 6, '0', STR_PAD_LEFT);
                $gross = (int) $subOrder->total;
                $commission = (int) $subOrder->commission_amount;
                $net = $gross - $commission;

                $row = [
                    $this->sanitizeCsvCell($orderCode),
                    (string) $subOrder->id,
                ];

                if ($includeStoreColumn) {
                    $row[] = $this->sanitizeCsvCell($subOrder->store->name ?? 'Toko #'.$subOrder->store_id);
                }

                array_push(
                    $row,
                    $subOrder->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? '',
                    $this->sanitizeCsvCell((string) $subOrder->status),
                    (string) $subOrder->subtotal,
                    (string) $subOrder->shipping_fee,
                    (string) $gross,
                    (string) $subOrder->commission_rate_percent,
                    (string) $commission,
                    (string) $net,
                );

                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    /**
     * Melindungi sel teks CSV dari CSV Formula Injection (`=`, `+`, `-`, `@`, `|`, tab, CR, LF),
     * termasuk nilai dengan spasi/whitespace pembuka sebelum karakter formula.
     */
    public function sanitizeCsvCell(string $value): string
    {
        if ($value === '') {
            return $value;
        }

        $firstChar = $value[0];
        $trimmed = ltrim($value, " \t\r\n");
        $leadingChar = $trimmed !== '' ? $trimmed[0] : '';

        if (
            in_array($firstChar, ['=', '+', '-', '@', '|', "\t", "\r", "\n"], true)
            || in_array($leadingChar, ['=', '+', '-', '@', '|'], true)
        ) {
            return "'".$value;
        }

        return $value;
    }

    private function aggregate(?int $storeId, ?CarbonImmutable $from, ?CarbonImmutable $to): SalesSummary
    {
        $query = $this->paidSubOrdersQuery($storeId, $from, $to);

        /** @var object{
         *     total_sub_orders: int|string|null,
         *     ready_to_ship: int|string|null,
         *     product_subtotal: int|string|null,
         *     shipping_total: int|string|null,
         *     gross_revenue: int|string|null,
         *     commission_total: int|string|null
         * }|null $totals
         */
        $totals = (clone $query)
            ->selectRaw('COUNT(*) as total_sub_orders')
            ->selectRaw("SUM(CASE WHEN status IN ('paid', 'processing') THEN 1 ELSE 0 END) as ready_to_ship")
            ->selectRaw('COALESCE(SUM(subtotal), 0) as product_subtotal')
            ->selectRaw('COALESCE(SUM(shipping_fee), 0) as shipping_total')
            ->selectRaw('COALESCE(SUM(total), 0) as gross_revenue')
            ->selectRaw('COALESCE(SUM(commission_amount), 0) as commission_total')
            ->toBase()
            ->first();

        $totalSubOrders = (int) ($totals->total_sub_orders ?? 0);
        $readyToShipCount = (int) ($totals->ready_to_ship ?? 0);
        $productSubtotal = (int) ($totals->product_subtotal ?? 0);
        $shippingTotal = (int) ($totals->shipping_total ?? 0);
        $grossRevenue = (int) ($totals->gross_revenue ?? 0);
        $commissionTotal = (int) ($totals->commission_total ?? 0);
        $netRevenue = $grossRevenue - $commissionTotal;

        /** @var Collection<int, SubOrder> $recent */
        $recent = (clone $query)
            ->with(['store:id,name,slug', 'order:id,user_id,status,created_at'])
            ->latest('id')
            ->limit(10)
            ->get();

        return new SalesSummary(
            totalSubOrders: $totalSubOrders,
            readyToShipCount: $readyToShipCount,
            productSubtotal: $productSubtotal,
            shippingTotal: $shippingTotal,
            grossRevenue: $grossRevenue,
            commissionTotal: $commissionTotal,
            netRevenue: $netRevenue,
            recentSubOrders: $recent,
        );
    }

    /**
     * @return Builder<SubOrder>
     */
    private function paidSubOrdersQuery(?int $storeId, ?CarbonImmutable $from, ?CarbonImmutable $to): Builder
    {
        $query = SubOrder::query()
            ->withoutGlobalScope('tenant')
            ->whereIn('status', self::PAID_STATUSES);

        if ($storeId !== null) {
            $query->where('store_id', $storeId);
        }

        if ($from !== null) {
            $query->where('created_at', '>=', $from);
        }

        if ($to !== null) {
            $query->where('created_at', '<=', $to);
        }

        return $query;
    }

    private function parseDateBoundary(?string $raw, bool $isEnd): ?CarbonImmutable
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('Y-m-d', trim($raw), 'Asia/Jakarta');

            if ($date === null) {
                return null;
            }

            return $isEnd ? $date->endOfDay()->utc() : $date->startOfDay()->utc();
        } catch (Throwable) {
            return null;
        }
    }
}

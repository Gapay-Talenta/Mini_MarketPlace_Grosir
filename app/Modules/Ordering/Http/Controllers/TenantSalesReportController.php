<?php

namespace App\Modules\Ordering\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Modules\Ordering\Services\SalesSummaryService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Controller ekspor CSV langsung ringkasan penjualan milik portal mitra toko.
 */
final class TenantSalesReportController extends Controller
{
    public function exportCsv(Request $request, Store $tenant, SalesSummaryService $sales): StreamedResponse
    {
        $fromRaw = is_string($request->query('from')) ? $request->query('from') : null;
        $toRaw = is_string($request->query('to')) ? $request->query('to') : null;
        $range = $sales->parseDateRange($fromRaw, $toRaw);

        return $sales->streamCsv(
            store: $tenant,
            from: $range['from'],
            to: $range['to'],
        );
    }
}

<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Modules\Ordering\Services\SalesSummaryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Controller ekspor CSV langsung ringkasan penjualan platform (Admin Hub).
 */
final class AdminSalesReportController extends Controller
{
    public function exportCsv(Request $request, SalesSummaryService $sales): StreamedResponse
    {
        Gate::authorize('viewAny', Store::class);

        $fromRaw = is_string($request->query('from')) ? $request->query('from') : null;
        $toRaw = is_string($request->query('to')) ? $request->query('to') : null;
        $storeIdRaw = $request->query('store_id');
        $filterStoreId = is_numeric($storeIdRaw) && (int) $storeIdRaw > 0 ? (int) $storeIdRaw : null;

        $range = $sales->parseDateRange($fromRaw, $toRaw);

        return $sales->streamCsv(
            store: null,
            from: $range['from'],
            to: $range['to'],
            filterStoreId: $filterStoreId,
        );
    }
}

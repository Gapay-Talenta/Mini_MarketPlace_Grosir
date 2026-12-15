<?php

use App\Models\Store;
use App\Models\StoreApplication;
use App\Modules\Ordering\Services\SalesSummaryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', function (Request $request, SalesSummaryService $sales) {
    $stores = Store::query()
        ->with([
            'admins' => fn ($q) => $q->where('role', 'owner')->with('user'),
            'commissionRates' => fn ($q) => $q->withoutGlobalScope('tenant')->effectiveAt(now()),
            'shippingRate',
        ])
        ->orderBy('name')
        ->get();

    $pendingApplications = StoreApplication::query()
        ->where('status', 'pending')
        ->count();

    $fromRaw = is_string($request->query('from')) ? $request->query('from') : null;
    $toRaw = is_string($request->query('to')) ? $request->query('to') : null;
    $storeIdRaw = $request->query('store_id');
    $selectedStoreId = is_numeric($storeIdRaw) && (int) $storeIdRaw > 0 ? (int) $storeIdRaw : null;

    $range = $sales->parseDateRange($fromRaw, $toRaw);
    $salesSummary = $sales->summarizePlatform($range['from'], $range['to'], $selectedStoreId);

    return view('admin.dashboard', [
        'stores' => $stores,
        'totalStores' => $stores->count(),
        'activeStores' => $stores->where('status', 'aktif')->count(),
        'inactiveStores' => $stores->where('status', '!=', 'aktif')->count(),
        'pendingApplications' => $pendingApplications,
        'salesSummary' => $salesSummary,
        'fromInput' => $range['fromInput'],
        'toInput' => $range['toInput'],
        'selectedStoreId' => $selectedStoreId,
    ]);
})->name('dashboard');

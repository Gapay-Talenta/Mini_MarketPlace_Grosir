<?php

use App\Models\Product;
use App\Models\Store;
use App\Modules\Ordering\Services\SalesSummaryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Konteks OPERATOR TOKO GROSIR (internal).
 * Prefix: tenant/{tenant:slug}, Route name: tenant.*
 */
Route::get('/dashboard', function (Request $request, Store $tenant, SalesSummaryService $sales) {
    $fromRaw = is_string($request->query('from')) ? $request->query('from') : null;
    $toRaw = is_string($request->query('to')) ? $request->query('to') : null;
    $range = $sales->parseDateRange($fromRaw, $toRaw);

    $summary = $sales->summarizeForStore($tenant, $range['from'], $range['to']);
    $activeSkuCount = Product::query()->where('status', 'aktif')->count();

    return view('tenant.dashboard', [
        'tenant' => $tenant,
        'activeSkuCount' => $activeSkuCount,
        'summary' => $summary,
        'fromInput' => $range['fromInput'],
        'toInput' => $range['toInput'],
    ]);
})->name('dashboard');

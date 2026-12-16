<?php

use App\Modules\Ordering\Http\Controllers\TenantOrderController;
use App\Modules\Ordering\Http\Controllers\TenantSalesReportController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

/**
 * Route pesanan & laporan CSV milik modul Ordering di portal mitra toko (tenant-scoped).
 */
PortalRoutes::tenant(function (): void {
    Route::get('/pesanan', [TenantOrderController::class, 'index'])->name('orders.index');
    Route::get('/laporan/csv', [TenantSalesReportController::class, 'exportCsv'])
        ->middleware('throttle:10,1')
        ->name('reports.csv');
});

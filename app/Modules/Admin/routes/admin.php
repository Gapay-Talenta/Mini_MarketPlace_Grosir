<?php

use App\Modules\Admin\Http\Controllers\AdminBankAccountController;
use App\Modules\Admin\Http\Controllers\AdminCommissionController;
use App\Modules\Admin\Http\Controllers\AdminSalesReportController;
use App\Modules\Admin\Http\Controllers\AdminStoreApplicationController;
use App\Modules\Admin\Http\Controllers\AdminStoreController;
use App\Modules\Admin\Http\Controllers\AdminStoreRoleController;
use App\Modules\Admin\Http\Controllers\AdminStoreStatusController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

/**
 * Route portal admin milik modul Admin (prefix: /admin, name: admin., middleware: role:admin).
 */
PortalRoutes::admin(function (): void {
    // Antrean pengajuan mitra toko (self-service onboarding + persetujuan admin)
    Route::get('/pengajuan-toko', [AdminStoreApplicationController::class, 'index'])->name('store-applications.index');
    Route::post('/pengajuan-toko/{application}/approve', [AdminStoreApplicationController::class, 'approve'])->name('store-applications.approve');
    Route::post('/pengajuan-toko/{application}/reject', [AdminStoreApplicationController::class, 'reject'])->name('store-applications.reject');

    Route::get('/stores', [AdminStoreController::class, 'index'])->name('stores.index');
    Route::get('/stores/create', [AdminStoreController::class, 'create'])->name('stores.create');
    Route::post('/stores', [AdminStoreController::class, 'store'])->name('stores.store');
    Route::get('/stores/{store}', [AdminStoreController::class, 'edit'])->name('stores.edit');
    Route::post('/stores/{store}/status', AdminStoreStatusController::class)->name('stores.status');

    // Penjadwalan komisi effective-dated
    Route::post('/stores/{store}/commission', [AdminCommissionController::class, 'store'])->name('stores.commission.store');

    // Rekening bank toko & verifikasi
    Route::post('/stores/{store}/bank', [AdminBankAccountController::class, 'store'])->name('stores.bank.store');
    Route::post('/stores/{store}/bank/{account}/verify', [AdminBankAccountController::class, 'verify'])->name('stores.bank.verify');

    // Penugasan & pencabutan peran toko
    Route::post('/stores/{store}/roles', [AdminStoreRoleController::class, 'store'])->name('stores.roles.store');
    Route::delete('/stores/{store}/roles/{user}', [AdminStoreRoleController::class, 'destroy'])->name('stores.roles.destroy');

    // Ekspor CSV langsung ringkasan penjualan platform (Opsi 3B)
    Route::get('/laporan/csv', [AdminSalesReportController::class, 'exportCsv'])
        ->middleware('throttle:10,1')
        ->name('reports.csv');
});

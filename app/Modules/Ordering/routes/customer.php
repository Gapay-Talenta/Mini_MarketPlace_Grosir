<?php

use App\Modules\Ordering\Http\Controllers\CartController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

/**
 * Route transaksi pembeli milik modul Ordering (wajib login).
 */
PortalRoutes::customerAuth(function (): void {
    Route::get('/keranjang', [CartController::class, 'index'])->name('cart.index');
});

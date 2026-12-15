<?php

use App\Modules\Payments\Http\Controllers\PaymentController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

/**
 * Route halaman pembayaran QRIS pembeli (wajib login).
 */
PortalRoutes::customerAuth(function (): void {
    Route::get('/pesanan/{order}/bayar', [PaymentController::class, 'show'])
        ->name('orders.pay');
});

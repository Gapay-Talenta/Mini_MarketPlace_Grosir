<?php

use App\Modules\Ordering\Http\Controllers\CartController;
use App\Modules\Ordering\Http\Controllers\CheckoutController;
use App\Modules\Ordering\Http\Controllers\OrderController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

/**
 * Route transaksi pembeli milik modul Ordering (wajib login).
 */
PortalRoutes::customerAuth(function (): void {
    Route::get('/keranjang', [CartController::class, 'index'])->name('cart.index');
    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::get('/pesanan', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/pesanan/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/pesanan/{order}/batal', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('/pesanan/{order}/sub-order/{subOrderId}/terima', [OrderController::class, 'confirmReceipt'])
        ->whereNumber('subOrderId')
        ->name('orders.sub-orders.confirm-receipt');
});

<?php

use App\Modules\Payments\Http\Controllers\QrisWebhookController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

/**
 * Endpoint webhook publik milik modul Payments (tanpa auth & tanpa CSRF via PaymentsServiceProvider).
 * Dilindungi verifikasi signature provider dan named rate limiter `qris-webhook`.
 */
PortalRoutes::web(function (): void {
    Route::post('/webhooks/qris', QrisWebhookController::class)
        ->middleware('throttle:qris-webhook')
        ->name('webhooks.qris');
});

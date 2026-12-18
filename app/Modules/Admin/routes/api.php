<?php

use App\Modules\Admin\Http\Controllers\Api\V1\BankAccountApiController;
use App\Modules\Admin\Http\Controllers\Api\V1\StoreApiController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

/**
 * Rute REST API v1 milik modul Admin (CRUD Toko & Rekening Bank Toko).
 * Dilindungi oleh middleware: api, auth:sanctum, role:admin.
 */
PortalRoutes::apiV1Admin(function (): void {
    Route::apiResource('stores', StoreApiController::class);
    Route::apiResource('bank-accounts', BankAccountApiController::class)
        ->parameters(['bank-accounts' => 'bankAccount']);
});

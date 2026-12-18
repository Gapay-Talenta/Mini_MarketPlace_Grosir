<?php

use App\Modules\Catalog\Http\Controllers\Api\V1\PublicProductApiController;
use App\Modules\Catalog\Http\Controllers\Api\V1\TenantProductApiController;
use App\Modules\Catalog\Http\Controllers\Api\V1\TenantProductPriceApiController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

/**
 * Rute REST API v1 publik (read-only) milik modul Catalog.
 */
PortalRoutes::apiV1Public(function (): void {
    Route::get('/products', [PublicProductApiController::class, 'index'])->name('products.index');
    Route::get('/products/{product}', [PublicProductApiController::class, 'show'])
        ->whereNumber('product')
        ->name('products.show');
});

/**
 * Rute REST API v1 tenant (CRUD penuh) milik modul Catalog.
 * Dilindungi: api, auth:sanctum, tenant + scopeBindings().
 */
PortalRoutes::apiV1Tenant(function (): void {
    Route::apiResource('products', TenantProductApiController::class);
    Route::apiResource('products.prices', TenantProductPriceApiController::class);
});

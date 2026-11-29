<?php

use App\Modules\Catalog\Http\Controllers\PublicProductController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

/**
 * Route katalog publik milik modul Catalog (dapat diakses tanpa login).
 */
PortalRoutes::web(function (): void {
    Route::view('/katalog', 'catalog::public.index')->name('catalog.index');
    Route::get('/produk/{product}', [PublicProductController::class, 'show'])
        ->whereNumber('product')
        ->name('catalog.show');
});

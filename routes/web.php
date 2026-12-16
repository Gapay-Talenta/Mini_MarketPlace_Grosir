<?php

use App\Http\Controllers\DashboardRedirectController;
use App\Http\Controllers\StoreApplicationController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::get('/daftar-mitra', [StoreApplicationController::class, 'create'])->name('store-applications.create');
Route::post('/daftar-mitra', [StoreApplicationController::class, 'store'])
    ->middleware('throttle:5,10')
    ->name('store-applications.store');

Route::middleware(['auth', 'active', 'verified'])->group(function () {
    Route::get('dashboard', DashboardRedirectController::class)->name('dashboard');
});

require __DIR__.'/settings.php';

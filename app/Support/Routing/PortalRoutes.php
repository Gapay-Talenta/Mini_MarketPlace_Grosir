<?php

namespace App\Support\Routing;

use Closure;
use Illuminate\Support\Facades\Route;

/**
 * Definisi TUNGGAL grup route per portal (prefix + name + middleware).
 * Dipakai oleh routes/{customer,tenant,admin}.php dan file route modul
 * (app/Modules/{Modul}/routes/{portal}.php).
 */
final class PortalRoutes
{
    /**
     * Route publik tanpa prefix (katalog global, detail produk).
     */
    public static function web(Closure|string $routes): void
    {
        Route::middleware('web')->group($routes);
    }

    /**
     * Portal pelanggan / etalase per toko (publik).
     */
    public static function customer(Closure|string $routes): void
    {
        Route::middleware('web')
            ->prefix('toko/{store}')
            ->name('customer.')
            ->group($routes);
    }

    /**
     * Route belanja pembeli yang wajib login (keranjang, checkout, pembayaran, riwayat order).
     */
    public static function customerAuth(Closure|string $routes): void
    {
        Route::middleware(['web', 'auth', 'active'])->group($routes);
    }

    /**
     * Portal operator toko grosir / tenant (internal).
     * Dilindungi auth + active + verified + resolver SetTenantContext (alias 'tenant').
     * Mengikat parameter {tenant:slug} langsung ke model Store.
     */
    public static function tenant(Closure|string $routes): void
    {
        Route::middleware(['web', 'auth', 'active', 'verified', 'tenant'])
            ->prefix('tenant/{tenant:slug}')
            ->name('tenant.')
            ->scopeBindings() // Mengunci model anak di bawah toko induk pada URL
            ->group($routes);
    }

    /**
     * Portal pengelola platform admin (internal).
     */
    public static function admin(Closure|string $routes): void
    {
        Route::middleware(['web', 'auth', 'active', 'verified', 'role:admin'])
            ->prefix('admin')
            ->name('admin.')
            ->group($routes);
    }
}

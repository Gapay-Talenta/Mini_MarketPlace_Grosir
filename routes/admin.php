<?php

use App\Models\Store;
use App\Models\StoreApplication;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', function () {
    $stores = Store::query()
        ->with([
            'admins' => fn ($q) => $q->where('role', 'owner')->with('user'),
            'commissionRates' => fn ($q) => $q->withoutGlobalScope('tenant')->effectiveAt(now()),
            'shippingRate',
        ])
        ->orderBy('name')
        ->get();

    $pendingApplications = StoreApplication::query()
        ->where('status', 'pending')
        ->count();

    return view('admin.dashboard', [
        'stores' => $stores,
        'totalStores' => $stores->count(),
        'activeStores' => $stores->where('status', 'aktif')->count(),
        'inactiveStores' => $stores->where('status', '!=', 'aktif')->count(),
        'pendingApplications' => $pendingApplications,
    ]);
})->name('dashboard');

<?php

namespace App\Modules\Ordering\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Contracts\View\View;

/**
 * Controller panel pesanan masuk & pengiriman milik portal mitra toko (/tenant/{tenant:slug}/pesanan).
 */
final class TenantOrderController extends Controller
{
    public function index(Store $tenant): View
    {
        return view('ordering::tenant.orders.index', [
            'tenant' => $tenant,
        ]);
    }
}

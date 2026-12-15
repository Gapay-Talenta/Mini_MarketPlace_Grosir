<?php

namespace App\Modules\Ordering\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Controller halaman review & konfirmasi checkout multi-toko (/checkout).
 * Dilindungi middleware auth melalui PortalRoutes::customerAuth().
 */
final class CheckoutController extends Controller
{
    public function index(): View
    {
        return view('ordering::customer.checkout');
    }
}

<?php

namespace App\Modules\Ordering\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Controller halaman keranjang belanja multi-toko (/keranjang).
 * Dilindungi middleware auth melalui PortalRoutes::customerAuth().
 */
final class CartController extends Controller
{
    public function index(): View
    {
        return view('ordering::customer.cart');
    }
}

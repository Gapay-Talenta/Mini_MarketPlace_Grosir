<?php

namespace App\Modules\Ordering\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Controller riwayat dan detail pesanan milik pembeli (/pesanan, /pesanan/{order}).
 * Semua data yang ditampilkan bersumber dari snapshot order/sub-order/order-item.
 */
final class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $orders = Order::query()
            ->where('user_id', $user->id)
            ->with([
                'shippingAddress',
                'subOrders' => fn ($query) => $query->withoutGlobalScope('tenant')->orderBy('id'),
                'subOrders.store:id,name,slug',
            ])
            ->latest('id')
            ->paginate(10);

        return view('ordering::customer.orders.index', [
            'orders' => $orders,
        ]);
    }

    public function show(Order $order): View
    {
        Gate::authorize('view', $order);

        $order->load([
            'shippingAddress',
            'subOrders' => fn ($query) => $query->withoutGlobalScope('tenant')->orderBy('id'),
            'subOrders.store:id,name,slug',
            'subOrders.items' => fn ($query) => $query->withoutGlobalScope('tenant')->orderBy('id'),
        ]);

        return view('ordering::customer.orders.show', [
            'order' => $order,
        ]);
    }
}

<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Modules\Ordering\Services\OrderCancellationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * Controller halaman pembayaran QRIS dinamis milik pembeli (/pesanan/{order}/bayar).
 * Nominal tagihan selalu bersumber dari `orders.grand_total` di database.
 */
final class PaymentController extends Controller
{
    public function show(Order $order, OrderCancellationService $cancellation): View
    {
        Gate::authorize('pay', $order);

        $order = $cancellation->expireIfPastDue($order);

        $order->load([
            'shippingAddress',
            'subOrders' => fn ($query) => $query->withoutGlobalScope('tenant')->orderBy('id'),
            'subOrders.store:id,name,slug',
            'payment.latestAttempt',
        ]);

        return view('payments::customer.pay', [
            'order' => $order,
        ]);
    }
}

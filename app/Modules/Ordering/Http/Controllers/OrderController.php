<?php

namespace App\Modules\Ordering\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\SubOrder;
use App\Models\User;
use App\Modules\Ordering\Exceptions\CheckoutException;
use App\Modules\Ordering\Exceptions\SubOrderTransitionException;
use App\Modules\Ordering\Services\OrderCancellationService;
use App\Modules\Ordering\Services\SubOrderFulfillmentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Controller riwayat, detail, dan pembatalan pesanan milik pembeli (/pesanan, /pesanan/{order}).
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

    public function show(Order $order, OrderCancellationService $cancellation): View
    {
        Gate::authorize('view', $order);

        $order = $cancellation->expireIfPastDue($order);

        $order->load([
            'shippingAddress',
            'payment.latestAttempt',
            'subOrders' => fn ($query) => $query->withoutGlobalScope('tenant')->orderBy('id'),
            'subOrders.store:id,name,slug',
            'subOrders.items' => fn ($query) => $query->withoutGlobalScope('tenant')->orderBy('id'),
        ]);

        return view('ordering::customer.orders.show', [
            'order' => $order,
        ]);
    }

    public function cancel(Order $order, OrderCancellationService $cancellation): RedirectResponse
    {
        Gate::authorize('cancel', $order);

        try {
            $cancellation->cancelByBuyer($order);
        } catch (CheckoutException $e) {
            return redirect()
                ->route('orders.show', ['order' => $order->id])
                ->with('order_error', $e->getMessage());
        }

        return redirect()
            ->route('orders.show', ['order' => $order->id])
            ->with('order_cancelled', 'Pesanan berhasil dibatalkan dan stok produk telah dikembalikan.');
    }

    public function confirmReceipt(
        Order $order,
        int $subOrderId,
        SubOrderFulfillmentService $fulfillment,
    ): RedirectResponse {
        Gate::authorize('view', $order);

        $subOrder = SubOrder::query()
            ->withoutGlobalScope('tenant')
            ->where('order_id', $order->id)
            ->whereKey($subOrderId)
            ->firstOrFail();

        Gate::authorize('confirmReceipt', $subOrder);

        try {
            $fulfillment->markCompleted($subOrder);
        } catch (SubOrderTransitionException $e) {
            return redirect()
                ->route('orders.show', ['order' => $order->id])
                ->with('order_error', $e->getMessage());
        }

        return redirect()
            ->route('orders.show', ['order' => $order->id])
            ->with('order_created', 'Terima kasih! Penerimaan pesanan dari toko telah dikonfirmasi.');
    }
}

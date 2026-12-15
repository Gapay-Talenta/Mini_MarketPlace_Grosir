<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Store;
use App\Models\StoreAdmin;
use App\Models\User;
use App\Modules\Ordering\Services\CartService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * UC-19 langkah 5: setelah masuk, arahkan pengguna ke dasbor sesuai perannya.
 * Admin Hub ke portal admin; operator/admin toko ke dasbor toko aktif pertama miliknya.
 * Pembeli (customer / role null) melihat Dasbor Pembeli dengan pintasan katalog, keranjang, dan pesanan.
 */
class DashboardRedirectController extends Controller
{
    public function __invoke(Request $request, CartService $cart): RedirectResponse|View
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->route('login');
        }

        if ($user->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        if ($user->isTenantOperator()) {
            $storeSlug = Store::query()
                ->whereIn('id', StoreAdmin::query()->where('user_id', $user->id)->select('store_id'))
                ->where('status', 'aktif')
                ->orderBy('id')
                ->value('slug');

            if ($storeSlug !== null) {
                return redirect()->route('tenant.dashboard', ['tenant' => $storeSlug]);
            }
        }

        $cartCount = $cart->totalQuantity($user);

        $orderStats = Order::query()
            ->where('user_id', $user->id)
            ->selectRaw('COUNT(*) as total_orders')
            ->selectRaw("SUM(CASE WHEN status = 'pending_payment' THEN 1 ELSE 0 END) as pending_orders")
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_orders")
            ->first();

        $recentOrders = Order::query()
            ->where('user_id', $user->id)
            ->with([
                'subOrders' => fn ($query) => $query->withoutGlobalScope('tenant')->orderBy('id'),
                'subOrders.store:id,name,slug',
            ])
            ->latest('id')
            ->limit(5)
            ->get();

        $activeStores = Store::query()
            ->where('status', 'aktif')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'description']);

        return view('dashboard', [
            'user' => $user,
            'cartCount' => $cartCount,
            'totalOrders' => (int) ($orderStats?->getAttribute('total_orders') ?? 0),
            'pendingOrders' => (int) ($orderStats?->getAttribute('pending_orders') ?? 0),
            'completedOrders' => (int) ($orderStats?->getAttribute('completed_orders') ?? 0),
            'recentOrders' => $recentOrders,
            'activeStores' => $activeStores,
        ]);
    }
}

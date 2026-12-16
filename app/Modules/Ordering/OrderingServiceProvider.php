<?php

namespace App\Modules\Ordering;

use App\Models\Order;
use App\Models\StoreAdmin;
use App\Models\SubOrder;
use App\Models\User;
use App\Modules\ModuleServiceProvider;
use App\Modules\Ordering\Events\OrderStatusUpdated;
use App\Modules\Payments\Events\PaymentSettled;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;

/**
 * Modul: Ordering (alias `ordering`).
 * Tanggung jawab: Keranjang multi-toko (Redis), checkout atomik, order induk & sub-order,
 * pembatalan & lazy expiry, pengiriman sub-order, ringkasan omzet & CSV, serta 1 event Reverb (`OrderStatusUpdated`).
 */
final class OrderingServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        // Service modul Ordering di-autowire oleh container Laravel.
    }

    public function boot(): void
    {
        parent::boot();

        self::registerBroadcastChannels();
        $this->registerPaymentSettledBridge();
    }

    protected function moduleAlias(): string
    {
        return 'ordering';
    }

    /**
     * Otorisasi private channel Reverb untuk portal toko dan portal pembeli.
     */
    public static function registerBroadcastChannels(): void
    {
        Broadcast::channel('tenant.{storeId}.orders', function (User $user, int $storeId): bool {
            if (! $user->isActive()) {
                return false;
            }

            return StoreAdmin::query()
                ->where('store_id', $storeId)
                ->where('user_id', $user->id)
                ->whereHas('store', fn ($query) => $query->where('status', 'aktif'))
                ->exists();
        });

        Broadcast::channel('user.{userId}', function (User $user, int $userId): bool {
            return $user->isActive() && (int) $user->id === $userId;
        });
    }

    /**
     * Jembatan lintas modul (Payments → Ordering): setelah settlement pembayaran commit,
     * siarkan OrderStatusUpdated ke setiap toko terkait dan pembeli.
     */
    private function registerPaymentSettledBridge(): void
    {
        Event::listen(PaymentSettled::class, function (PaymentSettled $event): void {
            $order = Order::query()->find($event->orderId);

            if (! $order instanceof Order) {
                return;
            }

            $subOrders = SubOrder::query()
                ->withoutGlobalScope('tenant')
                ->where('order_id', $order->id)
                ->orderBy('id')
                ->get();

            foreach ($subOrders as $subOrder) {
                OrderStatusUpdated::dispatch(
                    orderId: (int) $order->id,
                    subOrderId: (int) $subOrder->id,
                    storeId: (int) $subOrder->store_id,
                    userId: (int) $order->user_id,
                    status: (string) $subOrder->status,
                    updatedAt: ($subOrder->updated_at ?? now())->toIso8601String(),
                );
            }
        });
    }
}

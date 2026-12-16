<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\SubOrder;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

/**
 * Kebijakan akses sub-order (pesanan yang dialokasikan ke toko).
 */
class SubOrderPolicy
{
    private function ownedByActiveStore(User $user, SubOrder $subOrder): bool
    {
        if ($user->exists && ! $user->isActive()) {
            return false;
        }

        $tenantId = app(TenantContext::class)->idOrNull();

        return $tenantId !== null && (int) $subOrder->store_id === $tenantId;
    }

    public function view(User $user, SubOrder $subOrder): bool
    {
        return $this->ownedByActiveStore($user, $subOrder);
    }

    public function update(User $user, SubOrder $subOrder): bool
    {
        return $this->ownedByActiveStore($user, $subOrder);
    }

    /**
     * Pembeli pemilik order induk berhak mengonfirmasi penerimaan sub-order yang sudah dikirim.
     */
    public function confirmReceipt(User $user, SubOrder $subOrder): bool
    {
        if ($user->exists && ! $user->isActive()) {
            return false;
        }

        $order = $subOrder->relationLoaded('order')
            ? $subOrder->order
            : Order::query()->find($subOrder->order_id);

        return $order instanceof Order && (int) $order->user_id === (int) $user->getKey();
    }
}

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
    private function ownedByActiveStore(SubOrder $subOrder): bool
    {
        return $subOrder->store_id === app(TenantContext::class)->idOrNull();
    }

    public function view(User $user, SubOrder $subOrder): bool
    {
        return $this->ownedByActiveStore($subOrder);
    }

    public function update(User $user, SubOrder $subOrder): bool
    {
        return $this->ownedByActiveStore($subOrder);
    }

    /**
     * Pembeli pemilik order induk berhak mengonfirmasi penerimaan sub-order yang sudah dikirim.
     */
    public function confirmReceipt(User $user, SubOrder $subOrder): bool
    {
        $order = $subOrder->relationLoaded('order')
            ? $subOrder->order
            : Order::query()->find($subOrder->order_id);

        return $order instanceof Order && (int) $order->user_id === (int) $user->getKey();
    }
}

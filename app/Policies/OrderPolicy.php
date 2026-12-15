<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

/**
 * Kebijakan akses order induk milik pembeli (user-scoped).
 */
class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return (int) $order->user_id === (int) $user->getKey();
    }

    public function pay(User $user, Order $order): bool
    {
        return (int) $order->user_id === (int) $user->getKey();
    }

    public function cancel(User $user, Order $order): bool
    {
        return (int) $order->user_id === (int) $user->getKey();
    }
}

<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

/**
 * Kebijakan akses resource produk toko grosir.
 * Memastikan produk yang diakses terdaftar di bawah toko yang sedang aktif.
 */
class ProductPolicy
{
    private function ownedByActiveStore(User $user, Product $product): bool
    {
        if ($user->exists && ! $user->isActive()) {
            return false;
        }

        $tenantId = app(TenantContext::class)->idOrNull();

        return $tenantId !== null && (int) $product->store_id === $tenantId;
    }

    public function view(User $user, Product $product): bool
    {
        return $this->ownedByActiveStore($user, $product);
    }

    public function update(User $user, Product $product): bool
    {
        return $this->ownedByActiveStore($user, $product);
    }

    public function delete(User $user, Product $product): bool
    {
        return $this->ownedByActiveStore($user, $product);
    }
}

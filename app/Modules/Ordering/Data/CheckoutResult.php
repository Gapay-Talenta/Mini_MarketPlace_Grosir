<?php

namespace App\Modules\Ordering\Data;

use App\Models\Order;

/**
 * Hasil proses checkout atomik.
 *
 * `isReplay` bernilai true bila request memakai `checkout_idempotency_key` yang sudah
 * tercatat sebelumnya milik pembeli yang sama (order lama dikembalikan tanpa pemotongan stok ulang).
 */
final readonly class CheckoutResult
{
    public function __construct(
        public Order $order,
        public bool $isReplay = false,
    ) {}
}

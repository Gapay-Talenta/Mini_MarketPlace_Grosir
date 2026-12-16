<?php

namespace App\Modules\Payments\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Event domain yang dipancarkan SETELAH transaksi settlement pembayaran berhasil commit.
 * Digunakan sebagai hook lintas modul (seperti broadcast Reverb di Ordering) tanpa
 * mengotori batas transaksi database settlement.
 */
final class PaymentSettled implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $paymentId,
        public readonly int $orderId,
        public readonly int $amount,
    ) {}
}

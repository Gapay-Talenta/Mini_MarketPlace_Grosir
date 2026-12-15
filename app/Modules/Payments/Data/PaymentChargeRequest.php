<?php

namespace App\Modules\Payments\Data;

/**
 * Permintaan pembuatan tagihan QRIS dinamis ke gateway (bebas provider).
 *
 * - `reference` adalah kunci referensi unik milik platform per attempt.
 * - `amount` bersumber dari `orders.grand_total` (integer Rupiah), tidak pernah dari input browser.
 *
 * @phpstan-type StoreSplit array{
 *     store_id: int,
 *     subtotal: int,
 *     shipping_fee: int,
 *     commission_amount: int,
 *     total: int
 * }
 */
final readonly class PaymentChargeRequest
{
    /**
     * @param  list<StoreSplit>  $splits
     */
    public function __construct(
        public string $reference,
        public string $orderCode,
        public int $amount,
        public int $expiresInSeconds = 900,
        public array $splits = [],
    ) {}
}

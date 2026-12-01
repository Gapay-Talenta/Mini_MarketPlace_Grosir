<?php

namespace App\Modules\Ordering\Data;

/**
 * Pengelompokan item keranjang per toko grosir (calon 1 sub-order saat checkout).
 *
 * Ongkir sub-order mengikuti aturan §4 draft:
 * total berat item available (gram -> kg, dibulatkan ke atas, minimum 1 kg) × tarif per kg toko.
 */
final readonly class CartStoreGroup
{
    /**
     * @param  list<CartLine>  $lines
     */
    public function __construct(
        public int $storeId,
        public string $storeName,
        public string $storeSlug,
        public array $lines,
        public int $subtotal,
        public int $totalWeightGram,
        public int $billableKg,
        public ?int $ratePerKg,
        public int $shippingFee,
        public bool $hasBlockingIssues,
    ) {}

    public function total(): int
    {
        return $this->subtotal + $this->shippingFee;
    }

    public function hasShippingRate(): bool
    {
        return $this->ratePerKg !== null;
    }
}

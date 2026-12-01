<?php

namespace App\Modules\Catalog\Data;

/**
 * Hasil resolusi harga grosir yang bersifat immutable untuk tampilan katalog,
 * revalidasi keranjang, dan snapshot item checkout.
 */
final readonly class ResolvedWholesalePrice
{
    public function __construct(
        public int $unitPrice,
        public string $priceType,
        public ?int $appliedMinQty,
        public string $salesUnit,
        public int $qty,
    ) {}

    public function subtotal(): int
    {
        return $this->unitPrice * $this->qty;
    }

    public function isWholesale(): bool
    {
        return $this->priceType === 'grosir';
    }

    /**
     * Snapshot harga & satuan jual untuk disimpan saat checkout (tahan edit harga retroaktif).
     *
     * @return array{
     *     unit_price: int,
     *     price_type: string,
     *     applied_min_qty: int|null,
     *     sales_unit: string,
     *     qty: int,
     *     subtotal: int
     * }
     */
    public function toSnapshot(): array
    {
        return [
            'unit_price' => $this->unitPrice,
            'price_type' => $this->priceType,
            'applied_min_qty' => $this->appliedMinQty,
            'sales_unit' => $this->salesUnit,
            'qty' => $this->qty,
            'subtotal' => $this->subtotal(),
        ];
    }
}

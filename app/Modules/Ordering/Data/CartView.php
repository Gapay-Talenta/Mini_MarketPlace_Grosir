<?php

namespace App\Modules\Ordering\Data;

/**
 * Tampilan keranjang terrevalidasi untuk satu akun pembeli login.
 *
 * subtotal dan shippingTotal hanya menjumlahkan baris yang masih valid (available),
 * sehingga item bermasalah tidak pernah ikut ditagih dan memblokir checkout via isOrderable().
 */
final readonly class CartView
{
    /**
     * @param  list<CartLine>  $lines
     * @param  list<CartStoreGroup>  $storeGroups
     */
    public function __construct(
        public array $lines,
        public array $storeGroups,
        public int $subtotal,
        public int $shippingTotal,
        public int $totalQuantity,
        public bool $hasBlockingIssues,
    ) {}

    public function grandTotal(): int
    {
        return $this->subtotal + $this->shippingTotal;
    }

    public function isEmpty(): bool
    {
        return $this->lines === [];
    }

    /**
     * Keranjang siap lanjut ke checkout: memiliki minimal 1 item dan tidak ada isu pemblokir.
     */
    public function isOrderable(): bool
    {
        return ! $this->isEmpty() && ! $this->hasBlockingIssues;
    }

    public function lineCount(): int
    {
        return count($this->lines);
    }

    public function storeCount(): int
    {
        return count($this->storeGroups);
    }
}

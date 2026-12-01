<?php

namespace App\Modules\Ordering\Data;

/**
 * Satu baris item keranjang HASIL REVALIDASI dari database.
 *
 * Harga (unitPrice, priceType, appliedMinQty, lineTotal) selalu dihitung ulang
 * melalui WholesalePriceResolver terhadap data MariaDB — bukan dari nilai tersimpan
 * di Redis. unitPriceAtAdd hanya dipakai untuk mendeteksi perubahan harga (price_changed).
 */
final readonly class CartLine
{
    /**
     * @param  list<string>  $issues  Kode isu: product_unavailable|insufficient_stock|price_changed|shipping_rate_missing
     */
    public function __construct(
        public int $productId,
        public int $storeId,
        public string $storeName,
        public string $storeSlug,
        public string $productName,
        public string $salesUnit,
        public ?string $photoUrl,
        public int $weightGram,
        public int $stock,
        public int $quantity,
        public int $unitPrice,
        public int $unitPriceAtAdd,
        public string $priceType,
        public ?int $appliedMinQty,
        public int $lineTotal,
        public int $totalWeightGram,
        public bool $available,
        public array $issues,
    ) {}

    public function priceChanged(): bool
    {
        return in_array('price_changed', $this->issues, true);
    }

    public function isWholesale(): bool
    {
        return $this->priceType === 'grosir';
    }

    public function hasIssue(string $issue): bool
    {
        return in_array($issue, $this->issues, true);
    }
}

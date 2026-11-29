<?php

namespace App\Modules\Catalog\Services;

use App\Models\Product;
use App\Models\ProductPrice;
use App\Modules\Catalog\Data\ResolvedWholesalePrice;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * Resolver harga normal + maksimal 4 tier grosir per produk.
 *
 * Aturan bisnis (§3 draft):
 * - Memilih tier grosir dengan min_qty tertinggi yang <= qty pembeli.
 * - Jika tidak ada tier yang terpenuhi, memakai harga normal.
 * - Semua nominal uang dalam integer Rupiah.
 */
final class WholesalePriceResolver
{
    /**
     * Menentukan harga satuan yang berlaku untuk produk dan jumlah pembelian tertentu.
     */
    public function resolve(Product $product, int $qty): ResolvedWholesalePrice
    {
        if ($qty < 1) {
            throw new InvalidArgumentException('Jumlah pembelian minimal 1 satuan jual.');
        }

        /** @var Collection<int, ProductPrice> $prices */
        $prices = $product->relationLoaded('prices')
            ? $product->prices
            : $product->prices()->withoutGlobalScope('tenant')->get();

        $normalPrice = $prices->firstWhere('price_type', 'normal');

        if (! $normalPrice instanceof ProductPrice) {
            throw new DomainException("Produk #{$product->id} belum memiliki harga normal.");
        }

        $matchedTier = $prices
            ->filter(fn (ProductPrice $price): bool => $price->price_type === 'grosir'
                && $price->min_qty !== null
                && $price->min_qty <= $qty)
            ->sortByDesc('min_qty')
            ->first();

        if ($matchedTier instanceof ProductPrice) {
            return new ResolvedWholesalePrice(
                unitPrice: $matchedTier->amount,
                priceType: 'grosir',
                appliedMinQty: $matchedTier->min_qty,
                salesUnit: $product->sales_unit,
                qty: $qty,
            );
        }

        return new ResolvedWholesalePrice(
            unitPrice: $normalPrice->amount,
            priceType: 'normal',
            appliedMinQty: null,
            salesUnit: $product->sales_unit,
            qty: $qty,
        );
    }

    /**
     * Memvalidasi & menormalisasi daftar tier grosir sebelum disimpan admin toko.
     *
     * @param  array<int, array{min_qty: int, amount: int}>  $tiers
     * @return list<array{min_qty: int, amount: int}>
     */
    public function normalizeAndValidateTiers(int $normalPrice, array $tiers): array
    {
        if ($normalPrice < 1) {
            throw new InvalidArgumentException('Harga normal harus lebih dari Rp 0.');
        }

        if (count($tiers) > Product::MAX_WHOLESALE_TIERS) {
            throw new InvalidArgumentException('Maksimal '.Product::MAX_WHOLESALE_TIERS.' tier harga grosir per produk.');
        }

        $seenMinQty = [];
        $normalized = [];

        foreach ($tiers as $tier) {
            $minQty = $tier['min_qty'];
            $amount = $tier['amount'];

            if ($minQty < 2) {
                throw new InvalidArgumentException('Minimal kuantitas tier grosir harus minimal 2.');
            }

            if ($amount < 1) {
                throw new InvalidArgumentException('Harga tier grosir harus lebih dari Rp 0.');
            }

            if (isset($seenMinQty[$minQty])) {
                throw new InvalidArgumentException("Duplikat min_qty ({$minQty}) tidak diperbolehkan pada tier grosir.");
            }

            $seenMinQty[$minQty] = true;
            $normalized[] = [
                'min_qty' => $minQty,
                'amount' => $amount,
            ];
        }

        usort($normalized, static fn (array $a, array $b): int => $a['min_qty'] <=> $b['min_qty']);

        return $normalized;
    }
}

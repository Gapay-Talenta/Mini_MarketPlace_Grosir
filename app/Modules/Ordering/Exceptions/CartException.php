<?php

namespace App\Modules\Ordering\Exceptions;

use RuntimeException;

/**
 * Exception domain keranjang belanja dengan pesan aman untuk ditampilkan ke pembeli.
 */
final class CartException extends RuntimeException
{
    public static function productNotOrderable(): self
    {
        return new self('Produk tidak tersedia untuk dipesan saat ini.');
    }

    public static function soldOut(): self
    {
        return new self('Stok produk telah habis.');
    }

    public static function insufficientStock(int $availableStock, string $salesUnit): self
    {
        return new self("Stok tidak mencukupi. Tersedia {$availableStock} {$salesUnit}.");
    }

    public static function invalidQuantity(): self
    {
        return new self('Jumlah pembelian minimal 1 satuan jual.');
    }

    public static function tooManyLines(int $maxLines): self
    {
        return new self("Keranjang penuh (maksimal {$maxLines} produk berbeda). Selesaikan pesanan ini terlebih dahulu.");
    }

    public static function lockTimeout(): self
    {
        return new self('Keranjang sedang diperbarui dari permintaan lain. Silakan coba lagi.');
    }
}

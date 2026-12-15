<?php

namespace App\Modules\Ordering\Exceptions;

use RuntimeException;

/**
 * Kegagalan domain saat proses checkout yang memicu rollback penuh transaksi (atomik).
 * Seluruh pesan aman ditampilkan langsung kepada pembeli tanpa membocorkan detail teknis.
 */
final class CheckoutException extends RuntimeException
{
    public static function invalidIdempotencyKey(): self
    {
        return new self('Kunci transaksi checkout tidak valid. Muat ulang halaman lalu coba lagi.');
    }

    public static function idempotencyConflict(): self
    {
        return new self('Kunci transaksi checkout sudah digunakan oleh transaksi lain. Muat ulang halaman untuk membuat transaksi baru.');
    }

    public static function emptyCart(): self
    {
        return new self('Keranjang belanja kosong. Tambahkan produk terlebih dahulu sebelum checkout.');
    }

    public static function cartNotOrderable(): self
    {
        return new self('Ada item bermasalah di keranjang. Perbarui keranjang Anda lalu coba lagi.');
    }

    public static function productUnavailable(string $productName): self
    {
        return new self("Produk \"{$productName}\" tidak lagi tersedia atau tokonya sedang nonaktif.");
    }

    public static function insufficientStock(string $productName, int $availableStock, string $salesUnit): self
    {
        return new self("Stok \"{$productName}\" tidak mencukupi (tersedia {$availableStock} {$salesUnit}). Perbarui keranjang lalu coba lagi.");
    }

    public static function shippingRateNotConfigured(string $storeName): self
    {
        return new self("Tarif ongkir untuk toko \"{$storeName}\" belum dikonfigurasi.");
    }

    public static function commissionNotConfigured(string $storeName): self
    {
        return new self("Tarif komisi aktif untuk toko \"{$storeName}\" belum tersedia.");
    }

    public static function orderNotCancellable(): self
    {
        return new self('Pesanan ini tidak dapat dibatalkan karena tidak lagi berada pada status menunggu pembayaran.');
    }
}

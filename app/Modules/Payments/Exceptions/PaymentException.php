<?php

namespace App\Modules\Payments\Exceptions;

use RuntimeException;

/**
 * Kegagalan domain pembayaran dengan pesan yang aman ditampilkan ke pembeli.
 */
final class PaymentException extends RuntimeException
{
    public static function orderNotPayable(): self
    {
        return new self('Pesanan tidak lagi dalam status menunggu pembayaran.');
    }

    public static function attemptExpired(): self
    {
        return new self('Tagihan QRIS telah melewati batas waktu pembayaran.');
    }

    public static function gatewayUnavailable(): self
    {
        return new self('Layanan pembayaran QRIS sedang mengalami gangguan. Silakan coba beberapa saat lagi.');
    }

    public static function sandboxOnly(): self
    {
        return new self('Simulasi pembayaran hanya tersedia pada mode sandbox.');
    }

    public static function invalidConfiguration(string $detail): self
    {
        return new self('Konfigurasi gateway pembayaran tidak lengkap: '.$detail);
    }
}

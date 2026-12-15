<?php

namespace App\Modules\Payments\Exceptions;

use RuntimeException;

/**
 * Menandakan gateway pembayaran sedang tidak merespons (timeout, koneksi gagal, 5xx, 429).
 * PaymentService dapat mencoba ulang panggilan secara terbatas di luar transaksi DB.
 */
final class GatewayUnavailableException extends RuntimeException {}

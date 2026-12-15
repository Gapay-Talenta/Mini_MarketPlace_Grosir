<?php

namespace App\Modules\Ordering\Exceptions;

use RuntimeException;

/**
 * Kegagalan domain ketika transisi state machine pengiriman sub-order tidak sah.
 */
final class SubOrderTransitionException extends RuntimeException
{
    public static function invalidTransition(string $from, string $to): self
    {
        return new self("Transisi status sub-order dari '{$from}' ke '{$to}' tidak diizinkan.");
    }

    public static function invalidEstimateDays(): self
    {
        return new self('Estimasi pengiriman harus antara 1 sampai 30 hari.');
    }
}

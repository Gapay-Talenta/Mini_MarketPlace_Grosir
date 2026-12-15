<?php

namespace App\Modules\Payments\Data;

use Carbon\CarbonInterface;

/**
 * Hasil pembuatan tagihan QRIS dinamis dari gateway (provider-neutral).
 */
final readonly class QrisCharge
{
    public function __construct(
        public string $providerReference,
        public string $qrPayload,
        public CarbonInterface $expiresAt,
    ) {}
}

<?php

namespace App\Modules\Payments\Data;

/**
 * Ringkasan hasil pemrosesan endpoint webhook pembayaran untuk respons HTTP.
 */
final readonly class WebhookHandleResult
{
    public function __construct(
        public string $status,
        public int $httpStatus,
    ) {}
}

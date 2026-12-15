<?php

namespace App\Modules\Payments\Data;

/**
 * Event webhook pembayaran yang telah lulus verifikasi signature & normalisasi provider.
 *
 * Nilai `status` dinormalisasi menjadi: settled | expired | failed | pending.
 */
final readonly class VerifiedWebhookEvent
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $providerEventId,
        public string $providerReference,
        public string $status,
        public int $amount,
        public array $payload,
    ) {}
}

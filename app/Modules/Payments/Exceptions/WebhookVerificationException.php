<?php

namespace App\Modules\Payments\Exceptions;

use RuntimeException;

/**
 * Kegagalan verifikasi keaslian atau struktur payload webhook pembayaran.
 */
final class WebhookVerificationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $reason,
        public readonly int $httpStatus,
    ) {
        parent::__construct($message);
    }

    public static function invalidSignature(): self
    {
        return new self('Signature webhook tidak valid.', 'invalid_signature', 401);
    }

    public static function malformedPayload(string $detail = 'Payload webhook tidak valid.'): self
    {
        return new self($detail, 'bad_request', 400);
    }
}

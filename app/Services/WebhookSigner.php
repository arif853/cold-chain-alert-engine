<?php

namespace App\Services;

final class WebhookSigner
{
    /** Signature = HMAC-SHA256 over "{timestamp}.{body}" (timestamp binds the signature to a time => replay protection). */
    public function sign(string $body, int $timestamp, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }
}

<?php

namespace App\Services\Tax;

use RuntimeException;

final class TaxIdentifierFingerprint
{
    public function make(string $identifier): string
    {
        $key = config('tax.self_tsp.identifier_hmac_key');

        if (! is_string($key) || strlen($key) < 32) {
            throw new RuntimeException(
                'Tax identifier fingerprinting is unavailable. Configure a dedicated TAX_IDENTIFIER_HMAC_KEY of at least 32 bytes.',
            );
        }

        $normalized = trim($identifier);

        if ($normalized === '') {
            throw new RuntimeException('A non-empty tax identifier is required for fingerprinting.');
        }

        return hash_hmac('sha256', $normalized, $key);
    }
}

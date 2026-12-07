<?php

namespace App\Services\Tax\Protocol;

use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use InvalidArgumentException;
use RuntimeException;

/**
 * Request and invoice signing for the historical RC_TICS.IS_V1.1 contract.
 *
 * The key provider must perform SHA256withRSA / PKCS#1 v1.5 signing externally
 * and return the signature as Base64. Private-key bytes must never enter Lenya.
 */
final class TaxMoadianV11RequestSigner
{
    public const ALGORITHM = 'SHA256WITHRSA';

    public function __construct(
        private readonly TaxCredentialKeyProvider $keyProvider,
        private readonly TaxMoadianV11Canonicalizer $canonicalizer,
    ) {}

    public function signInvoice(array $invoice, string $keyReference): string
    {
        return $this->signCanonicalText($this->canonicalizer->normalize($invoice), $keyReference);
    }

    public function signRequest(array $headers, array $body, string $keyReference): string
    {
        unset($body['signature']);

        return $this->signCanonicalText(
            $this->canonicalizer->normalize(array_merge($headers, $body)),
            $keyReference,
        );
    }

    public function signCanonicalText(string $canonicalText, string $keyReference): string
    {
        if ($canonicalText === '' || trim($keyReference) === '') {
            throw new InvalidArgumentException('A canonical message and external signing-key reference are required.');
        }

        if (! $this->keyProvider->isAvailable()) {
            throw new RuntimeException('The configured external tax signing-key provider is unavailable.');
        }

        $signature = $this->keyProvider->sign(
            $keyReference,
            self::ALGORITHM,
            $canonicalText,
        );

        if (! is_string($signature)
            || $signature === ''
            || base64_decode($signature, true) === false) {
            throw new RuntimeException('The external tax signing provider returned an invalid Base64 signature.');
        }

        return $signature;
    }
}

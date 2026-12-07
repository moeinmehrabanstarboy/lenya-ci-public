<?php

namespace App\Services\Tax;

use App\Models\TaxCredential;
use Illuminate\Auth\Access\AuthorizationException;

final class TaxCredentialCertificateValidator
{
    /**
     * Validate the certificate identity and validity against the registered
     * credential metadata. This is not CA-chain or protocol trust validation;
     * those rules must come from the verified Tax Administration contract.
     */
    public function assertMatches(TaxCredential $credential, string $pem): void
    {
        if (! extension_loaded('openssl') || $pem === '' || strlen($pem) > 65_536) {
            throw new AuthorizationException('Tax credential public certificate is unavailable or invalid.');
        }

        $certificateBlocks = preg_match_all(
            '/-----BEGIN CERTIFICATE-----[\\s\\S]+?-----END CERTIFICATE-----/',
            $pem,
        );
        $remainingPem = preg_replace(
            '/-----BEGIN CERTIFICATE-----[\\s\\S]+?-----END CERTIFICATE-----/',
            '',
            $pem,
        );

        if ($certificateBlocks !== 1
            || ! is_string($remainingPem)
            || trim($remainingPem) !== ''
            || preg_match('/-----BEGIN (?:ENCRYPTED )?(?:(?:RSA|EC) )?PRIVATE KEY-----|-----BEGIN OPENSSH PRIVATE KEY-----/i', $pem) === 1) {
            throw new AuthorizationException('Only one public X.509 certificate may be provided; private-key material is forbidden.');
        }

        $certificate = @openssl_x509_read($pem);
        if ($certificate === false) {
            throw new AuthorizationException('Tax credential public certificate is invalid.');
        }

        $parsed = @openssl_x509_parse($certificate, false);
        $fingerprint = @openssl_x509_fingerprint($certificate, 'sha256');

        $expectedFingerprint = strtolower((string) $credential->public_certificate_fingerprint);

        if (! is_array($parsed)
            || ! is_string($fingerprint)
            || preg_match('/\A[a-f0-9]{64}\z/', $expectedFingerprint) !== 1
            || ! hash_equals($expectedFingerprint, strtolower($fingerprint))) {
            throw new AuthorizationException('Tax credential certificate does not match its registered fingerprint.');
        }

        $validFrom = $parsed['validFrom_time_t'] ?? null;
        $validUntil = $parsed['validTo_time_t'] ?? null;

        if (! is_int($validFrom) || ! is_int($validUntil) || $validUntil <= $validFrom) {
            throw new AuthorizationException('Tax credential certificate validity could not be verified.');
        }

        $now = now()->getTimestamp();
        $registeredFrom = $credential->valid_from?->getTimestamp();
        $registeredUntil = $credential->valid_until?->getTimestamp();

        if ($now < $validFrom
            || $now > $validUntil
            || ($registeredFrom !== null && $registeredFrom < $validFrom)
            || ($registeredUntil !== null && $registeredUntil > $validUntil)) {
            throw new AuthorizationException('Tax credential certificate is outside its registered validity period.');
        }
    }
}

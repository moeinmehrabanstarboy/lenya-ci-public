<?php

namespace App\Services\Tax\Credentials;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Throwable;

final class TaxCertificateInspector
{
    public function inspect(string $certificatePem): TaxCertificateMetadata
    {
        $certificatePem = trim($certificatePem);

        if ($certificatePem === ''
            || strlen($certificatePem) > 1_000_000
            || ! str_contains($certificatePem, '-----BEGIN CERTIFICATE-----')) {
            throw new InvalidArgumentException('A valid PEM-encoded X.509 certificate is required.');
        }

        if (! extension_loaded('openssl')) {
            throw new InvalidArgumentException('The OpenSSL extension is required to inspect tax certificates.');
        }

        try {
            $certificate = @openssl_x509_read($certificatePem);

            if ($certificate === false) {
                throw new InvalidArgumentException('The supplied tax certificate could not be parsed.');
            }

            $parsed = openssl_x509_parse($certificate, false);
            $fingerprint = openssl_x509_fingerprint($certificate, 'sha256');

            if (! is_array($parsed)
                || ! is_string($fingerprint)
                || ! isset($parsed['validFrom_time_t'], $parsed['validTo_time_t'])) {
                throw new InvalidArgumentException('The supplied tax certificate is missing required X.509 metadata.');
            }

            $validFromTimestamp = (int) $parsed['validFrom_time_t'];
            $validUntilTimestamp = (int) $parsed['validTo_time_t'];

            if ($validFromTimestamp < 1 || $validUntilTimestamp <= $validFromTimestamp) {
                throw new InvalidArgumentException('The supplied tax certificate has an invalid validity period.');
            }

            $now = time();

            if ($validFromTimestamp > $now || $validUntilTimestamp <= $now) {
                throw new InvalidArgumentException('The supplied tax certificate is not currently valid.');
            }

            return new TaxCertificateMetadata(
                strtolower(str_replace(':', '', $fingerprint)),
                (string) ($parsed['serialNumberHex'] ?? $parsed['serialNumber'] ?? ''),
                CarbonImmutable::createFromTimestampUTC($validFromTimestamp),
                CarbonImmutable::createFromTimestampUTC($validUntilTimestamp),
            );
        } catch (InvalidArgumentException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw new InvalidArgumentException('The supplied tax certificate could not be inspected.');
        }
    }
}

<?php

namespace App\Services\Tax\Credentials;

final class UnconfiguredTaxCredentialKeyProvider implements TaxCredentialKeyProvider
{
    public function driverName(): string
    {
        return 'unconfigured';
    }

    public function isAvailable(): bool
    {
        return false;
    }

    public function assertKeyMatchesCertificate(string $keyReference, string $certificatePem): void
    {
        throw TaxCredentialProviderUnavailable::notConfigured();
    }

    public function sign(string $keyReference, string $algorithm, string $message): string
    {
        throw TaxCredentialProviderUnavailable::notConfigured();
    }
}

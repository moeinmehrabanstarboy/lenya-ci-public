<?php

namespace App\Services\Tax\Credentials;

interface TaxCredentialKeyProvider
{
    public function driverName(): string;

    public function isAvailable(): bool;

    /**
     * Verify the external signing key against the supplied public certificate.
     * Implementations must not return or expose private-key material.
     */
    public function assertKeyMatchesCertificate(string $keyReference, string $certificatePem): void;

    /**
     * Sign raw message bytes using the external key provider.
     * The selected algorithm must come from a verified protocol adapter.
     */
    public function sign(string $keyReference, string $algorithm, string $message): string;
}

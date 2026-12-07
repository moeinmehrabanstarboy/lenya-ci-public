<?php

namespace App\Services\Tax;

use App\Contracts\Tax\TaxCredentialProvider;
use App\Models\TaxCredential;
use App\Models\TaxFiscalMemory;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use RuntimeException;

final class TaxCredentialSigningService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
    ) {}

    /**
     * Delegate the signing operation to an external provider without exporting
     * private-key material into Lenya's general application code.
     *
     * The caller must pass the exact algorithm and parameters from an
     * authoritative, versioned protocol adapter.
     *
     * @param array<string, scalar|null> $parameters
     */
    public function sign(
        TaxCredential $credential,
        string $message,
        string $algorithm,
        array $parameters = [],
    ): string {
        if (trim($algorithm) === '') {
            throw new RuntimeException('A verified tax protocol signing algorithm is required.');
        }

        $provider = $this->providerFor($credential);

        return $provider->sign($credential, $message, $algorithm, $parameters);
    }

    /**
     * Read the public certificate through the configured provider.
     * The private key remains inside the provider implementation.
     */
    public function publicCertificate(TaxCredential $credential): string
    {
        return $this->providerFor($credential)->publicCertificate($credential);
    }

    private function providerFor(TaxCredential $credential): TaxCredentialProvider
    {
        $tenant = $this->currentTenant->require();

        if ((int) $credential->tenant_id !== (int) $tenant->getKey()
            || (int) $credential->workspace_id < 1
            || (int) $credential->fiscal_memory_id < 1) {
            throw new AuthorizationException('Tax credential does not belong to the active tenant.');
        }

        if ($credential->status !== 'active'
            || $credential->revoked_at !== null
            || ($credential->valid_from !== null && $credential->valid_from->isFuture())
            || ($credential->valid_until !== null && $credential->valid_until->isPast())
            || ! filled($credential->secret_reference)) {
            throw new AuthorizationException('Tax credential is not active and valid for signing.');
        }

        $memory = TaxFiscalMemory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $credential->workspace_id)
            ->whereKey($credential->fiscal_memory_id)
            ->first();

        if (! $memory) {
            throw new AuthorizationException('Tax credential fiscal-memory scope is invalid.');
        }

        $providers = config('tax.credential_providers', []);
        $providerClass = is_array($providers)
            ? ($providers[$credential->secret_provider] ?? null)
            : null;

        if (! is_string($providerClass)
            || ! class_exists($providerClass)
            || ! is_subclass_of($providerClass, TaxCredentialProvider::class)) {
            throw new RuntimeException(
                'The configured tax credential provider is unavailable; signing is disabled.',
            );
        }

        $provider = app($providerClass);

        if (! $provider instanceof TaxCredentialProvider) {
            throw new RuntimeException('The configured tax credential provider is invalid.');
        }

        return $provider;
    }
}

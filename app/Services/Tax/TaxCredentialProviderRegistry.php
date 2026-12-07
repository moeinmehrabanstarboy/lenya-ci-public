<?php

namespace App\Services\Tax;

use App\Contracts\Tax\TaxCredentialProvider;
use RuntimeException;
use Throwable;

final class TaxCredentialProviderRegistry
{
    /**
     * @return list<string>
     */
    public function configuredProviderKeys(): array
    {
        $providers = config('tax.credential_providers', []);

        if (! is_array($providers)) {
            return [];
        }

        $keys = [];

        foreach ($providers as $key => $providerClass) {
            if (is_string($key)
                && preg_match('/\A[a-z][a-z0-9._-]{1,39}\z/i', $key) === 1
                && is_string($providerClass)
                && class_exists($providerClass)
                && is_subclass_of($providerClass, TaxCredentialProvider::class)) {
                $keys[] = $key;
            }
        }

        sort($keys);

        return $keys;
    }

    public function isConfigured(string $providerKey): bool
    {
        return in_array($providerKey, $this->configuredProviderKeys(), true);
    }

    public function resolve(string $providerKey): TaxCredentialProvider
    {
        $providers = config('tax.credential_providers', []);
        $providerClass = is_array($providers) ? ($providers[$providerKey] ?? null) : null;

        if (! is_string($providerClass)
            || ! class_exists($providerClass)
            || ! is_subclass_of($providerClass, TaxCredentialProvider::class)) {
            throw new RuntimeException(
                'The configured tax credential provider is unavailable; signing is disabled.',
            );
        }

        try {
            $provider = app($providerClass);
        } catch (Throwable) {
            throw new RuntimeException(
                'The configured tax credential provider is unavailable; signing is disabled.',
            );
        }

        if (! $provider instanceof TaxCredentialProvider) {
            throw new RuntimeException('The configured tax credential provider is invalid.');
        }

        return $provider;
    }
}

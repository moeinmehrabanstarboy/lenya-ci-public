<?php

namespace App\Services\Tax;

use App\Contracts\Tax\TaxCredentialProvider;
use App\Models\TaxCredential;
use App\Models\TaxFiscalMemory;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class TaxCredentialSigningService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly TaxWorkspaceAccess $access,
        private readonly TaxCredentialCertificateValidator $certificateValidator,
    ) {}

    /**
     * Delegate signing without exporting private-key material into Lenya.
     * The persisted credential and its live public certificate are revalidated
     * for each operation. Protocol algorithm and parameters remain caller-owned
     * until the current official protocol is verified.
     *
     * @param array<string, scalar|null> $parameters
     */
    public function sign(
        TaxCredential $credential,
        User $actor,
        string $message,
        string $algorithm,
        array $parameters = [],
    ): string {
        if (trim($algorithm) === '') {
            throw new RuntimeException('A verified tax protocol signing algorithm is required.');
        }

        [$persistedCredential, $provider] = $this->resolveProvider($credential, $actor);
        $certificate = $this->readPublicCertificate($provider, $persistedCredential);
        $this->certificateValidator->assertMatches($persistedCredential, $certificate);

        try {
            $signature = $provider->sign(
                $persistedCredential,
                $message,
                $algorithm,
                $parameters,
            );
        } catch (Throwable) {
            throw new RuntimeException('The tax credential provider could not complete the signing operation.');
        }

        if ($signature === '') {
            throw new RuntimeException('The tax credential provider returned an empty signature.');
        }

        return $signature;
    }

    /**
     * Return a verified matching public certificate only. This method checks
     * identity and validity metadata, not CA trust or protocol-specific policy.
     */
    public function publicCertificate(TaxCredential $credential, User $actor): string
    {
        [$persistedCredential, $provider] = $this->resolveProvider($credential, $actor);
        $certificate = $this->readPublicCertificate($provider, $persistedCredential);
        $this->certificateValidator->assertMatches($persistedCredential, $certificate);

        return $certificate;
    }

    /**
     * @return array{TaxCredential, TaxCredentialProvider}
     */
    private function resolveProvider(TaxCredential $suppliedCredential, User $actor): array
    {
        $tenant = $this->currentTenant->require();
        $credentialId = filter_var($suppliedCredential->getKey(), FILTER_VALIDATE_INT);

        if ($credentialId === false || $credentialId < 1) {
            throw new AuthorizationException('Tax credential does not belong to the active tenant.');
        }

        // Never authorize from a mutable model object supplied by a caller.
        // Re-hydrate all security-sensitive state inside the active Tenant.
        $credential = TaxCredential::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($credentialId)
            ->first();

        if (! $credential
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

        if (! $memory
            || in_array((string) $memory->status, ['expired', 'revoked', 'inactive'], true)) {
            throw new AuthorizationException('Tax credential fiscal-memory scope is invalid.');
        }

        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($credential->workspace_id)
            ->firstOrFail();

        // Check the human actor in a short transaction. Do not hold database
        // locks open while the external HSM/KMS/Secret Manager performs work.
        DB::transaction(function () use ($workspace, $actor, $memory): void {
            $this->access->requireManage(
                $workspace,
                $actor,
                $memory->branch_id === null ? null : (int) $memory->branch_id,
                true,
            );
        });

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

        return [$credential, $provider];
    }

    private function readPublicCertificate(
        TaxCredentialProvider $provider,
        TaxCredential $credential,
    ): string {
        try {
            $certificate = $provider->publicCertificate($credential);
        } catch (Throwable) {
            throw new RuntimeException('The tax credential provider could not retrieve its public certificate.');
        }

        if ($certificate === '') {
            throw new RuntimeException('The tax credential provider returned an empty public certificate.');
        }

        return $certificate;
    }
}

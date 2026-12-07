<?php

namespace App\Services\Tax;

use App\Contracts\Tax\TaxCredentialProvider;
use App\Models\TaxCredential;
use App\Models\TaxFiscalMemory;
use App\Models\TaxpayerProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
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
        private readonly TaxCredentialProviderRegistry $providers,
        private readonly RecordAuditEvent $audit,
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
        if (! (bool) config('tax.protocol.signing_enabled', false)) {
            throw new RuntimeException(
                'Tax protocol signing is disabled until the official contract and provider adapter are verified.',
            );
        }

        if (trim($algorithm) === '') {
            throw new RuntimeException('A verified tax protocol signing algorithm is required.');
        }

        if ($message === '' || strlen($message) > 1_000_000) {
            throw new RuntimeException('The credential signing message is empty or exceeds the supported safety limit.');
        }

        [$persistedCredential, $provider, $tenant, $workspace, $memory] = $this->resolveProvider(
            $credential,
            $actor,
        );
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

        if ($signature === '' || strlen($signature) > 65_536) {
            throw new RuntimeException('The tax credential provider returned an invalid signature size.');
        }

        // Re-read the public certificate after signing. A Secret Manager key
        // rotation during the provider call must invalidate this signature.
        $certificate = $this->readPublicCertificate($provider, $persistedCredential);
        $this->certificateValidator->assertMatches($persistedCredential, $certificate);

        // Re-check the credential after the external provider call. If a
        // concurrent revocation or key rotation happened while the HSM was
        // signing, discard the signature instead of returning it to the caller.
        DB::transaction(function () use (
            $persistedCredential,
            $tenant,
            $workspace,
            $memory,
            $actor,
            $certificate,
            $message,
            $signature,
        ): void {
            $context = $this->access->requireManage(
                $workspace,
                $actor,
                $memory->branch_id === null ? null : (int) $memory->branch_id,
                true,
            );

            $lockedCredential = TaxCredential::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($persistedCredential->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedMemory = TaxFiscalMemory::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($lockedCredential->fiscal_memory_id)
                ->lockForUpdate()
                ->firstOrFail();

            $taxpayer = TaxpayerProfile::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($lockedMemory->taxpayer_profile_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedCredential->status !== 'active'
                || $lockedCredential->activated_at === null
                || $lockedCredential->activated_by === null
                || $lockedCredential->revoked_at !== null
                || ($lockedCredential->valid_from !== null && $lockedCredential->valid_from->isFuture())
                || ($lockedCredential->valid_until !== null && $lockedCredential->valid_until->isPast())
                || ! hash_equals((string) $lockedCredential->secret_provider, (string) $persistedCredential->secret_provider)
                || ! hash_equals((string) $lockedCredential->secret_reference, (string) $persistedCredential->secret_reference)
                || ! hash_equals(
                    strtolower((string) $lockedCredential->public_certificate_fingerprint),
                    strtolower((string) $persistedCredential->public_certificate_fingerprint),
                )
                || (int) $lockedCredential->fiscal_memory_id !== (int) $memory->getKey()
                || $lockedMemory->status !== 'active'
                || $lockedMemory->verified_by === null
                || $lockedMemory->verified_at === null
                || (int) $lockedMemory->taxpayer_profile_id !== (int) $memory->taxpayer_profile_id
                || (int) ($lockedMemory->branch_id ?? 0) !== (int) ($memory->branch_id ?? 0)
                || $taxpayer->status !== 'active'
                || $taxpayer->verified_by === null
                || $taxpayer->verified_at === null) {
                throw new AuthorizationException('Tax credential or its fiscal-memory scope changed during signing.');
            }

            $this->certificateValidator->assertMatches($lockedCredential, $certificate);

            // Record only metadata needed to audit key use. Never persist the
            // input, output signature, encrypted secret reference or private key.
            $this->audit->execute(
                $tenant,
                $context['workspace'],
                $actor,
                'tax.credential.signed',
                (int) $lockedCredential->getKey(),
                [
                    'fiscal_memory_id' => (int) $lockedMemory->getKey(),
                    'secret_provider' => (string) $lockedCredential->secret_provider,
                    'certificate_fingerprint' => (string) $lockedCredential->public_certificate_fingerprint,
                    'message_length' => strlen($message),
                    'signature_length' => strlen($signature),
                ],
            );
        });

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
     * @return array{TaxCredential, TaxCredentialProvider, Tenant, Workspace, TaxFiscalMemory}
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
            || $credential->activated_at === null
            || $credential->activated_by === null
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
            || $memory->status !== 'active'
            || $memory->verified_by === null
            || $memory->verified_at === null) {
            throw new AuthorizationException('Tax credential fiscal-memory scope is not verified and active.');
        }

        $taxpayer = TaxpayerProfile::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $credential->workspace_id)
            ->whereKey($memory->taxpayer_profile_id)
            ->first();

        if (! $taxpayer
            || $taxpayer->status !== 'active'
            || $taxpayer->verified_by === null
            || $taxpayer->verified_at === null) {
            throw new AuthorizationException('Taxpayer profile is not verified and active.');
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

        $provider = $this->providers->resolve((string) $credential->secret_provider);

        return [$credential, $provider, $tenant, $workspace, $memory];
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

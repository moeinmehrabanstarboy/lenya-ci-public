<?php

namespace App\Services\Tax;

use App\Models\TaxCredential;
use App\Models\TaxFiscalMemory;
use App\Models\TaxpayerProfile;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class ActivateTaxCredential
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly TaxWorkspaceAccess $access,
        private readonly TaxCredentialProviderRegistry $providers,
        private readonly TaxCredentialCertificateValidator $certificateValidator,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function execute(
        Workspace $workspace,
        User $actor,
        int $credentialId,
    ): TaxCredential {
        $preflight = DB::transaction(function () use ($workspace, $actor, $credentialId): TaxCredential {
            $tenant = $this->currentTenant->require();

            $candidate = TaxCredential::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($credentialId)
                ->firstOrFail();

            $memoryCandidate = TaxFiscalMemory::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($candidate->fiscal_memory_id)
                ->firstOrFail();

            $context = $this->access->requireManage(
                $workspace,
                $actor,
                $memoryCandidate->branch_id === null ? null : (int) $memoryCandidate->branch_id,
                true,
            );

            $credential = TaxCredential::query()
                ->where('tenant_id', $context['tenant']->getKey())
                ->where('workspace_id', $context['workspace']->getKey())
                ->whereKey($credentialId)
                ->lockForUpdate()
                ->firstOrFail();

            $memory = TaxFiscalMemory::query()
                ->where('tenant_id', $context['tenant']->getKey())
                ->where('workspace_id', $context['workspace']->getKey())
                ->whereKey($credential->fiscal_memory_id)
                ->lockForUpdate()
                ->firstOrFail();

            $taxpayer = TaxpayerProfile::query()
                ->where('tenant_id', $context['tenant']->getKey())
                ->where('workspace_id', $context['workspace']->getKey())
                ->whereKey($memory->taxpayer_profile_id)
                ->firstOrFail();

            if ($credential->status === 'active') {
                if (! $this->hasRecordedActivation($credential)
                    || ! $this->hasVerifiedRegistryState($memory, $taxpayer)) {
                    throw ValidationException::withMessages([
                        'credential' => 'اعتبارنامه فعال فاقد سابقه کامل تأیید مالک یا والدهای تأییدشده است؛ استفاده از آن متوقف شد.',
                    ]);
                }

                return $credential;
            }

            if ($credential->status !== 'draft'
                || $credential->revoked_at !== null
                || ! filled($credential->secret_reference)
                || ! filled($credential->public_certificate_fingerprint)) {
                throw ValidationException::withMessages([
                    'credential' => 'اعتبارنامه پیش‌نویس باید دارای ارجاع Secret Manager و اثر انگشت گواهی باشد.',
                ]);
            }

            if ($memory->status !== 'active'
                || $memory->verified_by === null
                || $memory->verified_at === null
                || $taxpayer->status !== 'active'
                || $taxpayer->verified_by === null
                || $taxpayer->verified_at === null) {
                throw ValidationException::withMessages([
                    'credential' => 'پیش از فعال‌سازی اعتبارنامه، مؤدی و حافظه مالیاتی باید تأیید داخلی شده باشند.',
                ]);
            }

            return $credential;
        });

        if ($preflight->status === 'active') {
            return $preflight;
        }

        try {
            $provider = $this->providers->resolve((string) $preflight->secret_provider);
        } catch (RuntimeException) {
            throw ValidationException::withMessages([
                'credential' => 'ارائه‌دهنده Secret Manager برای این اعتبارنامه هنوز پیکربندی نشده است.',
            ]);
        }

        try {
            $certificate = $provider->publicCertificate($preflight);
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'credential' => 'دریافت گواهی عمومی از Secret Manager ناموفق بود؛ اعتبارنامه فعال نشد.',
            ]);
        }

        $this->certificateValidator->assertMatches($preflight, $certificate);

        return DB::transaction(function () use (
            $workspace,
            $actor,
            $credentialId,
            $preflight,
            $certificate,
        ): TaxCredential {
            $tenant = $this->currentTenant->require();

            $candidate = TaxCredential::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($credentialId)
                ->firstOrFail();

            $memoryCandidate = TaxFiscalMemory::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($candidate->fiscal_memory_id)
                ->firstOrFail();

            $context = $this->access->requireManage(
                $workspace,
                $actor,
                $memoryCandidate->branch_id === null ? null : (int) $memoryCandidate->branch_id,
                true,
            );

            $credential = TaxCredential::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $context['workspace']->getKey())
                ->whereKey($credentialId)
                ->lockForUpdate()
                ->firstOrFail();

            $memory = TaxFiscalMemory::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $context['workspace']->getKey())
                ->whereKey($credential->fiscal_memory_id)
                ->lockForUpdate()
                ->firstOrFail();

            $taxpayer = TaxpayerProfile::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $context['workspace']->getKey())
                ->whereKey($memory->taxpayer_profile_id)
                ->firstOrFail();

            if ($credential->status === 'active') {
                if (! $this->hasRecordedActivation($credential)
                    || ! $this->hasVerifiedRegistryState($memory, $taxpayer)
                    || ! $this->matchesPreflightReference($credential, $preflight)) {
                    throw ValidationException::withMessages([
                        'credential' => 'اعتبارنامه یا سابقه تأیید آن هنگام بررسی تغییر کرده است؛ فعال‌سازی دوباره لازم است.',
                    ]);
                }

                return $credential;
            }

            if ($credential->status !== 'draft'
                || $credential->revoked_at !== null
                || ! $this->hasVerifiedRegistryState($memory, $taxpayer)
                || ! filled($credential->secret_reference)
                || ! filled($credential->public_certificate_fingerprint)
                || ! $this->matchesPreflightReference($credential, $preflight)) {
                throw ValidationException::withMessages([
                    'credential' => 'اطلاعات یا وضعیت اعتبارنامه هنگام بررسی تغییر کرده است؛ فعال‌سازی دوباره انجام دهید.',
                ]);
            }

            $this->certificateValidator->assertMatches($credential, $certificate);

            $credential->forceFill([
                'status' => 'active',
                'activated_at' => now(),
                'activated_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ])->save();

            $this->audit->execute(
                $tenant,
                $context['workspace'],
                $actor,
                'tax.credential.activated',
                (int) $credential->getKey(),
                [
                    'fiscal_memory_id' => (int) $memory->getKey(),
                    'secret_provider' => (string) $credential->secret_provider,
                    'certificate_fingerprint' => strtolower((string) $credential->public_certificate_fingerprint),
                    'status' => 'active',
                    'activation_method' => 'provider_certificate_verified',
                ],
            );

            return $credential->refresh();
        });
    }

    private function hasRecordedActivation(TaxCredential $credential): bool
    {
        return $credential->status === 'active'
            && $credential->activated_at !== null
            && $credential->activated_by !== null
            && $credential->revoked_at === null;
    }

    private function hasVerifiedRegistryState(
        TaxFiscalMemory $memory,
        TaxpayerProfile $taxpayer,
    ): bool {
        return $memory->status === 'active'
            && $memory->verified_by !== null
            && $memory->verified_at !== null
            && $taxpayer->status === 'active'
            && $taxpayer->verified_by !== null
            && $taxpayer->verified_at !== null;
    }

    private function matchesPreflightReference(
        TaxCredential $credential,
        TaxCredential $preflight,
    ): bool {
        return (int) $credential->fiscal_memory_id === (int) $preflight->fiscal_memory_id
            && hash_equals((string) $credential->secret_provider, (string) $preflight->secret_provider)
            && hash_equals((string) $credential->secret_reference, (string) $preflight->secret_reference)
            && $credential->valid_from?->getTimestamp() === $preflight->valid_from?->getTimestamp()
            && $credential->valid_until?->getTimestamp() === $preflight->valid_until?->getTimestamp()
            && hash_equals(
                strtolower((string) $credential->public_certificate_fingerprint),
                strtolower((string) $preflight->public_certificate_fingerprint),
            );
    }

}

<?php

namespace App\Services\Tax;

use App\Models\TaxCredential;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Tax\Credentials\TaxCertificateInspector;
use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use App\Services\Tax\Credentials\TaxCredentialProviderUnavailable;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RegisterTaxCredential
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
        private readonly TaxCredentialKeyProvider $keyProvider,
        private readonly TaxCertificateInspector $certificateInspector,
    ) {}

    public function execute(
        Workspace $workspace,
        User $actor,
        int $taxFiscalMemoryId,
        string $keyReference,
        string $certificatePem,
    ): int {
        $keyReference = trim($keyReference);

        if ($keyReference === ''
            || mb_strlen($keyReference) > 2048
            || preg_match('/^[A-Za-z][A-Za-z0-9+.-]{0,31}:[^\s]{1,2000}$/', $keyReference) !== 1) {
            throw ValidationException::withMessages([
                'key_reference' => 'یک URI ارجاع به کلید در زیرساخت امن وارد کنید؛ محتوای کلید خصوصی پذیرفته نمی‌شود.',
            ]);
        }

        if (strlen($certificatePem) > 1_000_000
            || str_contains($certificatePem, 'PRIVATE KEY-----')) {
            throw ValidationException::withMessages([
                'certificate_pem' => 'فقط گواهی عمومی PEM مجاز است؛ کلید خصوصی را وارد نکنید.',
            ]);
        }

        $tenant = $this->currentTenant->require();

        // Authorize before making any external key-provider call.
        $authorizedWorkspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->firstOrFail();

        abort_unless($authorizedWorkspace->isBusiness() && ! $authorizedWorkspace->isArchived(), 404);
        $this->authorization->assertCanManage(
            $authorizedWorkspace,
            $tenant,
            $actor,
            true,
            'tax_invoices.manage',
        );
        $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $authorizedWorkspace);

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $authorizedWorkspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);

        abort_unless($membership, 403);
        $role = (string) $membership->role;
        $this->permissions->assert($role, 'tax_invoices.manage', (int) $authorizedWorkspace->getKey());

        $authorizedMemory = DB::table('tax_fiscal_memories as memories')
            ->join('tax_invoice_profiles as profiles', function ($join): void {
                $join->on('profiles.id', '=', 'memories.tax_profile_id')
                    ->on('profiles.tenant_id', '=', 'memories.tenant_id')
                    ->on('profiles.workspace_id', '=', 'memories.workspace_id');
            })
            ->where('memories.tenant_id', $tenant->getKey())
            ->where('memories.workspace_id', $authorizedWorkspace->getKey())
            ->where('memories.id', $taxFiscalMemoryId)
            ->first(['memories.id', 'memories.status', 'profiles.branch_id']);

        abort_unless($authorizedMemory, 404);

        if ($authorizedMemory->status !== 'verified') {
            throw ValidationException::withMessages([
                'key_reference' => 'حافظه مالیاتی باید پیش از ثبت اعتبارنامه در Lenya تأیید داخلی شده باشد.',
            ]);
        }
        $authorizedBranchId = $authorizedMemory->branch_id === null ? null : (int) $authorizedMemory->branch_id;

        if (! in_array($role, ['owner', 'admin'], true)) {
            $hasBranchAccess = $authorizedBranchId !== null && DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $authorizedWorkspace->getKey())
                ->where('branch_id', $authorizedBranchId)
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->exists();

            abort_unless($hasBranchAccess, 403);
        }

        if (! $this->keyProvider->isAvailable()) {
            throw TaxCredentialProviderUnavailable::notConfigured();
        }

        $metadata = $this->certificateInspector->inspect($certificatePem);
        $this->keyProvider->assertKeyMatchesCertificate($keyReference, trim($certificatePem));

        return DB::transaction(function () use (
            $workspace,
            $actor,
            $taxFiscalMemoryId,
            $keyReference,
            $certificatePem,
            $metadata,
            $tenant,
        ): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);
            $this->authorization->assertCanManage(
                $lockedWorkspace,
                $tenant,
                $actor,
                true,
                'tax_invoices.manage',
            );
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $lockedWorkspace);

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first(['role']);

            abort_unless($membership, 403);
            $role = (string) $membership->role;
            $this->permissions->assert($role, 'tax_invoices.manage', (int) $lockedWorkspace->getKey());

            $memory = DB::table('tax_fiscal_memories as memories')
                ->join('tax_invoice_profiles as profiles', function ($join): void {
                    $join->on('profiles.id', '=', 'memories.tax_profile_id')
                        ->on('profiles.tenant_id', '=', 'memories.tenant_id')
                        ->on('profiles.workspace_id', '=', 'memories.workspace_id');
                })
                ->where('memories.tenant_id', $tenant->getKey())
                ->where('memories.workspace_id', $lockedWorkspace->getKey())
                ->where('memories.id', $taxFiscalMemoryId)
                ->lockForUpdate()
                ->first(['memories.id', 'memories.status', 'profiles.branch_id']);

            abort_unless($memory, 404);

            if ($memory->status !== 'verified') {
                throw ValidationException::withMessages([
                    'key_reference' => 'حافظه مالیاتی دیگر در وضعیت تأیید داخلی نیست؛ ثبت اعتبارنامه متوقف شد.',
                ]);
            }
            $branchId = $memory->branch_id === null ? null : (int) $memory->branch_id;

            if (! in_array($role, ['owner', 'admin'], true)) {
                $hasBranchAccess = $branchId !== null && DB::table('branch_memberships')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('branch_id', $branchId)
                    ->where('user_id', $actor->getKey())
                    ->where('status', 'active')
                    ->exists();

                abort_unless($hasBranchAccess, 403);
            }

            $version = ((int) DB::table('tax_credentials')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('tax_fiscal_memory_id', $taxFiscalMemoryId)
                ->max('version')) + 1;

            $credential = TaxCredential::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'tax_fiscal_memory_id' => $taxFiscalMemoryId,
                'version' => $version,
                'provider_key' => $this->keyProvider->driverName(),
                'key_reference' => $keyReference,
                'certificate_pem' => trim($certificatePem),
                'certificate_fingerprint' => $metadata->fingerprint,
                'certificate_serial' => $metadata->serialNumber,
                'certificate_valid_from' => $metadata->validFrom,
                'certificate_valid_until' => $metadata->validUntil,
                'status' => 'pending_review',
                'created_by' => $actor->getKey(),
            ]);

            DB::table('tax_credential_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'tax_credential_id' => $credential->getKey(),
                'event_key' => 'registered',
                'summary' => 'گواهی بررسی شد و ارجاع کلید خارجی ثبت شد؛ فعال‌سازی نیازمند بررسی مدیریتی است.',
                'actor_user_id' => $actor->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
            ]);

            return (int) $credential->getKey();
        });
    }
}

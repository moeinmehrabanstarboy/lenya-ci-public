<?php

namespace App\Services\Tax;

use App\Models\TaxFiscalMemory;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateTaxFiscalMemory
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
        private readonly TaxIdentifierFingerprint $fingerprints,
    ) {}

    public function execute(
        Workspace $workspace,
        User $actor,
        int $taxProfileId,
        string $label,
        string $fiscalMemoryIdentifier,
    ): int {
        $label = trim($label);
        $fiscalMemoryIdentifier = trim($fiscalMemoryIdentifier);

        if ($taxProfileId < 1
            || $label === ''
            || mb_strlen($label) > 100
            || $fiscalMemoryIdentifier === ''
            || mb_strlen($fiscalMemoryIdentifier) > 128) {
            throw ValidationException::withMessages([
                'fiscal_memory' => 'عنوان یا شناسه حافظه مالیاتی معتبر نیست.',
            ]);
        }

        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $workspace,
            $actor,
            $taxProfileId,
            $label,
            $fiscalMemoryIdentifier,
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

            $profile = DB::table('tax_invoice_profiles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $taxProfileId)
                ->lockForUpdate()
                ->first(['id', 'branch_id', 'environment']);

            abort_unless($profile, 404);

            $branchId = $profile->branch_id === null ? null : (int) $profile->branch_id;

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

            $fingerprint = $this->fingerprints->make(
                $fiscalMemoryIdentifier,
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
            );

            $duplicate = DB::table('tax_fiscal_memories')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('identifier_fingerprint', $fingerprint)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'fiscal_memory_identifier' => 'این شناسه حافظه مالیاتی قبلاً در همین فضای کاری ثبت شده است.',
                ]);
            }

            $memory = TaxFiscalMemory::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'tax_profile_id' => $taxProfileId,
                'label' => $label,
                'fiscal_memory_identifier' => $fiscalMemoryIdentifier,
                'identifier_fingerprint' => $fingerprint,
                'environment' => (string) $profile->environment,
                'status' => 'draft',
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);

            DB::table('tax_fiscal_memory_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'tax_fiscal_memory_id' => $memory->getKey(),
                'event_key' => 'created',
                'from_status' => null,
                'to_status' => 'draft',
                'summary' => 'حافظه مالیاتی در وضعیت پیش‌نویس ثبت شد.',
                'actor_user_id' => $actor->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
            ]);

            return (int) $memory->getKey();
        });
    }
}

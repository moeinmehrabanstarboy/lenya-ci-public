<?php

namespace App\Services\Tax;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DisableTaxCredential
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
    ) {}

    /**
     * Disable a credential for future Lenya use. This does not revoke a
     * certificate or change its registration status at the Tax Administration.
     */
    public function execute(
        Workspace $workspace,
        User $actor,
        int $taxFiscalMemoryId,
        int $taxCredentialId,
    ): int {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $workspace,
            $actor,
            $taxFiscalMemoryId,
            $taxCredentialId,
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
                ->first(['memories.id', 'profiles.branch_id']);

            abort_unless($memory, 404);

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

            $credential = DB::table('tax_credentials')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('tax_fiscal_memory_id', $taxFiscalMemoryId)
                ->where('id', $taxCredentialId)
                ->lockForUpdate()
                ->first(['id', 'status']);

            abort_unless($credential, 404);

            if ((string) $credential->status === 'disabled') {
                throw ValidationException::withMessages([
                    'credential' => 'این اعتبارنامه قبلاً در Lenya غیرفعال شده است.',
                ]);
            }

            DB::table('tax_credentials')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('tax_fiscal_memory_id', $taxFiscalMemoryId)
                ->where('id', $taxCredentialId)
                ->update([
                    'status' => 'disabled',
                    'updated_at' => now(),
                ]);

            DB::table('tax_credential_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'tax_credential_id' => $taxCredentialId,
                'event_key' => 'disabled_local',
                'summary' => 'اعتبارنامه فقط برای استفاده بعدی در Lenya غیرفعال شد؛ وضعیت گواهی در سامانه مرجع تغییر نکرد.',
                'actor_user_id' => $actor->getKey(),
                'occurred_at' => now(),
                'created_at' => now(),
            ]);

            return $taxCredentialId;
        });
    }
}

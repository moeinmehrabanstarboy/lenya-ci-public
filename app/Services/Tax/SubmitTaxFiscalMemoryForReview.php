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

final class SubmitTaxFiscalMemoryForReview
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
    ) {}

    public function execute(Workspace $workspace, User $actor, int $memoryId): void
    {
        $tenant = $this->currentTenant->require();

        DB::transaction(function () use ($workspace, $actor, $memoryId, $tenant): void {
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
                ->where('memories.id', $memoryId)
                ->lockForUpdate()
                ->first([
                    'memories.status',
                    'profiles.branch_id',
                    'profiles.status as profile_status',
                ]);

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

            if ($memory->status !== 'draft') {
                throw ValidationException::withMessages([
                    'memory' => 'فقط حافظه پیش‌نویس قابل ارسال برای بررسی داخلی است.',
                ]);
            }

            if ($memory->profile_status !== 'ready_for_sandbox') {
                throw ValidationException::withMessages([
                    'memory' => 'پروفایل مؤدی باید پیش از بررسی حافظه، تأیید داخلی شده باشد.',
                ]);
            }

            $now = now();

            DB::table('tax_fiscal_memories')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $memoryId)
                ->update([
                    'status' => 'pending_review',
                    'updated_by' => $actor->getKey(),
                    'updated_at' => $now,
                ]);

            DB::table('tax_fiscal_memory_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'tax_fiscal_memory_id' => $memoryId,
                'event_key' => 'submitted',
                'from_status' => 'draft',
                'to_status' => 'pending_review',
                'summary' => 'حافظه برای بررسی داخلی در Lenya ارسال شد؛ این اقدام تأیید سازمان امور مالیاتی نیست.',
                'actor_user_id' => $actor->getKey(),
                'occurred_at' => $now,
                'created_at' => $now,
            ]);
        });
    }
}

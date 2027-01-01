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

final class ApproveTaxFiscalMemory
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
    ) {}

    public function execute(Workspace $workspace, User $reviewer, int $memoryId): void
    {
        $tenant = $this->currentTenant->require();

        DB::transaction(function () use ($workspace, $reviewer, $memoryId, $tenant): void {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);
            $this->authorization->assertCanManage(
                $lockedWorkspace,
                $tenant,
                $reviewer,
                true,
                'tax_invoices.manage',
            );
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $lockedWorkspace);

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $reviewer->getKey())
                ->where('status', 'active')
                ->first(['role']);

            abort_unless($membership, 403);
            $role = (string) $membership->role;
            $this->permissions->assert($role, 'tax_invoices.manage', (int) $lockedWorkspace->getKey());

            abort_unless(in_array($role, ['owner', 'admin'], true), 403);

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
                    'profiles.status as profile_status',
                ]);

            abort_unless($memory, 404);

            if ($memory->status !== 'pending_review') {
                throw ValidationException::withMessages([
                    'memory' => 'فقط حافظه در انتظار بررسی داخلی قابل تأیید است.',
                ]);
            }

            if ($memory->profile_status !== 'ready_for_sandbox') {
                throw ValidationException::withMessages([
                    'memory' => 'وضعیت پروفایل مؤدی برای تأیید حافظه معتبر نیست.',
                ]);
            }

            $submission = DB::table('tax_fiscal_memory_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('tax_fiscal_memory_id', $memoryId)
                ->where('event_key', 'submitted')
                ->orderByDesc('id')
                ->first(['actor_user_id']);

            if (! $submission || (int) $submission->actor_user_id === (int) $reviewer->getKey()) {
                throw ValidationException::withMessages([
                    'memory' => 'تأییدکننده باید با ارسال‌کننده حافظه متفاوت باشد.',
                ]);
            }

            $now = now();

            DB::table('tax_fiscal_memories')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $memoryId)
                ->update([
                    'status' => 'verified',
                    'updated_by' => $reviewer->getKey(),
                    'updated_at' => $now,
                ]);

            DB::table('tax_fiscal_memory_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'tax_fiscal_memory_id' => $memoryId,
                'event_key' => 'approved_internal',
                'from_status' => 'pending_review',
                'to_status' => 'verified',
                'summary' => 'حافظه در Lenya توسط فردی مستقل تأیید داخلی شد؛ این تأییدیه سازمان امور مالیاتی نیست.',
                'actor_user_id' => $reviewer->getKey(),
                'occurred_at' => $now,
                'created_at' => $now,
            ]);
        });
    }
}

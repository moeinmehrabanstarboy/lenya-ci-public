<?php

namespace App\Services\Workspaces;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RestoreBusinessWorkspace
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly EntitlementService $entitlements,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function execute(Workspace $workspace, User $actor): void
    {
        $tenant = $this->currentTenant->require();

        DB::transaction(function () use ($workspace, $tenant, $actor): void {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedWorkspace->isBusiness(), 404);

            // Restore is deliberately available only to an enabled owner
            // with active Tenant and Workspace membership. It cannot rely on
            // SetCurrentTenant alone because a stale session may still carry an
            // inactive Tenant membership.
            $lockedActor = User::query()
                ->whereKey($actor->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedActor->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot restore a Workspace.');
            }

            $tenantMembership = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $lockedActor->getKey())
                ->lockForUpdate()
                ->first();

            if (! $tenantMembership || $tenantMembership->status !== 'active') {
                throw new AuthorizationException('An active Tenant membership is required to restore a Workspace.');
            }

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $lockedActor->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless(
                $membership
                && $membership->role === 'owner'
                && $membership->status === 'active',
                403,
            );

            if (! $lockedWorkspace->isArchived()) {
                throw ValidationException::withMessages([
                    'workspace' => 'این فضای کاری در حال حاضر بایگانی نیست.',
                ]);
            }

            // Archived workspaces keep consuming quota. This prevents archive
            // from being used to bypass a plan limit before restoration.
            $writableWorkspaceIds = $this->entitlements->writableBusinessWorkspaceIds($tenant, true);

            if (! $writableWorkspaceIds->contains((int) $lockedWorkspace->getKey())) {
                throw ValidationException::withMessages([
                    'plan' => 'بازیابی این فضای کاری با سهمیه پلن فعلی امکان‌پذیر نیست؛ پلن را ارتقا دهید.',
                ]);
            }

            $lockedWorkspace->forceFill(['archived_at' => null])->save();

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $lockedActor,
                'workspace.restored',
                (int) $lockedWorkspace->getKey(),
            );
        });
    }
}

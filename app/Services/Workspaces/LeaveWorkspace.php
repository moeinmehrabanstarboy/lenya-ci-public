<?php

namespace App\Services\Workspaces;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveWorkspace
{
    public function __construct(
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function execute(Workspace $workspace, Tenant $tenant, User $user): void
    {
        DB::transaction(function () use ($workspace, $tenant, $user): void {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedWorkspace->isBusiness()) {
                throw ValidationException::withMessages([
                    'workspace' => 'از فضای شخصی امکان خروج وجود ندارد.',
                ]);
            }

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless($membership, 404);

            if ($membership->role === 'owner') {
                throw ValidationException::withMessages([
                    'member' => 'مالک نمی‌تواند از فضای کاری خارج شود؛ ابتدا مالکیت را به عضو فعال دیگری منتقل کنید.',
                ]);
            }

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $user,
                'workspace.member.removed',
                (int) $user->getKey(),
                [
                    'role' => $membership->role,
                    'status' => $membership->status,
                ],
            );

            DB::table('workspace_user')
                ->where('id', $membership->id)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $user->getKey())
                ->delete();
        });
    }
}

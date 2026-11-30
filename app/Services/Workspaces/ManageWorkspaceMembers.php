<?php

namespace App\Services\Workspaces;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageWorkspaceMembers
{
    public function __construct(
        private readonly WorkspaceAuthorization $authorization
    ) {
    }

    public function add(Workspace $workspace, Tenant $tenant, User $actor, string $email, string $role): void
    {
        $this->authorization->assertCanManage($workspace, $tenant, $actor);

        $member = $tenant->users()
            ->where('users.email', $email)
            ->first();

        if (! $member) {
            throw ValidationException::withMessages([
                'email' => 'این کاربر عضو فضای حساب فعال نیست.',
            ]);
        }

        if ($workspace->users()->whereKey($member->id)->wherePivot('tenant_id', $tenant->id)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'این کاربر از قبل عضو این فضای کاری است.',
            ]);
        }

        $workspace->users()->attach($member->id, [
            'tenant_id' => $tenant->id,
            'role' => $role,
            'status' => 'active',
        ]);
    }

    public function update(Workspace $workspace, Tenant $tenant, User $actor, User $member, string $role, string $status): void
    {
        $this->authorization->assertCanManage($workspace, $tenant, $actor);
        $membership = $this->membership($workspace, $tenant, $member);

        abort_unless($membership, 404);

        if ($membership->role === 'owner') {
            throw ValidationException::withMessages([
                'role' => 'نقش و وضعیت مالک فضای کاری قابل تغییر نیست.',
            ]);
        }

        DB::table('workspace_user')
            ->where('id', $membership->id)
            ->update([
                'role' => $role,
                'status' => $status,
                'updated_at' => now(),
            ]);
    }

    public function remove(Workspace $workspace, Tenant $tenant, User $actor, User $member): void
    {
        $this->authorization->assertCanManage($workspace, $tenant, $actor);
        $membership = $this->membership($workspace, $tenant, $member);

        abort_unless($membership, 404);

        if ($membership->role === 'owner') {
            throw ValidationException::withMessages([
                'member' => 'مالک فضای کاری قابل حذف نیست.',
            ]);
        }

        DB::table('workspace_user')->where('id', $membership->id)->delete();
    }

    private function membership(Workspace $workspace, Tenant $tenant, User $member): ?object
    {
        return DB::table('workspace_user')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $member->id)
            ->first();
    }
}

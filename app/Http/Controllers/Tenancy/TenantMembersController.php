<?php

namespace App\Http\Controllers\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\ManageTenantMembers;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class TenantMembersController
{
    public function index(Request $request, CurrentTenant $currentTenant): Response
    {
        $tenant = $currentTenant->require();
        $actor = $request->user();

        $actorMembership = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first();

        abort_unless($actorMembership && $actorMembership->role === 'owner', 403);

        $members = DB::table('tenant_user')
            ->join('users', 'users.id', '=', 'tenant_user.user_id')
            ->where('tenant_user.tenant_id', $tenant->getKey())
            ->select([
                'users.id',
                'users.name',
                'users.email',
                'users.disabled_at',
                'tenant_user.role',
                'tenant_user.status',
                'tenant_user.created_at as joined_at',
            ])
            ->selectSub(
                DB::table('workspace_user')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('workspace_user.tenant_id', 'tenant_user.tenant_id')
                    ->whereColumn('workspace_user.user_id', 'tenant_user.user_id')
                    ->where('workspace_user.status', 'active'),
                'active_workspace_count',
            )
            ->selectSub(
                DB::table('workspace_user')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('workspace_user.tenant_id', 'tenant_user.tenant_id')
                    ->whereColumn('workspace_user.user_id', 'tenant_user.user_id')
                    ->where('workspace_user.status', 'inactive'),
                'inactive_workspace_count',
            )
            ->orderByRaw("CASE WHEN tenant_user.role = 'owner' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN tenant_user.status = 'active' THEN 0 ELSE 1 END")
            ->orderBy('users.name')
            ->get()
            ->map(static function (object $member) use ($actor): array {
                $isOwner = $member->role === 'owner';
                $isCurrentUser = (int) $member->id === (int) $actor->getKey();
                $accountDisabled = $member->disabled_at !== null;

                return [
                    'id' => (int) $member->id,
                    'name' => (string) $member->name,
                    'email' => (string) $member->email,
                    'role' => (string) $member->role,
                    'status' => (string) $member->status,
                    'joinedAt' => $member->joined_at,
                    'accountDisabled' => $accountDisabled,
                    'activeWorkspaceCount' => (int) $member->active_workspace_count,
                    'inactiveWorkspaceCount' => (int) $member->inactive_workspace_count,
                    'isCurrentUser' => $isCurrentUser,
                    'isOwner' => $isOwner,
                    'canSuspend' => ! $isOwner
                        && ! $isCurrentUser
                        && ! $accountDisabled
                        && $member->status === 'active',
                    'canReactivate' => ! $isOwner
                        && ! $isCurrentUser
                        && ! $accountDisabled
                        && $member->status === 'inactive',
                ];
            });

        return Inertia::render('tenancy/members/index', [
            'tenant' => [
                'id' => (int) $tenant->getKey(),
                'name' => (string) $tenant->name,
            ],
            'members' => $members,
            'locale' => $request->user()->locale ?? $request->session()->get('locale'),
        ]);
    }

    public function updateStatus(
        Request $request,
        User $user,
        ManageTenantMembers $members,
    ): RedirectResponse {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:active,inactive'],
        ]);

        $members->updateStatus(
            $request->user(),
            $user,
            $validated['status'],
        );

        return back()->with(
            'status',
            $validated['status'] === 'active'
                ? 'tenant-member-reactivated'
                : 'tenant-member-suspended',
        );
    }
}

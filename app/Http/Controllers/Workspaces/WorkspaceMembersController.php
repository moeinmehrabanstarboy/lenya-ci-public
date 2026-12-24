<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Models\WorkspaceOwnershipTransfer;
use App\Services\Audit\ListWorkspaceAuditEvents;
use App\Services\Invitations\CreateWorkspaceInvitation;
use App\Services\Invitations\RevokeWorkspaceInvitation;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Workspaces\LeaveWorkspace;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Services\Workspaces\ManageWorkspacePermissionDefinitions;
use App\Services\Workspaces\ManageWorkspaceRoles;
use App\Services\Workspaces\TransferWorkspaceOwnership;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspacePermissionCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class WorkspaceMembersController extends Controller
{
    public function index(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        WorkspaceAuthorization $authorization,
        WorkspacePermission $permissions,
        ListWorkspaceAuditEvents $auditEvents,
        EntitlementService $entitlements,
        WorkspacePermissionCatalog $permissionCatalog,
    ): Response {
        $tenant = $currentTenant->require();
        $authorization->assertCanManage($workspace, $tenant, $request->user(), false, 'members.view');
        $actorMembership = $workspace->users()
            ->whereKey($request->user()->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->firstOrFail();
        $actorRole = $actorMembership->pivot->role;
        $isReadOnly = ! $entitlements->writableBusinessWorkspaceIds($tenant)
            ->contains((int) $workspace->getKey());
        $canManageMembers = $permissions->allows($actorRole, 'members.manage', (int) $workspace->getKey());
        $canManageRoles = in_array($actorRole, ['owner', 'admin'], true);
        $assignablePermissions = $permissionCatalog->assignableKeysForWorkspace(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        );
        $customRoles = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->orderBy('name')
            ->get(['role_key', 'name', 'permissions'])
            ->map(function (object $role) use ($assignablePermissions): array {
                $decodedPermissions = is_string($role->permissions)
                    ? json_decode($role->permissions, true)
                    : $role->permissions;

                return [
                    'key' => $role->role_key,
                    'name' => $role->name,
                    'permissions' => is_array($decodedPermissions)
                        ? array_values(array_filter(
                            $decodedPermissions,
                            static fn (mixed $permission): bool => is_string($permission)
                                && in_array($permission, $assignablePermissions, true),
                        ))
                        : [],
                ];
            })
            ->values()
            ->all();

        $permissionDefinitions = DB::table('workspace_permission_definitions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->orderBy('name')
            ->get(['id', 'code', 'permission_key', 'name', 'description'])
            ->map(static fn (object $definition): array => [
                'id' => (int) $definition->id,
                'code' => (string) $definition->code,
                'permissionKey' => (string) $definition->permission_key,
                'name' => (string) $definition->name,
                'description' => $definition->description,
            ])
            ->all();

        $rolePermissions = [
            'owner' => $permissions->permissionsFor('owner', (int) $workspace->getKey()),
            'admin' => $permissions->permissionsFor('admin', (int) $workspace->getKey()),
            'manager' => $permissions->permissionsFor('manager'),
            'member' => $permissions->permissionsFor('member'),
        ];

        foreach ($customRoles as $customRole) {
            $rolePermissions[$customRole['key']] = $customRole['permissions'];
        }

        $actorId = (int) $request->user()->getKey();

        return Inertia::render('workspaces/members/index', [
            'workspace' => $workspace->only(['id', 'name']),
            'memberQuota' => $entitlements->workspaceMemberQuota($tenant, $workspace),
            'customRoles' => $customRoles,
            'permissionGroups' => $permissionCatalog->groupsForWorkspace(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
            ),
            'permissionDefinitions' => $permissionDefinitions,
            'canManagePermissionDefinitions' => $canManageRoles && ! $isReadOnly,
            'canManageMembers' => $canManageMembers,
            'canInviteMembers' => $canManageMembers && ! $isReadOnly,
            'isReadOnly' => $isReadOnly,
            'canManageRoles' => $canManageRoles,
            'canCreateRoles' => $canManageRoles && ! $isReadOnly,
            'canGrantAdmin' => $actorRole === 'owner',
            'canTransferOwnership' => $actorRole === 'owner' && ! $isReadOnly,
            'canCancelOwnershipTransfers' => $actorRole === 'owner',
            'members' => $workspace->users()
                ->orderBy('users.name')
                ->get(['users.id', 'users.name', 'users.email'])
                ->map(function (User $user) use ($workspace, $actorRole, $actorId, $isReadOnly, $permissions, $rolePermissions): array {
                    $currentRole = (string) $user->pivot->role;
                    $currentPermissions = $rolePermissions[$currentRole]
                        ?? $permissions->permissionsFor($currentRole, (int) $workspace->getKey());
                    $currentPermissions = is_array($currentPermissions) ? $currentPermissions : [];
                    $rolePermissionMap = $rolePermissions;
                    $rolePermissionMap[$currentRole] = $currentPermissions;

                    $manageableRoles = array_values(array_filter(
                        array_keys($rolePermissionMap),
                        static function (string $candidateRole) use (
                            $actorRole,
                            $currentRole,
                            $currentPermissions,
                            $isReadOnly,
                            $rolePermissionMap,
                        ): bool {
                            if ($candidateRole === 'owner') {
                                return $candidateRole === $currentRole;
                            }

                            if ($candidateRole === 'admin' && $actorRole !== 'owner') {
                                return $candidateRole === $currentRole;
                            }

                            if (! $isReadOnly || $candidateRole === $currentRole) {
                                return true;
                            }

                            return array_diff($rolePermissionMap[$candidateRole], $currentPermissions) === [];
                        },
                    ));

                    return [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'role' => $currentRole,
                        'manageableRoles' => $manageableRoles,
                        'status' => $user->pivot->status,
                        'isCurrentUser' => (int) $user->getKey() === $actorId,
                        'canReceiveOwnership' => $currentRole !== 'owner' && $user->pivot->status === 'active',
                        'canManage' => $actorRole === 'owner'
                            || ($actorRole === 'admin' && ! in_array($currentRole, ['owner', 'admin'], true)),
                        'canBulkManage' => $permissions->allows(
                            $actorRole,
                            'members.manage',
                            (int) $workspace->getKey(),
                        )
                            && $currentRole !== 'owner'
                            && ($actorRole === 'owner' || $currentRole !== 'admin')
                            && (int) $user->getKey() !== $actorId,
                    ];
                }),
            'ownershipTransfers' => $actorRole === 'owner'
                ? WorkspaceOwnershipTransfer::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('status', 'pending')
                    ->where('expires_at', '>', now())
                    ->with('recipient:id,name,email')
                    ->orderBy('expires_at')
                    ->get()
                    ->map(fn (WorkspaceOwnershipTransfer $transfer) => [
                        'id' => $transfer->id,
                        'recipientName' => $transfer->recipient?->name,
                        'recipientEmail' => $transfer->recipient?->email,
                        'expiresAt' => $transfer->expires_at->toIso8601String(),
                    ])
                : collect(),
            'invitations' => WorkspaceInvitation::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->whereNull('declined_at')
                ->where('expires_at', '>', now())
                ->orderBy('expires_at')
                ->get(['id', 'email', 'role', 'expires_at'])
                ->map(fn (WorkspaceInvitation $invitation) => [
                    'id' => $invitation->id,
                    'email' => $invitation->email,
                    'role' => $invitation->role,
                    'expiresAt' => $invitation->expires_at->toIso8601String(),
                ]),
            'bulkResult' => $request->session()->get('workspace_members_bulk_result'),
            'invitationBulkResult' => $request->session()->get('workspace_invitations_bulk_result'),
            'auditEvents' => $auditEvents->execute($workspace, $tenant, $request->user())
                ->map(fn (AuditEvent $event) => [
                    'id' => $event->id,
                    'title' => $this->auditTitle($event->event_key),
                    'details' => $this->auditDetails($event),
                    'actorName' => $event->actor?->name,
                    'occurredAt' => $event->occurred_at->toIso8601String(),
                ]),
        ]);
    }

    public function store(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        CreateWorkspaceInvitation $invitations
    ): RedirectResponse {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'string', 'max:64'],
        ]);

        $invitations->execute(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            $validated['email'],
            $validated['role']
        );

        return back()->with('status', 'workspace-invitation-sent');
    }

    public function storeRole(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        ManageWorkspaceRoles $roles,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'permissions' => ['required', 'array', 'min:1', 'max:40'],
            'permissions.*' => ['required', 'string', 'distinct'],
        ]);

        $roles->create(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            $validated['name'],
            $validated['permissions'],
        );

        return back()->with('status', 'workspace-role-created');
    }

    public function destroyRole(
        Request $request,
        Workspace $workspace,
        string $roleKey,
        CurrentTenant $currentTenant,
        ManageWorkspaceRoles $roles,
    ): RedirectResponse {
        $roles->delete(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            $roleKey,
        );

        return back()->with('status', 'workspace-role-deleted');
    }

    public function updateRole(
        Request $request,
        Workspace $workspace,
        string $roleKey,
        CurrentTenant $currentTenant,
        ManageWorkspaceRoles $roles,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'permissions' => ['required', 'array', 'min:1', 'max:40'],
            'permissions.*' => ['required', 'string', 'distinct'],
        ]);

        $roles->update(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            $roleKey,
            $validated['name'],
            $validated['permissions'],
        );

        return back()->with('status', 'workspace-role-updated');
    }

    public function copyRole(
        Request $request,
        Workspace $workspace,
        string $roleKey,
        CurrentTenant $currentTenant,
        ManageWorkspaceRoles $roles,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:100'],
        ]);

        $roles->copy(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            $roleKey,
            $validated['name'],
        );

        return back()->with('status', 'workspace-role-copied');
    }

    public function storePermissionDefinition(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        ManageWorkspacePermissionDefinitions $definitions,
    ): RedirectResponse {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/\\A[a-z][a-z0-9_]*\\z/'],
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $definitions->create(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            $validated['code'],
            $validated['name'],
            $validated['description'] ?? null,
        );

        return back()->with('status', 'workspace-permission-created');
    }

    public function destroyPermissionDefinition(
        Request $request,
        Workspace $workspace,
        int $permissionDefinition,
        CurrentTenant $currentTenant,
        ManageWorkspacePermissionDefinitions $definitions,
    ): RedirectResponse {
        $definitions->delete(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            $permissionDefinition,
        );

        return back()->with('status', 'workspace-permission-deleted');
    }

    public function bulkRevokeInvitations(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        WorkspaceAuthorization $authorization,
        RevokeWorkspaceInvitation $revokeInvitation,
    ): RedirectResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $tenant = $currentTenant->require();
        $authorization->assertCanManage(
            $workspace,
            $tenant,
            $actor,
            true,
            'members.manage',
        );

        $validated = $request->validate([
            'invitation_ids' => ['required', 'array', 'min:1', 'max:50'],
            'invitation_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);

        $results = [];

        foreach ($validated['invitation_ids'] as $invitationId) {
            $invitation = WorkspaceInvitation::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey((int) $invitationId)
                ->first();

            if (! $invitation) {
                $results[] = [
                    'invitationId' => (int) $invitationId,
                    'email' => 'دعوت نامشخص',
                    'outcome' => 'failed',
                    'message' => 'این دعوت در فضای کاری جاری پیدا نشد.',
                ];

                continue;
            }

            try {
                $revokeInvitation->execute(
                    $workspace,
                    $tenant,
                    $actor,
                    $invitation,
                );

                $results[] = [
                    'invitationId' => (int) $invitation->getKey(),
                    'email' => $invitation->email,
                    'outcome' => 'revoked',
                    'message' => 'دعوت لغو شد و پیوند قبلی دیگر قابل استفاده نیست.',
                ];
            } catch (AuthorizationException) {
                $results[] = [
                    'invitationId' => (int) $invitation->getKey(),
                    'email' => $invitation->email,
                    'outcome' => 'failed',
                    'message' => 'مجوز لازم برای لغو این دعوت وجود ندارد.',
                ];
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first();

                $results[] = [
                    'invitationId' => (int) $invitation->getKey(),
                    'email' => $invitation->email,
                    'outcome' => 'failed',
                    'message' => is_string($message)
                        ? $message
                        : 'این دعوت دیگر قابل لغو نیست.',
                ];
            } catch (ModelNotFoundException) {
                $results[] = [
                    'invitationId' => (int) $invitation->getKey(),
                    'email' => $invitation->email,
                    'outcome' => 'failed',
                    'message' => 'دعوت هم‌زمان تغییر کرده یا حذف شده است.',
                ];
            } catch (HttpExceptionInterface $exception) {
                if ($exception->getStatusCode() !== 404) {
                    throw $exception;
                }

                $results[] = [
                    'invitationId' => (int) $invitation->getKey(),
                    'email' => $invitation->email,
                    'outcome' => 'failed',
                    'message' => 'دعوت هم‌زمان تغییر کرده یا حذف شده است.',
                ];
            }
        }

        $summary = [
            'requested' => count($results),
            'revoked' => count(array_filter(
                $results,
                static fn (array $item): bool => $item['outcome'] === 'revoked',
            )),
            'failed' => count(array_filter(
                $results,
                static fn (array $item): bool => $item['outcome'] === 'failed',
            )),
            'items' => $results,
        ];

        return back()->with('workspace_invitations_bulk_result', $summary);
    }

    public function revokeInvitation(
        Request $request,
        Workspace $workspace,
        WorkspaceInvitation $invitation,
        CurrentTenant $currentTenant,
        RevokeWorkspaceInvitation $revokeInvitation
    ): RedirectResponse {
        $revokeInvitation->execute(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            $invitation
        );

        return back()->with('status', 'workspace-invitation-revoked');
    }

    public function resendInvitation(
        Request $request,
        Workspace $workspace,
        WorkspaceInvitation $invitation,
        CurrentTenant $currentTenant,
        RevokeWorkspaceInvitation $revokeInvitation,
        CreateWorkspaceInvitation $createInvitation,
    ): RedirectResponse {
        $tenant = $currentTenant->require();
        $email = $invitation->email;
        $role = $invitation->role;

        if ($role === 'admin') {
            $actorMembership = $workspace->users()
                ->whereKey($request->user()->getKey())
                ->wherePivot('tenant_id', $tenant->getKey())
                ->firstOrFail();

            abort_unless($actorMembership->pivot->role === 'owner', 403);
        }

        $revokeInvitation->execute(
            $workspace,
            $tenant,
            $request->user(),
            $invitation,
        );

        $createInvitation->execute(
            $workspace,
            $tenant,
            $request->user(),
            $email,
            $role,
        );

        return back()->with('status', 'workspace-invitation-resent');
    }

    public function leave(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        LeaveWorkspace $leaveWorkspace,
    ): RedirectResponse {
        $leaveWorkspace->execute(
            $workspace,
            $currentTenant->require(),
            $request->user(),
        );

        return to_route('dashboard')->with('status', 'workspace-left');
    }

    public function update(
        Request $request,
        Workspace $workspace,
        User $user,
        CurrentTenant $currentTenant,
        ManageWorkspaceMembers $members
    ): RedirectResponse {
        $validated = $request->validate([
            'role' => ['required', 'string', 'max:64'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $members->update(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            $user,
            $validated['role'],
            $validated['status']
        );

        return back()->with('status', 'workspace-member-updated');
    }

    public function bulkUpdateStatus(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        WorkspaceAuthorization $authorization,
        ManageWorkspaceMembers $members,
    ): RedirectResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $tenant = $currentTenant->require();
        $authorization->assertCanManage(
            $workspace,
            $tenant,
            $actor,
            false,
            'members.manage',
        );

        $validated = $request->validate([
            'user_ids' => ['required', 'array', 'min:1', 'max:50'],
            'user_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $results = [];

        foreach ($validated['user_ids'] as $userId) {
            $memberName = 'عضو انتخاب‌شده';

            try {
                $result = DB::transaction(function () use (
                    $workspace,
                    $tenant,
                    $actor,
                    $userId,
                    $validated,
                    $members,
                    &$memberName,
                ): array {
                    Workspace::query()
                        ->where('tenant_id', $tenant->getKey())
                        ->whereKey($workspace->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    $member = $workspace->users()
                        ->wherePivot('tenant_id', $tenant->getKey())
                        ->whereKey((int) $userId)
                        ->lockForUpdate()
                        ->first();

                    if (! $member instanceof User) {
                        return [
                            'userId' => (int) $userId,
                            'name' => 'عضو نامشخص',
                            'outcome' => 'failed',
                            'message' => 'این عضویت در فضای کاری فعال پیدا نشد.',
                        ];
                    }

                    $memberName = $member->name;

                    if ((int) $member->getKey() === (int) $actor->getKey()) {
                        return [
                            'userId' => (int) $member->getKey(),
                            'name' => $member->name,
                            'outcome' => 'failed',
                            'message' => 'حساب خودتان از عملیات گروهی مستثنا است.',
                        ];
                    }

                    $changed = $members->update(
                        $workspace,
                        $tenant,
                        $actor,
                        $member,
                        (string) $member->pivot->role,
                        $validated['status'],
                    );

                    return [
                        'userId' => (int) $member->getKey(),
                        'name' => $member->name,
                        'outcome' => $changed ? 'updated' : 'unchanged',
                        'message' => $changed
                            ? 'وضعیت عضو به‌روزرسانی شد.'
                            : 'وضعیت عضو از قبل همین مقدار است.',
                    ];
                });

                $results[] = $result;
            } catch (AuthorizationException) {
                $results[] = [
                    'userId' => (int) $userId,
                    'name' => $memberName,
                    'outcome' => 'failed',
                    'message' => 'مجوز لازم برای تغییر این عضو وجود ندارد.',
                ];
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first();

                $results[] = [
                    'userId' => (int) $userId,
                    'name' => $memberName,
                    'outcome' => 'failed',
                    'message' => is_string($message)
                        ? $message
                        : 'تغییر وضعیت این عضو مجاز نیست.',
                ];
            } catch (ModelNotFoundException) {
                $results[] = [
                    'userId' => (int) $userId,
                    'name' => $memberName,
                    'outcome' => 'failed',
                    'message' => 'عضویت در حین عملیات تغییر کرده یا حذف شده است.',
                ];
            } catch (HttpExceptionInterface $exception) {
                if ($exception->getStatusCode() !== 404) {
                    throw $exception;
                }

                $results[] = [
                    'userId' => (int) $userId,
                    'name' => $memberName,
                    'outcome' => 'failed',
                    'message' => 'عضویت در حین عملیات تغییر کرده یا حذف شده است.',
                ];
            }
        }

        $summary = [
            'requested' => count($results),
            'updated' => count(array_filter(
                $results,
                static fn (array $item): bool => $item['outcome'] === 'updated',
            )),
            'unchanged' => count(array_filter(
                $results,
                static fn (array $item): bool => $item['outcome'] === 'unchanged',
            )),
            'failed' => count(array_filter(
                $results,
                static fn (array $item): bool => $item['outcome'] === 'failed',
            )),
            'status' => $validated['status'],
            'items' => $results,
        ];

        return back()->with('workspace_members_bulk_result', $summary);
    }

    public function transferOwnership(
        Request $request,
        Workspace $workspace,
        User $user,
        CurrentTenant $currentTenant,
        TransferWorkspaceOwnership $transferOwnership,
    ): RedirectResponse {
        $request->validate([
            'current_password' => ['required', 'current_password'],
        ]);

        $transferOwnership->execute(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            $user,
        );

        return back()->with('status', 'workspace-ownership-transfer-requested');
    }

    public function destroy(
        Request $request,
        Workspace $workspace,
        User $user,
        CurrentTenant $currentTenant,
        ManageWorkspaceMembers $members
    ): RedirectResponse {
        $members->remove(
            $workspace,
            $currentTenant->require(),
            $request->user(),
            $user
        );

        return back()->with('status', 'workspace-member-removed');
    }

    private function auditTitle(string $eventKey): string
    {
        return match ($eventKey) {
            'workspace.archived' => 'فضای کاری بایگانی شد',
            'workspace.restored' => 'فضای کاری بازیابی شد',
            'workspace.permission.created' => 'مجوز اختصاصی ایجاد شد',
            'workspace.permission.deleted' => 'تعریف مجوز اختصاصی حذف شد',
            'workspace.member.added' => 'عضو جدید اضافه شد',
            'workspace.member.updated' => 'دسترسی یک عضو تغییر کرد',
            'workspace.member.removed' => 'عضویت یک عضو حذف شد',
            'workspace.ownership_transfer.requested' => 'درخواست انتقال مالکیت ارسال شد',
            'workspace.ownership_transfer.accepted' => 'انتقال مالکیت پذیرفته شد',
            'workspace.ownership_transfer.declined' => 'درخواست انتقال مالکیت رد شد',
            'workspace.ownership_transfer.cancelled' => 'درخواست انتقال مالکیت لغو شد',
            'workspace.ownership_transfer.expired' => 'درخواست انتقال مالکیت منقضی شد',
            'workspace.invitation.created' => 'دعوت‌نامه ایجاد شد',
            'workspace.invitation.accepted' => 'دعوت‌نامه پذیرفته شد',
            'workspace.invitation.revoked' => 'دعوت‌نامه لغو شد',
            'workspace.invitation.declined' => 'دعوت‌نامه توسط دعوت‌شونده رد شد',
            'workspace.invitation.delivery_failed' => 'ارسال دعوت‌نامه ناموفق بود',
            'workspace.branch.created' => 'شعبه جدید ایجاد شد',
            'workspace.branch.updated' => 'مشخصات شعبه تغییر کرد',
            'workspace.branch.deleted' => 'شعبه حذف شد',
            'financial.transaction.recorded' => 'تراکنش مالی ثبت شد',
            'financial.transaction.reversed' => 'تراکنش مالی برگشت داده شد',
            'financial.account.created' => 'حساب مالی ایجاد شد',
            'financial.account.updated' => 'اطلاعات حساب مالی تغییر کرد',
            'financial.account.status_changed' => 'وضعیت حساب مالی تغییر کرد',
            'financial.budget.created' => 'بودجه مالی ایجاد شد',
            'financial.budget.status_changed' => 'وضعیت بودجه تغییر کرد',
            'financial.saving_goal.created' => 'هدف پس‌انداز ایجاد شد',
            'financial.saving_goal.status_changed' => 'وضعیت هدف پس‌انداز تغییر کرد',
            'subscription.plan_changed' => 'پلن اشتراک تغییر کرد',
            default => 'فعالیت فضای کاری ثبت شد',
        };
    }

    private function auditDetails(AuditEvent $event): ?string
    {
        $metadata = $event->metadata ?? [];

        if (in_array($event->event_key, [
            'workspace.permission.created',
            'workspace.permission.deleted',
        ], true)) {
            return is_string($metadata['name'] ?? null) ? $metadata['name'] : null;
        }

        if ($event->event_key === 'workspace.member.updated') {
            $before = $metadata['before'] ?? [];
            $after = $metadata['after'] ?? [];

            return 'نقش: '.$this->roleLabel($before['role'] ?? null)
                .' ← '.$this->roleLabel($after['role'] ?? null)
                .' · وضعیت: '.$this->statusLabel($before['status'] ?? null)
                .' ← '.$this->statusLabel($after['status'] ?? null);
        }

        if ($event->event_key === 'workspace.branch.updated') {
            $before = $metadata['before'] ?? [];
            $after = $metadata['after'] ?? [];
            $changedFields = $metadata['changed_fields'] ?? [];
            $parts = [
                'وضعیت: '.$this->statusLabel($before['status'] ?? null)
                    .' ← '.$this->statusLabel($after['status'] ?? null),
                'شعبه اصلی: '.$this->booleanLabel($before['is_main'] ?? null)
                    .' ← '.$this->booleanLabel($after['is_main'] ?? null),
            ];

            if ($changedFields !== []) {
                $parts[] = 'فیلدهای تغییرکرده: '.implode('، ', array_map(
                    fn (string $field): string => $this->branchFieldLabel($field),
                    $changedFields,
                ));
            }

            return implode(' · ', $parts);
        }

        if (in_array($event->event_key, [
            'workspace.branch.created',
            'workspace.branch.deleted',
        ], true)) {
            return 'وضعیت: '.$this->statusLabel($metadata['status'] ?? null)
                .' · شعبه اصلی: '.$this->booleanLabel($metadata['is_main'] ?? null);
        }

        if ($event->event_key === 'financial.account.created') {
            return 'نوع: '.$this->financialAccountTypeLabel($metadata['type'] ?? null)
                .' · ارز: '.($metadata['currency'] ?? 'نامشخص')
                .' · شعبه‌محور: '.$this->booleanLabel($metadata['branch_scoped'] ?? null);
        }

        if ($event->event_key === 'financial.account.updated') {
            $before = $metadata['before'] ?? [];
            $after = $metadata['after'] ?? [];
            $changedFields = $metadata['changed_fields'] ?? [];

            return 'نوع: '.$this->financialAccountTypeLabel($before['type'] ?? null)
                .' ← '.$this->financialAccountTypeLabel($after['type'] ?? null)
                .' · ارز: '.($before['currency'] ?? 'نامشخص')
                .' ← '.($after['currency'] ?? 'نامشخص')
                .' · فیلدهای تغییرکرده: '.implode('، ', array_map(
                    fn (string $field): string => $this->financialAccountFieldLabel($field),
                    $changedFields,
                ));
        }

        if ($event->event_key === 'financial.account.status_changed'
            || $event->event_key === 'financial.budget.status_changed'
            || $event->event_key === 'financial.saving_goal.status_changed') {
            return 'وضعیت: '.$this->booleanLabel($metadata['before'] ?? null)
                .' ← '.$this->booleanLabel($metadata['after'] ?? null);
        }

        if ($event->event_key === 'financial.saving_goal.created') {
            return 'ارز: '.($metadata['currency'] ?? 'نامشخص')
                .' · موعد تعیین‌شده: '.$this->booleanLabel($metadata['has_target_date'] ?? null);
        }

        if ($event->event_key === 'financial.budget.created') {
            return 'دوره: '.($metadata['starts_on'] ?? 'نامشخص')
                .' تا '.($metadata['ends_on'] ?? 'نامشخص')
                .' · ارز: '.($metadata['currency'] ?? 'نامشخص')
                .' · شعبه‌محور: '.$this->booleanLabel($metadata['branch_scoped'] ?? null);
        }

        if ($event->event_key === 'subscription.plan_changed') {
            $changeType = ($metadata['change_type'] ?? null) === 'upgrade' ? 'ارتقا' : 'کاهش';

            return $changeType.' پلن: '.($metadata['from_plan'] ?? 'نامشخص')
                .' ← '.($metadata['to_plan'] ?? 'نامشخص')
                .' · فضای کسب‌وکار موجود: '.($metadata['existing_business_workspaces'] ?? 0)
                .' · بیش‌ازسهمیه: '.($metadata['over_quota_business_workspaces'] ?? 0);
        }

        if ($event->event_key === 'financial.transaction.recorded') {
            return 'نوع: '.$this->transactionTypeLabel($metadata['type'] ?? null)
                .' · ارز: '.($metadata['currency'] ?? 'نامشخص');
        }

        if ($event->event_key === 'financial.transaction.reversed') {
            return 'ثبت اصلی: #'.($metadata['reversal_of_id'] ?? 'نامشخص')
                .' · ارز: '.($metadata['currency'] ?? 'نامشخص');
        }

        if ($event->event_key === 'workspace.ownership_transfer.requested') {
            return 'انتقال از کاربر #'.($metadata['from_user_id'] ?? 'نامشخص')
                .' به کاربر #'.($metadata['to_user_id'] ?? 'نامشخص').' در انتظار پذیرش است.';
        }

        if (in_array($event->event_key, [
            'workspace.member.added',
            'workspace.member.removed',
            'workspace.invitation.created',
            'workspace.invitation.accepted',
            'workspace.invitation.revoked',
            'workspace.invitation.delivery_failed',
        ], true)) {
            $parts = [];

            if (isset($metadata['email'])) {
                $parts[] = $metadata['email'];
            }

            if (isset($metadata['role'])) {
                $parts[] = 'نقش: '.$this->roleLabel($metadata['role']);
            }

            if (isset($metadata['status'])) {
                $parts[] = 'وضعیت: '.$this->statusLabel($metadata['status']);
            }

            return $parts === [] ? null : implode(' · ', $parts);
        }

        return null;
    }

    private function financialAccountTypeLabel(?string $type): string
    {
        return match ($type) {
            'cash' => 'نقدی',
            'bank' => 'بانکی',
            'wallet' => 'کیف پول',
            'other' => 'سایر',
            default => 'نامشخص',
        };
    }

    private function financialAccountFieldLabel(string $field): string
    {
        return match ($field) {
            'name' => 'نام',
            'type' => 'نوع',
            'currency' => 'ارز',
            'branch_id' => 'شعبه',
            'institution_name' => 'نام مؤسسه',
            'reference_hint' => 'شناسه نمایشی',
            default => 'سایر',
        };
    }

    private function transactionTypeLabel(?string $type): string
    {
        return match ($type) {
            'income' => 'درآمد',
            'expense' => 'هزینه',
            'transfer' => 'انتقال',
            default => 'نامشخص',
        };
    }

    private function roleLabel(?string $role): string
    {
        return match ($role) {
            'owner' => 'مالک',
            'admin' => 'مدیر ارشد',
            'manager' => 'مدیر',
            'member' => 'عضو',
            default => 'نامشخص',
        };
    }

    private function statusLabel(?string $status): string
    {
        return match ($status) {
            'active' => 'فعال',
            'inactive' => 'غیرفعال',
            default => 'نامشخص',
        };
    }

    private function booleanLabel(?bool $value): string
    {
        return match ($value) {
            true => 'بله',
            false => 'خیر',
            default => 'نامشخص',
        };
    }

    private function branchFieldLabel(string $field): string
    {
        return match ($field) {
            'name' => 'نام',
            'code' => 'کد',
            'phone' => 'تلفن',
            'email' => 'ایمیل',
            'country_code' => 'کشور',
            'province' => 'استان',
            'city' => 'شهر',
            'address' => 'نشانی',
            'postal_code' => 'کد پستی',
            'status' => 'وضعیت',
            'is_main' => 'شعبه اصلی',
            default => 'سایر',
        };
    }
}

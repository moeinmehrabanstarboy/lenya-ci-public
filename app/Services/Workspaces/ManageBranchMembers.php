<?php

namespace App\Services\Workspaces;

use App\Models\Branch;
use App\Models\BranchMembership;
use App\Models\Organization;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageBranchMembers
{
    private const ROLES = [
        'organization_manager',
        'branch_manager',
        'supervisor',
        'employee',
        'viewer',
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $workspaceAuthorization,
        private readonly WorkspacePermission $workspacePermissions,
        private readonly EntitlementService $entitlements,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    /**
     * Resolve branch-staff capabilities without turning a read-only request
     * into a failed page render.
     *
     * @return array{canManage: bool, canAssignElevatedRoles: bool, canTransferAcrossBranches: bool, manageableBranchIds: list<int>}
     */
    public function managementCapabilities(Branch $branch, User $actor): array
    {
        [$tenant, $workspace, $organization, $lockedBranch] = $this->context($branch);

        if (! $organization->isActive() || ! $lockedBranch->isActive()) {
            return [
                'canManage' => false,
                'canAssignElevatedRoles' => false,
                'canTransferAcrossBranches' => false,
                'manageableBranchIds' => [],
            ];
        }

        try {
            $authority = $this->assertCanManage(
                $lockedBranch,
                $tenant,
                $workspace,
                $organization,
                $actor,
            );
        } catch (AuthorizationException) {
            return [
                'canManage' => false,
                'canAssignElevatedRoles' => false,
                'canTransferAcrossBranches' => false,
                'manageableBranchIds' => [],
            ];
        }

        $canTransferAcrossBranches = in_array(
            $authority,
            ['workspace_admin', 'workspace_custom_manager', 'organization_manager'],
            true,
        );

        $manageableBranchIds = $canTransferAcrossBranches
            ? []
            : DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('role', 'branch_manager')
                ->where('status', 'active')
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->values()
                ->all();

        return [
            'canManage' => true,
            'canAssignElevatedRoles' => in_array(
                $authority,
                ['workspace_admin', 'organization_manager'],
                true,
            ),
            'canTransferAcrossBranches' => $canTransferAcrossBranches,
            'manageableBranchIds' => $manageableBranchIds,
        ];
    }

    public function listing(Branch $branch, User $actor, array $filters = [])
    {
        [$tenant, $workspace, $organization, $lockedBranch] = $this->context($branch);
        $this->assertCanView($lockedBranch, $tenant, $workspace, $organization, $actor);

        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? 'active';

        return DB::table('branch_memberships as membership')
            ->join('users', 'users.id', '=', 'membership.user_id')
            ->where('membership.tenant_id', $tenant->getKey())
            ->where('membership.workspace_id', $workspace->getKey())
            ->where('membership.branch_id', $lockedBranch->getKey())
            ->when($status !== 'all', fn ($query) => $query->where('membership.status', $status))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($nested) use ($search): void {
                    $nested->where('users.name', 'like', '%'.$search.'%')
                        ->orWhere('users.email', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('users.name')
            ->select([
                'membership.id',
                'membership.user_id',
                'membership.role',
                'membership.status',
                'membership.is_default',
                'membership.created_at',
                'users.name',
                'users.email',
            ])
            ->paginate(20)
            ->withQueryString();
    }

    public function availableMembers(Branch $branch, User $actor)
    {
        [$tenant, $workspace, $organization, $targetBranch] = $this->context($branch);
        $this->assertCanManage($targetBranch, $tenant, $workspace, $organization, $actor);

        if (! $targetBranch->isActive()) {
            return collect();
        }

        return DB::table('workspace_user as workspace_membership')
            ->join('tenant_user as tenant_membership', function ($join) use ($tenant): void {
                $join->on('tenant_membership.user_id', '=', 'workspace_membership.user_id')
                    ->where('tenant_membership.tenant_id', '=', $tenant->getKey())
                    ->where('tenant_membership.status', '=', 'active');
            })
            ->join('users', 'users.id', '=', 'workspace_membership.user_id')
            ->where('workspace_membership.tenant_id', $tenant->getKey())
            ->where('workspace_membership.workspace_id', $workspace->getKey())
            ->where('workspace_membership.status', 'active')
            ->whereNull('users.disabled_at')
            ->whereNotExists(function ($query) use ($tenant, $workspace, $targetBranch): void {
                $query->selectRaw('1')
                    ->from('branch_memberships as existing')
                    ->whereColumn('existing.user_id', 'workspace_membership.user_id')
                    ->where('existing.tenant_id', $tenant->getKey())
                    ->where('existing.workspace_id', $workspace->getKey())
                    ->where('existing.branch_id', $targetBranch->getKey())
                    ->where('existing.status', 'active');
            })
            ->orderBy('users.name')
            ->limit(100)
            ->get(['users.id', 'users.name', 'users.email']);
    }

    public function add(Branch $branch, User $actor, int $userId, string $role): void
    {
        $this->assertRole($role);

        DB::transaction(function () use ($branch, $actor, $userId, $role): void {
            [$tenant, $workspace, $organization, $targetBranch] = $this->context($branch, true);

            if (! $organization->isActive()) {
                throw ValidationException::withMessages([
                    'organization' => 'افزودن کارمند به سازمان غیرفعال مجاز نیست.',
                ]);
            }

            if (! $targetBranch->isActive()) {
                throw ValidationException::withMessages([
                    'branch' => 'افزودن یا فعال‌سازی کارمند فقط در شعبه فعال امکان‌پذیر است.',
                ]);
            }

            $actorAuthority = $this->assertCanManage($targetBranch, $tenant, $workspace, $organization, $actor);
            $this->assertCanAssignRole($role, $actorAuthority);

            $member = User::query()
                ->whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($member->disabled_at !== null) {
                throw ValidationException::withMessages([
                    'user_id' => 'حساب غیرفعال را نمی‌توان به شعبه اضافه یا دوباره فعال کرد.',
                ]);
            }

            $workspaceMembership = $this->activeWorkspaceMembership($tenant, $workspace, $member);

            if (! $workspaceMembership) {
                throw ValidationException::withMessages([
                    'user_id' => 'کاربر باید عضو فعال همین Tenant و همین Workspace باشد.',
                ]);
            }

            $membership = BranchMembership::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $targetBranch->getKey())
                ->where('user_id', $member->getKey())
                ->lockForUpdate()
                ->first();

            if ($membership?->status === 'active') {
                throw ValidationException::withMessages([
                    'user_id' => 'این کاربر از قبل عضو فعال همین شعبه است.',
                ]);
            }

            $shouldBeDefault = $membership?->is_default
                || ! BranchMembership::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('user_id', $member->getKey())
                    ->where('status', 'active')
                    ->exists();

            if ($shouldBeDefault) {
                $this->setDefaultBranch($tenant, $workspace, $targetBranch, $member, $actor);
            }

            if ($membership) {
                $membership->forceFill([
                    'role' => $role,
                    'status' => 'active',
                    'is_default' => $shouldBeDefault,
                ])->save();
            } else {
                BranchMembership::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $targetBranch->getKey(),
                    'user_id' => $member->getKey(),
                    'role' => $role,
                    'status' => 'active',
                    'is_default' => $shouldBeDefault,
                ]);
            }

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'workspace.branch.member.added',
                (int) $member->getKey(),
                [
                    'branch_id' => (int) $targetBranch->getKey(),
                    'role' => $role,
                    'status' => 'active',
                    'is_default' => $shouldBeDefault,
                ],
            );
        });
    }

    public function update(
        Branch $branch,
        User $actor,
        User $member,
        ?string $role,
        string $status,
    ): bool {
        if (! in_array($status, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'status' => 'وضعیت عضویت معتبر نیست.',
            ]);
        }

        return DB::transaction(function () use ($branch, $actor, $member, $role, $status): bool {
            [$tenant, $workspace, $organization, $targetBranch] = $this->context($branch, true);
            $actorAuthority = $this->assertCanManage($targetBranch, $tenant, $workspace, $organization, $actor);
            $member = User::query()
                ->whereKey($member->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $actor->getKey() === (int) $member->getKey()) {
                throw new AuthorizationException('تغییر نقش یا وضعیت عضویت شعبه توسط خود کاربر مجاز نیست.');
            }

            $membership = $this->membership($targetBranch, $tenant, $workspace, $member);

            abort_unless($membership, 404);

            $nextRole = $role ?? (string) $membership->role;
            $this->assertRole($nextRole);

            if ($status === 'active' && $member->disabled_at !== null) {
                throw ValidationException::withMessages([
                    'status' => 'حساب اصلی کاربر غیرفعال است و عضویت شعبه قابل فعال‌سازی نیست.',
                ]);
            }

            if ($status === 'active' && ! $organization->isActive()) {
                throw ValidationException::withMessages([
                    'organization' => 'فعال‌کردن عضویت در سازمان غیرفعال مجاز نیست.',
                ]);
            }

            if ($status === 'active' && ! $targetBranch->isActive()) {
                throw ValidationException::withMessages([
                    'branch' => 'فعال‌کردن عضویت فقط در شعبه فعال امکان‌پذیر است.',
                ]);
            }

            if ($status === 'active' && ! $this->activeWorkspaceMembership($tenant, $workspace, $member)) {
                throw ValidationException::withMessages([
                    'status' => 'برای فعال‌سازی عضویت شعبه، عضویت فعال Workspace الزامی است.',
                ]);
            }

            if (in_array($membership->role, ['organization_manager', 'branch_manager'], true)
                && ! in_array($actorAuthority, ['workspace_admin', 'organization_manager'], true)) {
                throw new AuthorizationException('مدیر شعبه اجازه تغییر نقش مدیران را ندارد.');
            }

            $this->assertCanAssignRole($nextRole, $actorAuthority);

            $before = [
                'role' => $membership->role,
                'status' => $membership->status,
                'is_default' => $membership->is_default,
            ];

            if ($before['role'] === $nextRole && $before['status'] === $status) {
                return false;
            }

            $membership->role = $nextRole;
            $membership->status = $status;

            if ($status === 'inactive') {
                $membership->is_default = false;
            }

            $membership->save();

            if ($status === 'inactive' && $before['is_default']) {
                $replacement = BranchMembership::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('user_id', $member->getKey())
                    ->where('status', 'active')
                    ->where('id', '<>', $membership->getKey())
                    ->orderBy('id')
                    ->first();

                if ($replacement) {
                    $replacementBranch = Branch::query()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('organization_id', $organization->getKey())
                        ->whereKey($replacement->branch_id)
                        ->firstOrFail();

                    $this->setDefaultBranch($tenant, $workspace, $replacementBranch, $member, $actor);
                }
            }

            if ($status === 'active' && ! $before['is_default']
                && ! BranchMembership::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('user_id', $member->getKey())
                    ->where('is_default', true)
                    ->exists()) {
                $this->setDefaultBranch($tenant, $workspace, $targetBranch, $member, $actor);
                $membership->refresh();
            }

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'workspace.branch.member.updated',
                (int) $member->getKey(),
                [
                    'branch_id' => (int) $targetBranch->getKey(),
                    'before' => $before,
                    'after' => [
                        'role' => $membership->role,
                        'status' => $membership->status,
                        'is_default' => $membership->is_default,
                    ],
                ],
            );

            return true;
        });
    }

    public function makeDefault(Branch $branch, User $actor, User $member): void
    {
        DB::transaction(function () use ($branch, $actor, $member): void {
            [$tenant, $workspace, $organization, $targetBranch] = $this->context($branch, true);

            if (! $organization->isActive()) {
                throw ValidationException::withMessages([
                    'organization' => 'در سازمان غیرفعال امکان تغییر شعبه پیش‌فرض کارکنان وجود ندارد.',
                ]);
            }

            if (! $targetBranch->isActive()) {
                throw ValidationException::withMessages([
                    'branch' => 'تعیین شعبه غیرفعال به‌عنوان شعبه پیش‌فرض مجاز نیست.',
                ]);
            }

            $actorAuthority = $this->assertCanManage($targetBranch, $tenant, $workspace, $organization, $actor);

            $activeMember = $this->activeWorkspaceMembership($tenant, $workspace, $member);

            if (! $activeMember) {
                throw ValidationException::withMessages([
                    'member' => 'کاربر باید عضویت فعال در همین Tenant و Workspace داشته باشد.',
                ]);
            }

            $membership = $this->membership($targetBranch, $tenant, $workspace, $member);

            if (! $membership || $membership->status !== 'active') {
                throw ValidationException::withMessages([
                    'member' => 'برای تعیین شعبه پیش‌فرض، عضویت فعال کاربر در این شعبه لازم است.',
                ]);
            }

            if (
                in_array($membership->role, ['organization_manager', 'branch_manager'], true)
                && ! in_array($actorAuthority, ['workspace_admin', 'organization_manager'], true)
            ) {
                throw new AuthorizationException('مدیر شعبه اجازه تغییر شعبه پیش‌فرض مدیران را ندارد.');
            }

            if ($membership->is_default) {
                return;
            }

            $this->setDefaultBranch($tenant, $workspace, $targetBranch, $member, $actor);
            $membership->refresh();

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'workspace.branch.member.default_changed',
                (int) $member->getKey(),
                [
                    'branch_id' => (int) $targetBranch->getKey(),
                    'is_default' => true,
                ],
            );
        });
    }

    public function remove(Branch $branch, User $actor, User $member): void
    {
        $this->update(
            $branch,
            $actor,
            $member,
            $this->existingRole($branch, $member),
            'inactive',
        );
    }

    public function transfer(Branch $sourceBranch, User $actor, User $member, int $destinationBranchId): void
    {
        DB::transaction(function () use ($sourceBranch, $actor, $member, $destinationBranchId): void {
            [$tenant, $workspace, $organization, $source] = $this->context($sourceBranch, true);
            $member = User::query()
                ->whereKey($member->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($member->disabled_at !== null) {
                throw ValidationException::withMessages([
                    'member' => 'حساب اصلی غیرفعال است و انتقال عضویت شعبه مجاز نیست.',
                ]);
            }

            if (! $organization->isActive()) {
                throw ValidationException::withMessages([
                    'organization' => 'انتقال کارکنان در سازمان غیرفعال مجاز نیست.',
                ]);
            }

            if (! $source->isActive()) {
                throw ValidationException::withMessages([
                    'branch' => 'انتقال کارمند فقط از شعبه فعال امکان‌پذیر است.',
                ]);
            }

            if ((int) $source->getKey() === $destinationBranchId) {
                throw ValidationException::withMessages([
                    'destination_branch_id' => 'شعبه مبدأ و مقصد باید متفاوت باشند.',
                ]);
            }

            $destination = Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('organization_id', $organization->getKey())
                ->where('status', 'active')
                ->whereKey($destinationBranchId)
                ->lockForUpdate()
                ->first();

            if (! $destination) {
                throw ValidationException::withMessages([
                    'destination_branch_id' => 'شعبه مقصد باید فعال و متعلق به همین سازمان باشد.',
                ]);
            }

            $sourceAuthority = $this->assertCanManage($source, $tenant, $workspace, $organization, $actor);
            $destinationAuthority = $this->assertCanManage($destination, $tenant, $workspace, $organization, $actor);

            $sourceMembership = $this->membership($source, $tenant, $workspace, $member);

            if (! $sourceMembership || $sourceMembership->status !== 'active') {
                throw ValidationException::withMessages([
                    'member' => 'عضویت فعال کاربر در شعبه مبدأ وجود ندارد.',
                ]);
            }

            $workspaceMembership = $this->activeWorkspaceMembership(
                $tenant,
                $workspace,
                $member,
            ) !== null;

            if (! $workspaceMembership) {
                throw ValidationException::withMessages([
                    'member' => 'عضویت کاربر در Workspace فعال نیست و انتقال شعبه مجاز نیست.',
                ]);
            }

            $destinationMembership = BranchMembership::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $destination->getKey())
                ->where('user_id', $member->getKey())
                ->lockForUpdate()
                ->first();

            if ($destinationMembership?->status === 'active') {
                throw ValidationException::withMessages([
                    'destination_branch_id' => 'کاربر از قبل عضو فعال شعبه مقصد است.',
                ]);
            }

            if (
                in_array($sourceMembership->role, ['organization_manager', 'branch_manager'], true)
                && (
                    ! in_array($sourceAuthority, ['workspace_admin', 'organization_manager'], true)
                    || ! in_array($destinationAuthority, ['workspace_admin', 'organization_manager'], true)
                )
            ) {
                throw new AuthorizationException(
                    'Only a Workspace administrator or organization manager may transfer elevated branch staff.'
                );
            }

            $wasDefault = $sourceMembership->is_default;

            if ($wasDefault) {
                $this->setDefaultBranch($tenant, $workspace, $destination, $member, $actor);
            }

            if ($destinationMembership) {
                $destinationMembership->forceFill([
                    'role' => $sourceMembership->role,
                    'status' => 'active',
                    'is_default' => $wasDefault,
                ])->save();
            } else {
                $destinationMembership = BranchMembership::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $destination->getKey(),
                    'user_id' => $member->getKey(),
                    'role' => $sourceMembership->role,
                    'status' => 'active',
                    'is_default' => $wasDefault,
                ]);
            }

            $sourceRole = $sourceMembership->role;
            $sourceMembership->forceFill([
                'status' => 'inactive',
                'is_default' => false,
            ])->save();

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'workspace.branch.member.transferred_out',
                (int) $member->getKey(),
                [
                    'source_branch_id' => (int) $source->getKey(),
                    'destination_branch_id' => (int) $destination->getKey(),
                    'role' => $sourceRole,
                ],
            );

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'workspace.branch.member.transferred_in',
                (int) $member->getKey(),
                [
                    'source_branch_id' => (int) $source->getKey(),
                    'destination_branch_id' => (int) $destination->getKey(),
                    'role' => $sourceRole,
                    'is_default' => $wasDefault,
                ],
            );
        });
    }

    private function context(Branch $branch, bool $forUpdate = false): array
    {
        $tenant = $this->currentTenant->require();

        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($branch->workspace_id);

        if ($forUpdate) {
            $workspaceQuery->lockForUpdate();
        }

        $workspace = $workspaceQuery->firstOrFail();

        $organizationQuery = Organization::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());

        if ($forUpdate) {
            $organizationQuery->lockForUpdate();
        }

        $organization = $organizationQuery->firstOrFail();

        $branchQuery = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->getKey())
            ->whereKey($branch->getKey());

        if ($forUpdate) {
            $branchQuery->lockForUpdate();
        }

        $lockedBranch = $branchQuery->firstOrFail();

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        return [$tenant, $workspace, $organization, $lockedBranch];
    }

    private function activeWorkspaceMembership(
        Tenant $tenant,
        Workspace $workspace,
        User $actor,
    ): ?object {
        $accountQuery = DB::table('users')
            ->where('id', $actor->getKey());

        if (DB::transactionLevel() > 0) {
            $accountQuery->lockForUpdate();
        }

        $account = $accountQuery->first(['disabled_at']);
        $accountIsEnabled = $account !== null && $account->disabled_at === null;

        $tenantMembershipQuery = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');

        if (DB::transactionLevel() > 0) {
            $tenantMembershipQuery->lockForUpdate();
        }

        $hasTenantMembership = $tenantMembershipQuery->first(['user_id']) !== null;

        if (! $accountIsEnabled || ! $hasTenantMembership) {
            return null;
        }

        $workspaceMembershipQuery = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');

        if (DB::transactionLevel() > 0) {
            $workspaceMembershipQuery->lockForUpdate();
        }

        return $workspaceMembershipQuery->first();
    }

    private function assertCanView(
        Branch $branch,
        Tenant $tenant,
        Workspace $workspace,
        Organization $organization,
        User $actor,
    ): void {
        $workspaceMembership = $this->activeWorkspaceMembership(
            $tenant,
            $workspace,
            $actor,
        );

        if (! $workspaceMembership) {
            throw new AuthorizationException(
                'An active Workspace membership is required to access branch staff.'
            );
        }

        if (
            $this->workspacePermissions->allows($workspaceMembership->role, 'members.view', (int) $workspace->getKey())
            || $this->workspacePermissions->allows($workspaceMembership->role, 'branches.manage', (int) $workspace->getKey())
        ) {
            return;
        }

        $hasBranchAccess = BranchMembership::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        $isOrganizationManager = $this->hasOrganizationManager(
            $tenant,
            $workspace,
            $organization,
            $actor,
        );

        if (! $hasBranchAccess && ! $isOrganizationManager) {
            throw new AuthorizationException('به کارکنان این شعبه دسترسی ندارید.');
        }
    }

    private function assertCanManage(
        Branch $branch,
        Tenant $tenant,
        Workspace $workspace,
        Organization $organization,
        User $actor,
    ): string {
        if (! $this->activeWorkspaceMembership($tenant, $workspace, $actor)) {
            throw new AuthorizationException(
                'An active Workspace membership is required to manage branch staff.'
            );
        }

        try {
            $this->workspaceAuthorization->assertCanManage(
                $workspace,
                $tenant,
                $actor,
                true,
                'branches.manage',
            );

            $membership = $this->activeWorkspaceMembership($tenant, $workspace, $actor);

            return in_array($membership?->role, ['owner', 'admin'], true)
                ? 'workspace_admin'
                : 'workspace_custom_manager';
        } catch (AuthorizationException) {
            // Branch-scoped managers receive staff-management rights only in
            // their authorized branch; they never become Workspace owners.
        }

        if ($this->hasOrganizationManager($tenant, $workspace, $organization, $actor)) {
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);

            return 'organization_manager';
        }

        $isBranchManager = BranchMembership::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('user_id', $actor->getKey())
            ->where('role', 'branch_manager')
            ->where('status', 'active')
            ->exists();

        if (! $isBranchManager) {
            throw new AuthorizationException('مجوز مدیریت کارکنان این شعبه را ندارید.');
        }

        $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);

        return 'branch_manager';
    }

    private function hasOrganizationManager(
        Tenant $tenant,
        Workspace $workspace,
        Organization $organization,
        User $actor,
    ): bool {
        return DB::table('branch_memberships as membership')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'membership.branch_id')
                    ->on('branches.tenant_id', '=', 'membership.tenant_id')
                    ->on('branches.workspace_id', '=', 'membership.workspace_id');
            })
            ->where('membership.tenant_id', $tenant->getKey())
            ->where('membership.workspace_id', $workspace->getKey())
            ->where('membership.user_id', $actor->getKey())
            ->where('membership.role', 'organization_manager')
            ->where('membership.status', 'active')
            ->where('branches.organization_id', $organization->getKey())
            ->exists();
    }

    private function assertCanAssignRole(string $role, string $actorAuthority): void
    {
        if (in_array($role, ['organization_manager', 'branch_manager'], true)
            && ! in_array($actorAuthority, ['workspace_admin', 'organization_manager'], true)) {
            throw new AuthorizationException('فقط مدیر سازمان یا مدیر مجاز Workspace می‌تواند نقش مدیریتی شعبه را واگذار کند.');
        }
    }

    private function assertRole(string $role): void
    {
        if (! in_array($role, self::ROLES, true)) {
            throw ValidationException::withMessages([
                'role' => 'نقش انتخاب‌شده برای شعبه معتبر نیست.',
            ]);
        }
    }

    private function membership(
        Branch $branch,
        Tenant $tenant,
        Workspace $workspace,
        User $member,
    ): ?BranchMembership {
        return BranchMembership::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('user_id', $member->getKey())
            ->lockForUpdate()
            ->first();
    }

    private function existingRole(Branch $branch, User $member): string
    {
        return BranchMembership::query()
            ->where('branch_id', $branch->getKey())
            ->where('user_id', $member->getKey())
            ->value('role') ?? 'viewer';
    }

    private function setDefaultBranch(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        User $member,
        User $actor,
    ): void {
        $previousDefaults = BranchMembership::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $member->getKey())
            ->where('is_default', true)
            ->lockForUpdate()
            ->get();

        foreach ($previousDefaults as $previousDefault) {
            if ((int) $previousDefault->branch_id === (int) $branch->getKey()) {
                continue;
            }

            $previousDefault->is_default = false;
            $previousDefault->save();

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'workspace.branch.member.default_changed',
                (int) $member->getKey(),
                [
                    'branch_id' => (int) $previousDefault->branch_id,
                    'is_default' => false,
                ],
            );
        }

        $membership = BranchMembership::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('user_id', $member->getKey())
            ->lockForUpdate()
            ->first();

        if ($membership && ! $membership->is_default) {
            $membership->is_default = true;
            $membership->save();
        }
    }
}

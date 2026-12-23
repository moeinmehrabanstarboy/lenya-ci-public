<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\BranchMembership;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceOwnershipTransfer;
use App\Services\Subscriptions\ChangeSubscriptionPlan;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Tenancy\ManageTenantMembers;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CancelWorkspaceOwnershipTransfer;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class CreateLocalBusinessCohort extends Command
{
    protected $signature = 'lenya:seed-business-cohort {--password= : Password shared by all local review accounts} {--reset : Retire prior review accounts and archive their workspaces before rebuilding the cohort}';

    protected $description = 'Create a local platform admin and ten isolated business owners with one employee each';

    /**
     * Ten profiles across all three supported families. The cohort has one
     * independent tenant/workspace per owner, so the legacy Business plan's
     * single-workspace entitlement is respected.
     *
     * @var list<string>
     */
    private const PROFILE_IDS = [
        'commercial.retail',
        'commercial.restaurant',
        'commercial.cafe',
        'commercial.gaming_center',
        'industrial.factory',
        'industrial.workshop',
        'industrial.production_unit',
        'contracting.independent',
        'contracting.company',
        'contracting.project_team',
    ];

    public function handle(
        ProvisionPersonalTenant $personalTenants,
        ChangeSubscriptionPlan $subscriptionPlans,
        CreateBusinessWorkspace $businessWorkspaces,
        CreateBranch $branches,
        ManageWorkspaceMembers $workspaceMembers,
        ManageTenantMembers $tenantMembers,
        CancelWorkspaceOwnershipTransfer $ownershipTransfers,
        ManageBranchMembers $branchMembers,
        CurrentTenant $currentTenant,
        EntitlementService $entitlements,
    ): int {
        if (! in_array(app()->environment(), ['local', 'testing'], true)) {
            $this->error('This command is restricted to local/testing environments.');

            return self::FAILURE;
        }

        $password = $this->option('password');

        if (! is_string($password) || $password === '') {
            if (! $this->input->isInteractive()) {
                $this->error('Pass --password or run the command interactively to enter it securely.');

                return self::FAILURE;
            }

            $password = $this->secret('Password for all local business cohort accounts');
        }

        if (! is_string($password) || mb_strlen($password) < 8) {
            $this->error('The review password must contain at least 8 characters.');

            return self::FAILURE;
        }

        $plans = Plan::query()
            ->whereIn('code', ['personal', 'business'])
            ->where('is_active', true)
            ->get()
            ->keyBy('code');

        foreach (['personal', 'business'] as $requiredPlan) {
            if (! $plans->has($requiredPlan)) {
                $this->error("Required plan [{$requiredPlan}] is missing or inactive. Run migrations first.");

                return self::FAILURE;
            }
        }

        foreach (self::PROFILE_IDS as $profileId) {
            if (WorkspaceProfileCatalog::find($profileId) === null) {
                $this->error("Required workspace profile [{$profileId}] is missing.");

                return self::FAILURE;
            }
        }

        $reset = (bool) $this->option('reset');

        try {
            $cohorts = DB::transaction(function () use (
                $password,
                $reset,
                $plans,
                $personalTenants,
                $subscriptionPlans,
                $businessWorkspaces,
                $branches,
                $workspaceMembers,
                $branchMembers,
                $tenantMembers,
                $ownershipTransfers,
                $currentTenant,
                $entitlements,
            ): array {
                $retiredUserIds = [];

                if ($reset) {
                    $retiredUserIds = $this->resetExistingReviewCohort(
                        $workspaceMembers,
                        $tenantMembers,
                        $ownershipTransfers,
                        $currentTenant,
                    );
                }

                $admin = $this->upsertUser(
                    'مدیر پلتفرم آزمایشی لنیا',
                    'review.admin@lenya.test',
                    $password,
                );
                $adminTenant = $personalTenants->execute($admin);
                $this->ensurePlan(
                    $adminTenant,
                    $admin,
                    $plans['personal'],
                    $subscriptionPlans,
                    $currentTenant,
                    $entitlements,
                );

                $rows = [];

                foreach (self::PROFILE_IDS as $index => $profileId) {
                    $number = str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
                    $profile = WorkspaceProfileCatalog::find($profileId);

                    if ($profile === null) {
                        throw new RuntimeException("Required workspace profile [{$profileId}] disappeared.");
                    }

                    $owner = $this->upsertUser(
                        "مالک آزمایشی کسب‌وکار {$number}",
                        "review.business.{$number}@lenya.test",
                        $password,
                    );
                    $employee = $this->upsertUser(
                        "کارمند آزمایشی کسب‌وکار {$number}",
                        "review.employee.{$number}@lenya.test",
                        $password,
                    );

                    $ownerTenant = $personalTenants->execute($owner);
                    $employeeTenant = $personalTenants->execute($employee);

                    $this->ensurePlan(
                        $ownerTenant,
                        $owner,
                        $plans['business'],
                        $subscriptionPlans,
                        $currentTenant,
                        $entitlements,
                    );
                    $this->ensurePlan(
                        $employeeTenant,
                        $employee,
                        $plans['personal'],
                        $subscriptionPlans,
                        $currentTenant,
                        $entitlements,
                    );

                    $workspaceName = "Lenya Review Business {$number} Workspace";
                    $organizationName = "Lenya Review {$number} - {$profile['name']}";
                    $workspace = $this->ensureBusinessWorkspace(
                        $ownerTenant,
                        $owner,
                        $workspaceName,
                        $organizationName,
                        $profile,
                        $businessWorkspaces,
                        $currentTenant,
                    );
                    $branch = $this->ensureMainBranch(
                        $ownerTenant,
                        $owner,
                        $workspace,
                        $branches,
                        $currentTenant,
                    );

                    $this->ensureTenantMembership($ownerTenant, $employee);
                    $this->ensureWorkspaceMember(
                        $ownerTenant,
                        $owner,
                        $workspace,
                        $employee,
                        $workspaceMembers,
                    );
                    $this->ensureBranchEmployee(
                        $owner,
                        $branch,
                        $employee,
                        $branchMembers,
                    );

                    $rows[] = [
                        'number' => $number,
                        'profile' => $profile['name'],
                        'profile_id' => $profileId,
                        'owner' => $owner,
                        'employee' => $employee,
                        'workspace' => $workspace,
                        'branch' => $branch,
                    ];
                }

                return ['admin' => $admin, 'businesses' => $rows, 'retired_user_ids' => $retiredUserIds];
            }, 3);
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('Business cohort creation failed; the database transaction was rolled back: '.$exception->getMessage());

            return self::FAILURE;
        }

        $admin = $cohorts['admin'];
        $businesses = $cohorts['businesses'];
        $retiredUserIds = $cohorts['retired_user_ids'];

        $this->newLine();
        $this->table(
            ['#', 'پروفایل شغلی', 'مالک', 'کارمند', 'Workspace ID', 'Branch ID'],
            array_map(
                static fn (array $row): array => [
                    $row['number'],
                    $row['profile'],
                    $row['owner']->email,
                    $row['employee']->email,
                    $row['workspace']->getKey(),
                    $row['branch']->getKey(),
                ],
                $businesses,
            ),
        );
        $configuredAdminIds = array_values(array_unique(array_filter(
            array_map('intval', (array) config('growth.platform_admin_ids', [])),
            static fn (int $id): bool => $id > 0,
        )));
        $existingAdminIds = User::query()->whereIn('id', $configuredAdminIds)->pluck('id')
            ->map(static fn ($id): int => (int) $id)->all();
        $existingAdminIds = array_values(array_diff($existingAdminIds, $retiredUserIds));
        $adminIds = implode(',', array_values(array_unique([...$existingAdminIds, (int) $admin->getKey()])));

        $this->newLine();
        $this->info('Created or verified: 1 platform-admin account + 10 business owners + 10 branch employees (21 accounts).');
        $this->info('Each business owner has one isolated business workspace, one main branch, and one separate employee.');
        $this->line('Platform admin: '.$admin->email.' (user ID '.$admin->getKey().')');
        $this->line('Add this value to your local .env, preserving any other legitimate admin IDs:');
        $this->line('GROWTH_PLATFORM_ADMIN_IDS='.$adminIds);
        $this->comment('Local review accounts only. Do not use this shared password in a public or production environment.');

        return self::SUCCESS;
    }

    /**
     * Retire only deterministic review accounts and archive their old workspaces.
     *
     * Workspace deletion is intentionally avoided: immutable audit events and
     * historical financial/operational records reference these rows. Old
     * identities are made non-authenticatable while all history is preserved.
     *
     * @return list<int> Retired user IDs, excluded from the new platform-admin allowlist.
     */
    private function resetExistingReviewCohort(
        ManageWorkspaceMembers $workspaceMembers,
        ManageTenantMembers $tenantMembers,
        CancelWorkspaceOwnershipTransfer $ownershipTransfers,
        CurrentTenant $currentTenant,
    ): array
    {
        $emails = [
            'review.business@lenya.test',
            'review.member@lenya.test',
            'review.employee@lenya.test',
            'review.admin@lenya.test',
            'review.branch@lenya.test',
        ];

        for ($index = 1; $index <= 10; $index++) {
            $number = str_pad((string) $index, 2, '0', STR_PAD_LEFT);
            $emails[] = "review.business.{$number}@lenya.test";
            $emails[] = "review.member.{$number}@lenya.test";
            $emails[] = "review.employee.{$number}@lenya.test";
        }

        $legacyUsers = User::query()->whereIn('email', $emails)->get();
        $userIds = $legacyUsers->map(static fn (User $user): int => (int) $user->getKey())->all();

        if ($userIds === []) {
            return [];
        }

        $tenantIds = DB::table('tenants')
            ->whereIn('created_by', $userIds)
            ->orWhereIn('personal_owner_id', $userIds)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($tenantIds !== []) {
            $conflicts = [];

            $externalTenantMembers = DB::table('tenant_user as membership')
                ->join('users as member', 'member.id', '=', 'membership.user_id')
                ->whereIn('membership.tenant_id', $tenantIds)
                ->whereNotIn('membership.user_id', $userIds)
                ->where('membership.status', 'active')
                ->limit(10)
                ->get(['membership.tenant_id', 'membership.status', 'member.email']);

            foreach ($externalTenantMembers as $membership) {
                $conflicts[] = "tenant_user tenant={$membership->tenant_id} member={$membership->email} status={$membership->status}";
            }

            $externalWorkspaceMembers = DB::table('workspace_user as membership')
                ->join('users as member', 'member.id', '=', 'membership.user_id')
                ->whereIn('membership.tenant_id', $tenantIds)
                ->whereNotIn('membership.user_id', $userIds)
                ->where('membership.status', 'active')
                ->limit(10)
                ->get(['membership.tenant_id', 'membership.workspace_id', 'membership.status', 'member.email']);

            foreach ($externalWorkspaceMembers as $membership) {
                $conflicts[] = "workspace_user tenant={$membership->tenant_id} workspace={$membership->workspace_id} member={$membership->email} status={$membership->status}";
            }

            $externalBranchMembers = DB::table('branch_memberships as membership')
                ->join('users as member', 'member.id', '=', 'membership.user_id')
                ->whereIn('membership.tenant_id', $tenantIds)
                ->whereNotIn('membership.user_id', $userIds)
                ->where('membership.status', 'active')
                ->limit(10)
                ->get(['membership.tenant_id', 'membership.workspace_id', 'membership.branch_id', 'membership.status', 'member.email']);

            foreach ($externalBranchMembers as $membership) {
                $conflicts[] = "branch_memberships tenant={$membership->tenant_id} workspace={$membership->workspace_id} branch={$membership->branch_id} member={$membership->email} status={$membership->status}";
            }

            if ($conflicts !== []) {
                throw new RuntimeException(
                    'A managed review account or workspace has an active membership outside the review cohort. Conflicts: '
                    .implode('; ', array_slice($conflicts, 0, 20))
                    .'. No accounts or workspaces were modified.'
                );
            }

        }

        // End pending transfers first, while their source owners and
        // Workspace authorization contexts are still available.
        $pendingTransfers = WorkspaceOwnershipTransfer::withoutGlobalScopes()
            ->where(function ($query) use ($userIds): void {
                $query->whereIn('from_user_id', $userIds)
                    ->orWhereIn('to_user_id', $userIds);
            })
            ->where('status', 'pending')
            ->orderBy('tenant_id')
            ->orderBy('workspace_id')
            ->orderBy('id')
            ->get();

        foreach ($pendingTransfers as $transfer) {
            $tenant = Tenant::withoutGlobalScopes()->find($transfer->tenant_id);
            $workspace = Workspace::withoutGlobalScopes()
                ->where('tenant_id', $transfer->tenant_id)
                ->find($transfer->workspace_id);
            $sender = User::query()->find($transfer->from_user_id);

            if (! $tenant || ! $workspace || ! $sender) {
                throw new RuntimeException('A pending ownership transfer for a review account is missing its source identity or scope.');
            }

            $currentTenant->set($tenant);
            $ownershipTransfers->execute($workspace, $transfer, $tenant, $sender);
        }

        // Revoke non-owner Workspace memberships through the audited
        // lifecycle service. Owner rows remain as durable identity history;
        // the account itself is disabled below and its owned Workspace is
        // archived after the lifecycle operations complete.
        $workspaceMemberships = DB::table('workspace_user')
            ->whereIn('user_id', $userIds)
            ->where('status', 'active')
            ->where('role', '<>', 'owner')
            ->orderBy('tenant_id')
            ->orderBy('workspace_id')
            ->orderBy('user_id')
            ->get();

        foreach ($workspaceMemberships as $membership) {
            $tenant = Tenant::withoutGlobalScopes()->find($membership->tenant_id);
            $workspace = Workspace::withoutGlobalScopes()
                ->where('tenant_id', $membership->tenant_id)
                ->find($membership->workspace_id);
            $member = User::query()->find($membership->user_id);
            $ownerId = DB::table('workspace_user')
                ->where('tenant_id', $membership->tenant_id)
                ->where('workspace_id', $membership->workspace_id)
                ->where('role', 'owner')
                ->where('status', 'active')
                ->value('user_id');
            $actor = $ownerId ? User::query()->find($ownerId) : null;

            if (! $tenant || ! $workspace || ! $member || ! $actor || (int) $actor->getKey() === (int) $member->getKey()) {
                throw new RuntimeException('A review Workspace membership cannot be safely revoked through its active Workspace owner.');
            }

            $currentTenant->set($tenant);
            $workspaceMembers->update(
                $workspace,
                $tenant,
                $actor,
                $member,
                (string) $membership->role,
                'inactive',
            );
        }

        // Tenant Owners are immutable governance identities. Suspend only
        // ordinary Tenant members through the authorized Tenant lifecycle.
        $tenantMemberships = DB::table('tenant_user')
            ->whereIn('user_id', $userIds)
            ->where('status', 'active')
            ->where('role', '<>', 'owner')
            ->orderBy('tenant_id')
            ->orderBy('user_id')
            ->get();

        foreach ($tenantMemberships as $membership) {
            $tenant = Tenant::withoutGlobalScopes()->find($membership->tenant_id);
            $member = User::query()->find($membership->user_id);
            $ownerId = DB::table('tenant_user')
                ->where('tenant_id', $membership->tenant_id)
                ->where('role', 'owner')
                ->where('status', 'active')
                ->orderBy('user_id')
                ->value('user_id');
            $actor = $ownerId ? User::query()->find($ownerId) : null;

            if (! $tenant || ! $member || ! $actor || (int) $actor->getKey() === (int) $member->getKey()) {
                throw new RuntimeException('A review Tenant membership cannot be safely suspended through an active Tenant owner.');
            }

            $currentTenant->set($tenant);
            $tenantMembers->updateStatus($actor, $member, 'inactive');
        }

        // Archive only Tenants owned by the deterministic review identities,
        // after their ordinary memberships have been retired.
        if ($tenantIds !== []) {
            DB::table('workspaces')
                ->whereIn('tenant_id', $tenantIds)
                ->whereNull('archived_at')
                ->update(['archived_at' => now()]);
        }

        foreach ($legacyUsers as $user) {
            $userId = (int) $user->getKey();
            $oldEmail = $user->email;

            if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
                DB::table('sessions')->where('user_id', $userId)->delete();
            }

            if (Schema::hasTable('password_reset_tokens') && Schema::hasColumn('password_reset_tokens', 'email')) {
                DB::table('password_reset_tokens')->where('email', $oldEmail)->delete();
            }

            if (Schema::hasTable('passkeys') && Schema::hasColumn('passkeys', 'user_id')) {
                DB::table('passkeys')->where('user_id', $userId)->delete();
            }

            if (
                Schema::hasTable('personal_access_tokens')
                && Schema::hasColumn('personal_access_tokens', 'tokenable_id')
                && Schema::hasColumn('personal_access_tokens', 'tokenable_type')
            ) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', User::class)
                    ->where('tokenable_id', $userId)
                    ->delete();
            }

            $user->name = "حساب بایگانی‌شده آزمایشی #{$userId}";
            $user->email = "retired-review-{$userId}@lenya.invalid";
            $user->password = Str::random(128);
            $user->email_verified_at = null;
            $user->disabled_at = now();
            $user->remember_token = Str::random(60);
            $user->two_factor_secret = null;
            $user->two_factor_recovery_codes = null;
            $user->two_factor_confirmed_at = null;
            $user->save();
        }

        return $userIds;
    }

    private function upsertUser(string $name, string $email, string $password): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->name = $name;
        $user->password = $password;
        $user->email_verified_at ??= now();
        $user->disabled_at = null;
        $user->save();

        return $user->refresh();
    }

    private function ensurePlan(
        Tenant $tenant,
        User $actor,
        Plan $targetPlan,
        ChangeSubscriptionPlan $subscriptionPlans,
        CurrentTenant $currentTenant,
        EntitlementService $entitlements,
    ): void {
        $subscription = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->firstOrFail();

        if ((int) $subscription->plan_id === (int) $targetPlan->getKey()) {
            return;
        }

        $currentTenant->set($tenant);
        $businessWorkspaceIds = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('type', 'business')
            ->orderBy('created_at')
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id);
        $targetQuota = $entitlements->workspaceQuotaDefinition($targetPlan);

        if ($targetQuota['mode'] !== 'multi'
            && $businessWorkspaceIds->count() > (int) ($targetQuota['limit'] ?? 0)) {
            throw new RuntimeException(
                "Account [{$actor->email}] already has more business workspaces than plan [{$targetPlan->code}] permits. No workspace was removed or made read-only."
            );
        }

        $subscriptionPlans->execute(
            $tenant,
            (int) $targetPlan->getKey(),
            $actor,
        );
    }

    /**
     * @param array<string, mixed> $profile
     */
    private function ensureBusinessWorkspace(
        Tenant $tenant,
        User $owner,
        string $workspaceName,
        string $organizationName,
        array $profile,
        CreateBusinessWorkspace $businessWorkspaces,
        CurrentTenant $currentTenant,
    ): Workspace {
        $currentTenant->set($tenant);
        $workspaceSlug = Str::slug($workspaceName);
        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('type', 'business')
            ->where('slug', $workspaceSlug)
            ->first();

        $organizationAttributes = [
            'name' => $organizationName,
            'business_type' => $profile['business_type'] ?? null,
            'industry_type' => $profile['industry_type'] ?? null,
            'contracting_type' => $profile['contracting_type'] ?? null,
        ];

        if ($workspace) {
            $organization = Organization::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first();

            if (! $organization) {
                throw new RuntimeException("Review workspace [{$workspaceName}] exists without its organization.");
            }

            if ((string) $workspace->workspace_profile !== (string) $profile['id']) {
                throw new RuntimeException("Review workspace [{$workspaceName}] has an unexpected profile.");
            }

            if ($organization->business_type !== ($profile['business_type'] ?? null)
                || $organization->industry_type !== ($profile['industry_type'] ?? null)
                || $organization->contracting_type !== ($profile['contracting_type'] ?? null)) {
                throw new RuntimeException("Review workspace [{$workspaceName}] has unexpected organization profile attributes.");
            }

            return $workspace->refresh();
        }

        return $businessWorkspaces->execute(
            $owner,
            [
                'name' => $workspaceName,
                'workspace_profile' => $profile['id'],
            ],
            [
                ...$organizationAttributes,
                'country_code' => 'IR',
                'timezone' => 'Asia/Tehran',
                'currency' => 'IRR',
            ],
        );
    }

    private function ensureMainBranch(
        Tenant $tenant,
        User $owner,
        Workspace $workspace,
        CreateBranch $branches,
        CurrentTenant $currentTenant,
    ): Branch {
        $currentTenant->set($tenant);
        $organization = Organization::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        $branch = Branch::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->getKey())
            ->where('is_main', true)
            ->orderBy('id')
            ->first();

        if (! $branch) {
            $branch = $branches->execute($workspace, $owner, [
                'name' => 'شعبه اصلی آزمایشی',
                'status' => 'active',
                'is_main' => true,
                'country_code' => 'IR',
            ]);
        }

        if (! $branch->isActive()) {
            throw new RuntimeException("The review main branch for workspace [{$workspace->getKey()}] is not active.");
        }

        return $branch;
    }

    private function ensureTenantMembership(Tenant $tenant, User $member): void
    {
        $membership = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $member->getKey())
            ->lockForUpdate()
            ->first();

        if ($membership) {
            if ($membership->role !== 'member') {
                throw new RuntimeException("Cohort account [{$member->email}] has an unexpected role in tenant [{$tenant->getKey()}].");
            }

            if ($membership->status !== 'active') {
                DB::table('tenant_user')
                    ->where('id', $membership->id)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('user_id', $member->getKey())
                    ->update([
                        'status' => 'active',
                        'updated_at' => now(),
                    ]);
            }

            return;
        }

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function ensureWorkspaceMember(
        Tenant $tenant,
        User $owner,
        Workspace $workspace,
        User $member,
        ManageWorkspaceMembers $workspaceMembers,
    ): void {
        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $member->getKey())
            ->first();

        if ($membership?->status === 'active') {
            if ($membership->role !== 'member') {
                throw new RuntimeException("Cohort account [{$member->email}] has an unexpected workspace role.");
            }

            return;
        }

        if ($membership) {
            $workspaceMembers->update($workspace, $tenant, $owner, $member, 'member', 'active');

            return;
        }

        $workspaceMembers->add($workspace, $tenant, $owner, $member->email, 'member');
    }

    private function ensureBranchEmployee(
        User $owner,
        Branch $branch,
        User $employee,
        ManageBranchMembers $branchMembers,
    ): void {
        $membership = BranchMembership::withoutGlobalScopes()
            ->where('tenant_id', $branch->tenant_id)
            ->where('workspace_id', $branch->workspace_id)
            ->where('branch_id', $branch->getKey())
            ->where('user_id', $employee->getKey())
            ->first();

        if ($membership?->status === 'active') {
            if ($membership->role !== 'employee') {
                throw new RuntimeException("Cohort account [{$employee->email}] has an unexpected branch role.");
            }

            return;
        }

        if ($membership) {
            $branchMembers->update($branch, $owner, $employee, 'employee', 'active');

            return;
        }

        $branchMembers->add($branch, $owner, (int) $employee->getKey(), 'employee');
    }
}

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
use App\Services\Subscriptions\ChangeSubscriptionPlan;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class CreateLocalBusinessCohort extends Command
{
    protected $signature = 'lenya:seed-business-cohort {--password= : Password shared by all 30 local review accounts}';

    protected $description = 'Create ten local business owners, each with a business workspace, one member and one branch employee';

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

        try {
            $cohorts = DB::transaction(function () use (
                $password,
                $plans,
                $personalTenants,
                $subscriptionPlans,
                $businessWorkspaces,
                $branches,
                $workspaceMembers,
                $branchMembers,
                $currentTenant,
                $entitlements,
            ): array {
                $rows = [];

                foreach (self::PROFILE_IDS as $index => $profileId) {
                    $number = str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
                    $profile = WorkspaceProfileCatalog::find($profileId);

                    if ($profile === null) {
                        throw new RuntimeException("Workspace profile [{$profileId}] disappeared during seeding.");
                    }

                    $owner = $this->upsertUser(
                        "مالک آزمایشی کسب‌وکار {$number}",
                        "review.business.{$number}@lenya.test",
                        $password,
                    );
                    $member = $this->upsertUser(
                        "عضو آزمایشی کسب‌وکار {$number}",
                        "review.member.{$number}@lenya.test",
                        $password,
                    );
                    $employee = $this->upsertUser(
                        "کارمند آزمایشی کسب‌وکار {$number}",
                        "review.employee.{$number}@lenya.test",
                        $password,
                    );

                    $ownerTenant = $personalTenants->execute($owner);
                    $memberTenant = $personalTenants->execute($member);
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
                        $memberTenant,
                        $member,
                        $plans['personal'],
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

                    $this->ensureTenantMembership($ownerTenant, $member);
                    $this->ensureTenantMembership($ownerTenant, $employee);

                    $this->ensureWorkspaceMember(
                        $ownerTenant,
                        $owner,
                        $workspace,
                        $member,
                        $workspaceMembers,
                    );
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
                        'member' => $member,
                        'employee' => $employee,
                        'workspace' => $workspace,
                        'branch' => $branch,
                    ];
                }

                return $rows;
            }, 3);
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('Business cohort creation failed; the database transaction was rolled back: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->table(
            ['#', 'پروفایل شغلی', 'مالک', 'عضو', 'کارمند', 'Workspace ID', 'Branch ID'],
            array_map(
                static fn (array $row): array => [
                    $row['number'],
                    $row['profile'],
                    $row['owner']->email,
                    $row['member']->email,
                    $row['employee']->email,
                    $row['workspace']->getKey(),
                    $row['branch']->getKey(),
                ],
                $cohorts,
            ),
        );
        $this->newLine();
        $this->info('Created or verified: 10 business owners + 10 workspace members + 10 branch employees (30 accounts).');
        $this->info('Each owner has exactly one seeded business workspace and one active main branch.');
        $this->info('The shared password was accepted securely and is intentionally not printed.');
        $this->comment('Local review accounts only. Do not use this shared password in a public or production environment.');

        return self::SUCCESS;
    }

    private function upsertUser(string $name, string $email, string $password): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->name = $name;
        $user->password = $password;
        $user->email_verified_at ??= now();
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
            ->first();

        if ($membership) {
            if ($membership->role !== 'member') {
                throw new RuntimeException("Cohort account [{$member->email}] has an unexpected role in tenant [{$tenant->getKey()}].");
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

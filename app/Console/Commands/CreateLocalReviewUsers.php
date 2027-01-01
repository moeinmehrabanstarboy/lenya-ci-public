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
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

class CreateLocalReviewUsers extends Command
{
    protected $signature = 'lenya:seed-review-users {--password= : Password shared by all local review accounts}';

    protected $description = 'Create isolated local review accounts for Personal, Business, Growth, branch staff and platform administration';

    public function handle(
        ProvisionPersonalTenant $personalTenants,
        ChangeSubscriptionPlan $subscriptionPlans,
        CreateBusinessWorkspace $businessWorkspaces,
        CreateBranch $branches,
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

            $password = $this->secret('Password for all local review accounts');
        }

        if (! is_string($password) || mb_strlen($password) < 8) {
            $this->error('The review password must contain at least 8 characters.');

            return self::FAILURE;
        }

        $plans = Plan::query()
            ->whereIn('code', ['personal', 'business', 'growth'])
            ->where('is_active', true)
            ->get()
            ->keyBy('code');

        foreach (['personal', 'business', 'growth'] as $requiredPlan) {
            if (! $plans->has($requiredPlan)) {
                $this->error("Required legacy review plan [{$requiredPlan}] is missing or inactive. Run migrations first.");

                return self::FAILURE;
            }
        }

        try {
            $result = DB::transaction(function () use (
                $password,
                $plans,
                $personalTenants,
                $subscriptionPlans,
                $businessWorkspaces,
                $branches,
                $branchMembers,
                $currentTenant,
                $entitlements,
            ): array {
                $users = [
                    'personal' => $this->upsertUser('کاربر آزمایشی شخصی', 'review.personal@lenya.test', $password),
                    'business' => $this->upsertUser('کاربر آزمایشی کسب‌وکار', 'review.business@lenya.test', $password),
                    'growth' => $this->upsertUser('کاربر آزمایشی رشد', 'review.growth@lenya.test', $password),
                    'branch_member' => $this->upsertUser('کاربر آزمایشی عضو شعبه', 'review.branch@lenya.test', $password),
                    'platform_admin' => $this->upsertUser('مدیر کل آزمایشی لنیا', 'review.admin@lenya.test', $password),
                ];

                $tenants = [];

                foreach ($users as $key => $user) {
                    $tenants[$key] = $personalTenants->execute($user);
                }

                $this->ensurePlan($tenants['personal'], $users['personal'], $plans['personal'], $subscriptionPlans, $currentTenant, $entitlements);
                $this->ensurePlan($tenants['business'], $users['business'], $plans['business'], $subscriptionPlans, $currentTenant, $entitlements);
                $this->ensurePlan($tenants['growth'], $users['growth'], $plans['growth'], $subscriptionPlans, $currentTenant, $entitlements);
                $this->ensurePlan($tenants['branch_member'], $users['branch_member'], $plans['personal'], $subscriptionPlans, $currentTenant, $entitlements);
                $this->ensurePlan($tenants['platform_admin'], $users['platform_admin'], $plans['personal'], $subscriptionPlans, $currentTenant, $entitlements);

                $branchContexts = [];

                $retailProfile = WorkspaceProfileCatalog::find('commercial.retail');

                if ($retailProfile === null) {
                    throw new RuntimeException('The canonical retail workspace profile is missing.');
                }

                $businessWorkspace = $this->ensureBusinessWorkspace(
                    $tenants['business'],
                    $users['business'],
                    'Lenya Review Business Workspace',
                    'Lenya Review Business',
                    $retailProfile,
                    $businessWorkspaces,
                    $currentTenant,
                );
                $branchContexts[] = [
                    'tenant' => $tenants['business'],
                    'owner' => $users['business'],
                    'workspace' => $businessWorkspace,
                    'branch' => $this->ensureMainBranch($tenants['business'], $users['business'], $businessWorkspace, $branches, $currentTenant),
                ];

                $industryContexts = [];

                foreach (array_values(WorkspaceProfileCatalog::selectableProfiles()) as $index => $profile) {
                    $profileId = (string) $profile['id'];
                    $workspaceName = 'Lenya Review '.str_replace('.', '-', $profileId);
                    $organizationName = 'Lenya Review '.$profile['name'];
                    $legacyWorkspaceName = match ($index) {
                        0 => 'Lenya Review Growth Workspace 1',
                        1 => 'Lenya Review Growth Workspace 2',
                        default => null,
                    };

                    $workspace = $this->ensureBusinessWorkspace(
                        $tenants['growth'],
                        $users['growth'],
                        $workspaceName,
                        $organizationName,
                        $profile,
                        $businessWorkspaces,
                        $currentTenant,
                        $legacyWorkspaceName,
                    );
                    $branch = $this->ensureMainBranch(
                        $tenants['growth'],
                        $users['growth'],
                        $workspace,
                        $branches,
                        $currentTenant,
                    );

                    $industryContexts[] = [
                        'profile' => $profile,
                        'tenant' => $tenants['growth'],
                        'owner' => $users['growth'],
                        'workspace' => $workspace,
                        'branch' => $branch,
                    ];
                }

                $branchContexts = [...$branchContexts, ...$industryContexts];

                foreach ($branchContexts as $context) {
                    $this->attachBranchEmployee(
                        $context['tenant'],
                        $context['owner'],
                        $context['workspace'],
                        $context['branch'],
                        $users['branch_member'],
                        $branchMembers,
                        $currentTenant,
                        $entitlements,
                    );
                }

                return [
                    'users' => $users,
                    'tenants' => $tenants,
                    'branch_contexts' => $branchContexts,
                    'profile_contexts' => $industryContexts,
                ];
            }, 3);
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('Review accounts were not completed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $adminConfigured = $this->registerPlatformAdmin($result['users']['platform_admin']);
        $rows = [
            [
                'شخصی',
                $result['users']['personal']->id,
                $result['users']['personal']->email,
                'personal',
                '۱ فضای شخصی',
                '—',
            ],
            [
                'مالک کسب‌وکار',
                $result['users']['business']->id,
                $result['users']['business']->email,
                'business',
                '۱ فضای کسب‌وکار',
                '۱ شعبه',
            ],
            [
                'مالک رشد',
                $result['users']['growth']->id,
                $result['users']['growth']->email,
                'growth',
                count($result['profile_contexts']).' فضای کسب‌وکار شغلی',
                count($result['profile_contexts']).' شعبه',
            ],
            [
                'کارمند شعبه',
                $result['users']['branch_member']->id,
                $result['users']['branch_member']->email,
                'personal (حساب پایه)',
                'عضو '.(count($result['profile_contexts']) + 1).' فضای کسب‌وکار',
                'employee در '.(count($result['profile_contexts']) + 1).' شعبه',
            ],
            [
                'مدیر کل پلتفرم',
                $result['users']['platform_admin']->id,
                $result['users']['platform_admin']->email,
                'personal (حساب پایه)',
                'دسترسی مدیریتی سراسری',
                'GROWTH_PLATFORM_ADMIN_IDS',
            ],
        ];

        $this->newLine();
        $this->table(['نوع حساب', 'User ID', 'ایمیل ورود', 'پلن', 'محیط‌ها', 'دسترسی شعبه'], $rows);
        $this->newLine();

        $profileRows = array_map(
            static fn (array $context): array => [
                $context['profile']['name'],
                $context['profile']['id'],
                $context['workspace']->getKey(),
                $context['branch']->getKey(),
            ],
            $result['profile_contexts'],
        );
        $this->info('محیط‌ها و شعبه‌های آزمایشی بر اساس تمام پروفایل‌های شغلی کاتالوگ:');
        $this->table(['پروفایل شغلی', 'شناسه پروفایل', 'Workspace ID', 'Branch ID'], $profileRows);
        $this->newLine();
        $this->info('رمز عبور حساب‌ها از ورودی همین فرمان دریافت شد و عمداً در خروجی چاپ نمی‌شود.');

        if (! $adminConfigured) {
            $this->warn('برای فعال شدن پنل مدیریت، این مقدار را در .env قرار دهید و سپس php artisan config:clear اجرا کنید:');
            $this->line('GROWTH_PLATFORM_ADMIN_IDS='.implode(',', (array) config('growth.platform_admin_ids', [])));
        } else {
            $this->info('شناسه مدیر کل در GROWTH_PLATFORM_ADMIN_IDS ثبت شد؛ کش تنظیمات نیز پاک شد.');
        }

        $this->comment('این حساب‌ها فقط برای بررسی محلی هستند. رمز ساده را در هیچ محیط عمومی یا عملیاتی استفاده نکنید.');

        return self::SUCCESS;
    }

    private function upsertUser(string $name, string $email, string $password): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->name = $name;
        $user->password = $password;
        $user->email_verified_at = now();
        $user->two_factor_secret = null;
        $user->two_factor_recovery_codes = null;
        $user->two_factor_confirmed_at = null;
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
        $retainedWorkspaceIds = null;

        if ($targetQuota['mode'] !== 'multi'
            && $businessWorkspaceIds->count() > (int) ($targetQuota['limit'] ?? 0)) {
            $retainedWorkspaceIds = $businessWorkspaceIds
                ->take((int) ($targetQuota['limit'] ?? 0))
                ->values()
                ->all();
        }

        $subscriptionPlans->execute(
            $tenant,
            (int) $targetPlan->getKey(),
            $actor,
            $retainedWorkspaceIds,
        );
    }

    private function ensureBusinessWorkspace(
        Tenant $tenant,
        User $owner,
        string $workspaceName,
        string $organizationName,
        array $profile,
        CreateBusinessWorkspace $businessWorkspaces,
        CurrentTenant $currentTenant,
        ?string $legacyWorkspaceName = null,
    ): Workspace {
        $currentTenant->set($tenant);
        $workspaceSlug = \Illuminate\Support\Str::slug($workspaceName);
        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('type', 'business')
            ->where('slug', $workspaceSlug)
            ->first();
        $repurposedLegacyWorkspace = false;

        if (! $workspace && $legacyWorkspaceName !== null) {
            $workspace = Workspace::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->where('type', 'business')
                ->where('slug', \Illuminate\Support\Str::slug($legacyWorkspaceName))
                ->first();
            $repurposedLegacyWorkspace = $workspace !== null;
        }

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

            if ($repurposedLegacyWorkspace) {
                $workspace->forceFill([
                    'name' => $workspaceName,
                    'slug' => $workspaceSlug,
                    'workspace_profile' => $profile['id'],
                ])->save();

                $organization->forceFill($organizationAttributes)->save();
            } elseif ((string) $workspace->workspace_profile !== (string) $profile['id']) {
                throw new RuntimeException("Review workspace [{$workspaceName}] has an unexpected profile.");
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

    private function attachBranchEmployee(
        Tenant $tenant,
        User $owner,
        Workspace $workspace,
        Branch $branch,
        User $employee,
        ManageBranchMembers $branchMembers,
        CurrentTenant $currentTenant,
        EntitlementService $entitlements,
    ): void {
        $currentTenant->set($tenant);

        $tenantMembership = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $employee->getKey())
            ->first();

        DB::table('tenant_user')->updateOrInsert(
            [
                'tenant_id' => $tenant->getKey(),
                'user_id' => $employee->getKey(),
            ],
            [
                'role' => 'member',
                'created_at' => $tenantMembership?->created_at ?? now(),
                'updated_at' => now(),
            ],
        );

        $workspaceMembership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $employee->getKey())
            ->first();

        if (! $workspaceMembership || $workspaceMembership->status !== 'active') {
            $entitlements->assertCanAddWorkspaceMember($tenant, $workspace);
        }

        DB::table('workspace_user')->updateOrInsert(
            [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $employee->getKey(),
            ],
            [
                'role' => 'member',
                'status' => 'active',
                'created_at' => $workspaceMembership?->created_at ?? now(),
                'updated_at' => now(),
            ],
        );

        $branchMembership = BranchMembership::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('user_id', $employee->getKey())
            ->first();

        if (! $branchMembership) {
            $branchMembers->add($branch, $owner, (int) $employee->getKey(), 'employee');

            return;
        }

        if ($branchMembership->status !== 'active' || $branchMembership->role !== 'employee') {
            $branchMembers->update($branch, $owner, $employee, 'employee', 'active');
        }
    }

    private function registerPlatformAdmin(User $admin): bool
    {
        $configuredIds = array_values(array_unique(array_filter(array_map(
            'intval',
            (array) config('growth.platform_admin_ids', []),
        ), static fn (int $id): bool => $id > 0)));
        $configuredIds[] = (int) $admin->getKey();
        $configuredIds = array_values(array_unique($configuredIds));

        if (app()->environment('testing')) {
            config(['growth.platform_admin_ids' => $configuredIds]);

            return true;
        }

        $environmentPath = base_path('.env');

        if (! File::exists($environmentPath)) {
            config(['growth.platform_admin_ids' => $configuredIds]);

            return false;
        }

        $contents = File::get($environmentPath);
        $pattern = '/^GROWTH_PLATFORM_ADMIN_IDS=(.*)$/m';
        $lineFound = preg_match($pattern, $contents, $matches) === 1;
        $environmentIds = [];

        if ($lineFound) {
            $rawValue = trim($matches[1], " \t\n\r\0\x0B\"'");
            $environmentIds = array_values(array_unique(array_filter(array_map(
                'intval',
                explode(',', $rawValue),
            ), static fn (int $id): bool => $id > 0)));
        }

        $allIds = array_values(array_unique([...$configuredIds, ...$environmentIds]));
        $newLine = 'GROWTH_PLATFORM_ADMIN_IDS='.implode(',', $allIds);

        if ($lineFound) {
            $contents = preg_replace($pattern, $newLine, $contents, 1) ?? $contents;
        } else {
            $contents = rtrim($contents)."\n\n".$newLine."\n";
        }

        if (File::put($environmentPath, $contents) === false) {
            config(['growth.platform_admin_ids' => $allIds]);

            return false;
        }

        Artisan::call('config:clear');
        config(['growth.platform_admin_ids' => $allIds]);

        return true;
    }
}

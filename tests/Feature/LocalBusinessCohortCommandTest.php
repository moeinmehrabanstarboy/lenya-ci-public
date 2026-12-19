<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class LocalBusinessCohortCommandTest extends TestCase
{
    use RefreshDatabase;

    private const PROFILES = [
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

    public function test_it_creates_one_admin_ten_isolated_business_owners_and_one_employee_for_each(): void
    {
        $password = bin2hex(random_bytes(24));
        $commandOutput = new BufferedOutput;
        $exitCode = Artisan::call('lenya:seed-business-cohort', [
            '--password' => $password,
        ], $commandOutput);

        $output = $commandOutput->fetch();
        $this->assertSame(0, $exitCode, $output);
        $this->assertStringNotContainsString($password, $output);
        $this->assertStringContainsString('21 accounts', $output);
        $this->assertStringContainsString('GROWTH_PLATFORM_ADMIN_IDS=', $output);

        $admin = User::query()->where('email', 'review.admin@lenya.test')->firstOrFail();
        $this->assertTrue(Hash::check($password, $admin->password));
        $this->assertNotNull($admin->email_verified_at);
        $this->assertSame(1, $admin->tenants()->count());
        $adminTenant = Tenant::query()->where('personal_owner_id', $admin->getKey())->firstOrFail();
        $adminSubscription = Subscription::withoutGlobalScopes()->where('tenant_id', $adminTenant->getKey())->firstOrFail();
        $this->assertSame('personal', Plan::query()->findOrFail($adminSubscription->plan_id)->code);

        $expectedEmails = ['review.admin@lenya.test'];

        foreach (self::PROFILES as $index => $profileId) {
            $number = str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
            $owner = User::query()->where('email', "review.business.{$number}@lenya.test")->firstOrFail();
            $employee = User::query()->where('email', "review.employee.{$number}@lenya.test")->firstOrFail();
            $expectedEmails[] = $owner->email;
            $expectedEmails[] = $employee->email;

            foreach ([$owner, $employee] as $user) {
                $this->assertTrue(Hash::check($password, $user->password));
                $this->assertNotNull($user->email_verified_at);
                $this->assertDatabaseHas('tenants', [
                    'personal_owner_id' => $user->getKey(),
                ]);
            }

            $ownerTenant = Tenant::query()
                ->where('personal_owner_id', $owner->getKey())
                ->firstOrFail();
            $subscription = Subscription::withoutGlobalScopes()
                ->where('tenant_id', $ownerTenant->getKey())
                ->firstOrFail();
            $this->assertSame('business', Plan::query()->findOrFail($subscription->plan_id)->code);

            $workspaces = Workspace::withoutGlobalScopes()
                ->where('tenant_id', $ownerTenant->getKey())
                ->where('type', 'business')
                ->get();
            $this->assertCount(1, $workspaces);
            $workspace = $workspaces->first();
            $this->assertSame($profileId, $workspace->workspace_profile);
            $profile = WorkspaceProfileCatalog::find($profileId);
            $this->assertNotNull($profile);

            $this->assertDatabaseHas('organizations', [
                'tenant_id' => $ownerTenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'business_type' => $profile['business_type'] ?? null,
                'industry_type' => $profile['industry_type'] ?? null,
                'contracting_type' => $profile['contracting_type'] ?? null,
            ]);

            $branch = Branch::withoutGlobalScopes()
                ->where('tenant_id', $ownerTenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_main', true)
                ->where('status', 'active')
                ->firstOrFail();

            $employeeTenant = Tenant::query()
                ->where('personal_owner_id', $employee->getKey())
                ->firstOrFail();
            $employeeSubscription = Subscription::withoutGlobalScopes()
                ->where('tenant_id', $employeeTenant->getKey())
                ->firstOrFail();
            $this->assertSame('personal', Plan::query()->findOrFail($employeeSubscription->plan_id)->code);

            $this->assertDatabaseHas('tenant_user', [
                'tenant_id' => $ownerTenant->getKey(),
                'user_id' => $employee->getKey(),
                'role' => 'member',
            ]);
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $ownerTenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $employee->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
            $this->assertDatabaseHas('branch_memberships', [
                'tenant_id' => $ownerTenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'user_id' => $employee->getKey(),
                'role' => 'employee',
                'status' => 'active',
            ]);
        }

        $this->assertSame(21, User::query()->whereIn('email', $expectedEmails)->count());
        $this->assertSame(10, DB::table('branch_memberships')
            ->whereIn('user_id', User::query()
                ->where('email', 'like', 'review.employee.%@lenya.test')
                ->select('id'))
            ->where('role', 'employee')
            ->where('status', 'active')
            ->count());
        $this->assertSame(0, User::query()->where('email', 'like', 'review.member.%@lenya.test')->count());
    }

    public function test_reset_recreates_only_the_managed_review_cohort_and_is_transactional(): void
    {
        $firstPassword = bin2hex(random_bytes(24));
        $firstOutput = new BufferedOutput;
        $firstExitCode = Artisan::call('lenya:seed-business-cohort', [
            '--password' => $firstPassword,
        ], $firstOutput);
        $this->assertSame(0, $firstExitCode, $firstOutput->fetch());

        $oldOwnerId = User::query()
            ->where('email', 'review.business.01@lenya.test')
            ->value('id');
        $oldAdminId = User::query()
            ->where('email', 'review.admin@lenya.test')
            ->value('id');

        $nextPassword = bin2hex(random_bytes(24));
        $resetOutput = new BufferedOutput;
        $exitCode = Artisan::call('lenya:seed-business-cohort', [
            '--password' => $nextPassword,
            '--reset' => true,
        ], $resetOutput);
        $output = $resetOutput->fetch();

        $this->assertSame(0, $exitCode, $output);
        $this->assertStringNotContainsString($nextPassword, $output);
        $this->assertNotSame($oldOwnerId, User::query()
            ->where('email', 'review.business.01@lenya.test')
            ->value('id'));
        $this->assertNotSame($oldAdminId, User::query()
            ->where('email', 'review.admin@lenya.test')
            ->value('id'));
        $this->assertSame(0, User::query()->where('email', 'like', 'review.member.%@lenya.test')->count());
        $this->assertTrue(Hash::check($nextPassword, User::query()
            ->where('email', 'review.business.01@lenya.test')
            ->firstOrFail()->password));
        $this->assertSame(10, Workspace::withoutGlobalScopes()
            ->where('type', 'business')
            ->where('slug', 'like', 'lenya-review-business-%')
            ->count());
    }

    public function test_reset_refuses_to_delete_a_review_tenant_that_has_an_unmanaged_member(): void
    {
        $password = bin2hex(random_bytes(24));
        $seedOutput = new BufferedOutput;
        $seedExitCode = Artisan::call('lenya:seed-business-cohort', [
            '--password' => $password,
        ], $seedOutput);
        $this->assertSame(0, $seedExitCode, $seedOutput->fetch());

        $owner = User::query()->where('email', 'review.business.01@lenya.test')->firstOrFail();
        $tenant = Tenant::query()->where('personal_owner_id', $owner->getKey())->firstOrFail();
        $outsider = User::factory()->create();
        $tenant->users()->attach($outsider->getKey(), ['role' => 'member']);
        $userCount = User::query()->count();

        $resetOutput = new BufferedOutput;
        $exitCode = Artisan::call('lenya:seed-business-cohort', [
            '--password' => bin2hex(random_bytes(24)),
            '--reset' => true,
        ], $resetOutput);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('outside the managed review cohort', $resetOutput->fetch());
        $this->assertSame($userCount, User::query()->count());
        $this->assertDatabaseHas('users', ['id' => $owner->getKey()]);
        $this->assertDatabaseHas('users', ['id' => $outsider->getKey()]);
        $this->assertDatabaseHas('tenants', ['id' => $tenant->getKey()]);
    }
}

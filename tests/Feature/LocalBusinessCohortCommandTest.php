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

    public function test_it_creates_ten_isolated_business_workspaces_with_a_member_and_employee_for_each_and_is_idempotent(): void
    {
        $password = bin2hex(random_bytes(24));
        $firstCommandOutput = new BufferedOutput;
        $firstExitCode = Artisan::call('lenya:seed-business-cohort', [
            '--password' => $password,
        ], $firstCommandOutput);

        $firstOutput = $firstCommandOutput->fetch();
        $this->assertSame(0, $firstExitCode, $firstOutput);
        $this->assertStringNotContainsString($password, $firstOutput);
        $this->assertStringContainsString('30 accounts', $firstOutput);

        foreach (self::PROFILES as $index => $profileId) {
            $number = str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
            $owner = User::query()->where('email', "review.business.{$number}@lenya.test")->firstOrFail();
            $member = User::query()->where('email', "review.member.{$number}@lenya.test")->firstOrFail();
            $employee = User::query()->where('email', "review.employee.{$number}@lenya.test")->firstOrFail();

            foreach ([$owner, $member, $employee] as $user) {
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
            $businessPlan = Plan::query()->findOrFail($subscription->plan_id);
            $this->assertSame('business', $businessPlan->code);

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

            foreach ([$member, $employee] as $staff) {
                $staffTenant = Tenant::query()
                    ->where('personal_owner_id', $staff->getKey())
                    ->firstOrFail();
                $staffSubscription = Subscription::withoutGlobalScopes()
                    ->where('tenant_id', $staffTenant->getKey())
                    ->firstOrFail();
                $this->assertSame('personal', Plan::query()->findOrFail($staffSubscription->plan_id)->code);

                $this->assertDatabaseHas('tenant_user', [
                    'tenant_id' => $ownerTenant->getKey(),
                    'user_id' => $staff->getKey(),
                    'role' => 'member',
                ]);
                $this->assertDatabaseHas('workspace_user', [
                    'tenant_id' => $ownerTenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'user_id' => $staff->getKey(),
                    'role' => 'member',
                    'status' => 'active',
                ]);
            }

            $this->assertDatabaseHas('branch_memberships', [
                'tenant_id' => $ownerTenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'user_id' => $employee->getKey(),
                'role' => 'employee',
                'status' => 'active',
            ]);

            $this->assertDatabaseMissing('branch_memberships', [
                'tenant_id' => $ownerTenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'user_id' => $member->getKey(),
                'status' => 'active',
            ]);
        }

        $expectedEmails = [];

        for ($index = 1; $index <= 10; $index++) {
            $number = str_pad((string) $index, 2, '0', STR_PAD_LEFT);
            $expectedEmails[] = "review.business.{$number}@lenya.test";
            $expectedEmails[] = "review.member.{$number}@lenya.test";
            $expectedEmails[] = "review.employee.{$number}@lenya.test";
        }

        $this->assertSame(30, User::query()->whereIn('email', $expectedEmails)->count());
        $this->assertSame(10, DB::table('branch_memberships')
            ->whereIn('user_id', User::query()
                ->where('email', 'like', 'review.employee.%@lenya.test')
                ->select('id'))
            ->where('role', 'employee')
            ->where('status', 'active')
            ->count());

        $retryPassword = bin2hex(random_bytes(24));
        $secondCommandOutput = new BufferedOutput;
        $secondExitCode = Artisan::call('lenya:seed-business-cohort', [
            '--password' => $retryPassword,
        ], $secondCommandOutput);

        $secondOutput = $secondCommandOutput->fetch();
        $this->assertSame(0, $secondExitCode, $secondOutput);
        $this->assertStringNotContainsString($retryPassword, $secondOutput);
        $this->assertSame(30, User::query()->whereIn('email', $expectedEmails)->count());

        foreach ($expectedEmails as $email) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertTrue(Hash::check($retryPassword, $user->password));
        }

        for ($index = 1; $index <= 10; $index++) {
            $number = str_pad((string) $index, 2, '0', STR_PAD_LEFT);
            $owner = User::query()->where('email', "review.business.{$number}@lenya.test")->firstOrFail();
            $tenant = Tenant::query()->where('personal_owner_id', $owner->getKey())->firstOrFail();
            $this->assertSame(1, Workspace::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->where('type', 'business')
                ->count());
        }
    }
}

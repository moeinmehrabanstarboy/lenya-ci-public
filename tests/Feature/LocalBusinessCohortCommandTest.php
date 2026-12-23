<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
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
                $this->assertNull($user->disabled_at);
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
                'status' => 'active',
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

    public function test_idempotent_seed_reactivates_an_inactive_tenant_membership_and_restores_sidebar_access(): void
    {
        $password = bin2hex(random_bytes(24));
        $firstOutput = new BufferedOutput;
        $firstExitCode = Artisan::call('lenya:seed-business-cohort', [
            '--password' => $password,
        ], $firstOutput);
        $this->assertSame(0, $firstExitCode, $firstOutput->fetch());

        $owner = User::query()->where('email', 'review.business.01@lenya.test')->firstOrFail();
        $employee = User::query()->where('email', 'review.employee.01@lenya.test')->firstOrFail();
        $ownerTenant = Tenant::query()->where('personal_owner_id', $owner->getKey())->firstOrFail();
        $employeeTenant = Tenant::query()->where('personal_owner_id', $employee->getKey())->firstOrFail();
        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $ownerTenant->getKey())
            ->where('type', 'business')
            ->firstOrFail();

        DB::table('tenant_user')
            ->where('tenant_id', $ownerTenant->getKey())
            ->where('user_id', $employee->getKey())
            ->update(['status' => 'inactive']);

        $this->assertFalse($employee->tenants()->whereKey($ownerTenant->getKey())->exists());

        $secondOutput = new BufferedOutput;
        $secondExitCode = Artisan::call('lenya:seed-business-cohort', [
            '--password' => $password,
        ], $secondOutput);
        $this->assertSame(0, $secondExitCode, $secondOutput->fetch());

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $ownerTenant->getKey(),
            'user_id' => $employee->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $this->assertTrue($employee->fresh()->tenants()->whereKey($ownerTenant->getKey())->exists());

        $this->actingAs($employee)
            ->withSession([
                'current_tenant_id' => $employeeTenant->getKey(),
                'current_workspace_id' => $employeeTenant->personalWorkspace()->value('id'),
            ])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where(
                'tenancy.availableWorkspaces',
                fn ($available) => collect($available)->contains(
                    fn (array $item): bool => (int) $item['id'] === (int) $workspace->getKey(),
                ),
            ));
    }

    public function test_reset_retires_prior_accounts_archives_old_workspaces_and_preserves_audit_history(): void
    {
        $firstPassword = bin2hex(random_bytes(24));
        $firstOutput = new BufferedOutput;
        $firstExitCode = Artisan::call('lenya:seed-business-cohort', [
            '--password' => $firstPassword,
        ], $firstOutput);
        $this->assertSame(0, $firstExitCode, $firstOutput->fetch());

        $oldOwner = User::query()
            ->where('email', 'review.business.01@lenya.test')
            ->firstOrFail();
        $oldOwnerId = (int) $oldOwner->getKey();
        $oldEmployeeId = (int) User::query()
            ->where('email', 'review.employee.01@lenya.test')
            ->value('id');
        $oldAdminId = (int) User::query()
            ->where('email', 'review.admin@lenya.test')
            ->value('id');
        $oldTenant = Tenant::query()->where('personal_owner_id', $oldOwnerId)->firstOrFail();
        $oldWorkspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $oldTenant->getKey())
            ->where('type', 'business')
            ->firstOrFail();
        $legacyBranchUser = User::factory()->create([
            'email' => 'review.branch@lenya.test',
        ]);
        $oldTenant->users()->attach($legacyBranchUser->getKey(), ['role' => 'member']);
        $oldWorkspace->users()->attach($legacyBranchUser->getKey(), [
            'tenant_id' => $oldTenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $oldBranch = Branch::withoutGlobalScopes()
            ->where('tenant_id', $oldTenant->getKey())
            ->where('workspace_id', $oldWorkspace->getKey())
            ->where('is_main', true)
            ->firstOrFail();

        // The seed command uses multiple Tenant contexts; restore the fixture's
        // Tenant explicitly before calling a service that reads CurrentTenant.
        app(CurrentTenant::class)->set($oldTenant);

        app(ManageBranchMembers::class)->add(
            $oldBranch,
            $oldOwner,
            (int) $legacyBranchUser->getKey(),
            'employee',
        );
        $legacyBranchUserId = (int) $legacyBranchUser->getKey();
        $oldAuditCount = DB::table('audit_events')
            ->where('tenant_id', $oldTenant->getKey())
            ->where('workspace_id', $oldWorkspace->getKey())
            ->count();
        $this->assertGreaterThan(0, $oldAuditCount);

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

        $retiredBranchUser = User::query()->findOrFail($legacyBranchUserId);
        $this->assertSame("retired-review-{$legacyBranchUserId}@lenya.invalid", $retiredBranchUser->email);
        $this->assertNotNull($retiredBranchUser->disabled_at);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $oldTenant->getKey(),
            'user_id' => $legacyBranchUserId,
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $oldTenant->getKey(),
            'workspace_id' => $oldWorkspace->getKey(),
            'user_id' => $legacyBranchUserId,
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('branch_memberships', [
            'tenant_id' => $oldTenant->getKey(),
            'workspace_id' => $oldWorkspace->getKey(),
            'branch_id' => $oldBranch->getKey(),
            'user_id' => $legacyBranchUserId,
            'status' => 'inactive',
        ]);

        $retiredOwner = User::query()->findOrFail($oldOwnerId);
        $this->assertSame("retired-review-{$oldOwnerId}@lenya.invalid", $retiredOwner->email);
        $this->assertNull($retiredOwner->email_verified_at);
        $this->assertNotNull($retiredOwner->disabled_at);
        $this->assertFalse(Hash::check($firstPassword, $retiredOwner->password));
        $this->assertNotNull(Workspace::withoutGlobalScopes()->findOrFail($oldWorkspace->getKey())->archived_at);
        // Owner membership remains as durable identity history; the account
        // is disabled and the Workspace is archived to revoke all access.
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $oldTenant->getKey(),
            'workspace_id' => $oldWorkspace->getKey(),
            'user_id' => $oldOwnerId,
            'role' => 'owner',
            'status' => 'active',
        ]);
        $this->assertSame('inactive', DB::table('branch_memberships')
            ->where('tenant_id', $oldTenant->getKey())
            ->where('workspace_id', $oldWorkspace->getKey())
            ->where('user_id', $oldEmployeeId)
            ->value('status'));
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $oldTenant->getKey(),
            'user_id' => $oldOwnerId,
            'role' => 'owner',
            'status' => 'active',
        ]);
        $this->assertSame(1, $retiredOwner->tenants()->count());
        $this->assertTrue(Workspace::withoutGlobalScopes()
            ->where('tenant_id', $oldTenant->getKey())
            ->whereKey($oldWorkspace->getKey())
            ->exists());
        $this->assertTrue($oldTenant->users()->whereKey($oldOwnerId)->exists());

        $this->actingAs($retiredOwner)
            ->withSession([
                'current_tenant_id' => $oldTenant->getKey(),
                'current_workspace_id' => $oldWorkspace->getKey(),
            ])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionMissing('current_tenant_id')
            ->assertSessionMissing('current_workspace_id');

        $this->assertSame(
            $oldAuditCount,
            DB::table('audit_events')
                ->where('tenant_id', $oldTenant->getKey())
                ->where('workspace_id', $oldWorkspace->getKey())
                ->count(),
        );
        $newAdminId = (int) User::query()
            ->where('email', 'review.admin@lenya.test')
            ->value('id');
        $allowlistLine = null;

        foreach (preg_split('/\\r\\n|\\r|\\n/', $output) ?: [] as $line) {
            if (str_starts_with(trim($line), 'GROWTH_PLATFORM_ADMIN_IDS=')) {
                $allowlistLine = trim($line);
                break;
            }
        }

        $this->assertNotNull($allowlistLine);
        $allowlistValue = substr($allowlistLine, strlen('GROWTH_PLATFORM_ADMIN_IDS='));
        preg_match_all('/\\d+/', $allowlistValue, $allowlistMatches);
        $allowlistIds = array_map('intval', $allowlistMatches[0]);
        $this->assertContains(
            $newAdminId,
            $allowlistIds,
            sprintf('New admin ID was not present in the emitted allowlist. Line: %s; parsed IDs: %s', $allowlistLine, json_encode($allowlistIds)),
        );
        $this->assertNotContains($oldAdminId, $allowlistIds);
        $this->assertSame(0, User::query()->where('email', 'like', 'review.member.%@lenya.test')->count());
        $this->assertTrue(Hash::check($nextPassword, User::query()
            ->where('email', 'review.business.01@lenya.test')
            ->firstOrFail()->password));
        $this->assertSame(10, Workspace::withoutGlobalScopes()
            ->where('type', 'business')
            ->whereNull('archived_at')
            ->where('slug', 'like', 'lenya-review-business-%')
            ->count());
    }

    public function test_reset_deactivates_known_review_identity_in_an_unrelated_tenant_without_archiving_that_tenant(): void
    {
        $password = bin2hex(random_bytes(24));
        $seedOutput = new BufferedOutput;
        $seedExitCode = Artisan::call('lenya:seed-business-cohort', [
            '--password' => $password,
        ], $seedOutput);
        $this->assertSame(0, $seedExitCode, $seedOutput->fetch());

        $legacyBranchUser = User::factory()->create([
            'email' => 'review.branch@lenya.test',
        ]);
        $externalOwner = User::factory()->create();
        $externalTenant = app(ProvisionPersonalTenant::class)->execute($externalOwner);
        $externalWorkspace = $externalTenant->personalWorkspace()->firstOrFail();

        $externalTenant->users()->attach($legacyBranchUser->getKey(), [
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $externalTenant->getKey(),
            'user_id' => $legacyBranchUser->getKey(),
            'status' => 'active',
        ]);

        $resetOutput = new BufferedOutput;
        $exitCode = Artisan::call('lenya:seed-business-cohort', [
            '--password' => bin2hex(random_bytes(24)),
            '--reset' => true,
        ], $resetOutput);
        $output = $resetOutput->fetch();

        $this->assertSame(0, $exitCode, $output);
        $this->assertDatabaseHas('users', [
            'id' => $legacyBranchUser->getKey(),
            'email' => "retired-review-{$legacyBranchUser->getKey()}@lenya.invalid",
        ]);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $externalTenant->getKey(),
            'user_id' => $legacyBranchUser->getKey(),
            'status' => 'inactive',
        ]);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $externalTenant->getKey(),
            'user_id' => $externalOwner->getKey(),
            'status' => 'active',
        ]);
        $this->assertNull($externalWorkspace->fresh()->archived_at);
        $this->assertDatabaseHas('workspaces', [
            'id' => $externalWorkspace->getKey(),
            'tenant_id' => $externalTenant->getKey(),
            'archived_at' => null,
        ]);
    }

    public function test_reset_refuses_to_archive_a_review_tenant_that_has_an_unmanaged_member(): void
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

        $output = $resetOutput->fetch();
        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('outside the review cohort', $output);
        $this->assertStringContainsString($outsider->email, $output);
        $this->assertStringContainsString('tenant_user', $output);
        $this->assertSame($userCount, User::query()->count());
        $this->assertDatabaseHas('users', ['id' => $owner->getKey()]);
        $this->assertDatabaseHas('users', ['id' => $outsider->getKey()]);
        $this->assertDatabaseHas('tenants', ['id' => $tenant->getKey()]);
    }
}

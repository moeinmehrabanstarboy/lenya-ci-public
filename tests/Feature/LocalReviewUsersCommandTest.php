<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LocalReviewUsersCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_plan_owners_branch_employee_and_platform_admin_idempotently(): void
    {
        $firstExitCode = Artisan::call('lenya:seed-review-users', [
            '--password' => '12345678',
        ]);
        $this->assertSame(0, $firstExitCode);
        $firstOutput = Artisan::output();
        $this->assertStringNotContainsString('12345678', $firstOutput);
        $this->assertStringContainsString('عمداً در خروجی چاپ نمی‌شود', $firstOutput);

        $secondExitCode = Artisan::call('lenya:seed-review-users', [
            '--password' => '12345678',
        ]);
        $this->assertSame(0, $secondExitCode);
        $this->assertStringNotContainsString('12345678', Artisan::output());

        $expectedPlans = [
            'review.personal@lenya.test' => 'personal',
            'review.business@lenya.test' => 'business',
            'review.growth@lenya.test' => 'growth',
            'review.branch@lenya.test' => 'personal',
            'review.admin@lenya.test' => 'personal',
        ];

        foreach ($expectedPlans as $email => $planCode) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertTrue(Hash::check('12345678', $user->password));
            $this->assertNotNull($user->email_verified_at);

            $tenant = Tenant::query()
                ->where('personal_owner_id', $user->getKey())
                ->firstOrFail();
            $subscription = Subscription::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->firstOrFail();
            $plan = Plan::query()->findOrFail($subscription->plan_id);

            $this->assertSame($planCode, $plan->code);
        }

        $businessUser = User::query()->where('email', 'review.business@lenya.test')->firstOrFail();
        $businessTenant = Tenant::query()->where('personal_owner_id', $businessUser->getKey())->firstOrFail();
        $this->assertSame(1, Workspace::withoutGlobalScopes()
            ->where('tenant_id', $businessTenant->getKey())
            ->where('type', 'business')
            ->count());

        $growthUser = User::query()->where('email', 'review.growth@lenya.test')->firstOrFail();
        $growthTenant = Tenant::query()->where('personal_owner_id', $growthUser->getKey())->firstOrFail();
        $this->assertSame(2, Workspace::withoutGlobalScopes()
            ->where('tenant_id', $growthTenant->getKey())
            ->where('type', 'business')
            ->count());

        $branchEmployee = User::query()->where('email', 'review.branch@lenya.test')->firstOrFail();
        $memberships = DB::table('branch_memberships')
            ->where('user_id', $branchEmployee->getKey())
            ->where('status', 'active')
            ->where('role', 'employee')
            ->get();
        $this->assertCount(3, $memberships);

        $this->assertSame(3, DB::table('workspace_user')
            ->where('user_id', $branchEmployee->getKey())
            ->where('status', 'active')
            ->where('role', 'member')
            ->count());

        $platformAdmin = User::query()->where('email', 'review.admin@lenya.test')->firstOrFail();
        $this->assertContains((int) $platformAdmin->getKey(), config('growth.platform_admin_ids', []));

        $this->assertSame(5, User::query()
            ->whereIn('email', array_keys($expectedPlans))
            ->count());
    }
}

<?php

namespace Tests\Feature\Growth;

use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GrowthAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_growth_admin_requires_explicit_platform_admin_allowlist(): void
    {
        $user = User::factory()->create();
        config(['growth.platform_admin_ids' => []]);

        $this->actingAs($user)
            ->get('/admin/growth')
            ->assertForbidden();
    }

    public function test_allowlisted_platform_admin_can_open_growth_dashboard_without_tenant_membership(): void
    {
        $user = User::factory()->create();
        config(['growth.platform_admin_ids' => [$user->id]]);

        $this->actingAs($user)
            ->get('/admin/growth')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/growth/dashboard')
                ->where('growth.isPlatformAdmin', true));
    }

    public function test_disabled_allowlisted_admin_is_denied_using_persisted_account_state(): void
    {
        $user = User::factory()->create();
        config(['growth.platform_admin_ids' => [$user->id]]);

        $this->actingAs($user);
        DB::table('users')
            ->where('id', $user->getKey())
            ->update(['disabled_at' => now()]);

        $this->get('/admin/growth')->assertForbidden();
    }

    public function test_announcement_write_rechecks_admin_account_after_middleware_authorization(): void
    {
        $user = User::factory()->create();
        config(['growth.platform_admin_ids' => [$user->id]]);
        $disabledDuringMiddleware = false;

        DB::listen(function (QueryExecuted $query) use ($user, &$disabledDuringMiddleware): void {
            $sql = strtolower($query->sql);

            if (
                ! $disabledDuringMiddleware
                && str_contains($sql, 'select')
                && str_contains($sql, 'users')
                && str_contains($sql, 'disabled_at')
                && str_contains($sql, 'is null')
            ) {
                $disabledDuringMiddleware = true;
                DB::table('users')
                    ->where('id', $user->getKey())
                    ->update(['disabled_at' => now()]);
            }
        });

        $this->actingAs($user)
            ->post(route('admin.growth.announcements.store'), [
                'title' => 'اعلان آزمایشی',
                'body' => 'متن اعلان برای آزمون مرز هویت مدیر پلتفرم.',
            ])
            ->assertForbidden();

        $this->assertTrue($disabledDuringMiddleware);
        $this->assertDatabaseCount('platform_announcements', 0);
    }

    public function test_regular_users_do_not_receive_growth_platform_admin_navigation_access(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        config(['growth.platform_admin_ids' => []]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('growth.isPlatformAdmin', false));
    }
}

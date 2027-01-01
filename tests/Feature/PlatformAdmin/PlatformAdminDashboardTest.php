<?php

namespace Tests\Feature\PlatformAdmin;

use App\Http\Middleware\EnsureGrowthPlatformAdmin;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PlatformAdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_can_view_the_main_dashboard_with_global_user_counts(): void
    {
        $admin = User::factory()->create();
        User::factory()->create(['name' => 'Recent platform user']);

        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/dashboard')
                ->where('growth.isPlatformAdmin', true)
                ->where('overview.users.total', 2)
                ->where('overview.users.new_this_week', 2)
                ->where('overview.platform_admins', 1)
                ->has('overview.payments')
                ->where('overview.payments.pending_older_than_30m', 0)
                ->where('overview.payments.refund_review', 0)
                ->where('overview.payments.unprocessed_webhook_events_older_than_15m', 0)
                ->has('overview.payments.unprocessed_webhook_events_by_provider')
                ->has('recentUsers', 2)
                ->has('recentWorkspaces'));
    }

    public function test_platform_admin_can_open_the_dashboard_through_an_inertia_visit_without_a_tenant(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->get('/admin')
            ->assertOk()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'admin/dashboard')
            ->assertJsonPath('props.growth.isPlatformAdmin', true);
    }

    public function test_platform_admin_landing_redirect_after_login_does_not_require_a_tenant(): void
    {
        $password = 'platform-admin-login-test-password';
        $admin = User::factory()->create([
            'email' => 'platform-admin-no-tenant@lenya.test',
            'password' => $password,
        ]);
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->get('/admin')->assertRedirect(route('login'));

        $this->post(route('login.store'), [
            'email' => $admin->email,
            'password' => $password,
        ])->assertRedirect(route('admin.dashboard', absolute: false));

        $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
        ])
            ->get('/admin')
            ->assertOk()
            ->assertJsonPath('component', 'admin/dashboard')
            ->assertJsonPath('props.growth.isPlatformAdmin', true);
    }

    public function test_disabled_allowlisted_platform_admin_is_logged_out_and_platform_admin_guard_denies_access(): void
    {
        $admin = User::factory()->create(['disabled_at' => now()]);
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        // The global web middleware runs first and logs disabled accounts out.
        $this->actingAs($admin)
            ->get('/admin')
            ->assertRedirect(route('login'));

        $this->assertGuest();

        // Keep the platform-admin boundary independently defensive if it is
        // ever mounted outside the normal web middleware stack.
        $request = Request::create('/admin/account-deletion-requests', 'GET');
        $request->setUserResolver(static fn (): User => $admin);

        try {
            app(EnsureGrowthPlatformAdmin::class)->handle(
                $request,
                static fn () => response()->noContent(),
            );

            $this->fail('A disabled allowlisted account must not pass the platform-admin guard.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_regular_users_cannot_access_the_main_platform_admin_dashboard(): void
    {
        $user = User::factory()->create();
        config(['growth.platform_admin_ids' => []]);

        $this->actingAs($user)
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_platform_dashboard_counts_archived_workspaces_without_freeing_capacity(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        app(CurrentTenant::class)->set($tenant);

        $creator = app(CreateBusinessWorkspace::class);
        $first = $creator->execute(
            $owner,
            ['name' => 'Platform active workspace'],
            ['name' => 'Platform active organization', 'business_type' => 'retail'],
        );
        $second = $creator->execute(
            $owner,
            ['name' => 'Platform archived workspace'],
            ['name' => 'Platform archived organization', 'business_type' => 'retail'],
        );
        DB::table('workspaces')->where('id', $second->getKey())->update(['archived_at' => now()]);

        config(['growth.platform_admin_ids' => [(int) $owner->getKey()]]);

        $this->actingAs($owner)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('overview.workspaces.total', 3)
                ->where('overview.workspaces.active', 2)
                ->where('overview.workspaces.archived', 1)
                ->where('overview.workspaces.business', 2)
                ->where('overview.workspaces.personal', 1));
    }


}

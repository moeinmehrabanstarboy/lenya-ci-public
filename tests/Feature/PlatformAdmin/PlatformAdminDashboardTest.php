<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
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
                ->has('recentUsers', 2)
                ->has('recentWorkspaces'));
    }

    public function test_regular_users_cannot_access_the_main_platform_admin_dashboard(): void
    {
        $user = User::factory()->create();
        config(['growth.platform_admin_ids' => []]);

        $this->actingAs($user)
            ->get('/admin')
            ->assertForbidden();
    }
}

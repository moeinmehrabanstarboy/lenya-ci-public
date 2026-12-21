<?php

namespace Tests\Feature\Growth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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


    public function test_disabled_account_cannot_open_growth_admin_even_when_allowlisted(): void
    {
        $user = User::factory()->create(['disabled_at' => now()]);
        config(['growth.platform_admin_ids' => [$user->getKey()]]);

        $this->actingAs($user)
            ->get('/admin/growth')
            ->assertRedirect(route('login'));

        $this->assertGuest();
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

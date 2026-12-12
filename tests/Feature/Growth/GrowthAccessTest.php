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
            ->assertInertia(fn ($page) => $page->component('admin/growth/dashboard'));
    }
}

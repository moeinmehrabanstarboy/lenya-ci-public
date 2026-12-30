<?php

namespace Tests\Feature\Growth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrowthDemoHttpMethodTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_run_url_redirects_to_demo_index_without_creating_a_session(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $this->actingAs($admin)
            ->get('/admin/growth/demos/gaming/run')
            ->assertRedirect(route('admin.growth.demos.index'))
            ->assertSessionHas('demo_notice');

        $this->assertDatabaseCount('growth_demo_sessions', 0);
        $this->assertDatabaseCount('growth_demo_events', 0);
    }

    public function test_get_run_url_rejects_unknown_scenarios(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $this->actingAs($admin)
            ->get('/admin/growth/demos/not-a-scenario/run')
            ->assertNotFound();

        $this->assertDatabaseCount('growth_demo_sessions', 0);
    }
}

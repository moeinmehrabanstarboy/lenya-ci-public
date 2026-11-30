<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    public function test_new_users_receive_a_personal_tenant_and_workspace(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();

        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
        ]);

        $userId = (int) $this->app['db']->table('users')
            ->where('email', 'test@example.com')
            ->value('id');

        $tenantId = (int) $this->app['db']->table('tenants')
            ->where('created_by', $userId)
            ->value('id');

        $this->assertGreaterThan(0, $tenantId);

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'role' => 'owner',
        ]);

        $this->assertDatabaseHas('workspaces', [
            'tenant_id' => $tenantId,
            'type' => 'personal',
            'name' => 'فضای شخصی',
            'slug' => 'personal',
            'personal_tenant_id' => $tenantId,
        ]);

        $workspaceId = (int) $this->app['db']->table('workspaces')
            ->where('tenant_id', $tenantId)
            ->where('type', 'personal')
            ->value('id');

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'user_id' => $userId,
            'role' => 'owner',
            'status' => 'active',
        ]);

        $personalPlanId = (int) $this->app['db']->table('plans')
            ->where('code', 'personal')
            ->value('id');

        $this->assertDatabaseHas('subscriptions', [
            'tenant_id' => $tenantId,
            'plan_id' => $personalPlanId,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('subscription_events', [
            'tenant_id' => $tenantId,
            'event_type' => 'provisioned',
            'to_plan_id' => $personalPlanId,
            'actor_user_id' => $userId,
        ]);
    }
}

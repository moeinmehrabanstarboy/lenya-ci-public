<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get(route('dashboard'))->assertOk();
    }

    public function test_dashboard_exposes_the_complete_navigation_tenancy_contract(): void
    {
        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('dashboard')
                ->where('tenancy.currentTenant.id', $tenant->getKey())
                ->has('tenancy.tenants', 1)
                ->where('tenancy.tenants.0.id', $tenant->getKey())
                ->where('tenancy.personalWorkspace.id', $workspace->getKey())
                ->has('tenancy.workspaces')
                ->where('tenancy.currentWorkspaceId', $workspace->getKey())
                ->where('tenancy.currentWorkspace.id', $workspace->getKey())
                ->has('tenancy.pendingOwnershipTransfers')
                ->has('tenancy.subscription')
            );
    }

    public function test_dashboard_partial_reload_can_request_the_shared_tenancy_contract(): void
    {
        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Inertia-Partial-Component' => 'dashboard',
                'X-Inertia-Partial-Data' => 'tenancy',
                'X-Requested-With' => 'XMLHttpRequest',
                'Accept' => 'text/html, application/xhtml+xml',
            ])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'dashboard')
            ->assertJsonPath('props.tenancy.currentTenant.id', $tenant->getKey())
            ->assertJsonStructure([
                'props' => [
                    'tenancy' => ['workspaces', 'pendingOwnershipTransfers'],
                ],
            ]);
    }

    public function test_unverified_users_are_redirected_before_accessing_the_dashboard(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));
    }
}

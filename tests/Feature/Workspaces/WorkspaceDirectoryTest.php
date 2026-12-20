<?php

namespace Tests\Feature\Workspaces;

use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WorkspaceDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_sees_only_workspaces_from_their_active_memberships(): void
    {
        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $ownWorkspace = $tenant->workspaces()
            ->where('type', 'personal')
            ->firstOrFail();

        $otherUser = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherUser);
        $otherWorkspace = $otherTenant->workspaces()
            ->where('type', 'personal')
            ->firstOrFail();

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/index')
                ->has('tenancy.availableWorkspaces', 1)
                ->where('tenancy.availableWorkspaces.0.id', $ownWorkspace->getKey())
                ->where('tenancy.availableWorkspaces.0.name', $ownWorkspace->name)
                ->where('tenancy.availableWorkspaces.0.tenantId', $tenant->getKey()),
            );

        $this->assertNotSame(
            $ownWorkspace->getKey(),
            $otherWorkspace->getKey(),
        );
    }

    public function test_guest_cannot_open_the_workspace_directory(): void
    {
        $this->get(route('workspaces.index'))
            ->assertRedirect(route('login'));
    }
}

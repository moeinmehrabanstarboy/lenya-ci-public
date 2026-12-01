<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WorkspaceSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_switch_between_active_workspaces_in_the_current_tenant(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای انتخاب‌شده'],
            ['name' => 'سازمان انتخاب‌شده', 'business_type' => 'retail'],
        );

        $this->actingAs($owner)
            ->withSession([
                'current_tenant_id' => $tenant->getKey(),
                'current_workspace_id' => $tenant->workspaces()->where('type', 'personal')->value('id'),
            ])
            ->post(route('workspace.switch'), ['workspace_id' => $workspace->getKey()])
            ->assertRedirect()
            ->assertSessionHas('current_workspace_id', $workspace->getKey())
            ->assertSessionHasNoErrors();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.currentWorkspaceId', $workspace->getKey())
                ->where('tenancy.currentWorkspace.id', $workspace->getKey())
                ->where('tenancy.currentWorkspace.name', 'فضای انتخاب‌شده'),
            );
    }

    public function test_user_cannot_select_a_workspace_from_another_tenant(): void
    {
        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);

        $otherOwner = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);

        $otherWorkspace = $otherTenant->workspaces()->where('type', 'personal')->firstOrFail();

        $this->actingAs($user)
            ->withSession([
                'current_tenant_id' => $tenant->getKey(),
                'current_workspace_id' => $tenant->workspaces()->where('type', 'personal')->value('id'),
            ])
            ->post(route('workspace.switch'), ['workspace_id' => $otherWorkspace->getKey()])
            ->assertForbidden()
            ->assertSessionHas('current_tenant_id', $tenant->getKey())
            ->assertSessionHas('current_workspace_id', $tenant->workspaces()->where('type', 'personal')->value('id'));
    }

    public function test_switching_tenant_clears_the_previous_active_workspace_selection(): void
    {
        $user = User::factory()->create();
        $firstTenant = app(ProvisionPersonalTenant::class)->execute($user);

        $secondOwner = User::factory()->create();
        $secondTenant = app(ProvisionPersonalTenant::class)->execute($secondOwner);
        $secondTenant->users()->attach($user->getKey(), ['role' => 'member']);

        $firstPersonalWorkspaceId = $firstTenant->workspaces()->where('type', 'personal')->value('id');

        $this->actingAs($user)
            ->withSession([
                'current_tenant_id' => $firstTenant->getKey(),
                'current_workspace_id' => $firstPersonalWorkspaceId,
            ])
            ->post(route('tenant.switch'), ['tenant_id' => $secondTenant->getKey()])
            ->assertRedirect()
            ->assertSessionHas('current_tenant_id', $secondTenant->getKey())
            ->assertSessionMissing('current_workspace_id');
    }
}

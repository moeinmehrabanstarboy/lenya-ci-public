<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceOwnershipTransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_transfer_workspace_ownership_to_an_active_member_without_changing_tenant_ownership(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $newOwner = User::factory()->create();

        $tenant->users()->attach($newOwner->getKey(), ['role' => 'member']);
        $workspace->users()->attach($newOwner->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.members.transfer-ownership', [$workspace, $newOwner]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $newOwner->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $newOwner->getKey(),
            'role' => 'member',
        ]);

        $this->assertSame(
            1,
            $workspace->users()->wherePivot('role', 'owner')->wherePivot('status', 'active')->count(),
        );
        $this->assertSame(
            2,
            \App\Models\AuditEvent::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('event_key', 'workspace.member.updated')
                ->count(),
        );
    }

    public function test_ownership_cannot_be_transferred_to_an_inactive_workspace_member(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $inactiveMember = User::factory()->create();

        $tenant->users()->attach($inactiveMember->getKey(), ['role' => 'member']);
        $workspace->users()->attach($inactiveMember->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'inactive',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.members.index', $workspace))
            ->post(route('workspaces.members.transfer-ownership', [$workspace, $inactiveMember]))
            ->assertRedirect(route('workspaces.members.index', $workspace))
            ->assertSessionHasErrors('owner');

        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $inactiveMember->getKey(),
            'role' => 'manager',
            'status' => 'inactive',
        ]);
    }

    public function test_non_owner_cannot_transfer_workspace_ownership(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $manager = User::factory()->create();
        $target = User::factory()->create();

        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        $tenant->users()->attach($target->getKey(), ['role' => 'member']);
        $workspace->users()->attach($target->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($manager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.members.transfer-ownership', [$workspace, $target]))
            ->assertForbidden();

        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->getKey(),
            'user_id' => $target->getKey(),
            'role' => 'member',
        ]);
    }

    private function createBusinessWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای مالکیت'],
            [
                'name' => 'سازمان مالکیت',
                'business_type' => 'retail',
            ],
        );

        return [$owner, $tenant, $workspace];
    }
}

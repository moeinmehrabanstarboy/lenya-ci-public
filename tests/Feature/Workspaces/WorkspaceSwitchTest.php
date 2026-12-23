<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Services\Workspaces\RespondToWorkspaceOwnershipTransfer;
use App\Services\Workspaces\TransferWorkspaceOwnership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_inactive_workspace_session_selection_falls_back_to_an_active_membership(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای غیرفعال'],
            ['name' => 'سازمان غیرفعال', 'business_type' => 'retail'],
        );
        $personalWorkspaceId = $tenant->workspaces()->where('type', 'personal')->value('id');

        $successor = User::factory()->create();
        $tenant->users()->attach($successor->getKey(), ['role' => 'member']);
        $workspace->users()->attach($successor->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        app(\App\Support\Tenancy\CurrentTenant::class)->set($tenant);
        $transfer = app(TransferWorkspaceOwnership::class)->execute($workspace, $tenant, $owner, $successor);
        app(RespondToWorkspaceOwnershipTransfer::class)->execute($transfer, $tenant, $successor, true);
        app(ManageWorkspaceMembers::class)->update($workspace, $tenant, $successor, $owner, 'manager', 'inactive');

        $this->actingAs($owner)
            ->withSession([
                'current_tenant_id' => $tenant->getKey(),
                'current_workspace_id' => $workspace->getKey(),
            ])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSessionHas('current_workspace_id', $personalWorkspaceId)
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.currentWorkspaceId', $personalWorkspaceId)
                ->where('tenancy.currentWorkspace.id', $personalWorkspaceId),
            );
    }

    public function test_archived_workspace_cannot_be_selected_and_a_stale_session_falls_back_to_an_active_workspace(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای بایگانی‌شونده'],
            ['name' => 'سازمان بایگانی‌شونده', 'business_type' => 'retail'],
        );
        $personalWorkspaceId = $tenant->workspaces()->where('type', 'personal')->value('id');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.archive', $workspace))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        $this->actingAs($owner)
            ->withSession([
                'current_tenant_id' => $tenant->getKey(),
                'current_workspace_id' => $workspace->getKey(),
            ])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSessionHas('current_workspace_id', $personalWorkspaceId)
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.currentWorkspaceId', $personalWorkspaceId)
                ->where('tenancy.workspaces', function ($workspaces) use ($workspace): bool {
                    return ! collect($workspaces)->contains(
                        fn (array $item): bool => (int) $item['id'] === (int) $workspace->getKey(),
                    );
                })
                ->where('tenancy.archivedWorkspaces', function ($workspaces) use ($workspace): bool {
                    return collect($workspaces)->contains(
                        fn (array $item): bool => (int) $item['id'] === (int) $workspace->getKey(),
                    );
                }),
            );

        $this->post(route('workspace.switch'), ['workspace_id' => $workspace->getKey()])
            ->assertForbidden()
            ->assertSessionHas('current_workspace_id', $personalWorkspaceId);
    }

    public function test_user_can_switch_directly_to_an_authorized_workspace_in_another_tenant_and_only_sees_memberships(): void
    {
        $businessOwner = User::factory()->create(['name' => 'مالک فضای فروشگاه']);
        $businessTenant = app(ProvisionPersonalTenant::class)->execute($businessOwner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $businessTenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $businessWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $businessOwner,
            ['name' => 'فروشگاه مجاز کارمند'],
            ['name' => 'سازمان مجاز کارمند', 'business_type' => 'retail'],
        );

        $employee = User::factory()->create(['name' => 'کارمند فروشگاه']);
        $personalTenant = app(ProvisionPersonalTenant::class)->execute($employee);
        $personalWorkspaceId = $personalTenant->personalWorkspace()->value('id');

        $businessTenant->users()->attach($employee->getKey(), ['role' => 'member']);
        $businessWorkspace->users()->attach($employee->getKey(), [
            'tenant_id' => $businessTenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $otherOwner = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);
        $otherWorkspaceId = $otherTenant->personalWorkspace()->value('id');

        $this->actingAs($employee)
            ->withSession([
                'current_tenant_id' => $personalTenant->getKey(),
                'current_workspace_id' => $personalWorkspaceId,
            ])
            ->post(route('workspace.switch'), [
                'workspace_id' => $businessWorkspace->getKey(),
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('current_tenant_id', $businessTenant->getKey())
            ->assertSessionHas('current_workspace_id', $businessWorkspace->getKey());

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.currentTenant.id', $businessTenant->getKey())
                ->where('tenancy.currentWorkspaceId', $businessWorkspace->getKey())
                ->where('tenancy.availableWorkspaces', function ($workspaces) use (
                    $personalWorkspaceId,
                    $businessWorkspace,
                    $otherWorkspaceId,
                ): bool {
                    $ids = collect($workspaces)->pluck('id')->map(static fn ($id): int => (int) $id);

                    return $ids->contains((int) $personalWorkspaceId)
                        && $ids->contains((int) $businessWorkspace->getKey())
                        && ! $ids->contains((int) $otherWorkspaceId);
                }),
            );
    }

    public function test_tenant_membership_without_active_workspace_membership_cannot_switch_or_discover_a_workspace(): void
    {
        $owner = User::factory()->create();
        $ownerTenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $ownerTenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای بدون عضویت کاربر'],
            ['name' => 'سازمان محدود', 'business_type' => 'retail'],
        );

        $employee = User::factory()->create();
        $personalTenant = app(ProvisionPersonalTenant::class)->execute($employee);
        $personalWorkspaceId = $personalTenant->personalWorkspace()->value('id');
        $ownerTenant->users()->attach($employee->getKey(), ['role' => 'member']);

        $this->actingAs($employee)
            ->withSession([
                'current_tenant_id' => $personalTenant->getKey(),
                'current_workspace_id' => $personalWorkspaceId,
            ])
            ->post(route('workspace.switch'), [
                'workspace_id' => $workspace->getKey(),
            ])
            ->assertForbidden()
            ->assertSessionHas('current_tenant_id', $personalTenant->getKey())
            ->assertSessionHas('current_workspace_id', $personalWorkspaceId);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.availableWorkspaces', function ($workspaces) use ($workspace): bool {
                    return ! collect($workspaces)->contains(
                        fn (array $item): bool => (int) $item['id'] === (int) $workspace->getKey(),
                    );
                }),
            );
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

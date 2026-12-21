<?php

namespace Tests\Feature\Security;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class TenantSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_switch_to_another_tenant_and_the_switch_is_audited(): void
    {
        $user = User::factory()->create();
        $firstTenant = app(ProvisionPersonalTenant::class)->execute($user);

        $targetTenant = Tenant::query()->create([
            'name' => 'Tenant B',
            'created_by' => $user->getKey(),
        ]);
        $targetTenant->users()->attach($user->getKey(), [
            'role' => 'owner',
        ]);

        app(CurrentTenant::class)->set($targetTenant);

        $targetWorkspace = Workspace::query()->create([
            'tenant_id' => $targetTenant->getKey(),
            'type' => 'personal',
            'name' => 'فضای شخصی',
            'slug' => 'personal',
            'personal_tenant_id' => $targetTenant->getKey(),
        ]);

        $targetWorkspace->users()->attach($user->getKey(), [
            'tenant_id' => $targetTenant->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $firstTenant->getKey()])
            ->from(route('dashboard'))
            ->post(route('tenant.switch'), [
                'tenant_id' => $targetTenant->getKey(),
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('current_tenant_id', $targetTenant->getKey())
            ->assertSessionHasNoErrors();

        $firstPersonalWorkspaceId = $firstTenant->personalWorkspace()->value('id');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('dashboard')
                ->where('tenancy.currentTenant.id', $targetTenant->getKey())
                ->where('tenancy.currentWorkspaceId', $targetWorkspace->getKey())
                ->where('tenancy.currentWorkspace.id', $targetWorkspace->getKey())
                ->where('tenancy.currentWorkspace.name', 'فضای شخصی')
                ->has('tenancy.workspaces', 1)
                ->where('tenancy.workspaces.0.id', $targetWorkspace->getKey())
                ->missing('tenancy.workspaces.1')
            );

        $this->assertNotSame(
            (int) $firstPersonalWorkspaceId,
            (int) $targetWorkspace->getKey(),
        );

        $auditEvent = DB::table('audit_events')
            ->where('tenant_id', $targetTenant->getKey())
            ->where('workspace_id', $targetWorkspace->getKey())
            ->where('actor_user_id', $user->getKey())
            ->where('event_key', 'tenant.switched')
            ->where('subject_type', 'tenant')
            ->where('subject_id', $targetTenant->getKey())
            ->first();

        $this->assertNotNull($auditEvent);
        $this->assertSame([], json_decode($auditEvent->metadata, true, 512, JSON_THROW_ON_ERROR));
    }

    public function test_dashboard_keeps_own_personal_workspace_and_labels_collaborative_workspace_without_leaking_tenant_personal_space(): void
    {
        $user = User::factory()->create();
        $personalTenant = app(ProvisionPersonalTenant::class)->execute($user);
        $personalWorkspace = $personalTenant->personalWorkspace()->firstOrFail();

        $foreignOwner = User::factory()->create();
        $foreignTenant = app(ProvisionPersonalTenant::class)->execute($foreignOwner);
        $foreignTenant->users()->attach($user->getKey(), ['role' => 'member']);

        app(CurrentTenant::class)->set($foreignTenant);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $foreignTenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $sharedWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $foreignOwner,
            [
                'name' => 'فضای همکاری',
                'workspace_profile' => 'commercial.retail',
            ],
            [
                'name' => 'سازمان همکار',
                'business_type' => 'retail',
            ],
        );

        $sharedWorkspace->users()->attach($user->getKey(), [
            'tenant_id' => $foreignTenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $foreignTenant->getKey()])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('dashboard')
                ->where('tenancy.personalWorkspace.id', $personalWorkspace->getKey())
                ->where('tenancy.personalWorkspace.name', 'فضای شخصی')
                ->has('tenancy.workspaces', 1)
                ->where('tenancy.workspaces.0.id', $sharedWorkspace->getKey())
                ->where('tenancy.workspaces.0.isCollaborative', true)
                ->where('tenancy.workspaces.0.role', 'manager')
                ->where('tenancy.workspaces.0.ownerName', $foreignOwner->name)
                ->where('tenancy.workspaces.0.workspaceProfileFamily', 'commercial')
                ->missing('tenancy.workspaces.1')
                ->missing('tenancy.personalWorkspace.tenantId')
            );

        $this->assertDatabaseMissing('workspace_user', [
            'tenant_id' => $foreignTenant->getKey(),
            'workspace_id' => $foreignTenant->personalWorkspace()->value('id'),
            'user_id' => $user->getKey(),
        ]);
    }

    public function test_audit_service_rejects_a_tenant_subject_outside_the_audit_context(): void
    {
        $actor = User::factory()->create();
        $contextTenant = app(ProvisionPersonalTenant::class)->execute($actor);

        $otherOwner = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);

        app(CurrentTenant::class)->set($contextTenant);

        $workspace = Workspace::query()
            ->where('type', 'personal')
            ->firstOrFail();

        try {
            app(RecordAuditEvent::class)->execute(
                $contextTenant,
                $workspace,
                $actor,
                'tenant.switched',
                (int) $otherTenant->getKey(),
            );

            $this->fail('A tenant audit event must not reference another tenant.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('audit_events', [
                'tenant_id' => $contextTenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'event_key' => 'tenant.switched',
                'subject_id' => $otherTenant->getKey(),
            ]);
        }
    }

    public function test_middleware_clears_the_active_tenant_after_a_successful_request(): void
    {
        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('dashboard'))
            ->assertOk();

        $this->assertNull(app(CurrentTenant::class)->id());
    }

    public function test_middleware_discards_a_session_tenant_the_user_is_no_longer_a_member_of(): void
    {
        $user = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($user);

        $otherOwner = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $otherTenant->getKey()])
            ->get(route('workspaces.business.create'))
            ->assertForbidden()
            ->assertSessionMissing('current_tenant_id');

        $this->assertNull(app(CurrentTenant::class)->id());
    }


    public function test_disabled_account_cannot_switch_tenant_through_the_service_with_a_stale_user_model(): void
    {
        $user = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($user);
        $staleUser = User::query()->findOrFail($user->getKey());

        DB::table('users')
            ->where('id', $user->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);

        app(\App\Services\Tenancy\SwitchCurrentTenant::class)->execute(
            $staleUser,
            (int) $tenant->getKey(),
            \Illuminate\Http\Request::create('/'),
        );
    }


    public function test_user_cannot_switch_to_a_tenant_they_do_not_belong_to(): void
    {
        $user = User::factory()->create();
        $activeTenant = app(ProvisionPersonalTenant::class)->execute($user);

        $otherOwner = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $activeTenant->getKey()])
            ->post(route('tenant.switch'), [
                'tenant_id' => $otherTenant->getKey(),
            ])
            ->assertForbidden()
            ->assertSessionHas('current_tenant_id', $activeTenant->getKey());

        $this->assertDatabaseMissing('audit_events', [
            'tenant_id' => $otherTenant->getKey(),
            'event_key' => 'tenant.switched',
            'actor_user_id' => $user->getKey(),
        ]);
    }
}

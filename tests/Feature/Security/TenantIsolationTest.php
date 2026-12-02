<?php

namespace Tests\Feature\Security;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_without_a_tenant_receives_forbidden_for_tenant_routes(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('personal-finance.index'))
            ->assertForbidden();
    }

    public function test_tenant_scoped_queries_return_no_records_without_an_active_tenant(): void
    {
        [, , $workspace] = $this->createTenantWithPersonalWorkspace('Tenant A');

        app(CurrentTenant::class)->set(null);

        $this->assertSame(0, Workspace::query()->count());
        $this->assertNull(Workspace::query()->find($workspace->id));
    }

    public function test_tenant_owned_records_cannot_be_created_without_an_active_tenant(): void
    {
        [, $tenant] = $this->createTenantWithPersonalWorkspace('Tenant A');

        app(CurrentTenant::class)->set(null);

        $this->expectException(AuthorizationException::class);

        Workspace::query()->create([
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'name' => 'بدون زمینه فعال',
            'slug' => 'no-active-tenant',
            'personal_tenant_id' => null,
        ]);
    }

    public function test_a_user_cannot_create_a_workspace_for_a_different_active_tenant(): void
    {
        [, $tenantA] = $this->createTenantWithPersonalWorkspace('Tenant A');
        [, $tenantB] = $this->createTenantWithPersonalWorkspace('Tenant B');

        app(CurrentTenant::class)->set($tenantB);

        try {
            Workspace::query()->create([
                'tenant_id' => $tenantA->getKey(),
                'type' => 'business',
                'name' => 'Tenant spoof',
                'slug' => 'tenant-spoof',
                'personal_tenant_id' => null,
            ]);

            $this->fail('A tenant-owned record must not be created for another tenant.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspaces', [
                'tenant_id' => $tenantA->getKey(),
                'slug' => 'tenant-spoof',
            ]);
        }
    }

    public function test_bulk_updates_cannot_move_a_workspace_to_another_tenant(): void
    {
        [, $tenantA, $workspaceA] = $this->createTenantWithPersonalWorkspace('Tenant A');
        [, $tenantB] = $this->createTenantWithPersonalWorkspace('Tenant B');

        app(CurrentTenant::class)->set($tenantA);

        try {
            Workspace::query()
                ->whereKey($workspaceA->getKey())
                ->update(['tenant_id' => $tenantB->getKey()]);

            $this->fail('A bulk update must not be able to change tenant ownership.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspaces', [
                'id' => $workspaceA->getKey(),
                'tenant_id' => $tenantA->getKey(),
            ]);
        }
    }

    public function test_increment_and_decrement_cannot_change_tenant_ownership(): void
    {
        [, $tenant] = $this->createTenantWithPersonalWorkspace('Tenant immutable');

        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->firstOrFail();

        app(CurrentTenant::class)->set($tenant);

        try {
            Workspace::query()
                ->whereKey($workspace->getKey())
                ->increment('tenant_id');

            $this->fail('Increment must not be able to change tenant ownership.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspaces', [
                'id' => $workspace->getKey(),
                'tenant_id' => $tenant->getKey(),
            ]);
        }
    }

    public function test_bulk_inserts_cannot_create_a_workspace_for_another_tenant(): void
    {
        [, $tenantA] = $this->createTenantWithPersonalWorkspace('Tenant A');
        [, $tenantB] = $this->createTenantWithPersonalWorkspace('Tenant B');

        app(CurrentTenant::class)->set($tenantA);

        try {
            Workspace::query()->insert([
                'tenant_id' => $tenantB->getKey(),
                'type' => 'business',
                'name' => 'Bulk tenant spoof',
                'slug' => 'bulk-tenant-spoof',
                'personal_tenant_id' => null,
            ]);

            $this->fail('A tenant-scoped bulk insert must not accept a foreign tenant ID.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspaces', [
                'tenant_id' => $tenantB->getKey(),
                'slug' => 'bulk-tenant-spoof',
            ]);
        }
    }

    public function test_bulk_inserts_assign_the_active_tenant_when_tenant_id_is_omitted(): void
    {
        [, $tenant] = $this->createTenantWithPersonalWorkspace('Tenant bulk insert');

        app(CurrentTenant::class)->set($tenant);

        Workspace::query()->insert([
            'type' => 'business',
            'name' => 'Bulk owned workspace',
            'slug' => 'bulk-owned-workspace',
            'personal_tenant_id' => null,
        ]);

        $this->assertDatabaseHas('workspaces', [
            'tenant_id' => $tenant->getKey(),
            'slug' => 'bulk-owned-workspace',
        ]);
    }

    public function test_bulk_upserts_must_keep_tenant_id_immutable(): void
    {
        [, $tenantA] = $this->createTenantWithPersonalWorkspace('Tenant A');
        [, $tenantB] = $this->createTenantWithPersonalWorkspace('Tenant B');

        app(CurrentTenant::class)->set($tenantA);

        try {
            Workspace::query()->upsert(
                [[
                    'tenant_id' => $tenantA->getKey(),
                    'type' => 'business',
                    'name' => 'Tenant upsert spoof',
                    'slug' => 'tenant-upsert-spoof',
                    'personal_tenant_id' => null,
                ]],
                ['tenant_id', 'slug'],
                ['tenant_id', 'name'],
            );

            $this->fail('A tenant-scoped upsert must not update tenant ownership.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspaces', [
                'tenant_id' => $tenantB->getKey(),
                'slug' => 'tenant-upsert-spoof',
            ]);
        }
    }

    public function test_bulk_upsert_cannot_change_tenant_through_a_qualified_column_name(): void
    {
        [, $tenant] = $this->createTenantWithPersonalWorkspace('Tenant upsert');

        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);

        Workspace::query()->upsert(
            [[
                'tenant_id' => $tenant->getKey(),
                'type' => 'business',
                'name' => 'Qualified upsert',
                'slug' => 'qualified-upsert',
                'personal_tenant_id' => null,
            ]],
            ['tenant_id', 'slug'],
            ['workspaces.tenant_id'],
        );
    }

    public function test_force_delete_cannot_delete_a_workspace_from_another_tenant(): void
    {
        [, $tenantA] = $this->createTenantWithPersonalWorkspace('Tenant A');
        [, $tenantB, $workspaceB] = $this->createTenantWithPersonalWorkspace('Tenant B');

        app(CurrentTenant::class)->set($tenantA);

        Workspace::query()
            ->whereKey($workspaceB->getKey())
            ->forceDelete();

        $this->assertDatabaseHas('workspaces', [
            'id' => $workspaceB->getKey(),
            'tenant_id' => $tenantB->getKey(),
        ]);
    }

    public function test_removing_global_scopes_cannot_bypass_bulk_update_tenant_filter(): void
    {
        [, $tenantA] = $this->createTenantWithPersonalWorkspace('Tenant A');
        [, $tenantB, $workspaceB] = $this->createTenantWithPersonalWorkspace('Tenant B');

        app(CurrentTenant::class)->set($tenantA);

        Workspace::withoutGlobalScopes()
            ->whereKey($workspaceB->getKey())
            ->update(['name' => 'Must remain owned by Tenant B']);

        $this->assertDatabaseHas('workspaces', [
            'id' => $workspaceB->getKey(),
            'tenant_id' => $tenantB->getKey(),
            'name' => 'فضای شخصی',
        ]);
    }

    public function test_removing_global_scopes_cannot_bypass_hard_delete_tenant_filter(): void
    {
        [, $tenantA] = $this->createTenantWithPersonalWorkspace('Tenant A');
        [, $tenantB, $workspaceB] = $this->createTenantWithPersonalWorkspace('Tenant B');

        app(CurrentTenant::class)->set($tenantA);

        Workspace::withoutGlobalScopes()
            ->whereKey($workspaceB->getKey())
            ->forceDelete();

        $this->assertDatabaseHas('workspaces', [
            'id' => $workspaceB->getKey(),
            'tenant_id' => $tenantB->getKey(),
        ]);
    }

    public function test_bulk_writes_fail_closed_when_tenant_context_is_missing_even_without_scopes(): void
    {
        [, $tenant] = $this->createTenantWithPersonalWorkspace('Tenant write guard');
        app(CurrentTenant::class)->set(null);

        $this->expectException(AuthorizationException::class);

        Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->update(['name' => 'No tenant context']);
    }

    public function test_a_tenant_cannot_read_another_tenants_workspace_by_identifier(): void
    {
        [, $tenantA, $workspaceA] = $this->createTenantWithPersonalWorkspace('Tenant A');
        [, $tenantB] = $this->createTenantWithPersonalWorkspace('Tenant B');

        app(CurrentTenant::class)->set($tenantB);

        $this->assertNull(Workspace::query()->find($workspaceA->id));
        $this->assertSame(0, Workspace::query()
            ->whereKey($workspaceA->id)
            ->count());
    }

    public function test_a_loaded_workspace_cannot_be_updated_after_switching_tenants(): void
    {
        [, , $workspaceA] = $this->createTenantWithPersonalWorkspace('Tenant A');
        [, $tenantB] = $this->createTenantWithPersonalWorkspace('Tenant B');

        app(CurrentTenant::class)->set($tenantB);
        $workspaceA->name = 'Unauthorized change';

        try {
            $workspaceA->save();
            $this->fail('Updating a workspace outside the active tenant must be denied.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspaces', [
                'id' => $workspaceA->id,
                'name' => 'فضای شخصی',
            ]);
        }
    }

    public function test_a_loaded_workspace_cannot_be_deleted_after_switching_tenants(): void
    {
        [, , $workspaceA] = $this->createTenantWithPersonalWorkspace('Tenant A');
        [, $tenantB] = $this->createTenantWithPersonalWorkspace('Tenant B');

        app(CurrentTenant::class)->set($tenantB);

        try {
            $workspaceA->delete();
            $this->fail('Deleting a workspace outside the active tenant must be denied.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspaces', [
                'id' => $workspaceA->id,
                'tenant_id' => $workspaceA->tenant_id,
            ]);
        }
    }

    public function test_bulk_updates_cannot_modify_another_tenants_workspace(): void
    {
        [, , $workspaceA] = $this->createTenantWithPersonalWorkspace('Tenant A');
        [, $tenantB] = $this->createTenantWithPersonalWorkspace('Tenant B');

        app(CurrentTenant::class)->set($tenantB);

        $updated = Workspace::query()
            ->whereKey($workspaceA->getKey())
            ->update(['name' => 'Bulk tenant spoof']);

        $this->assertSame(0, $updated);
        $this->assertDatabaseHas('workspaces', [
            'id' => $workspaceA->getKey(),
            'tenant_id' => $workspaceA->tenant_id,
            'name' => 'فضای شخصی',
        ]);
    }

    public function test_bulk_deletes_cannot_remove_another_tenants_workspace(): void
    {
        [, , $workspaceA] = $this->createTenantWithPersonalWorkspace('Tenant A');
        [, $tenantB] = $this->createTenantWithPersonalWorkspace('Tenant B');

        app(CurrentTenant::class)->set($tenantB);

        $deleted = Workspace::query()
            ->whereKey($workspaceA->getKey())
            ->delete();

        $this->assertSame(0, $deleted);
        $this->assertDatabaseHas('workspaces', [
            'id' => $workspaceA->getKey(),
            'tenant_id' => $workspaceA->tenant_id,
        ]);
    }

    public function test_current_tenant_context_is_reset_between_scoped_worker_lifecycles(): void
    {
        [, $tenant] = $this->createTenantWithPersonalWorkspace('Tenant lifecycle');

        $currentTenant = app(CurrentTenant::class);
        $currentTenant->set($tenant);

        $this->assertSame($currentTenant, app(CurrentTenant::class));
        $this->assertSame((int) $tenant->getKey(), app(CurrentTenant::class)->id());

        $this->app->forgetScopedInstances();

        $nextLifecycleTenant = app(CurrentTenant::class);

        $this->assertNotSame($currentTenant, $nextLifecycleTenant);
        $this->assertNull($nextLifecycleTenant->id());
    }

    private function createTenantWithPersonalWorkspace(string $name): array
    {
        $user = User::factory()->create();

        $tenant = Tenant::query()->create([
            'name' => $name,
            'created_by' => $user->id,
        ]);

        $tenant->users()->attach($user->id, [
            'role' => 'owner',
        ]);

        app(CurrentTenant::class)->set($tenant);

        $workspace = Workspace::query()->create([
            'tenant_id' => $tenant->id,
            'type' => 'personal',
            'name' => 'فضای شخصی',
            'slug' => 'personal',
            'personal_tenant_id' => $tenant->id,
        ]);

        return [$user, $tenant, $workspace];
    }
}

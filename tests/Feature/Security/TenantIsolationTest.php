<?php

namespace Tests\Feature\Security;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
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

    public function test_current_tenant_context_is_cleared_after_an_authenticated_web_request(): void
    {
        [$user, $tenant] = $this->createTenantWithPersonalWorkspace('Tenant request lifecycle');

        app(CurrentTenant::class)->set(null);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.currentTenant.id', $tenant->getKey()),
            );

        $this->assertNull(app(CurrentTenant::class)->id());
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

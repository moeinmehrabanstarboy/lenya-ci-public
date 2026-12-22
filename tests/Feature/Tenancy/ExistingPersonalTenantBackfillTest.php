<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExistingPersonalTenantBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_business_tenants_remain_separate_while_users_receive_one_personal_tenant(): void
    {
        $owner = User::factory()->create();

        $businessTenant = Tenant::query()->create([
            'name' => 'Legacy business account',
            'created_by' => $owner->getKey(),
        ]);
        $businessTenant->users()->attach($owner->getKey(), [
            'role' => 'owner',
        ]);

        app(CurrentTenant::class)->set($businessTenant);

        $businessWorkspace = Workspace::query()->create([
            'tenant_id' => $businessTenant->getKey(),
            'type' => 'business',
            'name' => 'Existing business workspace',
            'slug' => 'existing-business-workspace',
            'personal_tenant_id' => null,
        ]);
        $businessWorkspace->users()->attach($owner->getKey(), [
            'tenant_id' => $businessTenant->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);

        // A detached legacy Tenant must not be assigned to its historical creator
        // just because created_by remains populated.
        $detachedTenant = Tenant::query()->create([
            'name' => 'Detached legacy account',
            'created_by' => $owner->getKey(),
        ]);
        DB::table('workspaces')->insert([
            'tenant_id' => $detachedTenant->getKey(),
            'type' => 'business',
            'name' => 'Detached business workspace',
            'slug' => 'detached-business-workspace',
            'personal_tenant_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $existingPersonalOwner = User::factory()->create();
        $existingPersonalTenant = app(ProvisionPersonalTenant::class)
            ->execute($existingPersonalOwner);

        app(CurrentTenant::class)->set(null);

        $migration = require database_path(
            'migrations/2026_12_13_135000_backfill_personal_tenants_for_existing_users.php',
        );

        $migration->up();

        $personalTenant = $owner->personalTenant()->firstOrFail();
        app(CurrentTenant::class)->set($personalTenant);
        $personalWorkspace = $personalTenant->personalWorkspace()->firstOrFail();
        app(CurrentTenant::class)->set(null);

        $this->assertNotSame($businessTenant->getKey(), $personalTenant->getKey());
        $this->assertSame(
            (int) $owner->getKey(),
            (int) $personalTenant->personal_owner_id,
        );
        $this->assertSame('personal', $personalWorkspace->type);
        $this->assertSame(
            (int) $personalTenant->getKey(),
            (int) $personalWorkspace->personal_tenant_id,
        );

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $personalTenant->getKey(),
            'workspace_id' => $personalWorkspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('workspaces', [
            'id' => $businessWorkspace->getKey(),
            'tenant_id' => $businessTenant->getKey(),
            'type' => 'business',
            'name' => 'Existing business workspace',
        ]);
        $this->assertNull($businessTenant->fresh()->personal_owner_id);
        $this->assertNull($detachedTenant->fresh()->personal_owner_id);
        $this->assertSame(
            1,
            DB::table('workspaces')
                ->where('tenant_id', $detachedTenant->getKey())
                ->count(),
        );

        // Existing personal ownership is retained and repeated runs do not
        // create duplicate personal Tenants or Workspaces.
        $migration->up();

        $this->assertSame(
            (int) $existingPersonalTenant->getKey(),
            (int) $existingPersonalOwner->personalTenant()->value('id'),
        );
        $this->assertSame(
            1,
            Tenant::query()
                ->where('personal_owner_id', $owner->getKey())
                ->count(),
        );
        $this->assertSame(
            1,
            DB::table('workspaces')
                ->where('tenant_id', $personalTenant->getKey())
                ->where('type', 'personal')
                ->count(),
        );

        $migration->down();

        $this->assertDatabaseHas('tenants', [
            'id' => $personalTenant->getKey(),
            'personal_owner_id' => $owner->getKey(),
        ]);
    }

    public function test_disabled_account_cannot_provision_personal_tenant_from_a_stale_user_model(): void
    {
        $user = User::factory()->create();
        $staleUser = User::query()->findOrFail($user->getKey());

        DB::table('users')
            ->where('id', $user->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);
        app(ProvisionPersonalTenant::class)->execute($staleUser);
    }


}

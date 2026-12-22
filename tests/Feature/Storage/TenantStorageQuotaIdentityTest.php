<?php

namespace Tests\Feature\Storage;

use App\Models\User;
use App\Services\Storage\TenantStorageQuotaService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class TenantStorageQuotaIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabled_account_cannot_reserve_private_workspace_storage(): void
    {
        [$owner, $tenant, $workspace] = $this->provisionPersonalWorkspace();
        $staleOwner = User::query()->findOrFail($owner->getKey());

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        try {
            $this->reserve($owner, $tenant, $workspace);
            $this->fail('A disabled account must not reserve Workspace storage.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('tenant_storage_files', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'created_by' => $staleOwner->getKey(),
                'status' => 'reserved',
            ]);
        }
    }

    public function test_suspended_tenant_member_cannot_reserve_private_workspace_storage(): void
    {
        [$owner, $tenant, $workspace] = $this->provisionPersonalWorkspace();

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'suspended']);

        try {
            $this->reserve($owner, $tenant, $workspace);
            $this->fail('A suspended Tenant member must not reserve Workspace storage.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('tenant_storage_files', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'created_by' => $owner->getKey(),
                'status' => 'reserved',
            ]);
        }
    }

    public function test_workspace_membership_revocation_between_reservation_and_commit_blocks_storage_commit(): void
    {
        [$owner, $tenant, $workspace] = $this->provisionPersonalWorkspace();
        $reservationId = $this->reserve($owner, $tenant, $workspace);

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        try {
            app(TenantStorageQuotaService::class)->commitReservation(
                $reservationId,
                'mission_evidence',
                123,
                1,
            );
            $this->fail('A revoked Workspace member must not commit a storage reservation.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('tenant_storage_files', [
                'id' => $reservationId,
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'status' => 'reserved',
            ]);
        }
    }

    private function provisionPersonalWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        return [$owner, $tenant, $workspace];
    }

    private function reserve(User $owner, $tenant, $workspace): int
    {
        $path = sprintf(
            'platform-missions/evidence/%d/%d/%s.enc',
            $tenant->getKey(),
            $workspace->getKey(),
            (string) Str::uuid(),
        );

        return app(TenantStorageQuotaService::class)->reserve(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $owner->getKey(),
            'local',
            $path,
            1,
        );
    }
}

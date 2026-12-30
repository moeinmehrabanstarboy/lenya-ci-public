<?php

namespace Tests\Feature\Integrations;

use App\Models\Plan;
use App\Models\User;
use App\Services\Integrations\WorkspaceIntegrationCredentialService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class WorkspaceIntegrationCredentialServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_credentials_are_encrypted_write_only_and_available_only_to_internal_adapters(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $service = app(WorkspaceIntegrationCredentialService::class);
        $secret = 'test-secret-do-not-display-'.str_repeat('x', 32);

        $id = $service->store(
            (int) $workspace->getKey(),
            $owner,
            'hotel_channel',
            'api_key',
            $secret,
        );

        $row = DB::table('workspace_integration_credentials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $id)
            ->firstOrFail();

        $this->assertSame('active', $row->status);
        $this->assertSame(1, (int) $row->version);
        $this->assertStringNotContainsString($secret, (string) $row->secret_ciphertext);
        $this->assertSame($secret, Crypt::decryptString((string) $row->secret_ciphertext));
        $this->assertNotSame($secret, (string) $row->secret_fingerprint);

        $overview = $service->overview((int) $workspace->getKey(), $owner);
        $this->assertSame(1, count($overview['credentials']));
        $this->assertArrayNotHasKey('secret', $overview['credentials'][0]);
        $this->assertArrayNotHasKey('secret_ciphertext', $overview['credentials'][0]);
        $this->assertArrayNotHasKey('secret_fingerprint', $overview['credentials'][0]);
        $this->assertSame(
            ['api_key' => $secret],
            $service->credentialsForProvider((int) $tenant->getKey(), (int) $workspace->getKey(), 'hotel_channel'),
        );
    }

    public function test_rotation_is_idempotent_and_revocation_keeps_auditable_history(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $service = app(WorkspaceIntegrationCredentialService::class);
        $id = $service->store((int) $workspace->getKey(), $owner, 'hotel_channel', 'client_secret', 'first-private-secret-0001');

        $rotatedId = $service->store((int) $workspace->getKey(), $owner, 'hotel_channel', 'client_secret', 'second-private-secret-0002');
        $this->assertSame($id, $rotatedId);
        $sameId = $service->store((int) $workspace->getKey(), $owner, 'hotel_channel', 'client_secret', 'second-private-secret-0002');
        $this->assertSame($id, $sameId);

        $this->assertDatabaseHas('workspace_integration_credentials', [
            'id' => $id,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'active',
            'version' => 2,
        ]);
        $this->assertSame(
            ['client_secret' => 'second-private-secret-0002'],
            $service->credentialsForProvider((int) $tenant->getKey(), (int) $workspace->getKey(), 'hotel_channel'),
        );

        $service->revoke((int) $workspace->getKey(), $id, $owner);
        $this->assertSame([], $service->credentialsForProvider((int) $tenant->getKey(), (int) $workspace->getKey(), 'hotel_channel'));
        $this->assertDatabaseHas('workspace_integration_credentials', [
            'id' => $id,
            'status' => 'revoked',
            'version' => 2,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'integrations.credential.created',
            'subject_id' => $id,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'integrations.credential.rotated',
            'subject_id' => $id,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'integrations.credential.revoked',
            'subject_id' => $id,
        ]);
    }

    public function test_workspace_manager_can_view_but_cannot_manage_provider_secrets(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $service = app(WorkspaceIntegrationCredentialService::class);
        $service->store((int) $workspace->getKey(), $owner, 'hotel_channel', 'api_key', 'owner-only-secret-0001');

        $manager = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $manager->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'manager',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertFalse($service->overview((int) $workspace->getKey(), $manager)['canManage']);
        $this->assertCount(1, $service->overview((int) $workspace->getKey(), $manager)['credentials']);

        try {
            $service->store((int) $workspace->getKey(), $manager, 'hotel_channel', 'api_key', 'manager-secret-0001');
            $this->fail('A built-in manager without integrations.manage must not rotate provider secrets.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_integration_credentials', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'provider' => 'hotel_channel',
                'credential_key' => 'api_key',
                'version' => 1,
            ]);
        }
    }

    public function test_internal_adapter_credential_resolution_requires_the_active_tenant_scope(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $service = app(WorkspaceIntegrationCredentialService::class);
        $service->store(
            (int) $workspace->getKey(),
            $owner,
            'hotel_channel',
            'api_key',
            'tenant-bound-secret-0001',
        );

        $otherOwner = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);
        app(CurrentTenant::class)->set($otherTenant);

        try {
            $service->credentialsForProvider(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'hotel_channel',
            );
            $this->fail('A worker running under another tenant context must not resolve this Workspace secret.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_integration_credentials', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'provider' => 'hotel_channel',
                'credential_key' => 'api_key',
                'status' => 'active',
            ]);
        }
    }

    public function test_internal_adapter_credential_resolution_fails_closed_for_inactive_organizations(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $service = app(WorkspaceIntegrationCredentialService::class);
        $service->store(
            (int) $workspace->getKey(),
            $owner,
            'hotel_channel',
            'api_key',
            'inactive-organization-secret-0001',
        );

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['status' => 'suspended']);

        try {
            $service->credentialsForProvider(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'hotel_channel',
            );
            $this->fail('A suspended organization must not resolve provider credentials.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_integration_credentials', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'provider' => 'hotel_channel',
                'credential_key' => 'api_key',
                'status' => 'active',
            ]);
        }
    }

    public function test_secret_fingerprints_are_scoped_to_workspace_identity(): void
    {
        [$firstOwner, $firstTenant, $firstWorkspace] = $this->createWorkspace();
        [$secondOwner, $secondTenant, $secondWorkspace] = $this->createWorkspace();

        $secret = 'shared-test-secret-that-must-not-be-correlatable';
        $service = app(WorkspaceIntegrationCredentialService::class);
        app(CurrentTenant::class)->set($firstTenant);
        $firstId = $service->store(
            (int) $firstWorkspace->getKey(),
            $firstOwner,
            'hotel_channel',
            'api_key',
            $secret,
        );
        $firstFingerprint = DB::table('workspace_integration_credentials')
            ->where('tenant_id', $firstTenant->getKey())
            ->where('workspace_id', $firstWorkspace->getKey())
            ->where('id', $firstId)
            ->value('secret_fingerprint');

        app(CurrentTenant::class)->set($secondTenant);
        $secondId = $service->store(
            (int) $secondWorkspace->getKey(),
            $secondOwner,
            'hotel_channel',
            'api_key',
            $secret,
        );
        $secondFingerprint = DB::table('workspace_integration_credentials')
            ->where('tenant_id', $secondTenant->getKey())
            ->where('workspace_id', $secondWorkspace->getKey())
            ->where('id', $secondId)
            ->value('secret_fingerprint');

        $this->assertIsString($firstFingerprint);
        $this->assertIsString($secondFingerprint);
        $this->assertNotSame($firstFingerprint, $secondFingerprint);
    }

    private function createWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری اعتبارنامه‌ها'],
            ['name' => 'سازمان یکپارچگی‌ها', 'business_type' => 'hotel'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }
}

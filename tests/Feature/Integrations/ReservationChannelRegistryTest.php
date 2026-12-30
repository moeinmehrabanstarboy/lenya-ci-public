<?php

namespace Tests\Feature\Integrations;

use App\Contracts\Integrations\ReservationChannelAdapter;
use App\Data\Integrations\IntegrationConnectionHealth;
use App\Data\Integrations\IntegrationConnectionScope;
use App\Data\Integrations\ReservationChannelOperation;
use App\Data\Integrations\ReservationChannelOperationResult;
use App\Exceptions\Integrations\ReservationChannelNotConfigured;
use App\Models\Plan;
use App\Models\User;
use App\Services\Integrations\ReservationChannelRegistry;
use App\Services\Integrations\WorkspaceIntegrationCredentialService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ReservationChannelRegistryTest extends TestCase
{
    use RefreshDatabase;
    public function test_empty_provider_configuration_does_not_claim_any_channel_is_connected(): void
    {
        config(['reservation_channels.providers' => []]);

        $registry = app(ReservationChannelRegistry::class);

        $this->assertSame([], $registry->all());
        $this->assertSame([], $registry->connectionOverview(new IntegrationConnectionScope(7, 18, 29)));
        $this->expectException(ReservationChannelNotConfigured::class);
        $registry->get('unconfigured');
    }

    public function test_registered_adapter_exposes_only_capabilities_and_safe_health_metadata(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        app(WorkspaceIntegrationCredentialService::class)->store(
            (int) $workspace->getKey(),
            $owner,
            'test_channel',
            'api_key',
            'reservation-health-test-secret-0001',
        );

        $adapter = new class implements ReservationChannelAdapter
{
            public function key(): string
            {
                return 'test_channel';
            }

            public function capabilities(): array
            {
                return [ReservationChannelOperation::PULL_RESERVATIONS];
            }

            public function checkConnection(IntegrationConnectionScope $scope): IntegrationConnectionHealth
            {
                return new IntegrationConnectionHealth(
                    IntegrationConnectionHealth::UNKNOWN,
                    '2026-12-22T12:00:00+00:00',
                    'credentials_not_verified',
                );
            }

            public function execute(ReservationChannelOperation $operation): ReservationChannelOperationResult
            {
                return new ReservationChannelOperationResult(
                    ReservationChannelOperationResult::SUCCEEDED,
                    externalReference: 'external-reservation-1',
                );
            }
        };

        app()->instance($adapter::class, $adapter);
        config(['reservation_channels.providers' => ['test_channel' => $adapter::class]]);

        $registry = app(ReservationChannelRegistry::class);

        $this->assertSame($adapter, $registry->get('test_channel'));
        $this->assertSame([[
            'provider' => 'test_channel',
            'state' => IntegrationConnectionHealth::UNKNOWN,
            'checked_at' => '2026-12-22T12:00:00+00:00',
            'reason_code' => 'credentials_not_verified',
            'capabilities' => [ReservationChannelOperation::PULL_RESERVATIONS],
        ]], $registry->connectionOverview(new IntegrationConnectionScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            29,
        )));
    }

    public function test_operation_requires_tenant_workspace_branch_and_idempotency_scope(): void
    {
        $operation = new ReservationChannelOperation(
            ReservationChannelOperation::PUSH_AVAILABILITY,
            tenantId: 7,
            workspaceId: 18,
            branchId: 29,
            idempotencyKey: 'availability-sync-0001',
            payload: ['date' => '2026-12-22', 'available' => 3],
        );

        $this->assertSame(7, $operation->tenantId);
        $this->assertSame(18, $operation->workspaceId);
        $this->assertSame(29, $operation->branchId);
        $this->assertSame('availability-sync-0001', $operation->idempotencyKey);
    }

    public function test_registry_rejects_associative_capability_maps(): void
    {
        $adapter = new class implements ReservationChannelAdapter {
            public function key(): string
            {
                return 'malformed_channel';
            }

            public function capabilities(): array
            {
                return ['reservations.pull' => ReservationChannelOperation::PULL_RESERVATIONS];
            }

            public function checkConnection(IntegrationConnectionScope $scope): IntegrationConnectionHealth
            {
                return new IntegrationConnectionHealth(IntegrationConnectionHealth::UNKNOWN);
            }

            public function execute(ReservationChannelOperation $operation): ReservationChannelOperationResult
            {
                return new ReservationChannelOperationResult(ReservationChannelOperationResult::UNSUPPORTED);
            }
        };

        app()->instance($adapter::class, $adapter);
        config(['reservation_channels.providers' => ['malformed_channel' => $adapter::class]]);

        $this->expectException(\LogicException::class);
        app(ReservationChannelRegistry::class)->all();
    }

    private function createWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری آزمون کانال رزرو'],
            ['name' => 'سازمان آزمون کانال رزرو', 'business_type' => 'hotel'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }
}

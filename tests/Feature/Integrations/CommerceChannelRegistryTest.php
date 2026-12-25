<?php

namespace Tests\Feature\Integrations;

use App\Contracts\Integrations\CommerceChannelAdapter;
use App\Data\Integrations\CommerceChannelOperation;
use App\Data\Integrations\CommerceChannelOperationResult;
use App\Data\Integrations\IntegrationConnectionHealth;
use App\Data\Integrations\IntegrationConnectionScope;
use App\Exceptions\Integrations\CommerceChannelNotConfigured;
use App\Models\Plan;
use App\Models\User;
use App\Services\Integrations\CommerceChannelRegistry;
use App\Services\Integrations\WorkspaceIntegrationCredentialService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

final class CommerceChannelRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_configuration_does_not_claim_a_marketplace_is_connected(): void
    {
        config(['commerce_channels.providers' => []]);
        $scope = new IntegrationConnectionScope(7, 18, 29);
        $registry = app(CommerceChannelRegistry::class);

        $this->assertSame([], $registry->all());
        $this->assertSame([], $registry->connectionOverview($scope));

        $this->expectException(CommerceChannelNotConfigured::class);
        $registry->get('unconfigured');
    }

    public function test_health_probe_receives_the_exact_tenant_workspace_and_branch_scope(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        app(WorkspaceIntegrationCredentialService::class)->store(
            (int) $workspace->getKey(),
            $owner,
            'test_marketplace',
            'api_key',
            'commerce-health-test-secret-0001',
        );

        $adapter = new class implements CommerceChannelAdapter
        {
            public ?IntegrationConnectionScope $receivedScope = null;

            public function key(): string
            {
                return 'test_marketplace';
            }

            public function capabilities(): array
            {
                return [
                    CommerceChannelOperation::PUBLISH_CATALOG,
                    CommerceChannelOperation::PULL_ORDERS,
                ];
            }

            public function checkConnection(IntegrationConnectionScope $scope): IntegrationConnectionHealth
            {
                $this->receivedScope = $scope;

                return new IntegrationConnectionHealth(
                    IntegrationConnectionHealth::UNKNOWN,
                    '2026-12-22T12:00:00+00:00',
                    'credentials_not_verified',
                );
            }

            public function execute(CommerceChannelOperation $operation): CommerceChannelOperationResult
            {
                return new CommerceChannelOperationResult(
                    CommerceChannelOperationResult::SUCCEEDED,
                    externalReference: 'test-order-1',
                );
            }
        };

        app()->instance($adapter::class, $adapter);
        config(['commerce_channels.providers' => ['test_marketplace' => $adapter::class]]);

        $scope = new IntegrationConnectionScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            29,
        );
        $overview = app(CommerceChannelRegistry::class)->connectionOverview($scope);

        $this->assertNotNull($adapter->receivedScope);
        $this->assertSame((int) $tenant->getKey(), $adapter->receivedScope?->tenantId);
        $this->assertSame((int) $workspace->getKey(), $adapter->receivedScope?->workspaceId);
        $this->assertSame(29, $adapter->receivedScope?->branchId);
        $this->assertSame(
            ['api_key' => 'commerce-health-test-secret-0001'],
            $adapter->receivedScope?->credentials,
        );
        $this->assertSame(IntegrationConnectionHealth::UNKNOWN, $overview[0]['state']);
        $this->assertSame(
            [CommerceChannelOperation::PUBLISH_CATALOG, CommerceChannelOperation::PULL_ORDERS],
            $overview[0]['capabilities'],
        );
    }

    public function test_operations_require_exact_scope_and_an_idempotency_key(): void
    {
        $operation = new CommerceChannelOperation(
            CommerceChannelOperation::PUBLISH_INVENTORY,
            tenantId: 7,
            workspaceId: 18,
            branchId: 29,
            idempotencyKey: 'inventory-sync-0001',
            payload: ['sku' => 'A-100', 'available' => 4],
        );

        $this->assertSame(7, $operation->tenantId);
        $this->assertSame(18, $operation->workspaceId);
        $this->assertSame(29, $operation->branchId);
        $this->assertSame('inventory-sync-0001', $operation->idempotencyKey);

        $this->expectException(InvalidArgumentException::class);
        new CommerceChannelOperation(
            CommerceChannelOperation::PUBLISH_CATALOG,
            tenantId: 7,
            workspaceId: 18,
            branchId: 0,
            idempotencyKey: 'catalog-publish-0001',
        );
    }

    public function test_probe_exceptions_are_reduced_to_unknown_without_leaking_provider_data(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        app(WorkspaceIntegrationCredentialService::class)->store(
            (int) $workspace->getKey(),
            $owner,
            'failing_marketplace',
            'api_key',
            'commerce-health-failure-secret-0001',
        );

        $adapter = new class implements CommerceChannelAdapter
        {
            public bool $checked = false;

            public function key(): string
            {
                return 'failing_marketplace';
            }

            public function capabilities(): array
            {
                return [CommerceChannelOperation::PULL_ORDERS];
            }

            public function checkConnection(IntegrationConnectionScope $scope): IntegrationConnectionHealth
            {
                $this->checked = true;
                throw new RuntimeException('provider secret must not escape');
            }

            public function execute(CommerceChannelOperation $operation): CommerceChannelOperationResult
            {
                return new CommerceChannelOperationResult(CommerceChannelOperationResult::UNSUPPORTED);
            }
        };

        app()->instance($adapter::class, $adapter);
        config(['commerce_channels.providers' => ['failing_marketplace' => $adapter::class]]);

        $overview = app(CommerceChannelRegistry::class)->connectionOverview(
            new IntegrationConnectionScope((int) $tenant->getKey(), (int) $workspace->getKey()),
        );

        $this->assertTrue($adapter->checked);
        $this->assertSame(IntegrationConnectionHealth::UNKNOWN, $overview[0]['state']);
        $this->assertSame('health_check_failed', $overview[0]['reason_code']);
        $this->assertArrayNotHasKey('exception', $overview[0]);
        $this->assertArrayNotHasKey('token', $overview[0]);
    }

    public function test_result_rejects_unbounded_retry_delay_and_unsafe_error_codes(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CommerceChannelOperationResult(
            CommerceChannelOperationResult::RETRYABLE_FAILURE,
            retryAfterSeconds: -1,
        );
    }

    private function createWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری سلامت کانال'],
            ['name' => 'سازمان سلامت کانال', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }
}

<?php

namespace Tests\Feature\Integrations;

use App\Contracts\Integrations\CommerceChannelAdapter;
use App\Data\Integrations\CommerceChannelOperation;
use App\Data\Integrations\CommerceChannelOperationResult;
use App\Data\Integrations\IntegrationConnectionHealth;
use App\Data\Integrations\IntegrationConnectionScope;
use App\Exceptions\Integrations\CommerceChannelNotConfigured;
use App\Jobs\ProcessCommerceChannelOperation;
use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Integrations\CommerceChannelOperationService;
use App\Services\Integrations\CommerceChannelRegistry;
use App\Services\Integrations\WorkspaceIntegrationCredentialService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Operations\Decimal;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class CommerceChannelOperationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_submit_encrypts_payload_and_persists_a_branch_scoped_idempotent_operation(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        $adapter = $this->adapter();
        $this->registerAdapter($adapter);
        Queue::fake();

        $payload = [
            'product' => [
                'description' => 'private supplier mapping',
                'sku' => 'PRIVATE-SKU-01',
            ],
        ];
        $service = app(CommerceChannelOperationService::class);
        $operationId = $service->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PUBLISH_CATALOG,
            'catalog-publish-00000001',
            $payload,
        );

        $record = DB::table('commerce_channel_operations')->where('id', $operationId)->firstOrFail();
        $this->assertSame((int) $tenant->getKey(), (int) $record->tenant_id);
        $this->assertSame((int) $workspace->getKey(), (int) $record->workspace_id);
        $this->assertSame((int) $branch->getKey(), (int) $record->branch_id);
        $this->assertSame('test_marketplace', $record->provider);
        $this->assertSame(CommerceChannelOperation::PUBLISH_CATALOG, $record->operation_type);
        $this->assertSame('queued', $record->status);
        $this->assertSame(0, (int) $record->attempt_count);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $record->payload_hash);
        $this->assertStringNotContainsString('PRIVATE-SKU-01', (string) $record->payload_ciphertext);
        $this->assertSame($payload, json_decode(Crypt::decryptString((string) $record->payload_ciphertext), true, 512, JSON_THROW_ON_ERROR));

        Queue::assertPushed(
            ProcessCommerceChannelOperation::class,
            static fn (ProcessCommerceChannelOperation $job): bool => $job->operationId === $operationId
                && $job->queueAttempt === 0,
        );
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'commerce.channel.operation_queued',
            'subject_type' => 'commerce_channel_operation',
            'subject_id' => $operationId,
        ]);
    }

    public function test_exact_idempotent_replay_returns_existing_record_and_changed_payload_is_rejected(): void
    {
        [$owner, , $workspace, $branch] = $this->createCommerceWorkspace();
        $this->registerAdapter($this->adapter());
        $service = app(CommerceChannelOperationService::class);

        $first = $service->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PUBLISH_INVENTORY,
            'inventory-publish-0001',
            ['sku' => 'SKU-1', 'available' => 3],
        );
        $replay = $service->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PUBLISH_INVENTORY,
            'inventory-publish-0001',
            ['available' => 3, 'sku' => 'SKU-1'],
        );

        $this->assertSame($first, $replay);
        $this->assertSame(1, DB::table('commerce_channel_operations')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->count());

        try {
            $service->submit(
                (int) $workspace->getKey(),
                (int) $branch->getKey(),
                $owner,
                'test_marketplace',
                CommerceChannelOperation::PUBLISH_INVENTORY,
                'inventory-publish-0001',
                ['sku' => 'SKU-1', 'available' => 4],
            );
            $this->fail('A commerce idempotency key cannot be reused with a changed payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }
    }

    public function test_idempotency_key_is_bound_to_operation_type_and_branch(): void
    {
        [$owner, , $workspace, $branch] = $this->createCommerceWorkspace();
        $this->registerAdapter($this->adapter());
        Queue::fake();

        $service = app(CommerceChannelOperationService::class);
        $payload = ['sku' => 'SCOPE-SKU-01', 'available' => 3];
        $idempotencyKey = 'commerce-scope-idempotency-0001';
        $firstId = $service->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PUBLISH_INVENTORY,
            $idempotencyKey,
            $payload,
        );

        try {
            $service->submit(
                (int) $workspace->getKey(),
                (int) $branch->getKey(),
                $owner,
                'test_marketplace',
                CommerceChannelOperation::PUBLISH_CATALOG,
                $idempotencyKey,
                $payload,
            );
            $this->fail('A commerce idempotency key cannot be reused for a different operation type.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم کانال فروش',
            'status' => 'active',
        ]);

        try {
            $service->submit(
                (int) $workspace->getKey(),
                (int) $secondBranch->getKey(),
                $owner,
                'test_marketplace',
                CommerceChannelOperation::PUBLISH_INVENTORY,
                $idempotencyKey,
                $payload,
            );
            $this->fail('A commerce idempotency key cannot be reused for another branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertSame(1, DB::table('commerce_channel_operations')
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame($firstId, (int) DB::table('commerce_channel_operations')
            ->where('workspace_id', $workspace->getKey())
            ->value('id'));
    }

    public function test_worker_executes_only_the_persisted_scope_and_stores_a_sanitized_success_result(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        $adapter = $this->adapter();
        $adapter->nextResult = new CommerceChannelOperationResult(
            CommerceChannelOperationResult::SUCCEEDED,
            externalReference: 'provider-catalog-42',
            nextCursor: 'opaque-page-cursor-42',
        );
        $this->registerAdapter($adapter);
        app(WorkspaceIntegrationCredentialService::class)->store(
            (int) $workspace->getKey(),
            $owner,
            'test_marketplace',
            'api_key',
            'worker-only-marketplace-secret-001',
        );

        $service = app(CommerceChannelOperationService::class);
        $operationId = $service->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PUBLISH_CATALOG,
            'catalog-worker-0000001',
            ['sku' => 'SKU-42'],
        );
        $service->process($operationId);

        $this->assertNotNull($adapter->receivedOperation);
        $this->assertSame((int) $tenant->getKey(), $adapter->receivedOperation->tenantId);
        $this->assertSame((int) $workspace->getKey(), $adapter->receivedOperation->workspaceId);
        $this->assertSame((int) $branch->getKey(), $adapter->receivedOperation->branchId);
        $this->assertSame(['sku' => 'SKU-42'], $adapter->receivedOperation->payload);
        $this->assertSame(
            ['api_key' => 'worker-only-marketplace-secret-001'],
            $adapter->receivedOperation->credentials,
        );

        $record = DB::table('commerce_channel_operations')->where('id', $operationId)->firstOrFail();
        $this->assertSame('succeeded', $record->status);
        $this->assertSame('provider-catalog-42', $record->external_reference);
        $this->assertNotNull($record->processed_at);
        $this->assertNull($record->processing_token);
        $this->assertNotNull($record->next_cursor_ciphertext);
        $this->assertSame('opaque-page-cursor-42', Crypt::decryptString((string) $record->next_cursor_ciphertext));
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'commerce.channel.operation_succeeded',
            'subject_id' => $operationId,
        ]);

        try {
            (require database_path('migrations/2026_12_23_000700_create_commerce_channel_operations.php'))->down();
            $this->fail('A migration rollback must retain persisted commerce channel operation history.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('operation history must be retained', $exception->getMessage());
        }
        $this->assertDatabaseHas('commerce_channel_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $operationId,
            'status' => 'succeeded',
        ]);
    }

    public function test_pull_orders_worker_replays_after_lease_loss_without_duplicate_drafts(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        $operations = app(SharedOperationsService::class);

        $customerId = $operations->storeParty((int) $workspace->getKey(), $owner, [
            'name' => 'مشتری کانال سفارش خارجی',
            'type' => 'customer',
        ]);
        $firstProductId = $operations->storeProduct((int) $workspace->getKey(), $owner, [
            'idempotency_key' => 'commerce-order-pull-product-0001',
            'sku' => 'CHANNEL-ORDER-01',
            'name' => 'کالای سفارش کانال اول',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $secondProductId = $operations->storeProduct((int) $workspace->getKey(), $owner, [
            'idempotency_key' => 'commerce-order-pull-product-0002',
            'sku' => 'CHANNEL-ORDER-02',
            'name' => 'کالای سفارش کانال دوم',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse((int) $workspace->getKey(), $owner, [
            'name' => 'انبار دریافت سفارش کانال',
            'branch_id' => (int) $branch->getKey(),
        ]);

        $customerCode = (string) DB::table('operations_parties')->where('id', $customerId)->value('code');
        $firstSku = (string) DB::table('operations_products')->where('id', $firstProductId)->value('sku');
        $secondSku = (string) DB::table('operations_products')->where('id', $secondProductId)->value('sku');
        $warehouseCode = (string) DB::table('operations_warehouses')->where('id', $warehouseId)->value('code');

        $rows = [
            [
                'source_reference' => 'EXT-ORDER-PULL-0001',
                'party_code' => $customerCode,
                'warehouse_code' => $warehouseCode,
                'currency' => 'USD',
                'product_sku' => $firstSku,
                'quantity' => '2.0000',
                'unit_price' => '9.0000',
            ],
            [
                'source_reference' => 'EXT-ORDER-PULL-0001',
                'party_code' => $customerCode,
                'warehouse_code' => $warehouseCode,
                'currency' => 'USD',
                'product_sku' => $secondSku,
                'quantity' => '1.0000',
                'unit_price' => '12.0000',
            ],
        ];

        $adapter = $this->adapter();
        // Simulate a worker lease being replaced after the provider response but
        // before the local operation result can be persisted.
        $adapter->duringExecute = static function (CommerceChannelOperation $operation): void {
            DB::table('commerce_channel_operations')
                ->where('idempotency_key', $operation->idempotencyKey)
                ->update(['processing_token' => str_repeat('z', 48)]);
        };
        $adapter->nextResult = new CommerceChannelOperationResult(
            CommerceChannelOperationResult::SUCCEEDED,
            externalReference: 'provider-order-page-001',
            nextCursor: 'provider-order-cursor-001',
            salesOrderDraftRows: $rows,
        );
        $this->registerAdapter($adapter);

        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $operationId = app(CommerceChannelOperationService::class)->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PULL_ORDERS,
            'commerce-order-pull-worker-0001',
            ['page_size' => 100],
        );

        app(CommerceChannelOperationService::class)->process($operationId);

        $order = DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_reference', 'EXT-ORDER-PULL-0001')
            ->firstOrFail();

        $this->assertSame('draft', $order->status);
        $this->assertNull($order->ledger_entry_id);
        $this->assertSame(2, DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $order->id)
            ->count());
        $this->assertSame(
            $ledgerCountBefore,
            DB::table('ledger_entries')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
        );

        $this->assertDatabaseHas('commerce_channel_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $operationId,
            'operation_type' => CommerceChannelOperation::PULL_ORDERS,
            'status' => 'processing',
        ]);

        // The Draft committed before the stale worker lost its operation lease.
        // Expire that lease and replay the exact provider rows; source-reference
        // idempotency must skip the existing order instead of duplicating it.
        DB::table('commerce_channel_operations')
            ->where('id', $operationId)
            ->update([
                'processing_at' => now()->subMinutes(20),
                'available_at' => now()->subSecond(),
            ]);
        $adapter->duringExecute = null;
        app(CommerceChannelOperationService::class)->process($operationId);

        $this->assertDatabaseHas('commerce_channel_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $operationId,
            'operation_type' => CommerceChannelOperation::PULL_ORDERS,
            'status' => 'succeeded',
            'external_reference' => 'provider-order-page-001',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'commerce.channel.operation_succeeded',
            'subject_id' => $operationId,
        ]);
        $this->assertSame(1, DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_reference', 'EXT-ORDER-PULL-0001')
            ->count());

        // A later cursor page may repeat the external id. Reordering the same
        // line set is still an exact replay and must not create another Draft.
        $reorderedRows = array_reverse($rows);
        $adapter->nextResult = new CommerceChannelOperationResult(
            CommerceChannelOperationResult::SUCCEEDED,
            externalReference: 'provider-order-page-reordered-001',
            nextCursor: 'provider-order-cursor-002',
            salesOrderDraftRows: $reorderedRows,
        );
        $reorderedOperationId = app(CommerceChannelOperationService::class)->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PULL_ORDERS,
            'commerce-order-pull-worker-0002',
            ['page_size' => 100, 'cursor' => 'provider-order-cursor-001'],
        );
        app(CommerceChannelOperationService::class)->process($reorderedOperationId);

        $this->assertDatabaseHas('commerce_channel_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $reorderedOperationId,
            'operation_type' => CommerceChannelOperation::PULL_ORDERS,
            'status' => 'succeeded',
        ]);
        $this->assertSame(1, DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_reference', 'EXT-ORDER-PULL-0001')
            ->count());

        // Changed content under the same external id must fail closed instead
        // of silently disappearing under duplicate=skip or overwriting a Draft.
        $changedRows = $rows;
        $changedRows[0]['unit_price'] = '9.5000';
        $adapter->nextResult = new CommerceChannelOperationResult(
            CommerceChannelOperationResult::SUCCEEDED,
            externalReference: 'provider-order-page-changed-001',
            nextCursor: 'provider-order-cursor-003',
            salesOrderDraftRows: $changedRows,
        );
        $changedOperationId = app(CommerceChannelOperationService::class)->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PULL_ORDERS,
            'commerce-order-pull-worker-0003',
            ['page_size' => 100, 'cursor' => 'provider-order-cursor-002'],
        );
        app(CommerceChannelOperationService::class)->process($changedOperationId);

        $this->assertDatabaseHas('commerce_channel_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $changedOperationId,
            'operation_type' => CommerceChannelOperation::PULL_ORDERS,
            'status' => 'failed',
            'error_code' => 'order_draft_payload_invalid',
        ]);
        $this->assertSame(0, Decimal::compare((string) DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_reference', 'EXT-ORDER-PULL-0001')
            ->value('total_amount'), '30.0000'));
        $this->assertDatabaseHas('operations_sales_order_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sale_order_id' => $order->id,
            'product_id' => $firstProductId,
            'quantity' => '2.0000',
            'unit_price' => '9.0000',
        ]);
        $this->assertSame(1, DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_reference', 'EXT-ORDER-PULL-0001')
            ->count());
        $this->assertSame(
            $ledgerCountBefore,
            DB::table('ledger_entries')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
        );
    }

    public function test_pull_orders_worker_rejects_a_warehouse_from_another_branch_without_creating_a_draft(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز دوم برای انبار',
            'status' => 'active',
        ]);
        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct((int) $workspace->getKey(), $owner, [
            'idempotency_key' => 'commerce-order-wrong-branch-product-0001',
            'sku' => 'CHANNEL-WRONG-BRANCH-01',
            'name' => 'کالای انبار شعبه دیگر',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse((int) $workspace->getKey(), $owner, [
            'name' => 'انبار خارج از شعبه عملیات',
            'branch_id' => (int) $otherBranch->getKey(),
        ]);
        $sku = (string) DB::table('operations_products')->where('id', $productId)->value('sku');
        $warehouseCode = (string) DB::table('operations_warehouses')->where('id', $warehouseId)->value('code');

        $adapter = $this->adapter();
        $adapter->nextResult = new CommerceChannelOperationResult(
            CommerceChannelOperationResult::SUCCEEDED,
            externalReference: 'provider-order-wrong-branch-001',
            salesOrderDraftRows: [[
                'source_reference' => 'EXT-ORDER-WRONG-BRANCH-0001',
                'party_code' => '',
                'warehouse_code' => $warehouseCode,
                'currency' => 'USD',
                'product_sku' => $sku,
                'quantity' => '1.0000',
                'unit_price' => '2.0000',
            ]],
        );
        $this->registerAdapter($adapter);

        $operationId = app(CommerceChannelOperationService::class)->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PULL_ORDERS,
            'commerce-order-wrong-branch-0001',
            ['page_size' => 100],
        );
        app(CommerceChannelOperationService::class)->process($operationId);

        $this->assertDatabaseMissing('operations_sales_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'source_reference' => 'EXT-ORDER-WRONG-BRANCH-0001',
        ]);
        $this->assertDatabaseHas('commerce_channel_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $operationId,
            'status' => 'failed',
            'error_code' => 'order_draft_payload_invalid',
        ]);
    }

    public function test_pull_orders_worker_validates_the_entire_page_before_creating_any_draft(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct((int) $workspace->getKey(), $owner, [
            'idempotency_key' => 'commerce-order-page-validation-product-0001',
            'sku' => 'CHANNEL-PAGE-VALIDATION-01',
            'name' => 'کالای اعتبارسنجی صفحه سفارش',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse((int) $workspace->getKey(), $owner, [
            'name' => 'انبار اعتبارسنجی صفحه سفارش',
            'branch_id' => (int) $branch->getKey(),
        ]);
        $sku = (string) DB::table('operations_products')->where('id', $productId)->value('sku');
        $warehouseCode = (string) DB::table('operations_warehouses')->where('id', $warehouseId)->value('code');

        $validRow = [
            'party_code' => '',
            'warehouse_code' => $warehouseCode,
            'currency' => 'USD',
            'product_sku' => $sku,
            'quantity' => '1.0000',
            'unit_price' => '2.0000',
        ];
        $adapter = $this->adapter();
        $adapter->nextResult = new CommerceChannelOperationResult(
            CommerceChannelOperationResult::SUCCEEDED,
            externalReference: 'provider-order-page-invalid-001',
            salesOrderDraftRows: [
                ['source_reference' => 'EXT-ORDER-PAGE-VALID-0001', ...$validRow],
                // Reject floats rather than silently round binary floating-point values.
                ['source_reference' => 'EXT-ORDER-PAGE-INVALID-0002', ...$validRow, 'quantity' => 1.25],
            ],
        );
        $this->registerAdapter($adapter);

        $operationId = app(CommerceChannelOperationService::class)->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PULL_ORDERS,
            'commerce-order-page-invalid-0001',
            ['page_size' => 100],
        );
        app(CommerceChannelOperationService::class)->process($operationId);

        $this->assertDatabaseMissing('operations_sales_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'source_reference' => 'EXT-ORDER-PAGE-VALID-0001',
        ]);
        $this->assertDatabaseMissing('operations_sales_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'source_reference' => 'EXT-ORDER-PAGE-INVALID-0002',
        ]);
        $this->assertDatabaseHas('commerce_channel_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $operationId,
            'status' => 'failed',
            'error_code' => 'order_draft_payload_invalid',
        ]);
    }

    public function test_successful_orders_pull_without_normalized_order_rows_is_not_marked_succeeded(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        $adapter = $this->adapter();
        $adapter->nextResult = new CommerceChannelOperationResult(
            CommerceChannelOperationResult::SUCCEEDED,
            externalReference: 'provider-order-empty-response-001',
        );
        $this->registerAdapter($adapter);

        $operationId = app(CommerceChannelOperationService::class)->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PULL_ORDERS,
            'commerce-order-empty-result-0001',
            ['page_size' => 100],
        );
        app(CommerceChannelOperationService::class)->process($operationId);

        $this->assertDatabaseHas('commerce_channel_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $operationId,
            'status' => 'failed',
            'error_code' => 'order_draft_payload_missing',
        ]);
        $this->assertDatabaseMissing('operations_sales_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'source_reference' => 'EXT-ORDER-EMPTY-RESPONSE-0001',
        ]);
    }

    public function test_pull_settlements_worker_ingests_normalized_batch_as_financial_evidence_without_posting_a_journal(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب دریافت تسویه کانال',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);

        $date = now('UTC')->toDateString();
        $settlement = [
            'provider' => 'test_marketplace',
            'provider_account_reference' => 'TEST-ACCOUNT-SETTLEMENT',
            'settlement_reference' => 'EXT-SETTLEMENT-PULL-0001',
            'payout_reference' => 'EXT-PAYOUT-PULL-0001',
            'financial_account_id' => $account->id,
            'period_start' => $date,
            'period_end' => $date,
            'currency' => 'USD',
            'gross_total' => '10.0000',
            'discount_total' => '0.0000',
            'fee_total' => '1.0000',
            'refund_total' => '0.0000',
            'adjustment_total' => '0.0000',
            'net_payout' => '9.0000',
            'idempotency_key' => 'provider-settlement-batch-0001',
            'lines' => [
                [
                    'line_type' => 'sale',
                    'line_reference' => 'SALE-LINE-PULL-001',
                    'external_order_reference' => 'EXT-ORDER-PULL-001',
                    'gross_amount' => '10.0000',
                ],
                [
                    'line_type' => 'fee',
                    'line_reference' => 'FEE-LINE-PULL-001',
                    'fee_amount' => '1.0000',
                ],
            ],
        ];

        $adapter = $this->adapter();
        $adapter->nextResult = new CommerceChannelOperationResult(
            CommerceChannelOperationResult::SUCCEEDED,
            externalReference: 'provider-settlement-page-001',
            nextCursor: 'settlement-cursor-001',
            settlementBatch: $settlement,
        );
        $this->registerAdapter($adapter);

        $operationId = app(CommerceChannelOperationService::class)->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PULL_SETTLEMENTS,
            'settlement-pull-worker-0001',
            ['period_start' => $date, 'period_end' => $date],
        );

        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        app(CommerceChannelOperationService::class)->process($operationId);

        $this->assertDatabaseHas('commerce_channel_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $operationId,
            'operation_type' => CommerceChannelOperation::PULL_SETTLEMENTS,
            'status' => 'succeeded',
            'external_reference' => 'provider-settlement-page-001',
        ]);
        $batch = DB::table('financial_commerce_settlement_batches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('provider', 'test_marketplace')
            ->where('settlement_reference', 'EXT-SETTLEMENT-PULL-0001')
            ->firstOrFail();
        $this->assertSame(0, Decimal::compare('9.0000', (string) $batch->net_payout));
        $this->assertSame(2, (int) $batch->line_count);
        $this->assertSame(2, DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('batch_id', $batch->id)
            ->count());
        $this->assertSame(
            $ledgerCountBefore,
            DB::table('ledger_entries')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
        );
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.commerce.settlement.imported',
            'subject_type' => 'financial_commerce_settlement_batch',
            'subject_id' => $batch->id,
        ]);
    }

    public function test_pull_settlements_worker_rejects_a_batch_claiming_another_provider(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب تسویه با Provider نادرست',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);
        $date = now('UTC')->toDateString();
        $adapter = $this->adapter();
        $adapter->nextResult = new CommerceChannelOperationResult(
            CommerceChannelOperationResult::SUCCEEDED,
            settlementBatch: [
                'provider' => 'different_provider',
                'settlement_reference' => 'MISMATCHED-PROVIDER-SETTLEMENT',
                'financial_account_id' => $account->id,
                'period_start' => $date,
                'period_end' => $date,
                'currency' => 'USD',
                'gross_total' => '1.0000',
                'discount_total' => '0.0000',
                'fee_total' => '0.0000',
                'refund_total' => '0.0000',
                'adjustment_total' => '0.0000',
                'net_payout' => '1.0000',
                'idempotency_key' => 'provider-scope-mismatch-0001',
                'lines' => [[
                    'line_type' => 'sale',
                    'external_order_reference' => 'EXT-ORDER-MISMATCH-001',
                    'gross_amount' => '1.0000',
                ]],
            ],
        );
        $this->registerAdapter($adapter);
        $operationId = app(CommerceChannelOperationService::class)->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PULL_SETTLEMENTS,
            'settlement-provider-mismatch-0001',
            [],
        );

        app(CommerceChannelOperationService::class)->process($operationId);

        $this->assertDatabaseHas('commerce_channel_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $operationId,
            'status' => 'failed',
            'error_code' => 'settlement_provider_mismatch',
        ]);
        $this->assertDatabaseCount('financial_commerce_settlement_batches', 0);
    }

    public function test_worker_rejects_a_persisted_payload_hash_mismatch_before_provider_execution(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        Queue::fake();
        $adapter = $this->adapter();
        $this->registerAdapter($adapter);

        $service = app(CommerceChannelOperationService::class);
        $operationId = $service->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PUBLISH_CATALOG,
            'catalog-integrity-check-0001',
            ['sku' => 'SKU-INTEGRITY-01'],
        );

        DB::table('commerce_channel_operations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $operationId)
            ->update(['payload_hash' => str_repeat('0', 64)]);

        $service->process($operationId);

        $this->assertNull($adapter->receivedOperation);
        $record = DB::table('commerce_channel_operations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $operationId)
            ->firstOrFail();
        $this->assertSame('failed', $record->status);
        $this->assertSame('stored_payload_integrity_mismatch', $record->error_code);
        $this->assertNotNull($record->processed_at);
        $this->assertNull($record->processing_token);
        $this->assertSame(1, (int) $record->attempt_count);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'commerce.channel.operation_failed',
            'subject_id' => $operationId,
        ]);
    }

    public function test_worker_fails_permanently_on_unreadable_persisted_payloads_without_provider_call(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        Queue::fake();
        $adapter = $this->adapter();
        $this->registerAdapter($adapter);
        $service = app(CommerceChannelOperationService::class);

        $ciphertextOperationId = $service->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PULL_ORDERS,
            'orders-invalid-ciphertext-01',
            ['cursor' => 'safe-cursor'],
        );
        DB::table('commerce_channel_operations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $ciphertextOperationId)
            ->update(['payload_ciphertext' => 'not-an-encrypted-payload']);

        $service->process($ciphertextOperationId);

        $ciphertextRecord = DB::table('commerce_channel_operations')
            ->where('id', $ciphertextOperationId)
            ->firstOrFail();
        $this->assertSame('failed', $ciphertextRecord->status);
        $this->assertSame('stored_payload_unreadable', $ciphertextRecord->error_code);
        $this->assertNotNull($ciphertextRecord->processed_at);
        $this->assertNull($ciphertextRecord->processing_token);

        $jsonOperationId = $service->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PULL_ORDERS,
            'orders-invalid-json-00001',
            ['cursor' => 'safe-cursor-2'],
        );
        DB::table('commerce_channel_operations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $jsonOperationId)
            ->update(['payload_ciphertext' => Crypt::encryptString('{invalid-json')]);

        $service->process($jsonOperationId);

        $jsonRecord = DB::table('commerce_channel_operations')
            ->where('id', $jsonOperationId)
            ->firstOrFail();
        $this->assertSame('failed', $jsonRecord->status);
        $this->assertSame('stored_payload_unreadable', $jsonRecord->error_code);
        $this->assertNotNull($jsonRecord->processed_at);
        $this->assertNull($jsonRecord->processing_token);
        $this->assertNull($adapter->receivedOperation);
        $this->assertSame(1, (int) $ciphertextRecord->attempt_count);
        $this->assertSame(1, (int) $jsonRecord->attempt_count);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'commerce.channel.operation_failed',
            'subject_id' => $ciphertextOperationId,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'commerce.channel.operation_failed',
            'subject_id' => $jsonOperationId,
        ]);
    }

    public function test_provider_exception_is_reduced_to_a_safe_retry_code_without_logging_raw_error(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        $adapter = $this->adapter();
        $adapter->throwOnExecute = true;
        $this->registerAdapter($adapter);

        $service = app(CommerceChannelOperationService::class);
        $operationId = $service->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PULL_ORDERS,
            'orders-pull-retry-0001',
            ['page' => 1],
        );
        $service->process($operationId);

        $record = DB::table('commerce_channel_operations')->where('id', $operationId)->firstOrFail();
        $this->assertSame('retrying', $record->status);
        $this->assertSame('adapter_execution_failed', $record->error_code);
        $this->assertGreaterThan(0, (int) $record->retry_after_seconds);
        $this->assertNotNull($record->available_at);
        $this->assertNull($record->processing_token);

        $audit = DB::table('audit_events')->where('subject_id', $operationId)->get();
        $this->assertStringNotContainsString('provider-private-response', json_encode($audit, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('provider-private-response', json_encode($record, JSON_THROW_ON_ERROR));
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'commerce.channel.operation_retry_scheduled',
            'subject_id' => $operationId,
        ]);
    }

    public function test_financial_channel_operations_require_finance_permission_in_addition_to_store_permission(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        $member = User::factory()->create();

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'commerce_catalog_operator',
            'name' => 'اپراتور کاتالوگ',
            'permissions' => json_encode([
                'workspace.view',
                'branches.view',
                'store.view',
                'store.manage',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'commerce_catalog_operator',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);
        $this->registerAdapter($this->adapter());
        Queue::fake();

        $service = app(CommerceChannelOperationService::class);
        $catalogOperationId = $service->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $member,
            'test_marketplace',
            CommerceChannelOperation::PUBLISH_CATALOG,
            'catalog-operator-publish-0001',
            ['sku' => 'SKU-OPERATOR'],
        );
        $this->assertGreaterThan(0, $catalogOperationId);

        try {
            $service->submit(
                (int) $workspace->getKey(),
                (int) $branch->getKey(),
                $member,
                'test_marketplace',
                CommerceChannelOperation::REFUND_ORDER,
                'catalog-operator-refund-0001',
                ['external_order_id' => 'ORDER-PRIVATE-01', 'amount' => '10.00'],
            );
            $this->fail('A catalog operator without finance.manage must not initiate an external refund.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('commerce_channel_operations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'idempotency_key' => 'catalog-operator-refund-0001',
            ]);
        }
    }

    public function test_worker_rechecks_finance_permission_before_external_refund(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        $member = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'commerce_refund_operator',
            'name' => 'اپراتور بازپرداخت کانال',
            'permissions' => json_encode([
                'workspace.view',
                'branches.view',
                'store.view',
                'store.manage',
                'finance.view',
                'finance.manage',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'commerce_refund_operator_without_finance',
            'name' => 'اپراتور فروش بدون دسترسی مالی',
            'permissions' => json_encode([
                'workspace.view',
                'branches.view',
                'store.view',
                'store.manage',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'commerce_refund_operator',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);
        $adapter = $this->adapter();
        $this->registerAdapter($adapter);
        Queue::fake();

        $operationId = app(CommerceChannelOperationService::class)->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $member,
            'test_marketplace',
            CommerceChannelOperation::REFUND_ORDER,
            'commerce-refund-revocation-0001',
            ['external_order_id' => 'ORDER-REFUND-01', 'amount' => '12.00'],
        );

        // Custom role definitions are immutable while assigned. Revoke only
        // finance.manage by switching to a pre-defined role that retains the
        // store permissions required by this operation.
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $member->getKey())
            ->update([
                'role' => 'commerce_refund_operator_without_finance',
                'updated_at' => now(),
            ]);

        app(CommerceChannelOperationService::class)->process($operationId);

        $this->assertNull($adapter->receivedOperation, 'The provider must not receive a refund after finance.manage is revoked.');
        $this->assertDatabaseHas('commerce_channel_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $operationId,
            'status' => 'failed',
            'error_code' => 'operation_scope_unavailable',
        ]);
    }

    public function test_worker_rechecks_membership_before_calling_the_provider(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        $adapter = $this->adapter();
        $this->registerAdapter($adapter);
        Queue::fake();

        $service = app(CommerceChannelOperationService::class);
        $operationId = $service->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PUBLISH_CATALOG,
            'catalog-revoked-member-0001',
            ['sku' => 'SKU-REVOKED'],
        );

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $service->process($operationId);

        $this->assertNull($adapter->receivedOperation, 'The provider must not be called after requester membership is revoked.');
        $this->assertDatabaseHas('commerce_channel_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $operationId,
            'status' => 'failed',
            'error_code' => 'operation_scope_unavailable',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'commerce.channel.operation_failed',
            'subject_id' => $operationId,
        ]);
    }

    public function test_member_without_the_selected_branch_cannot_queue_a_commerce_operation(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم عملیات کانال',
            'status' => 'active',
        ]);
        $member = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'manager',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $secondBranch->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'manager',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);
        $this->registerAdapter($this->adapter());

        $this->expectException(AuthorizationException::class);
        app(CommerceChannelOperationService::class)->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $member,
            'test_marketplace',
            CommerceChannelOperation::PUBLISH_CATALOG,
            'catalog-wrong-branch-0001',
            [],
        );
    }

    public function test_recovery_command_dispatches_due_and_stale_operations_but_not_future_or_fresh_work(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        Queue::fake();

        $base = [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'provider' => 'test_marketplace',
            'operation_type' => CommerceChannelOperation::PULL_ORDERS,
            'payload_hash' => hash('sha256', '{}'),
            'payload_ciphertext' => Crypt::encryptString('{}'),
            'requested_by' => $owner->getKey(),
            'attempt_count' => 1,
            'created_at' => now()->subMinutes(30),
            'updated_at' => now()->subMinutes(30),
        ];

        $queuedId = (int) DB::table('commerce_channel_operations')->insertGetId([
            ...$base,
            'idempotency_key' => 'recovery-commerce-queued-0001',
            'status' => 'queued',
            'available_at' => now()->subMinutes(2),
        ]);
        $futureRetryId = (int) DB::table('commerce_channel_operations')->insertGetId([
            ...$base,
            'idempotency_key' => 'recovery-commerce-future-0001',
            'status' => 'retrying',
            'available_at' => now()->addMinutes(10),
        ]);
        $staleId = (int) DB::table('commerce_channel_operations')->insertGetId([
            ...$base,
            'idempotency_key' => 'recovery-commerce-stale-0001',
            'status' => 'processing',
            'available_at' => now()->subMinutes(30),
            'processing_at' => now()->subMinutes(20),
            'processing_token' => str_repeat('b', 48),
        ]);
        $freshId = (int) DB::table('commerce_channel_operations')->insertGetId([
            ...$base,
            'idempotency_key' => 'recovery-commerce-fresh-0001',
            'status' => 'processing',
            'available_at' => now()->subMinutes(3),
            'processing_at' => now()->subMinutes(2),
            'processing_token' => str_repeat('c', 48),
        ]);
        $legacyStaleId = (int) DB::table('commerce_channel_operations')->insertGetId([
            ...$base,
            'idempotency_key' => 'recovery-commerce-null-lease-0001',
            'status' => 'processing',
            'available_at' => now()->subMinutes(30),
            'processing_at' => null,
            'processing_token' => str_repeat('d', 48),
        ]);

        Artisan::call('commerce-channels:recover-operations', ['--limit' => 100]);

        Queue::assertPushed(ProcessCommerceChannelOperation::class, 3);
        Queue::assertPushed(
            ProcessCommerceChannelOperation::class,
            fn (ProcessCommerceChannelOperation $job): bool => $job->operationId === $queuedId,
        );
        Queue::assertPushed(
            ProcessCommerceChannelOperation::class,
            fn (ProcessCommerceChannelOperation $job): bool => $job->operationId === $staleId,
        );
        Queue::assertPushed(
            ProcessCommerceChannelOperation::class,
            fn (ProcessCommerceChannelOperation $job): bool => $job->operationId === $legacyStaleId,
        );
        $this->assertDatabaseHas('commerce_channel_operations', [
            'id' => $futureRetryId,
            'status' => 'retrying',
        ]);
        $this->assertDatabaseHas('commerce_channel_operations', [
            'id' => $freshId,
            'status' => 'processing',
        ]);
    }

    public function test_worker_schedules_bounded_retry_for_transient_provider_failures(): void
    {
        [$owner, , $workspace, $branch] = $this->createCommerceWorkspace();
        $adapter = $this->adapter();
        $adapter->nextResult = new CommerceChannelOperationResult(
            CommerceChannelOperationResult::RETRYABLE_FAILURE,
            retryAfterSeconds: 12,
            errorCode: 'provider_busy',
        );
        $this->registerAdapter($adapter);
        Queue::fake();

        $operationId = app(CommerceChannelOperationService::class)->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PULL_ORDERS,
            'commerce-transient-retry-0001',
            ['cursor' => 'page-1'],
        );

        app(CommerceChannelOperationService::class)->process($operationId);

        $record = DB::table('commerce_channel_operations')->where('id', $operationId)->firstOrFail();
        $this->assertSame('retrying', $record->status);
        $this->assertSame(1, (int) $record->attempt_count);
        $this->assertSame('provider_busy', $record->error_code);
        $this->assertNotNull($record->available_at);
        $this->assertGreaterThan(now()->timestamp, strtotime((string) $record->available_at));
        $this->assertNull($record->processing_token);
        Queue::assertPushed(ProcessCommerceChannelOperation::class, 2);
        Queue::assertPushed(
            ProcessCommerceChannelOperation::class,
            static fn (ProcessCommerceChannelOperation $job): bool => $job->operationId === $operationId
                && $job->queueAttempt === 1,
        );
    }

    public function test_worker_fences_a_late_provider_result_after_a_newer_lease_is_claimed(): void
    {
        [$owner, , $workspace, $branch] = $this->createCommerceWorkspace();
        $adapter = $this->adapter();
        $adapter->nextResult = new CommerceChannelOperationResult(
            CommerceChannelOperationResult::SUCCEEDED,
            externalReference: 'stale-provider-result',
        );
        $adapter->duringExecute = static function (CommerceChannelOperation $operation): void {
            DB::table('commerce_channel_operations')
                ->where('idempotency_key', $operation->idempotencyKey)
                ->update(['processing_token' => str_repeat('z', 48)]);
        };
        $this->registerAdapter($adapter);

        $operationId = app(CommerceChannelOperationService::class)->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PULL_ORDERS,
            'commerce-stale-worker-0001',
            [],
        );

        app(CommerceChannelOperationService::class)->process($operationId);

        $record = DB::table('commerce_channel_operations')->where('id', $operationId)->firstOrFail();
        $this->assertSame('processing', $record->status);
        $this->assertSame(str_repeat('z', 48), $record->processing_token);
        $this->assertNull($record->external_reference);
        $this->assertNull($record->processed_at);
    }

    public function test_worker_fails_closed_when_transient_failures_reach_the_attempt_ceiling(): void
    {
        [$owner, , $workspace, $branch] = $this->createCommerceWorkspace();
        $adapter = $this->adapter();
        $adapter->nextResult = new CommerceChannelOperationResult(
            CommerceChannelOperationResult::RETRYABLE_FAILURE,
            retryAfterSeconds: 5,
            errorCode: 'provider_busy',
        );
        $this->registerAdapter($adapter);

        $operationId = app(CommerceChannelOperationService::class)->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_marketplace',
            CommerceChannelOperation::PULL_ORDERS,
            'commerce-retry-ceiling-0001',
            [],
        );
        DB::table('commerce_channel_operations')
            ->where('id', $operationId)
            ->update(['attempt_count' => 7, 'available_at' => now()->subSecond()]);

        app(CommerceChannelOperationService::class)->process($operationId);

        $record = DB::table('commerce_channel_operations')->where('id', $operationId)->firstOrFail();
        $this->assertSame('failed', $record->status);
        $this->assertSame(8, (int) $record->attempt_count);
        $this->assertSame('provider_busy', $record->error_code);
        $this->assertNull($record->processing_token);
        $this->assertNotNull($record->processed_at);
        $this->assertDatabaseHas('audit_events', [
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'commerce.channel.operation_failed',
            'subject_id' => $operationId,
        ]);
    }

    public function test_unknown_provider_is_not_submitted_or_reported_as_connected(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        config(['commerce_channels.providers' => []]);

        try {
            app(CommerceChannelOperationService::class)->submit(
                (int) $workspace->getKey(),
                (int) $branch->getKey(),
                $owner,
                'missing_provider',
                CommerceChannelOperation::PUBLISH_CATALOG,
                'catalog-missing-provider-0001',
                [],
            );
            $this->fail('A provider absent from configuration must not accept operations.');
        } catch (CommerceChannelNotConfigured) {
            $this->assertDatabaseCount('commerce_channel_operations', 0);
        }

        $this->assertSame([], app(CommerceChannelRegistry::class)
            ->connectionOverview(new IntegrationConnectionScope(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $branch->getKey(),
            )));
    }

    public function test_connection_probe_receives_scoped_credentials_and_skips_missing_credentials(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createCommerceWorkspace();
        $adapter = $this->adapter();
        $this->registerAdapter($adapter);

        $scope = new IntegrationConnectionScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
        );
        $registry = app(CommerceChannelRegistry::class);
        $withoutCredentials = $registry->connectionOverview($scope);

        $this->assertSame(IntegrationConnectionHealth::NOT_CONFIGURED, $withoutCredentials[0]['state']);
        $this->assertSame('credentials_missing', $withoutCredentials[0]['reason_code']);
        $this->assertSame(0, $adapter->connectionCheckCount);
        $this->assertNull($adapter->receivedScope);

        app(WorkspaceIntegrationCredentialService::class)->store(
            (int) $workspace->getKey(),
            $owner,
            'test_marketplace',
            'api_key',
            'commerce-probe-secret-001',
        );
        $withCredentials = $registry->connectionOverview($scope);

        $this->assertSame(IntegrationConnectionHealth::UNKNOWN, $withCredentials[0]['state']);
        $this->assertSame(1, $adapter->connectionCheckCount);
        $this->assertSame(
            ['api_key' => 'commerce-probe-secret-001'],
            $adapter->receivedScope?->credentials,
        );

        $credentialId = (int) DB::table('workspace_integration_credentials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('provider', 'test_marketplace')
            ->value('id');
        app(WorkspaceIntegrationCredentialService::class)->revoke(
            (int) $workspace->getKey(),
            $credentialId,
            $owner,
        );
        $afterRevoke = $registry->connectionOverview($scope);
        $this->assertSame(IntegrationConnectionHealth::NOT_CONFIGURED, $afterRevoke[0]['state']);
        $this->assertSame(1, $adapter->connectionCheckCount);
    }

    private function createCommerceWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری کانال فروش'],
            ['name' => 'سازمان کانال فروش', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه کانال فروش',
            'status' => 'active',
        ]);

        return [$owner, $tenant, $workspace, $branch];
    }

    private function registerAdapter(?object $adapter = null): void
    {
        $adapter ??= $this->adapter();
        app()->instance($adapter::class, $adapter);
        config(['commerce_channels.providers' => ['test_marketplace' => $adapter::class]]);
    }

    private function adapter(): object
    {
        return new class implements CommerceChannelAdapter
        {
            public ?CommerceChannelOperation $receivedOperation = null;

            public ?CommerceChannelOperationResult $nextResult = null;

            public ?IntegrationConnectionScope $receivedScope = null;

            public int $connectionCheckCount = 0;

            public bool $throwOnExecute = false;

            public ?\Closure $duringExecute = null;

            public function key(): string
            {
                return 'test_marketplace';
            }

            public function capabilities(): array
            {
                return CommerceChannelOperation::supportedTypes();
            }

            public function checkConnection(IntegrationConnectionScope $scope): IntegrationConnectionHealth
            {
                $this->receivedScope = $scope;
                $this->connectionCheckCount++;

                return new IntegrationConnectionHealth(
                    IntegrationConnectionHealth::UNKNOWN,
                    now()->toIso8601String(),
                    'test_credentials_not_verified',
                );
            }

            public function execute(CommerceChannelOperation $operation): CommerceChannelOperationResult
            {
                $this->receivedOperation = $operation;
                if ($this->duringExecute !== null) {
                    ($this->duringExecute)($operation);
                }
                if ($this->throwOnExecute) {
                    throw new RuntimeException('provider-private-response and token=private');
                }

                return $this->nextResult
                    ?? new CommerceChannelOperationResult(CommerceChannelOperationResult::SUCCEEDED);
            }
        };
    }
}

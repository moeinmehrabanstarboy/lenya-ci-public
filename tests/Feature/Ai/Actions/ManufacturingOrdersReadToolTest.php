<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Manufacturing\ManufacturingService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ManufacturingOrdersReadToolTest extends TestCase
{
    use RefreshDatabase;

    private CurrentWorkspace $workspaceContext;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        $this->workspaceContext = new CurrentWorkspace;
        app()->instance(CurrentWorkspace::class, $this->workspaceContext);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_manufacturing_dashboard_summary_returns_bounded_capacity_and_permission_gated_cost_totals(): void
    {
        [$tenant, $workspace, $context] = $this->createBusinessContext();
        $owner = $context['user'];

        app(ManufacturingService::class)->storeWorkCenter($workspace->getKey(), $owner, [
            'name' => 'مرکز گزارش ظرفیت',
            'minutes_per_shift' => 480,
            'shifts_per_day' => 2,
            'idempotency_key' => 'ai-manufacturing-summary-center-0001',
        ]);

        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('manufacturing.dashboard.summary.read', $keys);

        $result = app(ToolRegistry::class)->preview('manufacturing.dashboard.summary.read', [], $context);

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame(today()->toDateString(), $result['as_of_date']);
        $this->assertSame(0, $result['schedule']['active']);
        $this->assertSame(0, $result['schedule']['overdue']);
        $this->assertSame(1, $result['work_centers_total']);
        $this->assertFalse($result['work_centers_truncated']);
        $this->assertSame('مرکز گزارش ظرفیت', $result['work_centers'][0]['name']);
        $this->assertLessThanOrEqual(14, count($result['capacity_forecast']));
        $this->assertContains($result['costing_policy'], ['unselected', 'moving_weighted_average']);
        $this->assertArrayHasKey('conversion_cost_summary', $result);
        $this->assertMatchesRegularExpression('/^[A-Z]{3}$/', $result['conversion_cost_summary']['currency']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'tenant_id',
            'workspace_id',
            'branch_id',
            'order_number',
            'production_order_id',
            'employee_name',
            'operator_name',
            'user_id',
            'time_logs',
            'selector_id',
            'wip_entry_id',
            'ledger_entry_id',
            'financial_account_id',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }
    }

    public function test_manufacturing_dashboard_summary_omits_conversion_costs_for_members_without_finance_view(): void
    {
        [$tenant, $workspace, $context] = $this->createBusinessContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $memberContext = [...$context, 'user' => $member];

        $keys = array_column(app(ToolRegistry::class)->availableTo($memberContext), 'key');
        $this->assertContains('manufacturing.dashboard.summary.read', $keys);

        $result = app(ToolRegistry::class)->preview(
            'manufacturing.dashboard.summary.read',
            [],
            $memberContext,
        );

        $this->assertArrayNotHasKey('conversion_cost_summary', $result);
        $this->assertArrayHasKey('schedule', $result);
        $this->assertArrayHasKey('capacity_forecast', $result);
        $this->assertContains($result['costing_policy'], ['unselected', 'moving_weighted_average']);
        $this->assertArrayNotHasKey('tenant_id', $result);
        $this->assertArrayNotHasKey('workspace_id', $result);
    }

    public function test_manufacturing_dashboard_summary_is_not_available_without_manufacturing_view(): void
    {
        [, $workspace, $context] = $this->createBusinessContext();
        $member = User::factory()->create();
        $context['tenant']->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $context['tenant']->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $memberContext = [...$context, 'user' => $member];

        $keys = array_column(app(ToolRegistry::class)->availableTo($memberContext), 'key');
        $this->assertNotContains('manufacturing.dashboard.summary.read', $keys);

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('manufacturing.dashboard.summary.read', [], $memberContext);
    }

    public function test_manufacturing_order_read_uses_the_existing_scoped_service_and_returns_bounded_dto(): void
    {
        [$tenant, $workspace, $context] = $this->createBusinessContext();
        $owner = $context['user'];
        $operations = app(SharedOperationsService::class);
        $manufacturing = app(ManufacturingService::class);
        $finishedProductId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'ai-reader-finished-product-0001',
            'sku' => 'AI-READER-FG',
            'name' => 'کالای محصول نهایی آزمون',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $rawProductId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'ai-reader-raw-product-00001',
            'sku' => 'AI-READER-RAW',
            'name' => 'کالای ماده اولیه آزمون',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawProductId)
            ->firstOrFail();
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'AI-READER-WH',
            'name' => 'انبار آزمون دستیار',
        ]);
        $centerId = $manufacturing->storeWorkCenter($workspace->getKey(), $owner, [
            'name' => 'مرکز مونتاژ آزمون',
            'minutes_per_shift' => 480,
            'shifts_per_day' => 1,
            'idempotency_key' => 'ai-reader-work-center-000001',
        ]);
        $bomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawProductId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'ai-reader-bom-create-000001',
        ]);
        $bomOperationPreview = app(ActionLifecycleService::class)->createPreview(
            'manufacturing.bom.operation.draft.create',
            [
                'bom_id' => $bomId,
                'work_center_id' => $centerId,
                'name' => 'بسته‌بندی نهایی',
                'standard_minutes' => '15',
            ],
            'manufacturing-bom-operation-preview-0001',
            $context,
        );
        $this->assertSame('pending_approval', $bomOperationPreview->status);
        $this->assertSame('manufacturing.bom.operation.draft.create', $bomOperationPreview->tool_key);

        $manufacturing->addBomOperation($workspace->getKey(), $owner, $bomId, [
            'work_center_id' => $centerId,
            'name' => 'مونتاژ نهایی',
            'standard_minutes' => '30',
            'labor_rate' => '0',
            'overhead_rate' => '0',
            'idempotency_key' => 'ai-reader-bom-operation-000001',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $bomId);

        $orderId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '2.0000',
            'idempotency_key' => 'ai-reader-order-create-000001',
        ]);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first();
        $currency = strtoupper((string) ($organization->currency ?? 'IRR')) ?: 'IRR';
        $operationRow = DB::table('manufacturing_production_order_operations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->firstOrFail(['id']);

        DB::table('manufacturing_operation_time_logs')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'operation_id' => $operationRow->id,
            'operator_user_id' => $owner->getKey(),
            'started_at' => now()->subMinutes(30),
            'ended_at' => now(),
            'minutes' => '30.0000',
            'note' => 'CONFIDENTIAL_TIME_LOG_NOTE_DO_NOT_EXPOSE',
            'idempotency_key' => 'ai-reader-time-log-000001',
            'payload_hash' => hash('sha256', 'ai-reader-time-log-000001'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('manufacturing_wip_entries')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'production_order_id' => $orderId,
            'entry_type' => 'debit',
            'quantity' => '2.0000',
            'unit_cost' => '12.5000',
            'amount' => '25.0000',
            'currency' => $currency,
            'source_type' => 'test_fixture',
            'source_id' => 1,
            'idempotency_key' => 'ai-reader-wip-entry-000001',
            'payload_hash' => hash('sha256', 'ai-reader-wip-entry-000001'),
            'created_by' => $owner->getKey(),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = app(ToolRegistry::class)->preview('manufacturing.orders.read', [], $context);
        $order = $result['orders'][0] ?? [];

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame(today()->toDateString(), $result['as_of_date']);
        $this->assertSame(1, $result['total']);
        $this->assertFalse($result['truncated']);
        $this->assertSame($orderId, $order['id']);
        $this->assertSame('کالای محصول نهایی آزمون', $order['product_name']);
        $this->assertSame('انبار آزمون دستیار', $order['warehouse_name']);
        $this->assertSame('2.0000', $order['planned_quantity']);
        $this->assertSame('not_scheduled', $order['schedule_status']);
        $this->assertArrayNotHasKey('actual_cost', $order);
        $this->assertArrayNotHasKey('unit_cost', $order);

        $details = app(ToolRegistry::class)->preview('manufacturing.order.details.read', [
            'order_id' => $orderId,
        ], $context);

        $this->assertSame($order['order_number'], $details['order']['order_number']);
        $this->assertSame('کالای محصول نهایی آزمون', $details['order']['product_name']);
        $this->assertSame('2.0000', $details['order']['planned_quantity']);
        $this->assertCount(1, $details['materials']);
        $this->assertSame('کالای ماده اولیه آزمون', $details['materials'][0]['product_name']);
        $this->assertSame('2.0000', $details['materials'][0]['required_quantity']);
        $this->assertGreaterThan(0, $details['materials'][0]['selector_id']);
        $this->assertSame('0.0000', $details['materials'][0]['reserved_quantity']);
        $this->assertCount(1, $details['operations']);
        $this->assertGreaterThan(0, $details['operations'][0]['selector_id']);
        $this->assertArrayNotHasKey('costs', $details);
        $this->assertArrayNotHasKey('operators', $details);
        $this->assertArrayNotHasKey('events', $details);
        $this->assertSame([$owner->name], $details['employees']['eligible_operators']);
        $this->assertCount(1, $details['employees']['time_logs']);
        $this->assertSame($owner->name, $details['employees']['time_logs'][0]['employee_name']);
        $this->assertSame('30.0000', $details['employees']['time_logs'][0]['minutes']);
        $this->assertSame($currency, $details['financial']['currency']);
        $this->assertSame('25.0000', $details['financial']['wip_balance']);
        $this->assertSame('12.5000', $details['financial']['wip_entries'][0]['unit_cost']);
        $this->assertSame('25.0000', $details['financial']['wip_entries'][0]['amount']);
        $detailsJson = json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('CONFIDENTIAL_TIME_LOG_NOTE_DO_NOT_EXPOSE', $detailsJson);
        $this->assertStringNotContainsString('ledger_entry_id', $detailsJson);
        $this->assertStringNotContainsString('source_id', $detailsJson);

        $restrictedMember = User::factory()->create();
        $tenant->users()->attach($restrictedMember->getKey(), ['role' => 'member']);
        $workspace->users()->attach($restrictedMember->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $restrictedContext = [
            'user' => $restrictedMember,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => 'workspace',
            'request_id' => 'manufacturing-member-restricted-read',
        ];
        $restrictedDetails = app(ToolRegistry::class)->preview('manufacturing.order.details.read', [
            'order_id' => $orderId,
        ], $restrictedContext);
        $this->assertArrayNotHasKey('employees', $restrictedDetails);
        $this->assertArrayNotHasKey('financial', $restrictedDetails);

        $writeCases = [
            ['manufacturing.production_order.schedule', [
                'order_id' => $orderId,
                'start_on' => today()->addDay()->toDateString(),
            ]],
            ['manufacturing.production_order.materials.reserve', ['order_id' => $orderId]],
            ['manufacturing.production_order.transition', ['order_id' => $orderId, 'action' => 'start']],
            ['manufacturing.production_order.complete', ['order_id' => $orderId]],
            ['manufacturing.production_order.material.consume', [
                'order_id' => $orderId,
                'material_id' => $details['materials'][0]['selector_id'],
                'quantity' => '1.0000',
            ]],
            ['manufacturing.production_order.output.record', ['order_id' => $orderId, 'quantity' => '1.0000']],
            ['manufacturing.production_order.operation.transition', [
                'order_id' => $orderId,
                'operation_id' => $details['operations'][0]['selector_id'],
                'action' => 'start',
            ]],
        ];

        $actions = app(ActionLifecycleService::class);
        foreach ($writeCases as $index => [$toolKey, $arguments]) {
            $preview = $actions->createPreview(
                $toolKey,
                $arguments,
                'manufacturing-order-action-preview-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                $context,
            );
            $this->assertSame('pending_approval', $preview->status);
        }

        $this->assertSame('planned', DB::table('manufacturing_production_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $orderId)
            ->value('status'));
        $this->assertSame(0, DB::table('manufacturing_material_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->count());
        $this->assertSame(0, DB::table('manufacturing_material_issues')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->count());
        $this->assertSame(0, DB::table('manufacturing_production_outputs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->count());
    }

    public function test_manufacturing_reference_reads_return_bounded_model_only_selectors(): void
    {
        [$tenant, $workspace, $context] = $this->createBusinessContext();
        $owner = $context['user'];
        $operations = app(SharedOperationsService::class);
        $manufacturing = app(ManufacturingService::class);

        $finishedProductId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'ai-reference-finished-product-0001',
            'sku' => 'AI-REF-FG-001',
            'name' => 'محصول نهایی مرجع',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $rawProductId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'ai-reference-raw-product-0001',
            'sku' => 'AI-REF-RAW-001',
            'name' => 'ماده اولیه مرجع',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawProductId)
            ->firstOrFail();
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'AI-REF-WH-001',
            'name' => 'انبار مرجع',
        ]);
        $centerId = $manufacturing->storeWorkCenter($workspace->getKey(), $owner, [
            'name' => 'خط تولید مرجع',
            'minutes_per_shift' => 480,
            'shifts_per_day' => 2,
            'idempotency_key' => 'ai-reference-work-center-0001',
        ]);
        $stationId = $manufacturing->storeWorkStation($workspace->getKey(), $centerId, $owner, [
            'name' => 'ایستگاه مونتاژ مرجع',
            'idempotency_key' => 'ai-reference-work-station-0001',
        ]);
        $bomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '98.0000',
            'allowed_scrap_percent' => '2.0000',
            'items' => [[
                'product_id' => $rawProductId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'ai-reference-bom-create-0001',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $bomId);

        $result = app(ToolRegistry::class)->preview('manufacturing.reference_data.read', [], $context);
        $this->assertSame($workspace->name, $result['workspace_name']);
        $finishedProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $finishedProductId)
            ->firstOrFail();
        $productSelector = collect($result['products'])->firstWhere('selector_id', $finishedProductId);
        $warehouseSelector = collect($result['warehouses'])->firstWhere('selector_id', $warehouseId);
        $centerSelector = collect($result['work_centers'])->firstWhere('selector_id', $centerId);
        $stationSelector = collect($result['work_stations'])->firstWhere('selector_id', $stationId);
        $bomSelector = collect($result['boms'])->firstWhere('selector_id', $bomId);

        $this->assertNotNull($productSelector);
        $this->assertNotNull($warehouseSelector);
        $this->assertNotNull($centerSelector);
        $this->assertNotNull($stationSelector);
        $this->assertNotNull($bomSelector);
        $this->assertSame((int) $finishedProduct->unit_id, $productSelector['unit_id']);
        $this->assertSame(480, $centerSelector['minutes_per_shift']);
        $this->assertSame($centerId, $stationSelector['work_center_id']);
        $this->assertSame($finishedProductId, $bomSelector['product_selector_id']);
        $this->assertSame('approved', $bomSelector['status']);

        foreach (['products', 'warehouses', 'work_centers', 'work_stations', 'boms'] as $section) {
            $this->assertArrayNotHasKey('branch_id', $result[$section][0] ?? []);
            $this->assertArrayNotHasKey('tenant_id', $result[$section][0] ?? []);
            $this->assertArrayNotHasKey('workspace_id', $result[$section][0] ?? []);
        }
        $this->assertArrayNotHasKey('inventory_balance', $result['products'][0]);
        $this->assertArrayNotHasKey('capacity_overrides', $result['work_centers'][0]);
        $this->assertArrayNotHasKey('costing_policy', $result);
        $this->assertArrayNotHasKey('financial_accounts', $result);
    }

    public function test_user_without_tenant_membership_cannot_read_production_orders(): void
    {
        [$tenant, $workspace] = $this->createBusinessContext();
        $member = User::factory()->create();
        $context = [
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'manufacturing-reader-denied',
        ];

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('manufacturing.orders.read', [], $context);
    }

    public function test_user_without_tenant_membership_cannot_read_manufacturing_reference_data(): void
    {
        [$tenant, $workspace] = $this->createBusinessContext();
        $member = User::factory()->create();
        $context = [
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'manufacturing-reference-reader-denied',
        ];

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('manufacturing.reference_data.read', [], $context);
    }

    public function test_user_without_tenant_membership_cannot_read_production_order_details(): void
    {
        [$tenant, $workspace] = $this->createBusinessContext();
        $member = User::factory()->create();
        $context = [
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'manufacturing-detail-reader-denied',
        ];

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('manufacturing.order.details.read', [
            'order_id' => 1,
        ], $context);
    }

    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای تولید AI', 'workspace_profile' => 'industrial.factory'],
            ['name' => 'سازمان تولید AI', 'industry_type' => 'factory'],
        );
        $this->workspaceContext->set($workspace);

        return [
            $tenant,
            $workspace,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'conversation_scope' => 'workspace',
                'request_id' => 'manufacturing-owner-request',
            ],
        ];
    }
}

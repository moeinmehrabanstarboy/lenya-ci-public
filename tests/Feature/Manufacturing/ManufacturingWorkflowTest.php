<?php

namespace Tests\Feature\Manufacturing;

use App\Models\LedgerEntry;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\ChartOfAccounts;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\PostFinancialJournalEntry;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Manufacturing\ManufacturingLedgerAccountMappingService;
use App\Services\Manufacturing\ManufacturingService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ManufacturingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function business(string $name, bool $configureLedger = false): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name, 'workspace_profile' => 'industrial.factory'],
            ['name' => $name.' سازمان', 'industry_type' => 'factory'],
        );
        app(CurrentTenant::class)->set($tenant);

        if ($configureLedger) {
            DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->update(['currency_precision' => 4]);

            $accounts = collect(app(ChartOfAccounts::class)->ensure($workspace, $owner))
                ->keyBy('code');
            $mappings = app(ManufacturingLedgerAccountMappingService::class);

            foreach ([
                ['inventory_asset', '1200', 'test-manufacturing-inventory-map-0001'],
                ['work_in_progress_asset', '1300', 'test-manufacturing-wip-map-00001'],
                ['opening_balance_equity', '3000', 'test-manufacturing-equity-map-0001'],
                ['wip_variance_expense', '6000', 'test-manufacturing-variance-map-01'],
            ] as [$role, $code, $key]) {
                $account = $accounts->get($code);
                if (! $account) {
                    throw new \RuntimeException('Required test chart account '.$code.' is missing.');
                }

                $mappings->createRevision($workspace->getKey(), $owner, [
                    'mapping_role' => $role,
                    'chart_account_id' => (int) $account->id,
                    'reason' => 'Explicit accounting fixture mapping for manufacturing tests',
                    'idempotency_key' => $key,
                ]);
            }
        }

        return [$owner, $tenant, $workspace];
    }

    private function product(User $owner, int $workspaceId, string $sku): int
    {
        return app(SharedOperationsService::class)->storeProduct($workspaceId, $owner, [
            'idempotency_key' => 'manufacturing-product-'.$sku,
            'sku' => $sku,
            'name' => 'کالای '.$sku,
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
    }

    public function test_manufacturing_line_and_station_codes_are_generated_in_their_own_scopes(): void
    {
        [$owner, $tenant, $workspace] = $this->business('شناسه‌های خودکار تولید');
        app(CurrentTenant::class)->set($tenant);
        $service = app(ManufacturingService::class);

        $firstCenter = $service->storeWorkCenter($workspace->getKey(), $owner, [
            'name' => 'خط مونتاژ اول',
            'minutes_per_shift' => 480,
            'shifts_per_day' => 1,
            'idempotency_key' => 'auto-manufacturing-line-0001',
        ]);
        $secondCenter = $service->storeWorkCenter($workspace->getKey(), $owner, [
            'name' => 'خط مونتاژ دوم',
            'minutes_per_shift' => 480,
            'shifts_per_day' => 1,
            'idempotency_key' => 'auto-manufacturing-line-0002',
        ]);

        $firstStation = $service->storeWorkStation($workspace->getKey(), $firstCenter, $owner, [
            'name' => 'ایستگاه مونتاژ اول',
            'idempotency_key' => 'auto-manufacturing-station-001',
        ]);
        $secondStation = $service->storeWorkStation($workspace->getKey(), $firstCenter, $owner, [
            'name' => 'ایستگاه مونتاژ دوم',
            'idempotency_key' => 'auto-manufacturing-station-002',
        ]);
        $otherCenterStation = $service->storeWorkStation($workspace->getKey(), $secondCenter, $owner, [
            'name' => 'ایستگاه خط دوم',
            'idempotency_key' => 'auto-manufacturing-station-003',
        ]);

        $this->assertDatabaseHas('manufacturing_work_centers', [
            'id' => $firstCenter,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'LINE-01',
        ]);
        $this->assertDatabaseHas('manufacturing_work_centers', [
            'id' => $secondCenter,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'LINE-02',
        ]);
        $this->assertDatabaseHas('manufacturing_work_stations', [
            'id' => $firstStation,
            'work_center_id' => $firstCenter,
            'code' => 'MST-01',
        ]);
        $this->assertDatabaseHas('manufacturing_work_stations', [
            'id' => $secondStation,
            'work_center_id' => $firstCenter,
            'code' => 'MST-02',
        ]);
        $this->assertDatabaseHas('manufacturing_work_stations', [
            'id' => $otherCenterStation,
            'work_center_id' => $secondCenter,
            'code' => 'MST-01',
        ]);
    }

    public function test_intraday_scheduler_splits_operations_across_shifts_without_overlapping_reservations(): void
    {
        [$owner, $tenant, $workspace] = $this->business('زمان‌بندی چندشیفته');
        $service = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'SHIFT-FINISHED');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'SHIFT-RAW');
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'SHIFT-WH-01',
            'name' => 'انبار زمان‌بندی',
        ]);

        $centerId = $service->storeWorkCenter($workspace->getKey(), $owner, [
            'code' => 'SHIFT-LINE-01',
            'name' => 'خط دوشیفته',
            'minutes_per_shift' => 120,
            'shifts_per_day' => 2,
            'idempotency_key' => 'mfg-shift-center-test-0001',
        ]);

        $days = [];
        for ($weekday = 1; $weekday <= 7; $weekday++) {
            $days[] = [
                'weekday' => $weekday,
                'is_working_day' => true,
                'capacity_minutes' => 240,
                'shift_windows' => [
                    ['start_time' => '08:00', 'end_time' => '10:00'],
                    ['start_time' => '11:00', 'end_time' => '13:00'],
                ],
            ];
        }
        $invalidDays = $days;
        $invalidDays[0]['shift_windows'] = [
            ['start_time' => '08:00', 'end_time' => '11:00'],
            ['start_time' => '10:00', 'end_time' => '13:00'],
        ];
        try {
            $service->updateWorkCenterWeeklyCalendar($workspace->getKey(), $centerId, $owner, [
                'days' => $invalidDays,
            ]);
            $this->fail('Overlapping shift windows must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('days.0.shift_windows', $exception->errors());
        }

        $service->updateWorkCenterWeeklyCalendar($workspace->getKey(), $centerId, $owner, [
            'days' => $days,
        ]);

        $bomId = $service->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'mfg-shift-bom-test-0001',
        ]);
        $service->addBomOperation($workspace->getKey(), $owner, $bomId, [
            'work_center_id' => $centerId,
            'name' => 'عملیات طولانی',
            'standard_minutes' => '180.0000',
            'labor_rate' => '0.0000',
            'overhead_rate' => '0.0000',
            'idempotency_key' => 'mfg-shift-operation-test-0001',
        ]);
        $service->approveBom($workspace->getKey(), $owner, $bomId);

        $firstOrderId = $service->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '1.0000',
            'idempotency_key' => 'mfg-shift-order-first-0001',
        ]);
        $secondOrderId = $service->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '1.0000',
            'idempotency_key' => 'mfg-shift-order-second-001',
        ]);

        $startOn = today()->addDay()->toDateString();
        $firstRevision = $service->planOrderSchedule($workspace->getKey(), $firstOrderId, $owner, [
            'start_on' => $startOn,
            'start_time' => '08:00',
            'idempotency_key' => 'mfg-shift-plan-first-order-001',
        ]);

        try {
            $service->setWorkCenterDateOverride($workspace->getKey(), $centerId, $owner, [
                'calendar_date' => $startOn,
                'is_working_day' => true,
                'capacity_minutes' => 240,
                'shift_windows' => [
                    ['start_time' => '09:00', 'end_time' => '11:00'],
                    ['start_time' => '12:00', 'end_time' => '14:00'],
                ],
                'note' => 'این تغییر باید رزروهای فعال را حفظ کند',
            ]);
            $this->fail('A date-specific shift change must not invalidate an active allocation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('shift_windows', $exception->errors());
        }

        $service->setWorkCenterDateOverride($workspace->getKey(), $centerId, $owner, [
            'calendar_date' => $startOn,
            'is_working_day' => true,
            'capacity_minutes' => 240,
            'shift_windows' => [
                ['start_time' => '08:00', 'end_time' => '10:00'],
                ['start_time' => '11:00', 'end_time' => '13:00'],
            ],
            'note' => 'برنامه جایگزین سازگار با رزروهای موجود',
        ]);

        $secondRevision = $service->planOrderSchedule($workspace->getKey(), $secondOrderId, $owner, [
            'start_on' => $startOn,
            'start_time' => '08:00',
            'idempotency_key' => 'mfg-shift-plan-second-order-01',
        ]);

        $firstAllocations = DB::table('manufacturing_operation_capacity_allocations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $firstOrderId)
            ->where('schedule_revision', $firstRevision)
            ->orderBy('allocation_start_at')
            ->get();
        $this->assertCount(2, $firstAllocations);
        $this->assertSame($startOn.' 08:00:00', $firstAllocations[0]->allocation_start_at);
        $this->assertSame($startOn.' 10:00:00', $firstAllocations[0]->allocation_end_at);
        $this->assertSame($startOn.' 11:00:00', $firstAllocations[1]->allocation_start_at);
        $this->assertSame($startOn.' 12:00:00', $firstAllocations[1]->allocation_end_at);
        $this->assertSame('120.0000', Decimal::add('0.0000', (string) $firstAllocations[0]->planned_minutes));
        $this->assertSame('60.0000', Decimal::add('0.0000', (string) $firstAllocations[1]->planned_minutes));

        $allAllocations = DB::table('manufacturing_operation_capacity_allocations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('production_order_id', [$firstOrderId, $secondOrderId])
            ->whereIn('schedule_revision', [$firstRevision, $secondRevision])
            ->orderBy('allocation_start_at')
            ->get();
        $this->assertNotEmpty($allAllocations);
        $previousEnd = null;
        foreach ($allAllocations as $allocation) {
            $this->assertNotNull($allocation->allocation_start_at);
            $this->assertNotNull($allocation->allocation_end_at);
            if ($previousEnd !== null) {
                $this->assertGreaterThanOrEqual(
                    $previousEnd,
                    $allocation->allocation_start_at,
                    'Active orders must never reserve overlapping time on the same work center.',
                );
            }
            $previousEnd = $allocation->allocation_end_at;
        }
    }

    public function test_material_issue_ceiling_net_completion_and_unused_scrap_release(): void
    {
        [$owner, $tenant, $workspace] = $this->business('آزمون نیاز خالص و سقف برداشت', true);
        $service = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'NET-FINISHED');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'NET-RAW');
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'NET-WH-01',
            'name' => 'انبار آزمون نیاز خالص',
        ]);

        $bomId = $service->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '5.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'mfg-net-bom-regression-001',
        ]);
        $service->approveBom($workspace->getKey(), $owner, $bomId);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '30.0000',
            'unit_cost' => '2.0000',
            'currency' => 'IRR',
            'idempotency_key' => 'mfg-net-stock-regression-01',
        ]);

        $orderId = $service->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '10.0000',
            'idempotency_key' => 'mfg-net-order-regression-001',
        ]);
        $material = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->firstOrFail();

        $this->assertSame('10.5000', Decimal::add('0.0000', (string) $material->required_quantity));
        $this->assertSame('0.5000', Decimal::add('0.0000', (string) $material->allowed_scrap_quantity));

        $details = $service->orderDetails($workspace->getKey(), $orderId, $owner);
        $this->assertTrue($details['canManageFinancialReferences']);
        $projectedMaterial = collect($details['materials'])->firstWhere('id', $material->id);
        $this->assertSame('10.0000', (string) $projectedMaterial->base_required_quantity);
        $this->assertSame('10.0000', (string) $projectedMaterial->remaining_required_quantity);
        $this->assertSame('10.5000', (string) $projectedMaterial->remaining_consumption_allowance);
        $this->assertSame('0.5000', (string) $projectedMaterial->remaining_scrap_allowance);

        $service->reserveMaterials($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'mfg-net-reserve-regression-001',
        ]);
        $service->transitionOrder($workspace->getKey(), $orderId, $owner, 'start', [
            'idempotency_key' => 'mfg-net-start-regression-001',
        ]);

        try {
            $service->consumeMaterial($workspace->getKey(), $orderId, (int) $material->id, $owner, [
                'quantity' => '10.5001',
                'scrap_quantity' => '0.0000',
                'idempotency_key' => 'mfg-net-overissue-regression-01',
            ]);
            $this->fail('A new material issue must not exceed the gross BOM requirement and approved scrap allowance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }
        $this->assertSame(
            0,
            DB::table('manufacturing_material_issues')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)
                ->count(),
            'A rejected over-limit issue must not create an inventory issue record.',
        );

        $service->consumeMaterial($workspace->getKey(), $orderId, (int) $material->id, $owner, [
            'quantity' => '9.9000',
            'scrap_quantity' => '0.1000',
            'idempotency_key' => 'mfg-net-issue-first-regression-01',
        ]);
        $service->recordOutput($workspace->getKey(), $orderId, $owner, [
            'quantity' => '10.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'mfg-net-output-regression-001',
        ]);

        try {
            $service->transitionOrder($workspace->getKey(), $orderId, $owner, 'complete', [
                'idempotency_key' => 'mfg-net-incomplete-regression-01',
            ]);
            $this->fail('A completed output must not bypass incomplete net material consumption.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('materials', $exception->errors());
        }

        $details = $service->orderDetails($workspace->getKey(), $orderId, $owner);
        $projectedMaterial = collect($details['materials'])->firstWhere('id', $material->id);
        $this->assertSame('0.2000', (string) $projectedMaterial->remaining_required_quantity);
        $this->assertSame('0.0000', (string) $projectedMaterial->over_consumed_quantity);
        $this->assertSame('0.6000', (string) $projectedMaterial->remaining_consumption_allowance);

        $service->consumeMaterial($workspace->getKey(), $orderId, (int) $material->id, $owner, [
            'quantity' => '0.2000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'mfg-net-issue-second-regression-01',
        ]);
        $details = $service->orderDetails($workspace->getKey(), $orderId, $owner);
        $projectedMaterial = collect($details['materials'])->firstWhere('id', $material->id);
        $this->assertSame('0.0000', (string) $projectedMaterial->remaining_required_quantity);
        $this->assertSame('0.0000', (string) $projectedMaterial->over_consumed_quantity);
        $this->assertSame('0.4000', (string) $projectedMaterial->remaining_consumption_allowance);
        $this->assertSame('0.4000', (string) $projectedMaterial->remaining_scrap_allowance);

        $service->transitionOrder($workspace->getKey(), $orderId, $owner, 'complete', [
            'idempotency_key' => 'mfg-net-complete-regression-001',
            'wip_variance_reason' => 'مصرف مازاد پس از ثبت خروجی نهایی',
        ]);
        $this->assertDatabaseHas('manufacturing_wip_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'production_order_id' => $orderId,
            'entry_type' => 'credit',
            'source_type' => 'wip_variance',
            'amount' => '0.4000',
            'currency' => 'IRR',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'manufacturing.production_order.wip_variance_closed',
            'subject_type' => 'manufacturing_production_order',
            'subject_id' => $orderId,
        ]);
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->selectRaw("SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END) as balance")
            ->value('balance')));
        $this->assertDatabaseHas('manufacturing_production_order_materials', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $material->id,
            'reserved_quantity' => '0.0000',
        ]);
        $this->assertDatabaseHas('manufacturing_material_reservations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'production_order_id' => $orderId,
            'order_material_id' => $material->id,
            'status' => 'released',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'reserved_quantity' => '0.0000',
        ]);

        $zeroScrapOrderId = $service->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '10.0000',
            'idempotency_key' => 'mfg-zero-scrap-order-regression-01',
        ]);
        $zeroScrapMaterial = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $zeroScrapOrderId)
            ->firstOrFail();
        $service->reserveMaterials($workspace->getKey(), $zeroScrapOrderId, $owner, [
            'idempotency_key' => 'mfg-zero-scrap-reserve-regression-01',
        ]);
        $service->transitionOrder($workspace->getKey(), $zeroScrapOrderId, $owner, 'start', [
            'idempotency_key' => 'mfg-zero-scrap-start-regression-01',
        ]);
        $service->consumeMaterial($workspace->getKey(), $zeroScrapOrderId, (int) $zeroScrapMaterial->id, $owner, [
            'quantity' => '10.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'mfg-zero-scrap-issue-regression-01',
        ]);
        $service->recordOutput($workspace->getKey(), $zeroScrapOrderId, $owner, [
            'quantity' => '10.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'mfg-zero-scrap-output-regression-01',
        ]);
        $service->transitionOrder($workspace->getKey(), $zeroScrapOrderId, $owner, 'complete', [
            'idempotency_key' => 'mfg-zero-scrap-complete-regression-01',
        ]);

        $this->assertDatabaseHas('manufacturing_production_order_materials', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $zeroScrapMaterial->id,
            'consumed_quantity' => '10.0000',
            'scrap_quantity' => '0.0000',
            'reserved_quantity' => '0.0000',
        ]);
        $this->assertDatabaseHas('manufacturing_material_reservations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'production_order_id' => $zeroScrapOrderId,
            'order_material_id' => $zeroScrapMaterial->id,
            'status' => 'released',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'reserved_quantity' => '0.0000',
        ]);
    }

    public function test_bom_order_reservation_consumption_and_output_use_shared_inventory(): void
    {
        [$owner, $tenant, $workspace] = $this->business('کارخانه آزمون', true);
        $service = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'FINISHED-001');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'RAW-001');
        $alternativeMaterialId = $this->product($owner, $workspace->getKey(), 'ALT-RAW-001');
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'MFG-WH-01',
            'name' => 'انبار تولید',
        ]);
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();
        $alternativeProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $alternativeMaterialId)
            ->firstOrFail();
        $this->assertSame((int) $rawProduct->unit_id, (int) $alternativeProduct->unit_id);

        $centerId = $service->storeWorkCenter($workspace->getKey(), $owner, [
            'code' => 'LINE-01',
            'name' => 'خط تولید یک',
            'idempotency_key' => 'mfg-center-test-0001',
        ]);
        $stationId = $service->storeWorkStation($workspace->getKey(), $centerId, $owner, [
            'code' => 'ST-01',
            'name' => 'ایستگاه مونتاژ',
            'idempotency_key' => 'mfg-station-test-0001',
        ]);
        $this->assertDatabaseHas('manufacturing_work_stations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $stationId,
            'work_center_id' => $centerId,
        ]);

        $bomId = $service->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '10.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '5.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '2.0000',
                'scrap_percent' => '2.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'mfg-bom-test-000001',
        ]);

        $this->assertSame(
            $bomId,
            $service->storeBom($workspace->getKey(), $owner, [
                'product_id' => $finishedProductId,
                'output_quantity' => '10.0000',
                'yield_percent' => '100.0000',
                'allowed_scrap_percent' => '5.0000',
                'items' => [[
                    'product_id' => $rawMaterialId,
                    'unit_id' => (int) $rawProduct->unit_id,
                    'quantity' => '2.0000',
                    'scrap_percent' => '2.0000',
                    'supply_mode' => 'stock',
                ]],
                'idempotency_key' => 'mfg-bom-test-000001',
            ]),
            'Retrying the same BOM request must return the original BOM.',
        );

        $bomItem = DB::table('manufacturing_bom_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('bom_id', $bomId)
            ->firstOrFail();

        $alternativeId = $service->addBomAlternative($workspace->getKey(), (int) $bomItem->id, $owner, [
            'product_id' => $alternativeMaterialId,
            'quantity_factor' => '1.5000',
            'notes' => 'جایگزین با ضریب یک و نیم',
            'idempotency_key' => 'mfg-bom-alternative-001',
        ]);
        $this->assertSame(
            $alternativeId,
            $service->addBomAlternative($workspace->getKey(), (int) $bomItem->id, $owner, [
                'product_id' => $alternativeMaterialId,
                'quantity_factor' => '1.5000',
                'notes' => 'جایگزین با ضریب یک و نیم',
                'idempotency_key' => 'mfg-bom-alternative-001',
            ]),
        );

        $operationData = [
            'work_center_id' => $centerId,
            'work_station_id' => $stationId,
            'name' => 'مونتاژ قطعه',
            'standard_minutes' => '3.5000',
            'labor_rate' => '0.5000',
            'overhead_rate' => '0.2500',
            'idempotency_key' => 'mfg-bom-operation-test-0001',
        ];
        $operationId = $service->addBomOperation(
            $workspace->getKey(),
            $owner,
            $bomId,
            $operationData,
        );
        $this->assertSame(
            $operationId,
            $service->addBomOperation(
                $workspace->getKey(),
                $owner,
                $bomId,
                $operationData,
            ),
            'Retrying the same routing operation must return the original operation.',
        );

        $pageData = $service->pageData($workspace->getKey(), $owner);
        $pageOperation = collect($pageData['bomOperations'])->firstWhere('id', $operationId);
        $this->assertNotNull($pageOperation);
        $this->assertSame('خط تولید یک', $pageOperation->work_center_name);
        $this->assertSame('ایستگاه مونتاژ', $pageOperation->work_station_name);
        $this->assertSame('0.5000', (string) $pageOperation->labor_rate);
        $this->assertSame('0.2500', (string) $pageOperation->overhead_rate);

        $service->approveBom($workspace->getKey(), $owner, $bomId);
        $this->assertDatabaseHas('manufacturing_boms', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $bomId,
            'status' => 'approved',
        ]);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '100.0000',
            'unit_cost' => '2.0000',
            'currency' => 'IRR',
            'idempotency_key' => 'mfg-stock-receipt-0001',
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $alternativeMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '100.0000',
            'unit_cost' => '2.0000',
            'currency' => 'IRR',
            'idempotency_key' => 'mfg-stock-receipt-alt-001',
        ]);

        $orderId = $service->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'work_center_id' => $centerId,
            'planned_quantity' => '20.0000',
            'alternatives' => [(int) $bomItem->id => $alternativeMaterialId],
            'idempotency_key' => 'mfg-order-test-000001',
        ]);

        $material = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->firstOrFail();

        $orderDetails = $service->orderDetails($workspace->getKey(), $orderId, $owner);
        $this->assertCount(1, $orderDetails['operations']);
        $this->assertSame('مونتاژ قطعه', $orderDetails['operations'][0]->name);
        $this->assertSame('70.0000', (string) $orderDetails['operations'][0]->planned_minutes);

        // Two batches of ten, 2 units per batch, a 1.5 alternative factor and 7% scrap.
        $this->assertSame($alternativeMaterialId, (int) $material->product_id);
        $this->assertSame(0, Decimal::compare((string) $material->required_quantity, '6.4200'));
        $this->assertSame(0, Decimal::compare((string) $material->allowed_scrap_quantity, '0.4200'));

        $service->reserveMaterials($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'mfg-reserve-test-0001',
        ]);
        $service->reserveMaterials($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'mfg-reserve-test-0001',
        ]);

        $this->assertDatabaseHas('manufacturing_production_order_materials', [
            'id' => $material->id,
            'reserved_quantity' => '6.4200',
        ]);

        $service->transitionOrder($workspace->getKey(), $orderId, $owner, 'start', [
            'idempotency_key' => 'mfg-start-test-000001',
        ]);

        $operationDetails = $service->orderDetails($workspace->getKey(), $orderId, $owner);
        $orderOperationId = (int) $operationDetails['operations'][0]->id;
        $service->updateOperationStatus($workspace->getKey(), $orderId, $orderOperationId, $owner, 'start', [
            'idempotency_key' => 'mfg-operation-start-test-0001',
        ]);

        $firstTimeLogData = [
            'operator_user_id' => $owner->getKey(),
            'started_at' => '2026-06-15 09:00:00',
            'ended_at' => '2026-06-15 09:30:00',
            'idempotency_key' => 'mfg-operation-time-first-0001',
        ];
        $firstTimeLogId = $service->recordOperationTime(
            $workspace->getKey(),
            $orderId,
            $orderOperationId,
            $owner,
            $firstTimeLogData,
        );
        $this->assertSame(
            $firstTimeLogId,
            $service->recordOperationTime(
                $workspace->getKey(),
                $orderId,
                $orderOperationId,
                $owner,
                $firstTimeLogData,
            ),
            'Retrying the same operator time log must return the original record.',
        );
        $timeLogDetails = $service->orderDetails($workspace->getKey(), $orderId, $owner);
        $this->assertSame($owner->name, $timeLogDetails['timeLogs'][0]->operator_name);
        $this->assertDatabaseHas('manufacturing_production_order_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $orderOperationId,
            'actual_minutes' => '30.0000',
        ]);

        $overlapOrderId = $service->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'work_center_id' => $centerId,
            'planned_quantity' => '1.0000',
            'idempotency_key' => 'mfg-order-overlap-time-test',
        ]);
        $service->reserveMaterials($workspace->getKey(), $overlapOrderId, $owner, [
            'idempotency_key' => 'mfg-reserve-overlap-time-test',
        ]);
        $service->transitionOrder($workspace->getKey(), $overlapOrderId, $owner, 'start', [
            'idempotency_key' => 'mfg-start-overlap-time-test',
        ]);
        $overlapOrderDetails = $service->orderDetails($workspace->getKey(), $overlapOrderId, $owner);
        $overlapOperationId = (int) $overlapOrderDetails['operations'][0]->id;
        $service->updateOperationStatus($workspace->getKey(), $overlapOrderId, $overlapOperationId, $owner, 'start', [
            'idempotency_key' => 'mfg-operation-start-overlap-time-test',
        ]);

        try {
            $service->recordOperationTime($workspace->getKey(), $overlapOrderId, $overlapOperationId, $owner, [
                'operator_user_id' => $owner->getKey(),
                'started_at' => '2026-06-15 09:15:00',
                'ended_at' => '2026-06-15 09:45:00',
                'idempotency_key' => 'mfg-operation-time-overlap-denied',
            ]);
            $this->fail('One operator must not have overlapping time logs across separate production orders.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('started_at', $exception->errors());
        }

        $adjacentTimeLogId = $service->recordOperationTime($workspace->getKey(), $overlapOrderId, $overlapOperationId, $owner, [
            'operator_user_id' => $owner->getKey(),
            'started_at' => '2026-06-15 09:30:00',
            'ended_at' => '2026-06-15 10:00:00',
            'idempotency_key' => 'mfg-operation-time-adjacent-allowed',
        ]);
        $this->assertGreaterThan(0, $adjacentTimeLogId);
        $this->assertDatabaseHas('manufacturing_production_order_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $overlapOperationId,
            'actual_minutes' => '30.0000',
        ]);

        DB::table('manufacturing_operation_time_logs')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'operation_id' => $overlapOperationId,
            'operator_user_id' => $owner->getKey(),
            'started_at' => '2026-06-15 10:30:00',
            'ended_at' => null,
            'minutes' => '0.0000',
            'note' => 'آزمون بازه باز',
            'idempotency_key' => 'mfg-open-ended-time-log-seed',
            'payload_hash' => str_repeat('0', 64),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $service->recordOperationTime($workspace->getKey(), $overlapOrderId, $overlapOperationId, $owner, [
                'operator_user_id' => $owner->getKey(),
                'started_at' => '2026-06-15 10:15:00',
                'ended_at' => '2026-06-15 10:45:00',
                'idempotency_key' => 'mfg-open-ended-time-log-overlap',
            ]);
            $this->fail('An open-ended time log must block overlapping operator time entries.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('started_at', $exception->errors());
        }

        $service->transitionOrder($workspace->getKey(), $overlapOrderId, $owner, 'cancel', [
            'idempotency_key' => 'mfg-cancel-overlap-time-test',
        ]);
        $this->assertDatabaseHas('manufacturing_production_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $overlapOrderId,
            'status' => 'cancelled',
        ]);

        $service->updateOperationStatus($workspace->getKey(), $orderId, $orderOperationId, $owner, 'complete', [
            'idempotency_key' => 'mfg-operation-complete-test-0001',
        ]);
        $this->assertDatabaseHas('manufacturing_production_order_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'production_order_id' => $orderId,
            'id' => $orderOperationId,
            'status' => 'completed',
        ]);

        $issueData = [
            'quantity' => '6.4200',
            'scrap_quantity' => '0.1000',
            'idempotency_key' => 'mfg-issue-test-000001',
            'note' => 'مصرف آزمون',
        ];
        $issueId = $service->consumeMaterial($workspace->getKey(), $orderId, (int) $material->id, $owner, $issueData);
        $retryIssueId = $service->consumeMaterial($workspace->getKey(), $orderId, (int) $material->id, $owner, $issueData);
        $this->assertSame($issueId, $retryIssueId);
        $this->assertSame(1, DB::table('manufacturing_material_issues')->where('id', $issueId)->count());
        $materialWipEntry = DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_type', 'material_issue')
            ->where('source_id', $issueId)
            ->firstOrFail();
        $materialLedgerLink = DB::table('manufacturing_cost_ledger_links')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('wip_entry_id', $materialWipEntry->id)
            ->firstOrFail();
        $this->assertGreaterThan(0, (int) $materialLedgerLink->ledger_entry_id);
        $this->assertGreaterThan(0, (int) $materialLedgerLink->inventory_movement_id);

        $materialCostEntry = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $materialLedgerLink->ledger_entry_id)
            ->firstOrFail();

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $materialCostEntry,
                $owner,
                'تلاش برای برگشت عمومی سند بهای مواد ساخت',
            );
            $this->fail('A manufacturing cost journal must not be reversed without its WIP/inventory reversal workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $materialCostEntry->getKey(),
        ]);

        $journalCountBeforeInvalidSourcePosting = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        try {
            app(PostFinancialJournalEntry::class)->executeForManufacturing(
                $workspace,
                $owner,
                [
                    'currency' => (string) $materialWipEntry->currency,
                    'idempotency_key' => 'mfg-writer-reject-wrong-lines',
                    'description' => 'Rejected manufacturing source journal',
                    'occurred_at' => now()->toIso8601String(),
                    'source_type' => 'manufacturing_wip_entry',
                    'source_id' => (int) $materialWipEntry->id,
                    'branch_id' => null,
                    'lines' => [
                        [
                            'chart_account_id' => (int) $materialLedgerLink->credit_chart_account_id,
                            'side' => 'debit',
                            'amount' => (string) $materialWipEntry->amount,
                        ],
                        [
                            'chart_account_id' => (int) $materialLedgerLink->debit_chart_account_id,
                            'side' => 'credit',
                            'amount' => (string) $materialWipEntry->amount,
                        ],
                    ],
                ],
                $orderId,
            );
            $this->fail('The shared writer must reject a manufacturing journal with reversed control-account sides.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('lines', $exception->errors());
        }

        $this->assertSame(
            $journalCountBeforeInvalidSourcePosting,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'A rejected manufacturing source journal must not create a ledger entry.',
        );

        try {
            app(PostFinancialJournalEntry::class)->executeForManufacturing(
                $workspace,
                $owner,
                [
                    'currency' => (string) $materialWipEntry->currency,
                    'idempotency_key' => 'mfg-writer-reject-wrong-branch',
                    'description' => 'Rejected manufacturing branch mismatch',
                    'occurred_at' => now()->toIso8601String(),
                    'source_type' => 'manufacturing_wip_entry',
                    'source_id' => (int) $materialWipEntry->id,
                    'branch_id' => 999999,
                    'lines' => [
                        [
                            'chart_account_id' => (int) $materialLedgerLink->debit_chart_account_id,
                            'side' => 'debit',
                            'amount' => (string) $materialWipEntry->amount,
                        ],
                        [
                            'chart_account_id' => (int) $materialLedgerLink->credit_chart_account_id,
                            'side' => 'credit',
                            'amount' => (string) $materialWipEntry->amount,
                        ],
                    ],
                ],
                $orderId,
            );
            $this->fail('The shared writer must reject a manufacturing journal with a mismatched branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch_id', $exception->errors());
        }

        $this->assertSame(
            $journalCountBeforeInvalidSourcePosting,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'A branch-mismatched manufacturing request must not create a ledger entry.',
        );

        try {
            $service->transitionOrder($workspace->getKey(), $orderId, $owner, 'cancel', [
                'idempotency_key' => 'mfg-cancel-with-wip-0001',
            ]);
            $this->fail('A production order with a non-zero WIP balance must not be cancelled.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('wip', $exception->errors());
        }

        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $financialAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب هزینه تولید آزمون',
            'type' => 'cash',
            'currency' => $currency,
        ]);
        $expenseCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه‌های تبدیل تولید',
        );

        $service->recordDirectCost($workspace->getKey(), $orderId, $owner, [
            'cost_type' => 'labor',
            'amount' => '45.0000',
            'currency' => $currency,
            'financial_account_id' => $financialAccount->getKey(),
            'category_id' => $expenseCategory->getKey(),
            'idempotency_key' => 'mfg-variance-labor-0001',
        ]);
        $service->recordDirectCost($workspace->getKey(), $orderId, $owner, [
            'cost_type' => 'overhead',
            'amount' => '20.0000',
            'currency' => $currency,
            'financial_account_id' => $financialAccount->getKey(),
            'category_id' => $expenseCategory->getKey(),
            'idempotency_key' => 'mfg-variance-overhead-001',
        ]);

        $costDetails = $service->orderDetails($workspace->getKey(), $orderId, $owner);
        $this->assertSame('35.0000', $costDetails['plannedLaborCost']);
        $this->assertSame('17.5000', $costDetails['plannedOverheadCost']);
        $this->assertSame('52.5000', $costDetails['plannedConversionCost']);
        $this->assertSame('65.0000', $costDetails['actualConversionCost']);
        $this->assertSame('12.5000', $costDetails['conversionCostVariance']);
        $this->assertSame('77.8400', $costDetails['wipDebitTotal']);
        $this->assertSame('0.0000', $costDetails['wipCreditTotal']);
        $this->assertSame('77.8400', $costDetails['wipBalance']);
        $this->assertCount(3, $costDetails['wipEntries']);

        $outputId = $service->recordOutput($workspace->getKey(), $orderId, $owner, [
            'quantity' => '10.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'mfg-output-test-000001',
        ]);
        $movementId = (int) DB::table('manufacturing_production_outputs')->where('id', $outputId)->value('inventory_movement_id');
        $this->assertGreaterThan(0, $movementId);
        $this->assertDatabaseHas('operations_inventory_movements', [
            'id' => $movementId,
            'unit_cost' => '3.8920',
            'total_cost' => '38.9200',
            'valuation_currency' => 'IRR',
        ]);
        $outputWipEntry = DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_type', 'production_output')
            ->where('source_id', $outputId)
            ->firstOrFail();
        $outputLedgerLink = DB::table('manufacturing_cost_ledger_links')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('wip_entry_id', $outputWipEntry->id)
            ->firstOrFail();
        $this->assertSame($movementId, (int) $outputLedgerLink->inventory_movement_id);
        $this->assertSame('38.9200', Decimal::add('0.0000', (string) $outputLedgerLink->amount));
        $this->assertDatabaseHas('manufacturing_wip_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'production_order_id' => $orderId,
            'entry_type' => 'debit',
            'amount' => '12.8400',
            'currency' => 'IRR',
        ]);
        $this->assertDatabaseHas('manufacturing_wip_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'production_order_id' => $orderId,
            'entry_type' => 'credit',
            'amount' => '38.9200',
            'currency' => 'IRR',
        ]);
        $this->assertSame('38.9200', Decimal::add('0.0000', (string) DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->selectRaw("SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END) as balance")
            ->value('balance')));

        $secondOutputId = $service->recordOutput($workspace->getKey(), $orderId, $owner, [
            'quantity' => '10.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'mfg-output-test-000002',
        ]);
        $this->assertNotSame($outputId, $secondOutputId);
        $this->assertEqualsWithDelta(0.0, (float) DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->selectRaw("COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END), 0) as balance")
            ->value('balance'), 0.00005);
        $settledDetails = $service->orderDetails($workspace->getKey(), $orderId, $owner);
        $this->assertSame('0.0000', $settledDetails['wipBalance']);
        $this->assertSame('77.8400', $settledDetails['wipDebitTotal']);
        $this->assertSame('77.8400', $settledDetails['wipCreditTotal']);

        $service->transitionOrder($workspace->getKey(), $orderId, $owner, 'complete', [
            'idempotency_key' => 'mfg-complete-test-00001',
        ]);

        // Retrying completed operations after a lost response must return the original records.
        $this->assertSame(
            $issueId,
            $service->consumeMaterial($workspace->getKey(), $orderId, (int) $material->id, $owner, $issueData),
        );
        $this->assertSame(
            $outputId,
            $service->recordOutput($workspace->getKey(), $orderId, $owner, [
                'quantity' => '10.0000',
                'scrap_quantity' => '0.0000',
                'idempotency_key' => 'mfg-output-test-000001',
            ]),
        );
        $service->transitionOrder($workspace->getKey(), $orderId, $owner, 'complete', [
            'idempotency_key' => 'mfg-complete-test-00001',
        ]);

        $this->assertDatabaseHas('manufacturing_production_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $orderId,
            'status' => 'completed',
            'produced_quantity' => '20.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'quantity' => '100.0000',
            'reserved_quantity' => '0.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $finishedProductId,
            'warehouse_id' => $warehouseId,
            'quantity' => '20.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $alternativeMaterialId,
            'warehouse_id' => $warehouseId,
            'quantity' => '93.5800',
            'reserved_quantity' => '0.0000',
        ]);

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $redactedDetails = $service->orderDetails($workspace->getKey(), $orderId, $member);
        $this->assertNull($redactedDetails['plannedLaborCost']);
        $this->assertNull($redactedDetails['plannedOverheadCost']);
        $this->assertNull($redactedDetails['plannedConversionCost']);
        $this->assertNull($redactedDetails['actualConversionCost']);
        $this->assertNull($redactedDetails['conversionCostVariance']);
        $this->assertNull($redactedDetails['directCostTotal']);
        $this->assertNull($redactedDetails['wipBalance']);
        $this->assertSame(0, $redactedDetails['wipEntries']->count());
        $this->assertCount(0, $redactedDetails['costs']);
    }

    public function test_partial_output_keeps_wip_and_finished_stock_values_reconciled_at_four_decimal_places(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تطبیق گردکردن خروجی جزئی WIP', true);
        $service = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'ROUNDING-FINISHED');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'ROUNDING-RAW');
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'ROUNDING-WH-01',
            'name' => 'انبار آزمون گردکردن',
        ]);
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '10.0000',
            'currency' => $currency,
            'idempotency_key' => 'mfg-rounding-stock-0001',
        ]);

        // Seven finished units consume one raw-material unit with total WIP cost 10.0000.
        $bomId = $service->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '7.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'mfg-rounding-bom-0001',
        ]);
        $service->approveBom($workspace->getKey(), $owner, $bomId);

        $orderId = $service->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '7.0000',
            'idempotency_key' => 'mfg-rounding-order-001',
        ]);
        $material = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->firstOrFail();

        $service->reserveMaterials($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'mfg-rounding-reserve-001',
        ]);
        $service->transitionOrder($workspace->getKey(), $orderId, $owner, 'start', [
            'idempotency_key' => 'mfg-rounding-start-001',
        ]);
        $service->consumeMaterial($workspace->getKey(), $orderId, (int) $material->id, $owner, [
            'quantity' => '1.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'mfg-rounding-issue-001',
        ]);

        $outputId = $service->recordOutput($workspace->getKey(), $orderId, $owner, [
            'quantity' => '3.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'mfg-rounding-output-001',
        ]);
        $movementId = (int) DB::table('manufacturing_production_outputs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $outputId)
            ->value('inventory_movement_id');
        $movement = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $movementId)
            ->firstOrFail();

        $this->assertSame('1.4286', Decimal::add('0.0000', (string) $movement->unit_cost));
        $this->assertSame('4.2858', Decimal::add('0.0000', (string) $movement->total_cost));
        $this->assertDatabaseHas('manufacturing_wip_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'production_order_id' => $orderId,
            'entry_type' => 'credit',
            'source_type' => 'production_output',
            'source_id' => $outputId,
            'amount' => '4.2858',
            'currency' => $currency,
        ]);

        $wipBalance = (string) DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->selectRaw("SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END) as balance")
            ->value('balance');
        $this->assertSame('5.7142', $wipBalance);
        $this->assertSame(
            (string) $movement->total_cost,
            (string) DB::table('manufacturing_wip_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)
                ->where('source_type', 'production_output')
                ->where('source_id', $outputId)
                ->value('amount'),
        );
    }

    public function test_costing_policy_approval_is_finance_authorized_audited_and_idempotent(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تصویب سیاست ارزش‌گذاری');

        $service = app(ManufacturingService::class);
        $data = [
            'reason' => 'تصویب سیاست مصوب مالی برای ثبت بهای موجودی',
        ];

        $policyId = $service->approveCostingPolicy($workspace->getKey(), $owner, $data);
        $replayedId = $service->approveCostingPolicy($workspace->getKey(), $owner, [
            'reason' => 'تکرار درخواست پس از قطع پاسخ سامانه',
        ]);

        $this->assertSame($policyId, $replayedId);
        $this->assertDatabaseHas('manufacturing_costing_policies', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $policyId,
            'inventory_valuation_method' => 'moving_weighted_average',
            'selected_by' => $owner->getKey(),
        ]);
        $this->assertNotNull(DB::table('manufacturing_costing_policies')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $policyId)
            ->value('selected_at'));
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'manufacturing.costing_policy.approved')
            ->where('subject_id', $policyId)
            ->count());

        $details = $service->pageData($workspace->getKey(), $owner);
        $this->assertSame('moving_weighted_average', $details['costingPolicy']->inventory_valuation_method);
        $this->assertStringContainsString('تصویب شده است', $details['costingNotice']);
    }

    public function test_costing_policy_approval_denies_workspace_members_without_finance_manage(): void
    {
        [$owner, $tenant, $workspace] = $this->business('محدودیت مجوز تصویب ارزش‌گذاری');

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        try {
            app(ManufacturingService::class)->approveCostingPolicy($workspace->getKey(), $member, [
                'reason' => 'تلاش کاربر بدون مجوز مالی',
            ]);
            $this->fail('A workspace member without Finance Manage must not approve the costing policy.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('manufacturing_costing_policies', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'inventory_valuation_method' => 'moving_weighted_average',
            ]);
        }

        $this->assertDatabaseMissing('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'manufacturing.costing_policy.approved',
        ]);
    }

    public function test_finance_manager_without_manufacturing_manage_can_approve_costing_policy(): void
    {
        [, $tenant, $workspace] = $this->business('تصویب سیاست توسط مدیر مالی');

        $financeManager = User::factory()->create();
        $tenant->users()->attach($financeManager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($financeManager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $service = app(ManufacturingService::class);
        $pageData = $service->pageData($workspace->getKey(), $financeManager);

        $this->assertFalse($pageData['canManage']);
        $this->assertFalse($pageData['canManageFinance']);
        $this->assertTrue($pageData['canApproveCostingPolicy']);

        $policyId = $service->approveCostingPolicy($workspace->getKey(), $financeManager, [
            'reason' => 'تصویب روش ارزش‌گذاری توسط مدیر دارای مجوز مالی',
        ]);

        $this->assertDatabaseHas('manufacturing_costing_policies', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $policyId,
            'inventory_valuation_method' => 'moving_weighted_average',
            'selected_by' => $financeManager->getKey(),
        ]);
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'manufacturing.costing_policy.approved')
            ->where('subject_id', $policyId)
            ->count());
    }

    public function test_costing_policy_does_not_overwrite_pending_row_with_approval_metadata(): void
    {
        [$owner, $tenant, $workspace] = $this->business('سازگاری متادیتای تصویب سیاست');

        DB::table('manufacturing_costing_policies')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'inventory_valuation_method' => 'unselected',
            'selected_at' => now(),
            'selected_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            app(ManufacturingService::class)->approveCostingPolicy($workspace->getKey(), $owner, [
                'reason' => 'بررسی ناسازگاری داده‌های ثبت تصویب',
            ]);
            $this->fail('An unselected policy with approval metadata must not be overwritten.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('policy', $exception->errors());
        }

        $this->assertSame('unselected', DB::table('manufacturing_costing_policies')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('inventory_valuation_method'));
        $this->assertDatabaseMissing('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'manufacturing.costing_policy.approved',
        ]);
    }

    public function test_finance_managed_manufacturing_account_mappings_keep_immutable_revisions_and_idempotent_audit(): void
    {
        [$owner, $tenant, $workspace] = $this->business('نسخه‌بندی نگاشت حساب کارخانه');

        $chartAccounts = app(ChartOfAccounts::class)->ensure($workspace, $owner);
        $assetAccounts = collect($chartAccounts)
            ->where('account_type', 'asset')
            ->values();

        $this->assertGreaterThanOrEqual(3, $assetAccounts->count());

        $inventoryAccount = $assetAccounts[0];
        $wipAccount = $assetAccounts[1];
        $replacementInventoryAccount = $assetAccounts[2];
        $service = app(ManufacturingLedgerAccountMappingService::class);

        $inventoryMappingId = $service->createRevision($workspace->getKey(), $owner, [
            'mapping_role' => 'inventory_asset',
            'chart_account_id' => (int) $inventoryAccount->id,
            'reason' => 'تأیید حساب دارایی موجودی کالا',
            'idempotency_key' => 'mfg-ledger-inventory-0001',
        ]);

        $this->assertSame(
            $inventoryMappingId,
            $service->createRevision($workspace->getKey(), $owner, [
                'mapping_role' => 'inventory_asset',
                'chart_account_id' => (int) $inventoryAccount->id,
                'reason' => 'تأیید حساب دارایی موجودی کالا',
                'idempotency_key' => 'mfg-ledger-inventory-0001',
            ]),
            'A retry with an identical payload must return the original mapping.',
        );

        $wipMappingId = $service->createRevision($workspace->getKey(), $owner, [
            'mapping_role' => 'work_in_progress_asset',
            'chart_account_id' => (int) $wipAccount->id,
            'reason' => 'تأیید حساب دارایی تولید در جریان ساخت',
            'idempotency_key' => 'mfg-ledger-wip-account-0001',
        ]);

        $replacementMappingId = $service->createRevision($workspace->getKey(), $owner, [
            'mapping_role' => 'inventory_asset',
            'chart_account_id' => (int) $replacementInventoryAccount->id,
            'reason' => 'اصلاح مستند نگاشت حساب موجودی',
            'idempotency_key' => 'mfg-ledger-inventory-0002',
        ]);

        $cogsAccount = collect($chartAccounts)->firstWhere('code', '5000');
        $this->assertNotNull($cogsAccount);

        $cogsMappingId = $service->createRevision($workspace->getKey(), $owner, [
            'mapping_role' => 'cost_of_goods_sold_expense',
            'chart_account_id' => (int) $cogsAccount->id,
            'reason' => 'تصویب حساب هزینه بهای کالای فروش‌رفته',
            'idempotency_key' => 'mfg-ledger-cogs-000001',
        ]);

        $openingEquityAccount = collect($chartAccounts)->firstWhere('code', '3000');
        $this->assertNotNull($openingEquityAccount);

        $openingEquityMappingId = $service->createRevision($workspace->getKey(), $owner, [
            'mapping_role' => 'opening_balance_equity',
            'chart_account_id' => (int) $openingEquityAccount->id,
            'reason' => 'تصویب حساب مقابل ارزش‌گذاری افتتاحیه',
            'idempotency_key' => 'mfg-ledger-opening-equity-0001',
        ]);

        $this->assertDatabaseHas('manufacturing_ledger_account_mappings', [
            'id' => $inventoryMappingId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'mapping_role' => 'inventory_asset',
            'revision' => 1,
            'chart_account_id' => $inventoryAccount->id,
        ]);
        $this->assertDatabaseHas('manufacturing_ledger_account_mappings', [
            'id' => $wipMappingId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'mapping_role' => 'work_in_progress_asset',
            'revision' => 1,
            'chart_account_id' => $wipAccount->id,
        ]);
        $this->assertDatabaseHas('manufacturing_ledger_account_mappings', [
            'id' => $replacementMappingId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'mapping_role' => 'inventory_asset',
            'revision' => 2,
            'chart_account_id' => $replacementInventoryAccount->id,
        ]);

        $this->assertDatabaseHas('manufacturing_ledger_account_mappings', [
            'id' => $cogsMappingId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'mapping_role' => 'cost_of_goods_sold_expense',
            'revision' => 1,
            'chart_account_id' => $cogsAccount->id,
        ]);

        $this->assertDatabaseHas('manufacturing_ledger_account_mappings', [
            'id' => $openingEquityMappingId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'mapping_role' => 'opening_balance_equity',
            'revision' => 1,
            'chart_account_id' => $openingEquityAccount->id,
        ]);

        $pageData = app(ManufacturingLedgerAccountMappingService::class)
            ->dataForPage($workspace, $tenant, $owner);
        $this->assertTrue($pageData['canManageLedgerAccountMappings']);
        $this->assertCount(5, $pageData['ledgerAccountMappings']);
        $this->assertCount(4, $pageData['ledgerAssetAccounts']);
        $this->assertTrue(collect($pageData['ledgerEquityAccounts'])->contains(
            static fn (object $account): bool => (int) $account->id === (int) $openingEquityAccount->id,
        ));
        $this->assertTrue(collect($pageData['ledgerExpenseAccounts'])->contains(
            static fn (object $account): bool => (int) $account->id === (int) $cogsAccount->id,
        ));
        $this->assertSame(1, (int) collect($pageData['ledgerAccountMappings'])
            ->firstWhere('id', $replacementMappingId)->is_current);
        $this->assertSame(0, (int) collect($pageData['ledgerAccountMappings'])
            ->firstWhere('id', $inventoryMappingId)->is_current);

        $this->assertSame(5, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'manufacturing.ledger_account_mapping.created')
            ->count());

        try {
            DB::table('manufacturing_ledger_account_mappings')
                ->where('id', $inventoryMappingId)
                ->update(['reason' => 'تغییر غیرمجاز تاریخچه']);
            $this->fail('Mapping revisions must reject updates.');
        } catch (QueryException) {
            $this->assertDatabaseHas('manufacturing_ledger_account_mappings', [
                'id' => $inventoryMappingId,
                'reason' => 'تأیید حساب دارایی موجودی کالا',
            ]);
        }

        try {
            DB::table('manufacturing_ledger_account_mappings')
                ->where('id', $inventoryMappingId)
                ->delete();
            $this->fail('Mapping revisions must reject deletes.');
        } catch (QueryException) {
            $this->assertDatabaseHas('manufacturing_ledger_account_mappings', [
                'id' => $inventoryMappingId,
            ]);
        }
    }

    public function test_manufacturing_account_mapping_requires_finance_manage_and_exact_active_asset_account(): void
    {
        [$owner, $tenant, $workspace] = $this->business('اعتبارسنجی نگاشت حساب کارخانه');
        $chartAccounts = app(ChartOfAccounts::class)->ensure($workspace, $owner);
        $assetAccount = collect($chartAccounts)->firstWhere('account_type', 'asset');
        $expenseAccount = collect($chartAccounts)->firstWhere('account_type', 'expense');
        $service = app(ManufacturingLedgerAccountMappingService::class);

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        try {
            $service->createRevision($workspace->getKey(), $member, [
                'mapping_role' => 'inventory_asset',
                'chart_account_id' => (int) $assetAccount->id,
                'reason' => 'تلاش کاربر بدون مجوز مالی',
                'idempotency_key' => 'mfg-ledger-denied-0001',
            ]);
            $this->fail('A workspace member without Finance Manage must not create an account mapping.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('manufacturing_ledger_account_mappings', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'idempotency_key' => 'mfg-ledger-denied-0001',
            ]);
        }

        try {
            $service->createRevision($workspace->getKey(), $owner, [
                'mapping_role' => 'inventory_asset',
                'chart_account_id' => (int) $expenseAccount->id,
                'reason' => 'رد حساب با ماهیت هزینه',
                'idempotency_key' => 'mfg-ledger-expense-0001',
            ]);
            $this->fail('An expense chart account must not be used as an inventory or WIP asset.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('chart_account_id', $exception->errors());
        }

        try {
            $service->createRevision($workspace->getKey(), $owner, [
                'mapping_role' => 'cost_of_goods_sold_expense',
                'chart_account_id' => (int) $assetAccount->id,
                'reason' => 'رد حساب دارایی برای نگاشت هزینه فروش',
                'idempotency_key' => 'mfg-ledger-cogs-asset-0001',
            ]);
            $this->fail('An asset account must not be used as cost of goods sold.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('chart_account_id', $exception->errors());
        }

        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $cashAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی غیرقابل نگاشت تولید',
            'type' => 'cash',
            'currency' => $currency,
        ]);
        $cashChartAccountId = (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $cashAccount->getKey())
            ->value('id');

        $this->assertGreaterThan(0, $cashChartAccountId);

        try {
            $service->createRevision($workspace->getKey(), $owner, [
                'mapping_role' => 'inventory_asset',
                'chart_account_id' => $cashChartAccountId,
                'reason' => 'رد حساب بانکی متصل به صندوق',
                'idempotency_key' => 'mfg-ledger-cash-account-001',
            ]);
            $this->fail('A cash/bank-linked chart account must not be used as an inventory or WIP posting account.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('chart_account_id', $exception->errors());
        }

        [$otherOwner, , $otherWorkspace] = $this->business('فضای کاری دیگر برای آزمون جداسازی');
        app(ChartOfAccounts::class)->ensure($otherWorkspace, $otherOwner);
        $foreignAccountId = (int) DB::table('financial_chart_accounts')
            ->where('workspace_id', $otherWorkspace->getKey())
            ->where('account_type', 'asset')
            ->value('id');

        app(CurrentTenant::class)->set($tenant);

        try {
            $service->createRevision($workspace->getKey(), $owner, [
                'mapping_role' => 'inventory_asset',
                'chart_account_id' => $foreignAccountId,
                'reason' => 'رد حساب دارایی فضای کاری دیگر',
                'idempotency_key' => 'mfg-ledger-foreign-0001',
            ]);
            $this->fail('A chart account from another Tenant/Workspace must not be accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('chart_account_id', $exception->errors());
        }

        $this->assertDatabaseMissing('manufacturing_ledger_account_mappings', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'idempotency_key' => 'mfg-ledger-foreign-0001',
        ]);
    }

    public function test_manufacturing_account_mapping_rejects_reuse_of_same_current_account_for_both_roles(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تفکیک حساب موجودی و WIP');
        $chartAccounts = app(ChartOfAccounts::class)->ensure($workspace, $owner);
        $assetAccount = collect($chartAccounts)->firstWhere('account_type', 'asset');
        $service = app(ManufacturingLedgerAccountMappingService::class);

        $service->createRevision($workspace->getKey(), $owner, [
            'mapping_role' => 'inventory_asset',
            'chart_account_id' => (int) $assetAccount->id,
            'reason' => 'تأیید حساب دارایی موجودی کالا',
            'idempotency_key' => 'mfg-ledger-distinct-inventory-001',
        ]);

        try {
            $service->createRevision($workspace->getKey(), $owner, [
                'mapping_role' => 'work_in_progress_asset',
                'chart_account_id' => (int) $assetAccount->id,
                'reason' => 'تلاش برای استفاده دوباره از همان حساب دارایی',
                'idempotency_key' => 'mfg-ledger-distinct-wip-0001',
            ]);
            $this->fail('Current inventory and WIP mappings must use separate asset accounts.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('chart_account_id', $exception->errors());
        }

        $this->assertSame(1, DB::table('manufacturing_ledger_account_mappings')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_inventory_control_account_cannot_be_reassigned_while_physical_stock_remains(): void
    {
        [$owner, $tenant, $workspace] = $this->business('ثبات حساب کنترل موجودی');

        $chartAccounts = app(ChartOfAccounts::class)->ensure($workspace, $owner);
        $inventoryDefault = collect($chartAccounts)->firstWhere('code', '1200');
        $alternateAsset = collect($chartAccounts)->firstWhere('code', '1300');
        $this->assertNotNull($inventoryDefault);
        $this->assertNotNull($alternateAsset);

        $productId = $this->product($owner, $workspace->getKey(), 'MAPPING-STOCK-GUARD');
        $warehouseId = app(SharedOperationsService::class)->storeWarehouse(
            $workspace->getKey(),
            $owner,
            ['code' => 'MAP-GUARD-WH', 'name' => 'انبار کنترل نگاشت'],
        );
        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));

        app(SharedOperationsService::class)->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'unit_cost' => '2.0000',
            'currency' => $currency,
            'idempotency_key' => 'mfg-map-stock-seed-0001',
        ]);

        $service = app(ManufacturingLedgerAccountMappingService::class);
        $service->createRevision($workspace->getKey(), $owner, [
            'mapping_role' => 'inventory_asset',
            'chart_account_id' => (int) $inventoryDefault->id,
            'reason' => 'ثبت رسمی حساب پیش‌فرض موجودی',
            'idempotency_key' => 'mfg-map-stock-default-001',
        ]);

        try {
            $service->createRevision($workspace->getKey(), $owner, [
                'mapping_role' => 'inventory_asset',
                'chart_account_id' => (int) $alternateAsset->id,
                'reason' => 'تغییر حساب دارای موجودی باز',
                'idempotency_key' => 'mfg-map-stock-change-001',
            ]);
            $this->fail('Inventory control account must not change while positive physical stock remains.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('chart_account_id', $exception->errors());
        }

        $this->assertSame(
            (int) $inventoryDefault->id,
            (int) DB::table('manufacturing_ledger_account_mappings')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('mapping_role', 'inventory_asset')
                ->orderByDesc('revision')
                ->value('chart_account_id'),
        );
        $this->assertSame(1, DB::table('manufacturing_ledger_account_mappings')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('mapping_role', 'inventory_asset')
            ->count());
    }

    public function test_multilevel_manufacturing_can_produce_semi_finished_stock_before_final_order(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تولید چندمرحله‌ای', true);
        $manufacturing = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'MULTI-FINISHED');
        $semiFinishedProductId = $this->product($owner, $workspace->getKey(), 'MULTI-SEMI');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'MULTI-RAW');
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'MULTI-WH',
            'name' => 'انبار چندمرحله‌ای',
        ]);

        $raw = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();
        $semi = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $semiFinishedProductId)
            ->firstOrFail();

        $semiBomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $semiFinishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $raw->unit_id,
                'quantity' => '3.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'multi-semi-bom-000001',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $semiBomId);

        $manufacturing->approveBom($workspace->getKey(), $owner, $semiBomId);

        $finishedBomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $semiFinishedProductId,
                'unit_id' => (int) $semi->unit_id,
                'quantity' => '2.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'manufacture',
            ]],
            'idempotency_key' => 'multi-finished-bom-0001',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $finishedBomId);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '100.0000',
            'unit_cost' => '2.0000',
            'currency' => 'IRR',
            'idempotency_key' => 'multi-raw-receipt-0001',
        ]);

        // Creating the finished order automatically creates its semi-finished child order.
        $finishedOrderId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $finishedBomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '5.0000',
            'idempotency_key' => 'multi-finished-order-0001',
        ]);
        $finishedMaterial = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $finishedOrderId)
            ->firstOrFail();

        $this->assertSame($semiFinishedProductId, (int) $finishedMaterial->product_id);
        $this->assertSame('manufacture', $finishedMaterial->supply_mode);
        $this->assertNotNull($finishedMaterial->child_production_order_id);

        $semiOrderId = (int) $finishedMaterial->child_production_order_id;
        $retriedParentId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $finishedBomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '5.0000',
            'idempotency_key' => 'multi-finished-order-0001',
        ]);
        $this->assertSame($finishedOrderId, $retriedParentId);
        $this->assertSame(
            $semiOrderId,
            (int) DB::table('manufacturing_production_order_materials')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $retriedParentId)
                ->value('child_production_order_id'),
        );

        $cancellableParentId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $finishedBomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '1.0000',
            'idempotency_key' => 'multi-cancel-parent-001',
        ]);
        $cancellableChildId = (int) DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $cancellableParentId)
            ->value('child_production_order_id');
        $cancellableChildMaterial = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $cancellableChildId)
            ->firstOrFail();
        $manufacturing->reserveMaterials($workspace->getKey(), $cancellableChildId, $owner, [
            'idempotency_key' => 'multi-cancel-child-reserve-01',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $cancellableParentId, $owner, 'cancel', [
            'idempotency_key' => 'multi-cancel-parent-request-01',
        ]);
        $this->assertDatabaseHas('manufacturing_production_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $cancellableParentId,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('manufacturing_production_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $cancellableChildId,
            'status' => 'cancelled',
        ]);

        $this->assertDatabaseHas('manufacturing_production_order_materials', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $cancellableChildMaterial->id,
            'reserved_quantity' => '0.0000',
        ]);
        $this->assertDatabaseHas('manufacturing_material_reservations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'production_order_id' => $cancellableChildId,
            'order_material_id' => $cancellableChildMaterial->id,
            'status' => 'released',
        ]);

        $this->assertDatabaseHas('manufacturing_production_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $semiOrderId,
            'parent_production_order_id' => $finishedOrderId,
            'product_id' => $semiFinishedProductId,
            'planned_quantity' => '10.0000',
            'status' => 'planned',
        ]);

        $semiMaterial = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $semiOrderId)
            ->firstOrFail();
        $this->assertSame(0, Decimal::compare((string) $semiMaterial->required_quantity, '30.0000'));

        try {
            $manufacturing->reserveMaterials($workspace->getKey(), $finishedOrderId, $owner, [
                'idempotency_key' => 'multi-parent-reserve-before-child',
            ]);
            $this->fail('A parent order must wait until its manufactured child order is completed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('materials', $exception->errors());
        }

        $manufacturing->reserveMaterials($workspace->getKey(), $semiOrderId, $owner, [
            'idempotency_key' => 'multi-semi-reserve-001',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $semiOrderId, $owner, 'start', [
            'idempotency_key' => 'multi-semi-start-001',
        ]);
        $manufacturing->consumeMaterial($workspace->getKey(), $semiOrderId, (int) $semiMaterial->id, $owner, [
            'quantity' => '30.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'multi-semi-issue-001',
        ]);
        $manufacturing->recordOutput($workspace->getKey(), $semiOrderId, $owner, [
            'quantity' => '10.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'multi-semi-output-001',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $semiOrderId, $owner, 'complete', [
            'idempotency_key' => 'multi-semi-complete-001',
        ]);

        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $semiFinishedProductId,
            'quantity' => '10.0000',
            'reserved_quantity' => '0.0000',
        ]);

        // The parent order can now reserve the semi-finished output produced by its child.
        $this->assertSame(0, Decimal::compare((string) $finishedMaterial->required_quantity, '10.0000'));
        $this->assertSame(1, (int) $finishedMaterial->bom_level);

        $manufacturing->reserveMaterials($workspace->getKey(), $finishedOrderId, $owner, [
            'idempotency_key' => 'multi-finished-reserve-001',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $finishedOrderId, $owner, 'start', [
            'idempotency_key' => 'multi-finished-start-001',
        ]);
        $manufacturing->consumeMaterial($workspace->getKey(), $finishedOrderId, (int) $finishedMaterial->id, $owner, [
            'quantity' => '10.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'multi-finished-issue-001',
        ]);
        $manufacturing->recordOutput($workspace->getKey(), $finishedOrderId, $owner, [
            'quantity' => '5.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'multi-finished-output-001',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $finishedOrderId, $owner, 'complete', [
            'idempotency_key' => 'multi-finished-complete-001',
        ]);

        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $rawMaterialId,
            'quantity' => '70.0000',
            'reserved_quantity' => '0.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $semiFinishedProductId,
            'quantity' => '0.0000',
            'reserved_quantity' => '0.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $finishedProductId,
            'quantity' => '5.0000',
        ]);

        $activeChildParentId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $finishedBomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '1.0000',
            'idempotency_key' => 'multi-active-child-parent-01',
        ]);
        $activeChildId = (int) DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $activeChildParentId)
            ->value('child_production_order_id');
        $manufacturing->reserveMaterials($workspace->getKey(), $activeChildId, $owner, [
            'idempotency_key' => 'multi-active-child-reserve-01',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $activeChildId, $owner, 'start', [
            'idempotency_key' => 'multi-active-child-start-01',
        ]);

        try {
            $manufacturing->transitionOrder($workspace->getKey(), $activeChildId, $owner, 'cancel', [
                'idempotency_key' => 'multi-active-child-cancel-denied',
            ]);
            $this->fail('A child order cannot be cancelled independently while its parent is active.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('order', $exception->errors());
        }

        try {
            $manufacturing->transitionOrder($workspace->getKey(), $activeChildParentId, $owner, 'cancel', [
                'idempotency_key' => 'multi-active-parent-cancel-denied',
            ]);
            $this->fail('A parent must not cancel a child order after production has started.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('order', $exception->errors());
        }

        $this->assertDatabaseHas('manufacturing_production_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $activeChildParentId,
            'status' => 'planned',
        ]);
        $this->assertDatabaseHas('manufacturing_production_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $activeChildId,
            'status' => 'in_progress',
        ]);

    }

    public function test_three_level_manufacturing_creates_and_completes_the_full_child_order_tree(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تولید سه‌سطحی', true);
        $manufacturing = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'THREE-FINISHED');
        $semiFinishedProductId = $this->product($owner, $workspace->getKey(), 'THREE-SEMI');
        $subassemblyProductId = $this->product($owner, $workspace->getKey(), 'THREE-SUB');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'THREE-RAW');
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'THREE-WH',
            'name' => 'انبار تولید سه‌سطحی',
        ]);

        $unitIds = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('id', [$semiFinishedProductId, $subassemblyProductId, $rawMaterialId])
            ->pluck('unit_id', 'id');

        $subassemblyBomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $subassemblyProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $unitIds[$rawMaterialId],
                'quantity' => '2.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'three-subassembly-bom-01',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $subassemblyBomId);

        $semiFinishedBomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $semiFinishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $subassemblyProductId,
                'unit_id' => (int) $unitIds[$subassemblyProductId],
                'quantity' => '3.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'manufacture',
            ]],
            'idempotency_key' => 'three-semi-bom-0001',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $semiFinishedBomId);

        $finishedBomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $semiFinishedProductId,
                'unit_id' => (int) $unitIds[$semiFinishedProductId],
                'quantity' => '2.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'manufacture',
            ]],
            'idempotency_key' => 'three-finished-bom-0001',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $finishedBomId);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '100.0000',
            'unit_cost' => '2.0000',
            'currency' => 'IRR',
            'idempotency_key' => 'three-raw-receipt-0001',
        ]);

        $finishedOrderId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $finishedBomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '4.0000',
            'idempotency_key' => 'three-finished-order-0001',
        ]);
        $finishedMaterial = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $finishedOrderId)
            ->firstOrFail();
        $semiOrderId = (int) $finishedMaterial->child_production_order_id;
        $semiMaterial = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $semiOrderId)
            ->firstOrFail();
        $subassemblyOrderId = (int) $semiMaterial->child_production_order_id;
        $rawMaterial = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $subassemblyOrderId)
            ->firstOrFail();

        $this->assertSame(0, Decimal::compare((string) $finishedMaterial->required_quantity, '8.0000'));
        $this->assertSame(0, Decimal::compare((string) $semiMaterial->required_quantity, '24.0000'));
        $this->assertSame(0, Decimal::compare((string) $rawMaterial->required_quantity, '48.0000'));
        $this->assertDatabaseHas('manufacturing_production_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $semiOrderId,
            'parent_production_order_id' => $finishedOrderId,
            'planned_quantity' => '8.0000',
        ]);
        $this->assertDatabaseHas('manufacturing_production_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $subassemblyOrderId,
            'parent_production_order_id' => $semiOrderId,
            'planned_quantity' => '24.0000',
        ]);

        foreach ([
            [$finishedOrderId, 'three-parent-wait-for-semi'],
            [$semiOrderId, 'three-semi-wait-for-subassembly'],
        ] as [$orderId, $key]) {
            try {
                $manufacturing->reserveMaterials($workspace->getKey(), $orderId, $owner, [
                    'idempotency_key' => $key,
                ]);
                $this->fail('A parent order must wait for its manufactured child order.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('materials', $exception->errors());
            }
        }

        $manufacturing->reserveMaterials($workspace->getKey(), $subassemblyOrderId, $owner, [
            'idempotency_key' => 'three-sub-reserve-0001',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $subassemblyOrderId, $owner, 'start', [
            'idempotency_key' => 'three-sub-start-0001',
        ]);
        $manufacturing->consumeMaterial($workspace->getKey(), $subassemblyOrderId, (int) $rawMaterial->id, $owner, [
            'quantity' => '48.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'three-sub-issue-0001',
        ]);
        $manufacturing->recordOutput($workspace->getKey(), $subassemblyOrderId, $owner, [
            'quantity' => '24.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'three-sub-output-0001',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $subassemblyOrderId, $owner, 'complete', [
            'idempotency_key' => 'three-sub-complete-001',
        ]);

        $manufacturing->reserveMaterials($workspace->getKey(), $semiOrderId, $owner, [
            'idempotency_key' => 'three-semi-reserve-001',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $semiOrderId, $owner, 'start', [
            'idempotency_key' => 'three-semi-start-001',
        ]);
        $manufacturing->consumeMaterial($workspace->getKey(), $semiOrderId, (int) $semiMaterial->id, $owner, [
            'quantity' => '24.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'three-semi-issue-001',
        ]);
        $manufacturing->recordOutput($workspace->getKey(), $semiOrderId, $owner, [
            'quantity' => '8.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'three-semi-output-001',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $semiOrderId, $owner, 'complete', [
            'idempotency_key' => 'three-semi-complete-01',
        ]);

        $manufacturing->reserveMaterials($workspace->getKey(), $finishedOrderId, $owner, [
            'idempotency_key' => 'three-parent-reserve-001',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $finishedOrderId, $owner, 'start', [
            'idempotency_key' => 'three-parent-start-001',
        ]);
        $manufacturing->consumeMaterial($workspace->getKey(), $finishedOrderId, (int) $finishedMaterial->id, $owner, [
            'quantity' => '8.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'three-parent-issue-001',
        ]);
        $manufacturing->recordOutput($workspace->getKey(), $finishedOrderId, $owner, [
            'quantity' => '4.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'three-parent-output-001',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $finishedOrderId, $owner, 'complete', [
            'idempotency_key' => 'three-parent-complete-01',
        ]);

        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $finishedProductId,
            'quantity' => '4.0000',
            'reserved_quantity' => '0.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $rawMaterialId,
            'quantity' => '52.0000',
            'reserved_quantity' => '0.0000',
        ]);
    }

    public function test_nested_child_creation_failure_rolls_back_the_entire_parent_order_tree(): void
    {
        [$owner, $tenant, $workspace] = $this->business('بازگشت تراکنشی سفارش فرزند');
        $manufacturing = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);
        $finishedProductId = $this->product($owner, $workspace->getKey(), 'ROLLBACK-FINISHED');
        $semiFinishedProductId = $this->product($owner, $workspace->getKey(), 'ROLLBACK-SEMI');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'ROLLBACK-RAW');
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'ROLLBACK-MFG-WH',
            'name' => 'انبار بازگشت تولید',
        ]);

        $unitId = (int) DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->value('unit_id');
        $semiUnitId = (int) DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $semiFinishedProductId)
            ->value('unit_id');

        $semiBomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $semiFinishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => $unitId,
                'quantity' => '2.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'rollback-semi-bom-0001',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $semiBomId);

        $finishedBomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $semiFinishedProductId,
                'unit_id' => $semiUnitId,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'manufacture',
            ]],
            'idempotency_key' => 'rollback-finished-bom-001',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $finishedBomId);

        DB::table('manufacturing_boms')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $semiBomId)
            ->update(['status' => 'draft', 'updated_at' => now()]);

        try {
            $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
                'product_id' => $finishedProductId,
                'bom_id' => $finishedBomId,
                'warehouse_id' => $warehouseId,
                'planned_quantity' => '3.0000',
                'idempotency_key' => 'rollback-parent-order-0001',
            ]);
            $this->fail('Parent and child orders must be rolled back when an approved child BOM becomes unavailable.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('bom_id', $exception->errors());
        }

        $this->assertSame(0, DB::table('manufacturing_production_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', 'rollback-parent-order-0001')
            ->count());
        $this->assertSame(0, DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame(0, DB::table('manufacturing_order_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_bom_routing_operations_are_branch_scoped_and_finance_rates_are_hidden(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تفکیک مسیر تولید شعب', true);

        $branchService = app(CreateBranch::class);
        $firstBranch = $branchService->execute($workspace, $owner, [
            'name' => 'شعبه مجاز',
            'code' => 'MFG-ROUTE-A',
            'is_main' => false,
            'status' => 'active',
        ]);
        $secondBranch = $branchService->execute($workspace, $owner, [
            'name' => 'شعبه غیرمجاز',
            'code' => 'MFG-ROUTE-B',
            'is_main' => false,
            'status' => 'active',
        ]);

        $service = app(ManufacturingService::class);
        $firstCenter = $service->storeWorkCenter($workspace->getKey(), $owner, [
            'code' => 'ROUTE-A',
            'name' => 'مرکز مجاز',
            'branch_id' => $firstBranch->getKey(),
            'idempotency_key' => 'mfg-center-route-branch-a',
        ]);
        $secondCenter = $service->storeWorkCenter($workspace->getKey(), $owner, [
            'code' => 'ROUTE-B',
            'name' => 'مرکز غیرمجاز',
            'branch_id' => $secondBranch->getKey(),
            'idempotency_key' => 'mfg-center-route-branch-b',
        ]);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'ROUTE-FINISHED');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'ROUTE-RAW');
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();

        $bomId = $service->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'mfg-bom-route-branch-scope',
        ]);

        $visibleOperationId = $service->addBomOperation($workspace->getKey(), $owner, $bomId, [
            'work_center_id' => $firstCenter,
            'name' => 'عملیات شعبه مجاز',
            'standard_minutes' => '10.0000',
            'labor_rate' => '2.0000',
            'overhead_rate' => '1.0000',
            'idempotency_key' => 'mfg-route-operation-branch-a',
        ]);
        $hiddenOperationId = $service->addBomOperation($workspace->getKey(), $owner, $bomId, [
            'work_center_id' => $secondCenter,
            'name' => 'عملیات شعبه غیرمجاز',
            'standard_minutes' => '20.0000',
            'labor_rate' => '4.0000',
            'overhead_rate' => '2.0000',
            'idempotency_key' => 'mfg-route-operation-branch-b',
        ]);

        $staff = User::factory()->create();
        $tenant->users()->attach($staff->getKey(), ['role' => 'member']);
        $workspace->users()->attach($staff->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $firstBranch,
            $owner,
            (int) $staff->getKey(),
            'employee',
        );

        $pageData = $service->pageData($workspace->getKey(), $staff);
        $operationIds = collect($pageData['bomOperations'])
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $this->assertSame([$visibleOperationId], $operationIds);
        $this->assertNotContains($hiddenOperationId, $operationIds);
        $visibleOperation = collect($pageData['bomOperations'])->first();
        $this->assertSame('مرکز مجاز', $visibleOperation->work_center_name);
        $this->assertNull($visibleOperation->labor_rate);
        $this->assertNull($visibleOperation->overhead_rate);

        $operator = User::factory()->create();
        $operatorRole = 'mfg-branch-operator-test';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $operatorRole,
            'name' => 'اپراتور آزمون تولید',
            'permissions' => json_encode(
                ['manufacturing.manage', 'finance.manage', 'finance.view'],
                JSON_THROW_ON_ERROR,
            ),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $tenant->users()->attach($operator->getKey(), ['role' => 'member']);
        $workspace->users()->attach($operator->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $operatorRole,
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $firstBranch,
            $owner,
            (int) $operator->getKey(),
            'employee',
        );

        $secondBranchOperator = User::factory()->create();
        $tenant->users()->attach($secondBranchOperator->getKey(), ['role' => 'member']);
        $workspace->users()->attach($secondBranchOperator->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $secondBranch,
            $owner,
            (int) $secondBranchOperator->getKey(),
            'employee',
        );

        $service->approveBom($workspace->getKey(), $owner, $bomId);
        $operations = app(SharedOperationsService::class);
        $otherWarehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'MFG-OTHER-BRANCH',
            'name' => 'انبار شعبه دیگر',
            'branch_id' => $secondBranch->getKey(),
        ]);
        $otherBranchOrderId = $service->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $otherWarehouseId,
            'work_center_id' => $secondCenter,
            'planned_quantity' => '1.0000',
            'idempotency_key' => 'mfg-order-other-branch-scope',
        ]);

        $otherBranchDetails = $service->orderDetails(
            $workspace->getKey(),
            $otherBranchOrderId,
            $owner,
        );
        $this->assertCount(1, $otherBranchDetails['operations']);
        $this->assertSame('عملیات شعبه غیرمجاز', $otherBranchDetails['operations'][0]->name);
        $eligibleOperatorIds = collect($otherBranchDetails['operators'])
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $this->assertContains((int) $secondBranchOperator->getKey(), $eligibleOperatorIds);
        $this->assertNotContains((int) $operator->getKey(), $eligibleOperatorIds);

        $otherMaterialId = (int) DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $otherBranchOrderId)
            ->value('id');
        $otherOperationId = (int) $otherBranchDetails['operations'][0]->id;

        $assertBranchDenied = function (string $action, callable $callback): void {
            try {
                $callback();
                $this->fail('A user assigned to another branch must not execute '.$action.'.');
            } catch (AuthorizationException $exception) {
                $this->assertStringContainsString('دسترسی ندارید', $exception->getMessage());
            }
        };

        $assertBranchDenied('material reservation', fn () => $service->reserveMaterials(
            $workspace->getKey(),
            $otherBranchOrderId,
            $operator,
            ['idempotency_key' => 'mfg-other-branch-reserve-denied'],
        ));
        $assertBranchDenied('order transition', fn () => $service->transitionOrder(
            $workspace->getKey(),
            $otherBranchOrderId,
            $operator,
            'start',
            ['idempotency_key' => 'mfg-other-branch-start-denied'],
        ));
        $assertBranchDenied('material consumption', fn () => $service->consumeMaterial(
            $workspace->getKey(),
            $otherBranchOrderId,
            $otherMaterialId,
            $operator,
            [
                'quantity' => '1.0000',
                'scrap_quantity' => '0.0000',
                'idempotency_key' => 'mfg-other-branch-consume-denied',
            ],
        ));
        $assertBranchDenied('production output', fn () => $service->recordOutput(
            $workspace->getKey(),
            $otherBranchOrderId,
            $operator,
            [
                'quantity' => '1.0000',
                'scrap_quantity' => '0.0000',
                'idempotency_key' => 'mfg-other-branch-output-denied',
            ],
        ));
        $assertBranchDenied('operation transition', fn () => $service->updateOperationStatus(
            $workspace->getKey(),
            $otherBranchOrderId,
            $otherOperationId,
            $operator,
            'start',
            ['idempotency_key' => 'mfg-other-branch-operation-denied'],
        ));
        $assertBranchDenied('operator time log', fn () => $service->recordOperationTime(
            $workspace->getKey(),
            $otherBranchOrderId,
            $otherOperationId,
            $operator,
            ['idempotency_key' => 'mfg-other-branch-time-denied'],
        ));
        $assertBranchDenied('direct cost', fn () => $service->recordDirectCost(
            $workspace->getKey(),
            $otherBranchOrderId,
            $operator,
            [],
        ));
    }

    public function test_organization_manager_can_manage_active_branches_in_their_organization_only(): void
    {
        [$owner, $tenant, $workspace] = $this->business('مدیریت سازمانی تولید');
        $branchService = app(CreateBranch::class);
        $firstBranch = $branchService->execute($workspace, $owner, [
            'name' => 'شعبه مبدأ مدیر سازمان',
            'code' => 'MFG-ORG-MANAGER-A',
            'is_main' => false,
            'status' => 'active',
        ]);
        $secondBranch = $branchService->execute($workspace, $owner, [
            'name' => 'شعبه دوم همان سازمان',
            'code' => 'MFG-ORG-MANAGER-B',
            'is_main' => false,
            'status' => 'active',
        ]);

        $manager = User::factory()->create();
        $roleKey = 'mfg-organization-manager-scope-test';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'مدیر سازمانی تولید',
            'permissions' => json_encode(
                ['manufacturing.view', 'manufacturing.manage'],
                JSON_THROW_ON_ERROR,
            ),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $roleKey,
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $firstBranch,
            $owner,
            (int) $manager->getKey(),
            'organization_manager',
        );

        $service = app(ManufacturingService::class);
        $firstCenterId = $service->storeWorkCenter($workspace->getKey(), $owner, [
            'code' => 'MFG-ORG-CENTER-A',
            'name' => 'مرکز اول سازمان',
            'branch_id' => $firstBranch->getKey(),
            'idempotency_key' => 'mfg-org-center-first-001',
        ]);
        $secondCenterId = $service->storeWorkCenter($workspace->getKey(), $owner, [
            'code' => 'MFG-ORG-CENTER-B',
            'name' => 'مرکز دوم سازمان',
            'branch_id' => $secondBranch->getKey(),
            'idempotency_key' => 'mfg-org-center-second-01',
        ]);
        $workspaceCenterId = $service->storeWorkCenter($workspace->getKey(), $owner, [
            'code' => 'MFG-ORG-CENTER-GLOBAL',
            'name' => 'مرکز سراسری فضای کاری',
            'branch_id' => null,
            'idempotency_key' => 'mfg-org-center-global-01',
        ]);

        $pageData = $service->pageData($workspace->getKey(), $manager);
        $this->assertFalse($pageData['canManageAllBranches']);
        $this->assertContains(
            (int) $firstBranch->getKey(),
            collect($pageData['branches'])->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        );
        $this->assertContains(
            (int) $secondBranch->getKey(),
            collect($pageData['branches'])->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        );
        $this->assertContains(
            $firstCenterId,
            collect($pageData['workCenters'])->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        );
        $this->assertContains(
            $secondCenterId,
            collect($pageData['workCenters'])->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        );
        $this->assertNotContains(
            $workspaceCenterId,
            collect($pageData['workCenters'])->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
            'Branch-scoped managers must not see workspace-wide resources that they cannot write to.',
        );

        $newCenterId = $service->storeWorkCenter($workspace->getKey(), $manager, [
            'code' => 'MFG-ORG-CENTER-C',
            'name' => 'مرکز جدید شعبه دوم',
            'branch_id' => $secondBranch->getKey(),
            'idempotency_key' => 'mfg-org-center-third-01',
        ]);
        $this->assertDatabaseHas('manufacturing_work_centers', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $newCenterId,
            'branch_id' => $secondBranch->getKey(),
        ]);

        try {
            $service->storeWorkCenter($workspace->getKey(), $manager, [
                'code' => 'MFG-ORG-GLOBAL-DENIED',
                'name' => 'مرکز بدون شعبه',
                'branch_id' => null,
                'idempotency_key' => 'mfg-org-center-global-denied',
            ]);
            $this->fail('An organization manager must not create workspace-wide resources without a branch.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('manufacturing_work_centers', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => 'MFG-ORG-GLOBAL-DENIED',
            ]);
        }

        $secondBranch->update(['status' => 'inactive']);
        $pageAfterDeactivation = $service->pageData($workspace->getKey(), $manager);
        $visibleBranchIds = collect($pageAfterDeactivation['branches'])
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $visibleCenterIds = collect($pageAfterDeactivation['workCenters'])
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $this->assertNotContains((int) $secondBranch->getKey(), $visibleBranchIds);
        $this->assertNotContains($secondCenterId, $visibleCenterIds);
        $this->assertNotContains($newCenterId, $visibleCenterIds);

        try {
            $service->storeWorkCenter($workspace->getKey(), $manager, [
                'code' => 'MFG-ORG-INACTIVE-DENIED',
                'name' => 'مرکز شعبه غیرفعال',
                'branch_id' => $secondBranch->getKey(),
                'idempotency_key' => 'mfg-org-center-inactive-denied',
            ]);
            $this->fail('An organization manager must not write to an inactive branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch_id', $exception->errors());
        }

        $thirdBranch = $branchService->execute($workspace, $owner, [
            'name' => 'شعبه فعال پس از غیرفعال‌سازی مبدأ مدیر',
            'code' => 'MFG-ORG-MANAGER-C',
            'is_main' => false,
            'status' => 'active',
        ]);
        $thirdCenterId = $service->storeWorkCenter($workspace->getKey(), $owner, [
            'code' => 'MFG-ORG-CENTER-D',
            'name' => 'مرکز شعبه سوم',
            'branch_id' => $thirdBranch->getKey(),
            'idempotency_key' => 'mfg-org-center-fourth',
        ]);

        // The organization-wide designation is anchored to an active source branch.
        // Deactivating that source revokes organization-wide access to the other branches.
        $firstBranch->update(['status' => 'inactive']);
        $pageAfterSourceDeactivation = $service->pageData($workspace->getKey(), $manager);
        $sourceDeactivatedBranchIds = collect($pageAfterSourceDeactivation['branches'])
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $sourceDeactivatedCenterIds = collect($pageAfterSourceDeactivation['workCenters'])
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
        $this->assertNotContains((int) $thirdBranch->getKey(), $sourceDeactivatedBranchIds);
        $this->assertNotContains($thirdCenterId, $sourceDeactivatedCenterIds);

        try {
            $service->storeWorkCenter($workspace->getKey(), $manager, [
                'code' => 'MFG-ORG-SOURCE-INACTIVE-DENIED',
                'name' => 'مرکز پس از غیرفعال شدن شعبه مبدأ',
                'branch_id' => $thirdBranch->getKey(),
                'idempotency_key' => 'mfg-org-source-inactive-denied',
            ]);
            $this->fail('An organization manager must lose organization-wide access when their source branch is inactive.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('manufacturing_work_centers', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => 'MFG-ORG-SOURCE-INACTIVE-DENIED',
            ]);
        }

        // Shared inventory operations must apply the same active-source rule
        // when they accept manufacturing.manage in place of operations.manage.
        $sharedOperations = app(SharedOperationsService::class);
        $rawProductId = $this->product($owner, $workspace->getKey(), 'MFG-ORG-REVOKED-SOURCE');
        $branchWarehouseId = $sharedOperations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'MFG-ORG-REVOKED-SOURCE-WH',
            'name' => 'انبار شعبه پس از غیرفعال‌سازی مبدأ',
            'branch_id' => $thirdBranch->getKey(),
        ]);
        $sharedOperations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawProductId,
            'warehouse_id' => $branchWarehouseId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'unit_cost' => '2.0000',
            'currency' => 'IRR',
            'reason' => 'موجودی اولیه برای آزمون دسترسی تولید',
            'idempotency_key' => 'mfg-org-revoked-source-stock-in',
        ]);

        try {
            $sharedOperations->reserveManufacturingStock(
                $workspace->getKey(),
                $manager,
                $rawProductId,
                $branchWarehouseId,
                '1.0000',
            );
            $this->fail('A manager whose organization source branch is inactive must not reserve stock through the manufacturing bridge.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('operations_stock_balances', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $branchWarehouseId,
                'product_id' => $rawProductId,
                'quantity' => '5.0000',
                'reserved_quantity' => '0.0000',
            ]);
        }

        // A valid manager membership in another workspace must not authorize
        // a branch ID from this workspace (even when both workspaces share a tenant).
        $otherWorkspace = Workspace::create([
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'name' => 'فضای کاری مستقل برای آزمون مرز شعب',
            'slug' => 'manufacturing-foreign-branch-scope-test',
            'personal_tenant_id' => null,
        ]);
        Organization::create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $otherWorkspace->getKey(),
            'name' => 'سازمان مستقل برای آزمون مرز شعب',
            'business_type' => 'retail',
        ]);
        $otherWorkspace->users()->attach($owner->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);
        $otherBranch = $branchService->execute($otherWorkspace, $owner, [
            'name' => 'شعبه مستقل مدیر',
            'code' => 'MFG-ORG-FOREIGN-WS',
            'is_main' => false,
            'status' => 'active',
        ]);
        $otherRoleKey = $roleKey.'-other-'.$otherWorkspace->getKey();
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $otherWorkspace->getKey(),
            'role_key' => $otherRoleKey,
            'name' => 'مدیر سازمانی تولید در فضای دوم',
            'permissions' => json_encode(
                ['manufacturing.view', 'manufacturing.manage'],
                JSON_THROW_ON_ERROR,
            ),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherWorkspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $otherRoleKey,
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $otherBranch,
            $owner,
            (int) $manager->getKey(),
            'organization_manager',
        );

        try {
            $service->storeWorkCenter($otherWorkspace->getKey(), $manager, [
                'code' => 'MFG-ORG-FOREIGN-BRANCH-DENIED',
                'name' => 'مرکز با شناسه شعبه فضای کاری دیگر',
                'branch_id' => $thirdBranch->getKey(),
                'idempotency_key' => 'mfg-org-foreign-branch-denied',
            ]);
            $this->fail('A branch ID from another workspace must not be accepted.');
        } catch (AuthorizationException|ValidationException) {
            $this->assertDatabaseMissing('manufacturing_work_centers', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $otherWorkspace->getKey(),
                'code' => 'MFG-ORG-FOREIGN-BRANCH-DENIED',
            ]);
        }

    }

    public function test_branch_scoped_organization_manager_cannot_change_workspace_wide_boms(): void
    {
        [$owner, $tenant, $workspace] = $this->business('محدودیت فرمول مشترک برای مدیر شعبه');
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مدیر محدود',
            'code' => 'MFG-BOM-BRANCH-ONLY',
            'is_main' => false,
            'status' => 'active',
        ]);

        $manager = User::factory()->create();
        $roleKey = 'mfg-branch-bom-restricted';
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'مدیر شعبه با دسترسی تولید',
            'permissions' => json_encode(
                ['manufacturing.view', 'manufacturing.manage'],
                JSON_THROW_ON_ERROR,
            ),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $roleKey,
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $branch,
            $owner,
            (int) $manager->getKey(),
            'organization_manager',
        );

        $service = app(ManufacturingService::class);
        $finishedProductId = $this->product($owner, $workspace->getKey(), 'MFG-BOM-SHARED-FINISHED');
        $componentProductId = $this->product($owner, $workspace->getKey(), 'MFG-BOM-SHARED-COMPONENT');
        $alternativeProductId = $this->product($owner, $workspace->getKey(), 'MFG-BOM-SHARED-ALTERNATIVE');
        $component = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $componentProductId)
            ->firstOrFail(['unit_id']);

        $bomId = $service->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $componentProductId,
                'unit_id' => (int) $component->unit_id,
                'quantity' => '2.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'mfg-shared-bom-owner-create-01',
        ]);
        $bomItemId = (int) DB::table('manufacturing_bom_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('bom_id', $bomId)
            ->value('id');

        $centerId = $service->storeWorkCenter($workspace->getKey(), $owner, [
            'code' => 'MFG-BOM-BRANCH-CENTER',
            'name' => 'مرکز شعبه برای عملیات',
            'branch_id' => $branch->getKey(),
            'idempotency_key' => 'mfg-bom-branch-center-0001',
        ]);
        $sharedCenterId = $service->storeWorkCenter($workspace->getKey(), $owner, [
            'code' => 'MFG-BOM-WORKSPACE-CENTER',
            'name' => 'مرکز مشترک فضای کاری',
            'branch_id' => null,
            'idempotency_key' => 'mfg-bom-workspace-center-0001',
        ]);

        try {
            $service->storeWorkCenter($workspace->getKey(), $manager, [
                'code' => 'MFG-BOM-WORKSPACE-CENTER-DENIED',
                'name' => 'مرکز مشترک غیرمجاز',
                'branch_id' => null,
                'idempotency_key' => 'mfg-bom-workspace-center-denied',
            ]);
            $this->fail('A branch-scoped manager must not create a workspace-wide work center.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('manufacturing_work_centers', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => 'MFG-BOM-WORKSPACE-CENTER-DENIED',
            ]);
        }

        try {
            $service->storeWorkStation($workspace->getKey(), $sharedCenterId, $manager, [
                'code' => 'MFG-BOM-SHARED-STATION-DENIED',
                'name' => 'ایستگاه مشترک غیرمجاز',
                'idempotency_key' => 'mfg-bom-shared-station-denied',
            ]);
            $this->fail('A branch-scoped manager must not modify a workspace-wide work center.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('manufacturing_work_stations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => 'MFG-BOM-SHARED-STATION-DENIED',
            ]);
        }

        foreach ([
            'weekly_calendar' => fn () => $service->updateWorkCenterWeeklyCalendar(
                $workspace->getKey(),
                $sharedCenterId,
                $manager,
                ['days' => []],
            ),
            'date_override' => fn () => $service->setWorkCenterDateOverride(
                $workspace->getKey(),
                $sharedCenterId,
                $manager,
                [
                    'calendar_date' => today()->toDateString(),
                    'is_working_day' => true,
                    'capacity_minutes' => 480,
                ],
            ),
        ] as $action => $attempt) {
            try {
                $attempt();
                $this->fail('A branch-scoped manager must not change workspace-wide work-center '.$action.'.');
            } catch (AuthorizationException) {
                $this->assertDatabaseMissing('manufacturing_work_center_date_overrides', [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'work_center_id' => $sharedCenterId,
                    'calendar_date' => today()->toDateString(),
                ]);
            }
        }

        try {
            $service->storeBom($workspace->getKey(), $manager, [
                'product_id' => $finishedProductId,
                'output_quantity' => '1.0000',
                'yield_percent' => '100.0000',
                'allowed_scrap_percent' => '0.0000',
                'items' => [[
                    'product_id' => $componentProductId,
                    'unit_id' => (int) $component->unit_id,
                    'quantity' => '3.0000',
                    'scrap_percent' => '0.0000',
                    'supply_mode' => 'stock',
                ]],
                'idempotency_key' => 'mfg-branch-shared-bom-new-01',
            ]);
            $this->fail('A branch-scoped manager must not create a workspace-wide BOM.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('manufacturing_boms', 1);
        }

        foreach ([
            'alternative' => fn () => $service->addBomAlternative($workspace->getKey(), $bomItemId, $manager, [
                'product_id' => $alternativeProductId,
                'quantity_factor' => '1.0000',
                'idempotency_key' => 'mfg-branch-shared-alt-denied',
            ]),
            'operation' => fn () => $service->addBomOperation($workspace->getKey(), $manager, $bomId, [
                'work_center_id' => $centerId,
                'name' => 'عملیات مشترک ممنوع',
                'standard_minutes' => '30.0000',
                'idempotency_key' => 'mfg-branch-shared-op-denied',
            ]),
            'approval' => fn () => $service->approveBom($workspace->getKey(), $manager, $bomId),
        ] as $action => $attempt) {
            try {
                $attempt();
                $this->fail('A branch-scoped manager must not change workspace-wide BOM '.$action.'.');
            } catch (AuthorizationException) {
                $this->assertSame('draft', DB::table('manufacturing_boms')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $bomId)
                    ->value('status'));
            }
        }

        $this->assertDatabaseMissing('manufacturing_bom_item_alternatives', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'bom_item_id' => $bomItemId,
        ]);
        $this->assertDatabaseMissing('manufacturing_bom_operations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'bom_id' => $bomId,
        ]);

        $service->addBomOperation($workspace->getKey(), $owner, $bomId, [
            'work_center_id' => $sharedCenterId,
            'name' => 'عملیات روی مرکز مشترک',
            'standard_minutes' => '30.0000',
            'idempotency_key' => 'mfg-shared-center-bom-operation',
        ]);
        $service->approveBom($workspace->getKey(), $owner, $bomId);

        $branchWarehouseId = app(SharedOperationsService::class)->storeWarehouse(
            $workspace->getKey(),
            $owner,
            [
                'code' => 'MFG-BRANCH-SHARED-CENTER-WH',
                'name' => 'انبار شعبه برای سفارش',
                'branch_id' => $branch->getKey(),
            ],
        );

        try {
            $service->createProductionOrder($workspace->getKey(), $manager, [
                'product_id' => $finishedProductId,
                'bom_id' => $bomId,
                'warehouse_id' => $branchWarehouseId,
                'planned_quantity' => '1.0000',
                'idempotency_key' => 'mfg-branch-global-center-order-denied',
            ]);
            $this->fail('A branch-scoped manager must not create an order that allocates a Workspace-wide work center.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('manufacturing_production_orders', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'idempotency_key' => 'mfg-branch-global-center-order-denied',
            ]);
        }

        // An order created by a Workspace manager must not let a branch manager
        // schedule capacity on a Workspace-wide center through a second endpoint.
        $ownerOrderId = $service->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $branchWarehouseId,
            'planned_quantity' => '1.0000',
            'idempotency_key' => 'mfg-owner-global-center-order',
        ]);

        try {
            $service->planOrderSchedule($workspace->getKey(), $ownerOrderId, $manager, [
                'start_on' => today()->toDateString(),
                'idempotency_key' => 'mfg-branch-global-center-schedule-denied',
            ]);
            $this->fail('A branch-scoped manager must not reserve Workspace-wide work-center capacity.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('manufacturing_production_order_schedule_revisions', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'production_order_id' => $ownerOrderId,
            ]);
            $this->assertDatabaseMissing('manufacturing_operation_capacity_allocations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'production_order_id' => $ownerOrderId,
            ]);
        }
    }

    public function test_manufactured_child_orders_receive_parent_nested_alternative_selections(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جایگزین سفارش فرزند ساخت');
        $manufacturing = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'CHILD-ALT-FINISHED');
        $semiFinishedProductId = $this->product($owner, $workspace->getKey(), 'CHILD-ALT-SEMI');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'CHILD-ALT-RAW');
        $alternativeMaterialId = $this->product($owner, $workspace->getKey(), 'CHILD-ALT-SUBSTITUTE');

        $products = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('id', [$semiFinishedProductId, $rawMaterialId, $alternativeMaterialId])
            ->get(['id', 'unit_id'])
            ->keyBy('id');

        $semiBomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $semiFinishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $products[$rawMaterialId]->unit_id,
                'quantity' => '3.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'child-alt-semi-bom-0001',
        ]);
        $semiBomItemId = (int) DB::table('manufacturing_bom_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('bom_id', $semiBomId)
            ->value('id');

        $manufacturing->addBomAlternative($workspace->getKey(), $semiBomItemId, $owner, [
            'product_id' => $alternativeMaterialId,
            'quantity_factor' => '1.5000',
            'idempotency_key' => 'child-alt-semi-item-alt-01',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $semiBomId);

        $finishedBomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $semiFinishedProductId,
                'unit_id' => (int) $products[$semiFinishedProductId]->unit_id,
                'quantity' => '2.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'manufacture',
            ]],
            'idempotency_key' => 'child-alt-finished-bom-0001',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $finishedBomId);

        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'CHILD-ALT-WH',
            'name' => 'انبار سفارش فرزند',
        ]);

        $parentOrderId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $finishedBomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '4.0000',
            'alternatives' => [
                $semiBomItemId => $alternativeMaterialId,
            ],
            'idempotency_key' => 'child-alt-parent-order-01',
        ]);

        $parentMaterial = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $parentOrderId)
            ->firstOrFail();
        $this->assertSame('manufacture', $parentMaterial->supply_mode);
        $this->assertSame($semiFinishedProductId, (int) $parentMaterial->product_id);
        $this->assertNotNull($parentMaterial->child_production_order_id);

        $childOrderId = (int) $parentMaterial->child_production_order_id;
        $childMaterial = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $childOrderId)
            ->firstOrFail();

        $this->assertSame($alternativeMaterialId, (int) $childMaterial->product_id);
        $this->assertSame('36.0000', Decimal::add('0.0000', (string) $childMaterial->required_quantity));
        $this->assertDatabaseMissing('manufacturing_production_order_materials', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'production_order_id' => $childOrderId,
            'product_id' => $rawMaterialId,
        ]);
        $this->assertDatabaseHas('manufacturing_production_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $childOrderId,
            'parent_production_order_id' => $parentOrderId,
            'product_id' => $semiFinishedProductId,
            'planned_quantity' => '8.0000',
            'status' => 'planned',
        ]);

        // The child order must reserve the selected substitute, never the default raw material.
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '100.0000',
            'unit_cost' => '2.0000',
            'currency' => 'IRR',
            'idempotency_key' => 'child-alt-raw-stock-01',
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $alternativeMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '100.0000',
            'unit_cost' => '2.0000',
            'currency' => 'IRR',
            'idempotency_key' => 'child-alt-substitute-stock-01',
        ]);
        $manufacturing->reserveMaterials($workspace->getKey(), $childOrderId, $owner, [
            'idempotency_key' => 'child-alt-reserve-materials-01',
        ]);

        $this->assertDatabaseHas('manufacturing_material_reservations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'production_order_id' => $childOrderId,
            'order_material_id' => $childMaterial->id,
            'product_id' => $alternativeMaterialId,
            'quantity' => '36.0000',
            'status' => 'reserved',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $alternativeMaterialId,
            'quantity' => '100.0000',
            'reserved_quantity' => '36.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $rawMaterialId,
            'quantity' => '100.0000',
            'reserved_quantity' => '0.0000',
        ]);
    }

    public function test_nested_exploded_bom_allows_alternative_selection_for_production_order(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جایگزین فرمول چندسطحی');
        $manufacturing = app(ManufacturingService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'NESTED-FINISHED');
        $semiFinishedProductId = $this->product($owner, $workspace->getKey(), 'NESTED-SEMI');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'NESTED-RAW');
        $alternativeMaterialId = $this->product($owner, $workspace->getKey(), 'NESTED-ALT');

        $semiProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $semiFinishedProductId)
            ->firstOrFail();
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();

        $semiBomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $semiFinishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '3.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'nested-semi-bom-000001',
        ]);
        $nestedItem = DB::table('manufacturing_bom_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('bom_id', $semiBomId)
            ->firstOrFail();

        $manufacturing->addBomAlternative($workspace->getKey(), (int) $nestedItem->id, $owner, [
            'product_id' => $alternativeMaterialId,
            'quantity_factor' => '1.5000',
            'idempotency_key' => 'nested-bom-alt-000001',
        ]);

        $manufacturing->approveBom($workspace->getKey(), $owner, $semiBomId);

        $finishedBomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $semiFinishedProductId,
                'unit_id' => (int) $semiProduct->unit_id,
                'quantity' => '2.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'explode',
            ]],
            'idempotency_key' => 'nested-finished-bom-0001',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $finishedBomId);

        $warehouseId = app(SharedOperationsService::class)->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'NESTED-BOM-WH',
            'name' => 'انبار فرمول چندسطحی',
        ]);

        $orderId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $finishedBomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '2.0000',
            'alternatives' => [(int) $nestedItem->id => $alternativeMaterialId],
            'idempotency_key' => 'nested-finished-order-0001',
        ]);

        $this->assertDatabaseHas('manufacturing_production_order_materials', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'production_order_id' => $orderId,
            'product_id' => $alternativeMaterialId,
            'required_quantity' => '18.0000',
        ]);
        $this->assertDatabaseMissing('manufacturing_production_order_materials', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'production_order_id' => $orderId,
            'product_id' => $rawMaterialId,
        ]);
    }

    public function test_manufacturing_isolation_rejects_another_tenants_workspace(): void
    {
        [$ownerA, $tenantA, $workspaceA] = $this->business('کارخانه الف');
        [, , $workspaceB] = $this->business('کارخانه ب');
        app(CurrentTenant::class)->set($tenantA);

        $this->expectException(ModelNotFoundException::class);
        app(ManufacturingService::class)->pageData($workspaceB->getKey(), $ownerA);
    }

    public function test_member_without_manufacturing_permission_cannot_create_work_center(): void
    {
        [$owner, $tenant, $workspace] = $this->business('کنترل مجوز تولید');
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        try {
            app(ManufacturingService::class)->storeWorkCenter($workspace->getKey(), $member, [
                'code' => 'DENIED-LINE',
                'name' => 'خط غیرمجاز',
                'idempotency_key' => 'mfg-denied-test-0001',
            ]);
            $this->fail('A member without manufacturing.manage must not create factory work centers.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('manufacturing_work_centers', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => 'DENIED-LINE',
            ]);
        }
    }

    public function test_production_output_reversal_reconciles_stock_wip_and_original_ledger_accounts(): void
    {
        [$owner, $tenant, $workspace] = $this->business('برگشت منبع خروجی تولید', true);
        $manufacturing = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'REVERSAL-FINISHED');
        DB::table('operations_product_barcodes')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $finishedProductId,
            'value' => '036000291452',
            'value_hash' => hash('sha256', '036000291452'),
            'format' => 'UPC-A',
            'is_primary' => true,
            'status' => 'active',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'REVERSAL-RAW');
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'REVERSAL-WH-01',
            'name' => 'انبار آزمون برگشت تولید',
        ]);

        $bomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'mfg-reversal-bom-000001',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $bomId);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '2.0000',
            'currency' => 'IRR',
            'idempotency_key' => 'mfg-reversal-stock-receipt-01',
        ]);

        $orderId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '1.0000',
            'idempotency_key' => 'mfg-reversal-order-000001',
        ]);
        $material = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->firstOrFail();

        $manufacturing->reserveMaterials($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'mfg-reversal-reserve-0001',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $orderId, $owner, 'start', [
            'idempotency_key' => 'mfg-reversal-start-00001',
        ]);
        $manufacturing->consumeMaterial($workspace->getKey(), $orderId, (int) $material->id, $owner, [
            'quantity' => '1.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'mfg-reversal-issue-000001',
        ]);
        $outputId = $manufacturing->recordOutput($workspace->getKey(), $orderId, $owner, [
            'quantity' => '1.0000',
            'scrap_quantity' => '0.0000',
            'traceability' => [[
                'raw_value' => '(01)00036000291452(10)LOT-WIP-REVERSAL(17)271231',
                'quantity' => '1.0000',
                'format' => 'GS1-128',
            ]],
            'idempotency_key' => 'mfg-reversal-output-00001',
        ]);
        $originalOutputMovementId = (int) DB::table('manufacturing_production_outputs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $outputId)
            ->value('inventory_movement_id');
        $originalTraceability = DB::table('operations_inventory_movement_traceability as allocations')
            ->join('operations_inventory_traceability_units as units', function ($join): void {
                $join->on('units.id', '=', 'allocations.traceability_unit_id')
                    ->on('units.tenant_id', '=', 'allocations.tenant_id')
                    ->on('units.workspace_id', '=', 'allocations.workspace_id')
                    ->on('units.product_id', '=', 'allocations.product_id');
            })
            ->where('allocations.tenant_id', $tenant->getKey())
            ->where('allocations.workspace_id', $workspace->getKey())
            ->where('allocations.movement_id', $originalOutputMovementId)
            ->first(['allocations.traceability_unit_id', 'allocations.quantity', 'units.identifier']);
        self::assertNotNull($originalTraceability);
        self::assertSame('LOT-WIP-REVERSAL', $originalTraceability->identifier);
        self::assertSame('1.0000', Decimal::add((string) $originalTraceability->quantity, '0'));

        $originalWip = DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_type', 'production_output')
            ->where('source_id', $outputId)
            ->firstOrFail();
        $originalLink = DB::table('manufacturing_cost_ledger_links')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('wip_entry_id', $originalWip->id)
            ->firstOrFail();

        // Source operator and authorized reversal actor are deliberately different.
        $reverser = User::factory()->create();
        $tenant->users()->attach($reverser->getKey(), ['role' => 'member']);
        $workspace->users()->attach($reverser->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'admin',
            'status' => 'active',
        ]);

        $reversalPayload = [
            'quantity' => '1.0000',
            'reason' => 'اصلاح رسید اشتباه محصول نهایی',
            'idempotency_key' => 'mfg-reversal-output-request-01',
        ];
        $reversalId = $manufacturing->reverseWipEntry(
            $workspace->getKey(),
            $orderId,
            (int) $originalWip->id,
            $reverser,
            $reversalPayload,
        );
        $retryReversalId = $manufacturing->reverseWipEntry(
            $workspace->getKey(),
            $orderId,
            (int) $originalWip->id,
            $reverser,
            $reversalPayload,
        );
        $this->assertSame($reversalId, $retryReversalId);

        $reversal = DB::table('manufacturing_wip_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $reversalId)
            ->firstOrFail();
        $reversalLink = DB::table('manufacturing_cost_ledger_links')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('wip_entry_id', $reversal->reversal_wip_entry_id)
            ->firstOrFail();

        $this->assertSame('production_output', $reversal->source_type);
        $this->assertSame((int) $originalWip->created_by, (int) $owner->getKey());
        $this->assertSame((int) $reverser->getKey(), (int) $reversal->created_by);
        $this->assertDatabaseHas('manufacturing_wip_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $reversal->reversal_wip_entry_id,
            'created_by' => $reverser->getKey(),
        ]);
        $this->assertDatabaseHas('operations_inventory_movements', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $reversal->reversal_inventory_movement_id,
            'created_by' => $reverser->getKey(),
        ]);
        $this->assertSame((int) $originalWip->id, (int) $reversal->original_wip_entry_id);
        $this->assertNotSame((int) $originalLink->ledger_entry_id, (int) $reversalLink->ledger_entry_id);
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $reversal->amount));
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $reversalLink->amount));
        $this->assertSame((int) $reversal->reversal_inventory_movement_id, (int) $reversalLink->inventory_movement_id);

        $this->assertDatabaseHas('operations_inventory_movements', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $reversal->reversal_inventory_movement_id,
            'type' => 'manufacturing_output_reversal',
            'quantity' => '-1.0000',
            'total_cost' => '2.0000',
            'valuation_currency' => 'IRR',
        ]);
        $this->assertDatabaseHas('operations_inventory_movement_traceability', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $finishedProductId,
            'movement_id' => $reversal->reversal_inventory_movement_id,
            'traceability_unit_id' => $originalTraceability->traceability_unit_id,
            'quantity' => '1.0000',
        ]);
        $this->assertSame(
            1,
            DB::table('operations_inventory_movement_traceability')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('movement_id', $reversal->reversal_inventory_movement_id)
                ->count(),
        );
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $finishedProductId,
            'quantity' => '0.0000',
            'average_unit_cost' => null,
            'valuation_currency' => null,
        ]);
        $this->assertDatabaseHas('manufacturing_production_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $orderId,
            'produced_quantity' => '0.0000',
            'status' => 'in_progress',
        ]);

        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $reversalLink->ledger_entry_id,
            'chart_account_id' => $originalLink->credit_chart_account_id,
            'side' => 'debit',
            'amount' => '2.0000',
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $reversalLink->ledger_entry_id,
            'chart_account_id' => $originalLink->debit_chart_account_id,
            'side' => 'credit',
            'amount' => '2.0000',
        ]);

        $this->assertSame(1, DB::table('manufacturing_wip_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('original_wip_entry_id', $originalWip->id)
            ->count());
        $this->assertSame(1, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'manufacturing_output_reversal')
            ->where('reference_id', $outputId)
            ->count());
    }

    public function test_material_issue_reversal_restores_exact_reservations_scrap_stock_and_ledger(): void
    {
        [$owner, $tenant, $workspace] = $this->business('برگشت کامل مصرف مواد با تخصیص رزرو', true);
        $manufacturing = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'ISSUE-REVERSAL-FINISHED');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'ISSUE-REVERSAL-RAW');
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'ISSUE-REVERSAL-WH',
            'name' => 'انبار برگشت مصرف مواد',
        ]);

        $bomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '10.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'mfg-issue-reversal-bom-01',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $bomId);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '10.0000',
            'unit_cost' => '2.0000',
            'currency' => 'IRR',
            'idempotency_key' => 'mfg-issue-reversal-stock-01',
        ]);

        $orderId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '1.0000',
            'idempotency_key' => 'mfg-issue-reversal-order-01',
        ]);
        $materialLine = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->firstOrFail();

        $this->assertSame('1.1000', Decimal::add('0.0000', (string) $materialLine->required_quantity));
        $this->assertSame('0.1000', Decimal::add('0.0000', (string) $materialLine->allowed_scrap_quantity));

        $manufacturing->reserveMaterials($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'mfg-issue-reversal-reserve-01',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $orderId, $owner, 'start', [
            'idempotency_key' => 'mfg-issue-reversal-start-01',
        ]);

        $issueId = $manufacturing->consumeMaterial(
            $workspace->getKey(),
            $orderId,
            (int) $materialLine->id,
            $owner,
            [
                'quantity' => '1.0000',
                'scrap_quantity' => '0.1000',
                'idempotency_key' => 'mfg-issue-reversal-issue-01',
            ],
        );

        $issue = DB::table('manufacturing_material_issues')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $issueId)
            ->firstOrFail();
        $this->assertTrue((bool) $issue->allocation_history_complete);
        $this->assertSame('0.1000', Decimal::add('0.0000', (string) $issue->scrap_quantity));

        $allocations = DB::table('manufacturing_material_issue_reservation_allocations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('material_issue_id', $issueId)
            ->get();
        $this->assertNotEmpty($allocations);
        $allocatedQuantityTotal = '0.0000';
        $allocatedScrapTotal = '0.0000';
        foreach ($allocations as $allocation) {
            $allocatedQuantityTotal = Decimal::add($allocatedQuantityTotal, (string) $allocation->quantity);
            $allocatedScrapTotal = Decimal::add($allocatedScrapTotal, (string) $allocation->scrap_quantity);
        }
        $this->assertSame('1.0000', $allocatedQuantityTotal);
        $this->assertSame('0.1000', $allocatedScrapTotal);

        $originalWip = DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_type', 'material_issue')
            ->where('source_id', $issueId)
            ->firstOrFail();
        $originalLink = DB::table('manufacturing_cost_ledger_links')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('wip_entry_id', $originalWip->id)
            ->firstOrFail();

        // Source operator and authorized reversal actor are deliberately different.
        $reverser = User::factory()->create();
        $tenant->users()->attach($reverser->getKey(), ['role' => 'member']);
        $workspace->users()->attach($reverser->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'admin',
            'status' => 'active',
        ]);

        try {
            $manufacturing->reverseWipEntry(
                $workspace->getKey(),
                $orderId,
                (int) $originalWip->id,
                $owner,
                [
                    'quantity' => '0.5000',
                    'reason' => 'درخواست برگشت جزئی مصرف مواد اولیه',
                    'idempotency_key' => 'mfg-issue-reversal-partial-01',
                ],
            );
            $this->fail('Material issue reversal must reject partial quantities.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertSame(0, DB::table('manufacturing_wip_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('original_wip_entry_id', $originalWip->id)
            ->count());

        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $rawMaterialId,
            'quantity' => '9.0000',
            'reserved_quantity' => '0.1000',
            'average_unit_cost' => '2.0000',
            'valuation_currency' => 'IRR',
        ]);

        $firstSourceAllocation = $allocations->first();
        $reservation = DB::table('manufacturing_material_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $firstSourceAllocation->reservation_id)
            ->firstOrFail();

        DB::table('manufacturing_material_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $reservation->id)
            ->update(['product_id' => $finishedProductId]);

        try {
            $manufacturing->reverseWipEntry(
                $workspace->getKey(),
                $orderId,
                (int) $originalWip->id,
                $reverser,
                [
                    'quantity' => '1.0000',
                    'reason' => 'تلاش برای برگشت به رزرو کالای دیگر',
                    'idempotency_key' => 'mfg-issue-reversal-wrong-reservation-01',
                ],
            );
            $this->fail('A material issue reversal must reject a reservation with a different product identity.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reservation', $exception->errors());
        }

        DB::table('manufacturing_material_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $reservation->id)
            ->update(['product_id' => $rawMaterialId]);

        $this->assertSame(0, DB::table('manufacturing_wip_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('original_wip_entry_id', $originalWip->id)
            ->count());
        $this->assertSame(0, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'manufacturing_consumption_reversal')
            ->count());
        // 0.1000 of the original scrap allowance remains reserved after
        // consuming 1.0000, so this reservation is still open.
        $this->assertDatabaseHas('manufacturing_material_reservations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $reservation->id,
            'product_id' => $rawMaterialId,
            'consumed_quantity' => '1.0000',
            'status' => 'reserved',
        ]);

        $reversalPayload = [
            'quantity' => '1.0000',
            'reason' => 'اصلاح کامل مصرف اشتباه مواد اولیه',
            'idempotency_key' => 'mfg-issue-reversal-request-01',
        ];
        $reversalId = $manufacturing->reverseWipEntry(
            $workspace->getKey(),
            $orderId,
            (int) $originalWip->id,
            $reverser,
            $reversalPayload,
        );
        $retryReversalId = $manufacturing->reverseWipEntry(
            $workspace->getKey(),
            $orderId,
            (int) $originalWip->id,
            $reverser,
            $reversalPayload,
        );
        $this->assertSame($reversalId, $retryReversalId);

        $reversal = DB::table('manufacturing_wip_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $reversalId)
            ->firstOrFail();
        $this->assertSame('material_issue', $reversal->source_type);
        $this->assertSame((int) $originalWip->created_by, (int) $owner->getKey());
        $this->assertSame((int) $reverser->getKey(), (int) $reversal->created_by);
        $this->assertDatabaseHas('manufacturing_wip_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $reversal->reversal_wip_entry_id,
            'created_by' => $reverser->getKey(),
        ]);
        $this->assertDatabaseHas('operations_inventory_movements', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $reversal->reversal_inventory_movement_id,
            'created_by' => $reverser->getKey(),
        ]);
        $this->assertSame('1.0000', Decimal::add('0.0000', (string) $reversal->quantity));
        $this->assertSame('0.1000', Decimal::add('0.0000', (string) $reversal->scrap_quantity));
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $reversal->amount));

        $reversalLink = DB::table('manufacturing_cost_ledger_links')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('wip_entry_id', $reversal->reversal_wip_entry_id)
            ->firstOrFail();

        $this->assertNotSame((int) $originalLink->ledger_entry_id, (int) $reversalLink->ledger_entry_id);
        $this->assertSame((int) $reversal->reversal_inventory_movement_id, (int) $reversalLink->inventory_movement_id);
        $this->assertSame((int) $originalLink->credit_chart_account_id, (int) $reversalLink->debit_chart_account_id);
        $this->assertSame((int) $originalLink->debit_chart_account_id, (int) $reversalLink->credit_chart_account_id);

        $this->assertDatabaseHas('operations_inventory_movements', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $reversal->reversal_inventory_movement_id,
            'type' => 'manufacturing_consumption_reversal',
            'quantity' => '1.0000',
            'total_cost' => '2.0000',
            'valuation_currency' => 'IRR',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $rawMaterialId,
            'quantity' => '10.0000',
            'reserved_quantity' => '1.1000',
            'average_unit_cost' => '2.0000',
            'valuation_currency' => 'IRR',
        ]);
        $this->assertDatabaseHas('manufacturing_production_order_materials', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $materialLine->id,
            'reserved_quantity' => '1.1000',
            'consumed_quantity' => '0.0000',
            'scrap_quantity' => '0.0000',
        ]);

        foreach ($allocations as $allocation) {
            $this->assertDatabaseHas('manufacturing_material_reservations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'id' => $allocation->reservation_id,
                'consumed_quantity' => '0.0000',
                'status' => 'reserved',
            ]);
            $this->assertDatabaseHas('manufacturing_material_issue_reversal_allocations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'wip_reversal_id' => $reversalId,
                'source_allocation_id' => $allocation->id,
                'reservation_id' => $allocation->reservation_id,
                'quantity' => $allocation->quantity,
                'scrap_quantity' => $allocation->scrap_quantity,
            ]);
        }

        try {
            DB::table('manufacturing_material_issue_reservation_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $allocations->first()->id)
                ->update(['scrap_quantity' => '0.0000']);
            $this->fail('Source material issue reservation allocations must be immutable at database level.');
        } catch (QueryException) {
            $this->assertDatabaseHas('manufacturing_material_issue_reservation_allocations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'id' => $allocations->first()->id,
                'scrap_quantity' => '0.1000',
            ]);
        }

        $reversalAllocation = DB::table('manufacturing_material_issue_reversal_allocations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('wip_reversal_id', $reversalId)
            ->firstOrFail();

        try {
            DB::table('manufacturing_material_issue_reversal_allocations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reversalAllocation->id)
                ->delete();
            $this->fail('Material issue reversal allocation rows must be immutable at database level.');
        } catch (QueryException) {
            $this->assertDatabaseHas('manufacturing_material_issue_reversal_allocations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'id' => $reversalAllocation->id,
            ]);
        }

        try {
            DB::table('manufacturing_wip_reversals')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reversalId)
                ->update(['reason' => 'changed after posting']);
            $this->fail('Manufacturing WIP reversal records must be immutable at database level.');
        } catch (QueryException) {
            $this->assertDatabaseHas('manufacturing_wip_reversals', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'id' => $reversalId,
                'reason' => 'اصلاح کامل مصرف اشتباه مواد اولیه',
            ]);
        }

        $this->assertSame('0.0000', Decimal::add('0.0000', (string) DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->selectRaw("SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END) as balance")
            ->value('balance')));
        $this->assertSame(1, DB::table('manufacturing_wip_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('original_wip_entry_id', $originalWip->id)
            ->count());
    }

    public function test_material_issue_reversal_fails_closed_after_later_stock_movement(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جلوگیری از برگشت مصرف پس از گردش بعدی', true);
        $manufacturing = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'ISSUE-LATER-FINISHED');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'ISSUE-LATER-RAW');
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'ISSUE-LATER-WH',
            'name' => 'انبار گردش بعدی مصرف',
        ]);

        $bomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'mfg-issue-later-bom-01',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $bomId);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '2.0000',
            'unit_cost' => '2.0000',
            'currency' => 'IRR',
            'idempotency_key' => 'mfg-issue-later-receipt-01',
        ]);

        $orderId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '1.0000',
            'idempotency_key' => 'mfg-issue-later-order-01',
        ]);
        $materialLine = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->firstOrFail();

        $manufacturing->reserveMaterials($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'mfg-issue-later-reserve-01',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $orderId, $owner, 'start', [
            'idempotency_key' => 'mfg-issue-later-start-01',
        ]);
        $issueId = $manufacturing->consumeMaterial(
            $workspace->getKey(),
            $orderId,
            (int) $materialLine->id,
            $owner,
            [
                'quantity' => '1.0000',
                'scrap_quantity' => '0.0000',
                'idempotency_key' => 'mfg-issue-later-issue-01',
            ],
        );

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '2.0000',
            'currency' => 'IRR',
            'idempotency_key' => 'mfg-issue-later-followup-receipt',
        ]);

        $originalWip = DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_type', 'material_issue')
            ->where('source_id', $issueId)
            ->firstOrFail();
        $balanceBefore = DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $rawMaterialId)
            ->firstOrFail();
        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        try {
            $manufacturing->reverseWipEntry(
                $workspace->getKey(),
                $orderId,
                (int) $originalWip->id,
                $owner,
                [
                    'quantity' => '1.0000',
                    'reason' => 'تلاش برای برگشت پس از رسید خرید جدید',
                    'idempotency_key' => 'mfg-issue-later-reversal-01',
                ],
            );
            $this->fail('A material issue must not be reversed automatically after a later stock movement.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $balanceAfter = DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $rawMaterialId)
            ->firstOrFail();
        $this->assertSame((string) $balanceBefore->quantity, (string) $balanceAfter->quantity);
        $this->assertSame((string) $balanceBefore->reserved_quantity, (string) $balanceAfter->reserved_quantity);
        $this->assertSame(0, DB::table('manufacturing_wip_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('original_wip_entry_id', $originalWip->id)
            ->count());
        $this->assertSame(0, DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'manufacturing_consumption_reversal')
            ->count());
        $this->assertSame($ledgerCountBefore, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_direct_cost_wip_reversal_matches_original_expense_account_snapshot(): void
    {
        [$owner, $tenant, $workspace] = $this->business('برگشت سرمایه‌گذاری هزینه واقعی تولید', true);
        $manufacturing = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'COST-REVERSAL-FINISHED');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'COST-REVERSAL-RAW');
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'COST-REVERSAL-WH',
            'name' => 'انبار برگشت هزینه واقعی',
        ]);

        $bomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'mfg-cost-reversal-bom-01',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $bomId);

        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '2.0000',
            'currency' => $currency,
            'idempotency_key' => 'mfg-cost-reversal-stock-01',
        ]);

        $orderId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '1.0000',
            'idempotency_key' => 'mfg-cost-reversal-order-01',
        ]);
        $materialLine = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->firstOrFail();

        $manufacturing->reserveMaterials($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'mfg-cost-reversal-reserve-01',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $orderId, $owner, 'start', [
            'idempotency_key' => 'mfg-cost-reversal-start-01',
        ]);
        $manufacturing->consumeMaterial(
            $workspace->getKey(),
            $orderId,
            (int) $materialLine->id,
            $owner,
            [
                'quantity' => '1.0000',
                'scrap_quantity' => '0.0000',
                'idempotency_key' => 'mfg-cost-reversal-issue-01',
            ],
        );

        $financialAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب پرداخت هزینه برگشت تولید',
            'type' => 'cash',
            'currency' => $currency,
        ]);
        $expenseCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه واقعی برای آزمون برگشت WIP',
        );
        $costEntryId = $manufacturing->recordDirectCost($workspace->getKey(), $orderId, $owner, [
            'cost_type' => 'labor',
            'amount' => '5.0000',
            'currency' => $currency,
            'financial_account_id' => $financialAccount->getKey(),
            'category_id' => $expenseCategory->getKey(),
            'occurred_at' => now()->toIso8601String(),
            'idempotency_key' => 'mfg-cost-reversal-cost-01',
        ]);

        $costEntry = DB::table('manufacturing_production_cost_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $costEntryId)
            ->firstOrFail();
        $originalWip = DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_type', 'direct_cost')
            ->where('source_id', $costEntryId)
            ->firstOrFail();
        $originalLink = DB::table('manufacturing_cost_ledger_links')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('wip_entry_id', $originalWip->id)
            ->firstOrFail();

        $this->assertNotSame((int) $costEntry->ledger_entry_id, (int) $originalLink->ledger_entry_id);
        $sourceExpenseLine = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $costEntry->ledger_entry_id)
            ->where('chart_account_id', $originalLink->credit_chart_account_id)
            ->where('side', 'debit')
            ->firstOrFail();
        $this->assertSame('5.0000', Decimal::add('0.0000', (string) $sourceExpenseLine->amount));

        $reversalId = $manufacturing->reverseWipEntry(
            $workspace->getKey(),
            $orderId,
            (int) $originalWip->id,
            $owner,
            [
                'amount' => '5.0000',
                'reason' => 'اصلاح هزینه سرمایه‌ای اشتباه در سفارش',
                'idempotency_key' => 'mfg-cost-reversal-request-01',
            ],
        );

        $reversal = DB::table('manufacturing_wip_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $reversalId)
            ->firstOrFail();
        $reversalLink = DB::table('manufacturing_cost_ledger_links')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('wip_entry_id', $reversal->reversal_wip_entry_id)
            ->firstOrFail();

        $this->assertSame('direct_cost', $reversal->source_type);
        $this->assertSame('5.0000', Decimal::add('0.0000', (string) $reversal->amount));
        $this->assertNull($reversal->reversal_inventory_movement_id);
        $this->assertSame((int) $originalLink->credit_chart_account_id, (int) $reversalLink->debit_chart_account_id);
        $this->assertSame((int) $originalLink->debit_chart_account_id, (int) $reversalLink->credit_chart_account_id);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $reversalLink->ledger_entry_id,
            'chart_account_id' => $sourceExpenseLine->chart_account_id,
            'side' => 'debit',
            'amount' => '5.0000',
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'ledger_entry_id' => $reversalLink->ledger_entry_id,
            'chart_account_id' => $originalLink->debit_chart_account_id,
            'side' => 'credit',
            'amount' => '5.0000',
        ]);
        $this->assertDatabaseHas('manufacturing_production_cost_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $costEntryId,
            'ledger_entry_id' => $costEntry->ledger_entry_id,
            'amount' => '5.0000',
        ]);
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->selectRaw("SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END) as balance")
            ->value('balance')));
    }

    public function test_legacy_material_issue_without_complete_allocation_history_is_not_reversible_or_exposed_in_order_projection(): void
    {
        [$owner, $tenant, $workspace] = $this->business('مصرف مواد با تاریخچه قدیمی ناقص', true);
        $manufacturing = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'LEGACY-ISSUE-FINISHED');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'LEGACY-ISSUE-RAW');
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'LEGACY-ISSUE-WH',
            'name' => 'انبار تاریخچه قدیمی مصرف',
        ]);

        $bomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'mfg-legacy-issue-bom-01',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $bomId);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '2.0000',
            'unit_cost' => '2.0000',
            'currency' => 'IRR',
            'idempotency_key' => 'mfg-legacy-issue-stock-01',
        ]);

        $orderId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '1.0000',
            'idempotency_key' => 'mfg-legacy-issue-order-01',
        ]);
        $materialLine = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->firstOrFail();

        $manufacturing->reserveMaterials($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'mfg-legacy-issue-reserve-01',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $orderId, $owner, 'start', [
            'idempotency_key' => 'mfg-legacy-issue-start-01',
        ]);
        $issueId = $manufacturing->consumeMaterial(
            $workspace->getKey(),
            $orderId,
            (int) $materialLine->id,
            $owner,
            [
                'quantity' => '1.0000',
                'scrap_quantity' => '0.0000',
                'idempotency_key' => 'mfg-legacy-issue-consume-01',
            ],
        );

        $issueWip = DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_type', 'material_issue')
            ->where('source_id', $issueId)
            ->firstOrFail();

        // Simulate a historical record: the original immutable allocation
        // details are absent, so the row cannot be treated as reversible.
        DB::table('manufacturing_material_issues')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $issueId)
            ->update(['allocation_history_complete' => false]);

        $details = $manufacturing->orderDetails($workspace->getKey(), $orderId, $owner);
        $projectedIssue = collect($details['wipEntries'])->firstWhere('id', (int) $issueWip->id);
        $this->assertNotNull($projectedIssue);
        $this->assertFalse((bool) $projectedIssue->issue_allocation_history_complete);

        $balanceBefore = DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $rawMaterialId)
            ->firstOrFail();
        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        try {
            $manufacturing->reverseWipEntry(
                $workspace->getKey(),
                $orderId,
                (int) $issueWip->id,
                $owner,
                [
                    'quantity' => '1.0000',
                    'reason' => 'تلاش برای برگشت سند قدیمی ناقص',
                    'idempotency_key' => 'mfg-legacy-issue-reversal-01',
                ],
            );
            $this->fail('A material issue without complete allocation history must not be reversible.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('wip', $exception->errors());
        }

        $balanceAfter = DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $rawMaterialId)
            ->firstOrFail();
        $this->assertSame((string) $balanceBefore->quantity, (string) $balanceAfter->quantity);
        $this->assertSame((string) $balanceBefore->reserved_quantity, (string) $balanceAfter->reserved_quantity);
        $this->assertSame(0, DB::table('manufacturing_wip_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('original_wip_entry_id', $issueWip->id)
            ->count());
        $this->assertSame($ledgerCountBefore, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_direct_cost_wip_reversal_is_blocked_after_a_finished_output_has_capitalized_it(): void
    {
        [$owner, $tenant, $workspace] = $this->business('جلوگیری از برگشت هزینه جذب‌شده در محصول', true);
        $manufacturing = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'COST-OUTPUT-GUARD-FINISHED');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'COST-OUTPUT-GUARD-RAW');
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'COST-OUTPUT-GUARD-WH',
            'name' => 'انبار جلوگیری از دوباره‌کسر هزینه',
        ]);

        $bomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'mfg-cost-output-guard-bom-01',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $bomId);

        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'unit_cost' => '2.0000',
            'currency' => $currency,
            'idempotency_key' => 'mfg-cost-output-guard-stock-01',
        ]);

        $orderId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '1.0000',
            'idempotency_key' => 'mfg-cost-output-guard-order-01',
        ]);
        $materialLine = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->firstOrFail();

        $manufacturing->reserveMaterials($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'mfg-cost-output-guard-reserve-01',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $orderId, $owner, 'start', [
            'idempotency_key' => 'mfg-cost-output-guard-start-01',
        ]);
        $manufacturing->consumeMaterial($workspace->getKey(), $orderId, (int) $materialLine->id, $owner, [
            'quantity' => '1.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'mfg-cost-output-guard-issue-01',
        ]);

        $financialAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب پرداخت هزینه پیش از خروجی',
            'type' => 'cash',
            'currency' => $currency,
        ]);
        $expenseCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه واقعی پیش از خروجی تولید',
        );
        $costEntryId = $manufacturing->recordDirectCost($workspace->getKey(), $orderId, $owner, [
            'cost_type' => 'labor',
            'amount' => '5.0000',
            'currency' => $currency,
            'financial_account_id' => $financialAccount->getKey(),
            'category_id' => $expenseCategory->getKey(),
            'occurred_at' => now()->toIso8601String(),
            'idempotency_key' => 'mfg-cost-output-guard-cost-01',
        ]);
        $originalWip = DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_type', 'direct_cost')
            ->where('source_id', $costEntryId)
            ->firstOrFail();

        $manufacturing->recordOutput($workspace->getKey(), $orderId, $owner, [
            'quantity' => '1.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'mfg-cost-output-guard-output-01',
        ]);

        $ledgerCountBeforeReversal = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $outputWipEntry = DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->where('source_type', 'production_output')
            ->firstOrFail();
        $this->assertGreaterThan((int) $originalWip->id, (int) $outputWipEntry->id);

        try {
            $manufacturing->reverseWipEntry(
                $workspace->getKey(),
                $orderId,
                (int) $originalWip->id,
                $owner,
                [
                    'amount' => '5.0000',
                    'reason' => 'هزینه قبلاً در بهای محصول جذب شده است',
                    'idempotency_key' => 'mfg-cost-output-guard-reversal-01',
                ],
            );
            $this->fail('A direct cost already absorbed by a finished output must not be reversed independently.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('wip', $exception->errors());
        }

        $this->assertSame(0, DB::table('manufacturing_wip_reversals')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('original_wip_entry_id', $originalWip->id)
            ->count());
        $this->assertSame($ledgerCountBeforeReversal, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertDatabaseHas('manufacturing_production_orders', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $orderId,
            'produced_quantity' => '1.0000',
            'status' => 'in_progress',
        ]);
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->selectRaw("SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END) as balance")
            ->value('balance')));
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $finishedProductId,
            'quantity' => '1.0000',
            'average_unit_cost' => '7.0000',
            'valuation_currency' => $currency,
        ]);
    }

    public function test_wip_control_account_cannot_be_reassigned_while_open_wip_balance_remains(): void
    {
        [$owner, $tenant, $workspace] = $this->business('ثبات حساب کنترل WIP', true);

        $chartAccounts = collect(app(ChartOfAccounts::class)->ensure($workspace, $owner))
            ->keyBy('code');
        $currentWip = $chartAccounts->get('1300');
        $alternateAsset = $chartAccounts->get('1500');
        $this->assertNotNull($currentWip);
        $this->assertNotNull($alternateAsset);

        $manufacturing = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);
        $finishedProductId = $this->product($owner, $workspace->getKey(), 'WIP-MAP-GUARD-FINISHED');
        $rawMaterialId = $this->product($owner, $workspace->getKey(), 'WIP-MAP-GUARD-RAW');
        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'WIP-MAP-GUARD-WH',
            'name' => 'انبار کنترل نگاشت WIP',
        ]);

        $bomId = $manufacturing->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '0.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'mfg-wip-map-guard-bom-01',
        ]);
        $manufacturing->approveBom($workspace->getKey(), $owner, $bomId);

        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '2.0000',
            'unit_cost' => '2.0000',
            'currency' => $currency,
            'idempotency_key' => 'mfg-wip-map-guard-stock-01',
        ]);

        $orderId = $manufacturing->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '1.0000',
            'idempotency_key' => 'mfg-wip-map-guard-order-01',
        ]);
        $materialLine = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->firstOrFail();

        $manufacturing->reserveMaterials($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'mfg-wip-map-guard-reserve-01',
        ]);
        $manufacturing->transitionOrder($workspace->getKey(), $orderId, $owner, 'start', [
            'idempotency_key' => 'mfg-wip-map-guard-start-01',
        ]);
        $manufacturing->consumeMaterial($workspace->getKey(), $orderId, (int) $materialLine->id, $owner, [
            'quantity' => '1.0000',
            'scrap_quantity' => '0.0000',
            'idempotency_key' => 'mfg-wip-map-guard-issue-01',
        ]);

        $openWip = DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->selectRaw("SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END) as balance")
            ->value('balance');
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $openWip));

        try {
            app(ManufacturingLedgerAccountMappingService::class)->createRevision(
                $workspace->getKey(),
                $owner,
                [
                    'mapping_role' => 'work_in_progress_asset',
                    'chart_account_id' => (int) $alternateAsset->id,
                    'reason' => 'تغییر حساب کنترل با مانده باز WIP',
                    'idempotency_key' => 'mfg-wip-map-guard-revision-01',
                ],
            );
            $this->fail('The WIP control account must not change while any currency has an open WIP balance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('chart_account_id', $exception->errors());
        }

        $this->assertSame(
            (int) $currentWip->id,
            (int) DB::table('manufacturing_ledger_account_mappings')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('mapping_role', 'work_in_progress_asset')
                ->orderByDesc('revision')
                ->value('chart_account_id'),
        );
        $this->assertSame(1, DB::table('manufacturing_ledger_account_mappings')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('mapping_role', 'work_in_progress_asset')
            ->count());
    }

    public function test_order_scanner_resolves_only_reserved_stock_materials_for_the_selected_production_order(): void
    {
        [$owner, $tenant, $workspace] = $this->business('اسکن امن مواد سفارش تولید');
        $service = app(ManufacturingService::class);
        $operations = app(SharedOperationsService::class);

        $finishedProductId = $this->product($owner, $workspace->getKey(), 'SCAN-FINISHED-001');
        $rawMaterialId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'mfg-scan-material-0001',
            'name' => 'ماده اولیه اسکن',
            'type' => 'product',
            'unit' => 'عدد',
            'barcode' => '036000291452',
            'track_inventory' => true,
        ]);
        $unrelatedProductId = $this->product($owner, $workspace->getKey(), 'SCAN-UNRELATED-001');
        $lotSpecificLegacyCode = '(01)00036000291452(10)LOT-RAW-001(17)260101';
        DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $unrelatedProductId)
            ->update(['barcode' => $lotSpecificLegacyCode]);

        $rawProduct = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->firstOrFail();
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'MFG-SCAN-WH-01',
            'name' => 'انبار اسکن مواد تولید',
        ]);

        $bomId = $service->storeBom($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'output_quantity' => '1.0000',
            'yield_percent' => '100.0000',
            'allowed_scrap_percent' => '5.0000',
            'items' => [[
                'product_id' => $rawMaterialId,
                'unit_id' => (int) $rawProduct->unit_id,
                'quantity' => '1.0000',
                'scrap_percent' => '0.0000',
                'supply_mode' => 'stock',
            ]],
            'idempotency_key' => 'mfg-scan-bom-000001',
        ]);
        $service->approveBom($workspace->getKey(), $owner, $bomId);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $rawMaterialId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '20.0000',
            'unit_cost' => '2.0000',
            'currency' => 'IRR',
            'idempotency_key' => 'mfg-scan-stock-000001',
        ]);

        $orderId = $service->createProductionOrder($workspace->getKey(), $owner, [
            'product_id' => $finishedProductId,
            'bom_id' => $bomId,
            'warehouse_id' => $warehouseId,
            'planned_quantity' => '10.0000',
            'idempotency_key' => 'mfg-scan-order-000001',
        ]);
        $material = DB::table('manufacturing_production_order_materials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->firstOrFail();

        self::assertSame(
            'inactive',
            $service->resolveOrderMaterialScan(
                $workspace->getKey(),
                $orderId,
                $owner,
                '036000291452',
                'UPC-A',
            )['status'],
            'A draft order must not expose a consumable scan target.',
        );

        $service->reserveMaterials($workspace->getKey(), $orderId, $owner, [
            'idempotency_key' => 'mfg-scan-reserve-00001',
        ]);
        $service->transitionOrder($workspace->getKey(), $orderId, $owner, 'start', [
            'idempotency_key' => 'mfg-scan-start-000001',
        ]);

        $aliasId = $operations->addProductBarcode($workspace->getKey(), $rawMaterialId, $owner, [
            'value' => '5901234123457',
            'format' => 'EAN-13',
            'idempotency_key' => 'mfg-scan-alias-000001',
        ]);
        self::assertGreaterThan(0, $aliasId);

        $gs1Result = $service->resolveOrderMaterialScan(
            $workspace->getKey(),
            $orderId,
            $owner,
            $lotSpecificLegacyCode,
            'GS1-128',
        );
        self::assertSame('matched', $gs1Result['status']);
        self::assertSame((int) $material->id, $gs1Result['product']['id']);
        self::assertSame('gs1_gtin', $gs1Result['matched_by']);
        self::assertSame('LOT-RAW-001', $gs1Result['product']['gs1']['10']);
        self::assertSame('260101', $gs1Result['product']['gs1']['17']);

        try {
            $service->resolveOrderMaterialScan(
                $workspace->getKey(),
                $orderId,
                $owner,
                $lotSpecificLegacyCode.'(91)PRIVATE-ORG-DATA',
                'GS1-128',
            );
            self::fail('Private company GS1 AIs must be rejected before manufacturing resolver lookup.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }

        $movementCount = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $issueCount = DB::table('manufacturing_material_issues')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('production_order_id', $orderId)
            ->count();

        $legacyResult = $service->resolveOrderMaterialScan(
            $workspace->getKey(),
            $orderId,
            $owner,
            '036000291452',
            'UPC-A',
        );
        self::assertSame('matched', $legacyResult['status']);
        self::assertSame((int) $material->id, $legacyResult['product']['id']);
        self::assertSame($rawMaterialId, $legacyResult['product']['product_id']);

        $aliasResult = $service->resolveOrderMaterialScan(
            $workspace->getKey(),
            $orderId,
            $owner,
            '5901234123457',
            'EAN-13',
        );
        self::assertSame('matched', $aliasResult['status']);
        self::assertSame((int) $material->id, $aliasResult['product']['id']);

        $sku = (string) DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $rawMaterialId)
            ->value('sku');
        self::assertSame(
            'matched',
            $service->resolveOrderMaterialScan($workspace->getKey(), $orderId, $owner, $sku)['status'],
        );

        $unrelatedSku = (string) DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $unrelatedProductId)
            ->value('sku');
        self::assertSame(
            'unknown',
            $service->resolveOrderMaterialScan($workspace->getKey(), $orderId, $owner, $unrelatedSku)['status'],
        );
        self::assertSame(
            'unknown',
            $service->resolveOrderMaterialScan($workspace->getKey(), $orderId, $owner, 'NOT-ON-THIS-ORDER')['status'],
        );

        self::assertSame(
            $movementCount,
            DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'Resolving a scan must not create an inventory movement.',
        );
        self::assertSame(
            $issueCount,
            DB::table('manufacturing_material_issues')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('production_order_id', $orderId)
                ->count(),
            'Resolving a scan must not issue production materials.',
        );
    }

}

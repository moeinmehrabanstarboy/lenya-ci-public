<?php

namespace Tests\Feature\VerticalReports;

use App\Models\Plan;
use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OperationalReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_restaurant_gaming_and_hospitality_reports_read_real_branch_records(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای گزارش زنده چهارحوزه'],
            ['name' => 'سازمان گزارش زنده', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه گزارش',
            'code' => 'RPT-BR',
            'status' => 'active',
        ]);
        $tenantId = (int) $tenant->getKey();
        $workspaceId = (int) $workspace->getKey();
        $branchId = (int) $branch->getKey();
        $actorId = (int) $owner->getKey();
        $currency = (string) DB::table('organizations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->value('currency');
        $now = now();

        $diningAreaId = (int) DB::table('restaurant_dining_areas')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'name' => 'سالن گزارش',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $tableId = (int) DB::table('restaurant_dining_tables')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'area_id' => $diningAreaId,
            'table_number' => 'R-01',
            'capacity' => 4,
            'status' => 'occupied',
            'revision' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('restaurant_orders')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'table_id' => $tableId,
            'created_by' => $actorId,
            'channel' => 'dine_in',
            'status' => 'completed',
            'revision' => 1,
            'currency' => $currency,
            'idempotency_key' => 'report-restaurant-order-0001',
            'payload_hash' => hash('sha256', 'report-restaurant-order-0001'),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $stationId = (int) DB::table('gaming_stations')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'code' => 'RPT-PC-01',
            'name' => 'ایستگاه گزارش',
            'device_type' => 'pc',
            'capacity' => 1,
            'status' => 'available',
            'revision' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('gaming_sessions')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'station_id' => $stationId,
            'created_by' => $actorId,
            'status' => 'completed',
            'revision' => 2,
            'start_idempotency_key' => 'report-gaming-session-start-0001',
            'start_payload_hash' => hash('sha256', 'report-gaming-session-start-0001'),
            'end_idempotency_key' => 'report-gaming-session-end-0001',
            'end_payload_hash' => hash('sha256', 'report-gaming-session-end-0001'),
            'started_at' => $now->copy()->subHour(),
            'ended_at' => $now,
            'duration_seconds' => 3600,
            'created_at' => $now->copy()->subHour(),
            'updated_at' => $now,
        ]);

        $roomTypeId = (int) DB::table('hospitality_room_types')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'code' => 'RPT-STD',
            'name' => 'اتاق گزارش',
            'capacity' => 2,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $roomId = (int) DB::table('hospitality_rooms')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'room_type_id' => $roomTypeId,
            'room_number' => 'R-101',
            'operational_status' => 'ready',
            'revision' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $rateId = (int) DB::table('hospitality_room_rates')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'room_type_id' => $roomTypeId,
            'name' => 'نرخ گزارش',
            'nightly_rate' => '100.0000',
            'currency' => $currency,
            'valid_from' => $now->toDateString(),
            'minimum_nights' => 1,
            'max_occupancy' => 2,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('hospitality_reservations')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'room_type_id' => $roomTypeId,
            'room_id' => $roomId,
            'rate_id' => $rateId,
            'guest_name' => 'مهمان گزارش',
            'guest_count' => 1,
            'arrival_date' => $now->toDateString(),
            'departure_date' => $now->copy()->addDay()->toDateString(),
            'status' => 'confirmed',
            'revision' => 1,
            'nightly_rate_snapshot' => '100.0000',
            'minimum_nights_snapshot' => 1,
            'total_amount' => '100.0000',
            'currency' => $currency,
            'idempotency_key' => 'report-hospitality-reservation-0001',
            'payload_hash' => hash('sha256', 'report-hospitality-reservation-0001'),
            'created_by' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $session = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenantId]);

        $session->get(route('workspaces.restaurant.reports', [
            'workspace' => $workspaceId,
            'branch' => $branchId,
        ]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/restaurant/reports/index')
                ->where('workspace.id', $workspaceId)
                ->where('branch.id', $branchId)
                ->where('metrics.0.value', '1')
                ->where('metrics.1.value', '1')
                ->where('metrics.3.value', '1')
                ->where('financialTotals', [])
                ->where('canViewFinancials', true)
            );

        $session->get(route('workspaces.gaming.reports', [
            'workspace' => $workspaceId,
            'branch' => $branchId,
        ]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/gaming/reports/index')
                ->where('workspace.id', $workspaceId)
                ->where('branch.id', $branchId)
                ->where('metrics.0.value', '1')
                ->where('metrics.2.value', '1')
                ->where('metrics.3.value', '1 ساعت')
                ->where('financialTotals', [])
                ->where('canViewFinancials', true)
            );

        $session->get(route('workspaces.hospitality.reports', [
            'workspace' => $workspaceId,
            'branch' => $branchId,
        ]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/hospitality/reports/index')
                ->where('workspace.id', $workspaceId)
                ->where('branch.id', $branchId)
                ->where('metrics.0.value', '1')
                ->where('metrics.1.value', '0')
                ->where('financialTotals', [])
                ->where('canViewFinancials', true)
                ->where('breakdown.0.name', 'اتاق گزارش')
            );
    }

    public function test_store_report_reads_real_workspace_stock_instead_of_sample_data(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فروشگاه گزارش آزمایشی'],
            ['name' => 'سازمان گزارش آزمایشی', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);
        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'vertical-report-product-0001',
            'sku' => 'REPORT-001',
            'name' => 'کالای گزارش',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'REPORT-WH',
            'name' => 'انبار گزارش',
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '3.0000',
            'reason' => 'موجودی اولیه برای گزارش',
            'idempotency_key' => 'vertical-report-stock-0001',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.store.reports', ['workspace' => $workspace->getKey()]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/store/reports/index')
                ->where('workspace.id', $workspace->getKey())
                ->where('metrics.2.value', '1')
                ->where('metrics.2.label', 'اقلام دارای موجودی')
                ->where('canViewFinancials', true)
            );
    }
}

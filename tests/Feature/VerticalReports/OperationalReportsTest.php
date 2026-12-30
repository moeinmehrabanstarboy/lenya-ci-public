<?php

namespace Tests\Feature\VerticalReports;

use App\Models\Plan;
use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\BuildVerticalOperationalReport;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OperationalReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabled_account_cannot_read_vertical_operational_report_through_service(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Disabled vertical report'],
            ['name' => 'Disabled vertical report organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);
        DB::table('users')->where('id', $owner->getKey())->update(['disabled_at' => now()]);
        $this->assertNull($owner->disabled_at, 'The fixture intentionally retains a stale report User instance.');

        $this->expectException(AuthorizationException::class);

        app(BuildVerticalOperationalReport::class)->execute(
            'store',
            (int) $workspace->getKey(),
            null,
            $owner,
        );
    }

    public function test_inactive_tenant_member_cannot_read_vertical_report_with_stale_workspace_membership(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Inactive tenant vertical report'],
            ['name' => 'Inactive tenant vertical report organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);
        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $this->expectException(AuthorizationException::class);

        app(BuildVerticalOperationalReport::class)->execute(
            'store',
            (int) $workspace->getKey(),
            null,
            $owner,
        );
    }

    public function test_restaurant_gaming_and_hospitality_reports_read_real_branch_records(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        app(CurrentTenant::class)->set($tenant);

        // Each vertical is a separate business Workspace with its own profile.
        // A single Workspace cannot legitimately be a restaurant, gaming center
        // and hotel at the same time.
        $restaurantWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای گزارش رستوران', 'workspace_profile' => 'commercial.restaurant'],
            ['name' => 'سازمان گزارش رستوران', 'business_type' => 'restaurant'],
        );
        $gamingWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای گزارش گیم‌نت', 'workspace_profile' => 'commercial.gaming_center'],
            ['name' => 'سازمان گزارش گیم‌نت', 'business_type' => 'gaming_center'],
        );
        $hospitalityWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای گزارش هتل', 'workspace_profile' => 'commercial.hotel'],
            ['name' => 'سازمان گزارش هتل', 'business_type' => 'hotel'],
        );

        $restaurantBranch = app(CreateBranch::class)->execute($restaurantWorkspace, $owner, [
            'name' => 'شعبه رستوران',
            'code' => 'RPT-REST',
            'status' => 'active',
        ]);
        $gamingBranch = app(CreateBranch::class)->execute($gamingWorkspace, $owner, [
            'name' => 'شعبه گیم‌نت',
            'code' => 'RPT-GAME',
            'status' => 'active',
        ]);
        $hospitalityBranch = app(CreateBranch::class)->execute($hospitalityWorkspace, $owner, [
            'name' => 'شعبه هتل',
            'code' => 'RPT-HOTEL',
            'status' => 'active',
        ]);

        $tenantId = (int) $tenant->getKey();
        $actorId = (int) $owner->getKey();
        $restaurantWorkspaceId = (int) $restaurantWorkspace->getKey();
        $gamingWorkspaceId = (int) $gamingWorkspace->getKey();
        $hospitalityWorkspaceId = (int) $hospitalityWorkspace->getKey();
        $restaurantBranchId = (int) $restaurantBranch->getKey();
        $gamingBranchId = (int) $gamingBranch->getKey();
        $hospitalityBranchId = (int) $hospitalityBranch->getKey();
        $restaurantCurrency = (string) DB::table('organizations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $restaurantWorkspaceId)
            ->value('currency');
        $gamingCurrency = (string) DB::table('organizations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $gamingWorkspaceId)
            ->value('currency');
        $hospitalityCurrency = (string) DB::table('organizations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $hospitalityWorkspaceId)
            ->value('currency');
        $now = now();

        $diningAreaId = (int) DB::table('restaurant_dining_areas')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $restaurantWorkspaceId,
            'branch_id' => $restaurantBranchId,
            'name' => 'سالن گزارش',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $tableId = (int) DB::table('restaurant_dining_tables')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $restaurantWorkspaceId,
            'branch_id' => $restaurantBranchId,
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
            'workspace_id' => $restaurantWorkspaceId,
            'branch_id' => $restaurantBranchId,
            'table_id' => $tableId,
            'created_by' => $actorId,
            'channel' => 'dine_in',
            'status' => 'completed',
            'revision' => 1,
            'currency' => $restaurantCurrency,
            'idempotency_key' => 'report-restaurant-order-0001',
            'payload_hash' => hash('sha256', 'report-restaurant-order-0001'),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $stationId = (int) DB::table('gaming_stations')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $gamingWorkspaceId,
            'branch_id' => $gamingBranchId,
            'code' => 'RPT-PC-01',
            'name' => 'ایستگاه گزارش',
            'device_type' => 'pc',
            'capacity' => 1,
            'status' => 'available',
            'revision' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $latestGamingSessionId = (int) DB::table('gaming_sessions')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $gamingWorkspaceId,
            'branch_id' => $gamingBranchId,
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

        for ($index = 1; $index <= 5; $index++) {
            $key = 'report-gaming-session-extra-'.$index;
            DB::table('gaming_sessions')->insert([
                'tenant_id' => $tenantId,
                'workspace_id' => $gamingWorkspaceId,
                'branch_id' => $gamingBranchId,
                'station_id' => $stationId,
                'created_by' => $actorId,
                'status' => 'completed',
                'revision' => 2,
                'start_idempotency_key' => $key.'-start',
                'start_payload_hash' => hash('sha256', $key.'-start'),
                'end_idempotency_key' => $key.'-end',
                'end_payload_hash' => hash('sha256', $key.'-end'),
                'started_at' => $now->copy()->subHours($index + 1),
                'ended_at' => $now->copy()->subMinutes($index),
                'duration_seconds' => 600,
                'created_at' => $now->copy()->subHours($index + 1),
                'updated_at' => $now->copy()->subMinutes($index),
            ]);
        }

        DB::table('gaming_station_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $gamingWorkspaceId,
            'branch_id' => $gamingBranchId,
            'station_id' => $stationId,
            'actor_user_id' => $actorId,
            'from_status' => 'available',
            'to_status' => 'needs_review',
            'idempotency_key' => 'report-gaming-station-event-0001',
            'payload_hash' => hash('sha256', 'report-gaming-station-event-0001'),
            'reason' => 'بررسی دوره‌ای',
            'occurred_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('gaming_session_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $gamingWorkspaceId,
            'branch_id' => $gamingBranchId,
            'session_id' => $latestGamingSessionId,
            'actor_user_id' => $actorId,
            'from_status' => 'active',
            'to_status' => 'completed',
            'idempotency_key' => 'report-gaming-session-event-0001',
            'payload_hash' => hash('sha256', 'report-gaming-session-event-0001'),
            'reason' => 'اتمام نشست',
            'occurred_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $roomTypeId = (int) DB::table('hospitality_room_types')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $hospitalityWorkspaceId,
            'code' => 'RPT-STD',
            'name' => 'اتاق گزارش',
            'capacity' => 2,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $roomId = (int) DB::table('hospitality_rooms')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $hospitalityWorkspaceId,
            'branch_id' => $hospitalityBranchId,
            'room_type_id' => $roomTypeId,
            'room_number' => 'R-101',
            'operational_status' => 'ready',
            'revision' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $rateId = (int) DB::table('hospitality_room_rates')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $hospitalityWorkspaceId,
            'branch_id' => $hospitalityBranchId,
            'room_type_id' => $roomTypeId,
            'name' => 'نرخ گزارش',
            'nightly_rate' => '100.0000',
            'currency' => $hospitalityCurrency,
            'valid_from' => $now->toDateString(),
            'minimum_nights' => 1,
            'max_occupancy' => 2,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('hospitality_reservations')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $hospitalityWorkspaceId,
            'branch_id' => $hospitalityBranchId,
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
            'currency' => $hospitalityCurrency,
            'idempotency_key' => 'report-hospitality-reservation-0001',
            'payload_hash' => hash('sha256', 'report-hospitality-reservation-0001'),
            'created_by' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $session = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenantId]);

        $session->get(route('workspaces.restaurant.reports', [
            'workspace' => $restaurantWorkspaceId,
            'branch' => $restaurantBranchId,
        ]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/restaurant/reports/index')
                ->where('workspace.id', $restaurantWorkspaceId)
                ->where('branch.id', $restaurantBranchId)
                ->where('metrics.0.value', '1')
                ->where('metrics.1.value', '1')
                ->where('metrics.3.value', '1')
                ->where('financialTotals', [])
                ->where('canViewFinancials', true)
            );

        $session->get(route('workspaces.gaming.reports', [
            'workspace' => $gamingWorkspaceId,
            'branch' => $gamingBranchId,
        ]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/gaming/reports/index')
                ->where('workspace.id', $gamingWorkspaceId)
                ->where('branch.id', $gamingBranchId)
                ->where('metrics.0.value', '6')
                ->where('metrics.2.value', '1')
                ->where('metrics.3.value', '1 ساعت')
                ->where('financialTotals', [])
                ->where('canViewFinancials', true)
                ->where('filters.session_limit', '5')
                ->where('sessionHistoryCount', 6)
                ->has('gamingSessionHistory', 5)
                ->where('gamingSessionHistory.0.id', $latestGamingSessionId)
                ->where('gamingSessionHistory.0.stationName', 'ایستگاه گزارش')
                ->where('stationEvents.0.stationName', 'ایستگاه گزارش')
                ->where('sessionEvents.0.sessionId', $latestGamingSessionId)
            );

        $session->get(route('workspaces.gaming.reports', [
            'workspace' => $gamingWorkspaceId,
            'branch' => $gamingBranchId,
        ]).'?session_limit=all')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.session_limit', 'all')
                ->where('sessionHistoryCount', 6)
                ->has('gamingSessionHistory', 6)
                ->where('gamingSessionHistory.0.id', $latestGamingSessionId)
            );

        $session->get(route('workspaces.gaming.reports', [
            'workspace' => $gamingWorkspaceId,
            'branch' => $gamingBranchId,
        ]).'?session_limit=2')->assertSessionHasErrors(['session_limit']);

        $session->get(route('workspaces.hospitality.reports', [
            'workspace' => $hospitalityWorkspaceId,
            'branch' => $hospitalityBranchId,
        ]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/hospitality/reports/index')
                ->where('workspace.id', $hospitalityWorkspaceId)
                ->where('branch.id', $hospitalityBranchId)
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

<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\VerticalOperationsReadToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceRole;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Hospitality\HospitalityService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VerticalReportReadToolTest extends TestCase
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

    public function test_store_report_tool_reads_real_inventory_and_only_returns_the_safe_report_dto(): void
    {
        [$owner, , $workspace, $context] = $this->createBusinessContext();
        $operations = app(SharedOperationsService::class);

        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'ai-vertical-product-0001',
            'sku' => 'AI-REPORT-001',
            'name' => 'کالای واقعی گزارش',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'AI-REPORT-WH',
            'name' => 'انبار گزارش AI',
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '3.0000',
            'reason' => 'موجودی اولیه برای گزارش AI',
            'idempotency_key' => 'ai-vertical-stock-0001',
        ]);

        $result = app(ToolRegistry::class)->preview(
            'vertical.report.read',
            ['vertical' => 'store'],
            $context,
        );

        $this->assertSame('store', $result['vertical']);
        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame('اقلام دارای موجودی', $result['metrics'][2]['label']);
        $this->assertSame('1', $result['metrics'][2]['value']);
        $this->assertArrayNotHasKey('reportUrl', $result);
        $this->assertSame('فروش ناخالص ثبت‌شده؛ مبالغ برگشت از این شاخص کسر نشده‌اند.', $result['financial_note']);
        $this->assertSame('کالاهای پرفروش بر اساس تعداد', $result['breakdown_title']);
        $this->assertSame([], $result['breakdown']);
        $this->assertSame('', $result['details_title']);
        $this->assertSame([], $result['details']);
        $this->assertArrayNotHasKey('product_id', $result);
        $this->assertArrayNotHasKey('customer_name', $result);
    }

    public function test_hospitality_report_returns_per_currency_branch_scoped_financial_totals_only_to_finance_readers(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext('hotel');
        $branchA = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز گزارش هتل',
            'code' => 'HOTEL-REPORT-A',
            'status' => 'active',
        ]);
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خارج از گزارش هتل',
            'code' => 'HOTEL-REPORT-B',
            'status' => 'active',
        ]);

        $currencyAccounts = [];
        foreach ([
            ['branch' => $branchA, 'currency' => 'USD', 'name' => 'صندوق دلار شعبه الف'],
            ['branch' => $branchA, 'currency' => 'EUR', 'name' => 'صندوق یورو شعبه الف'],
            ['branch' => $branchB, 'currency' => 'EUR', 'name' => 'صندوق یورو شعبه ب'],
        ] as $accountData) {
            $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
                'name' => $accountData['name'],
                'type' => 'cash',
                'currency' => $accountData['currency'],
                'branch_id' => $accountData['branch']->getKey(),
            ]);
            $currencyAccounts[$accountData['branch']->getKey().':'.$accountData['currency']] = $account;
        }

        $roomTypeId = DB::table('hospitality_room_types')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'AI-REPORT-ROOM',
            'name' => 'نوع اتاق گزارش محرمانه',
            'description' => null,
            'capacity' => 2,
            'bed_configuration' => null,
            'amenities' => json_encode([], JSON_THROW_ON_ERROR),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $now = now();
        $today = today()->toDateString();
        $tomorrow = today()->addDay()->toDateString();
        $incomeCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'دریافت آزمایشی گزارش هتل',
        );
        $transactions = app(RecordFinancialTransaction::class);

        $seedReceipt = function (
            $branch,
            string $currency,
            string $depositAmount,
            string $paymentAmount,
            string $key,
        ) use (
            $tenant,
            $workspace,
            $owner,
            $roomTypeId,
            $currencyAccounts,
            $incomeCategory,
            $transactions,
            $now,
            $today,
            $tomorrow,
        ): int {
            $account = $currencyAccounts[$branch->getKey().':'.$currency];
            $roomId = DB::table('hospitality_rooms')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'room_type_id' => $roomTypeId,
                'room_number' => 'PRIVATE-'.$key,
                'floor' => '1',
                'operational_status' => 'ready',
                'revision' => 1,
                'internal_note' => 'PRIVATE_HOTEL_ROOM_NOTE',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $rateId = DB::table('hospitality_room_rates')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'room_type_id' => $roomTypeId,
                'name' => 'نرخ '.$currency.' '.$key,
                'nightly_rate' => '100.0000',
                'currency' => $currency,
                'valid_from' => $today,
                'valid_until' => $tomorrow,
                'minimum_nights' => 1,
                'max_occupancy' => 2,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $depositEntry = $depositAmount !== '0.0000'
                ? $transactions->execute($workspace, $owner, [
                    'type' => 'income',
                    'amount' => $depositAmount,
                    'currency' => $currency,
                    'branch_id' => $branch->getKey(),
                    'financial_account_id' => $account->getKey(),
                    'category_id' => $incomeCategory->getKey(),
                    'idempotency_key' => 'hotel-ai-deposit-'.$key.'-0001',
                    'occurred_at' => $now->toDateTimeString(),
                    'description' => 'PRIVATE_HOTEL_DEPOSIT_LEDGER',
                ])
                : null;
            $paymentEntry = $paymentAmount !== '0.0000'
                ? $transactions->execute($workspace, $owner, [
                    'type' => 'income',
                    'amount' => $paymentAmount,
                    'currency' => $currency,
                    'branch_id' => $branch->getKey(),
                    'financial_account_id' => $account->getKey(),
                    'category_id' => $incomeCategory->getKey(),
                    'idempotency_key' => 'hotel-ai-payment-'.$key.'-0001',
                    'occurred_at' => $now->toDateTimeString(),
                    'description' => 'PRIVATE_HOTEL_PAYMENT_LEDGER',
                ])
                : null;

            $reservationId = DB::table('hospitality_reservations')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'room_type_id' => $roomTypeId,
                'room_id' => $roomId,
                'rate_id' => $rateId,
                'guest_name' => 'PRIVATE_HOTEL_GUEST',
                'guest_email' => 'private.hotel.guest@example.test',
                'guest_phone' => '+490000000000',
                'guest_count' => 1,
                'arrival_date' => $today,
                'departure_date' => $tomorrow,
                'status' => 'confirmed',
                'revision' => 1,
                'nightly_rate_snapshot' => '100.0000',
                'minimum_nights_snapshot' => 1,
                'total_amount' => '100.0000',
                'currency' => $currency,
                'idempotency_key' => 'hotel-ai-reservation-'.$key.'-0001',
                'payload_hash' => hash('sha256', 'hotel-ai-reservation-'.$key),
                'created_by' => $owner->getKey(),
                'subtotal_amount' => '100.0000',
                'tax_rate' => '0.0000',
                'tax_amount' => '0.0000',
                'deposit_amount' => $depositAmount,
                'deposit_financial_account_id' => $depositEntry ? $account->getKey() : null,
                'deposit_ledger_entry_id' => $depositEntry?->getKey(),
                'penalty_amount' => '0.0000',
                'penalty_ledger_entry_id' => null,
                'deposit_refundable_amount' => $depositAmount,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($paymentEntry !== null) {
                $stayId = DB::table('hospitality_stays')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $branch->getKey(),
                    'reservation_id' => $reservationId,
                    'room_id' => $roomId,
                    'guest_name' => 'PRIVATE_HOTEL_GUEST',
                    'status' => 'active',
                    'revision' => 1,
                    'checked_in_at' => $now,
                    'checked_out_at' => null,
                    'check_in_idempotency_key' => 'hotel-ai-checkin-'.$key.'-0001',
                    'check_out_idempotency_key' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $folioId = DB::table('hospitality_folios')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $branch->getKey(),
                    'stay_id' => $stayId,
                    'status' => 'partial',
                    'currency' => $currency,
                    'total_amount' => '100.0000',
                    'subtotal_amount' => '100.0000',
                    'tax_amount' => '0.0000',
                    'paid_amount' => $paymentAmount,
                    'deposit_applied' => '0.0000',
                    'ledger_entry_id' => null,
                    'settled_at' => null,
                    'recognized_at' => null,
                    'recognition_ledger_entry_id' => null,
                    'settlement_idempotency_key' => null,
                    'settlement_payload_hash' => null,
                    'revision' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('hospitality_folio_payments')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $branch->getKey(),
                    'folio_id' => $folioId,
                    'payment_type' => 'payment',
                    'amount' => $paymentAmount,
                    'currency' => $currency,
                    'financial_account_id' => $account->getKey(),
                    'ledger_entry_id' => $paymentEntry->getKey(),
                    'idempotency_key' => 'hotel-ai-folio-payment-'.$key.'-0001',
                    'payload_hash' => hash('sha256', 'hotel-ai-folio-payment-'.$key),
                    'created_by' => $owner->getKey(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return (int) $reservationId;
        };

        $refundReservationId = $seedReceipt($branchA, 'USD', '40.0000', '0.0000', 'A-USD-DEPOSIT');
        $seedReceipt($branchA, 'USD', '0.0000', '20.0000', 'A-USD-PAYMENT');
        $seedReceipt($branchA, 'EUR', '10.0000', '5.0000', 'A-EUR');
        $seedReceipt($branchB, 'EUR', '900.0000', '400.0000', 'B-EUR');

        DB::table('hospitality_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branchA->getKey())
            ->where('id', $refundReservationId)
            ->update([
                'status' => 'cancelled',
                'deposit_refundable_amount' => '15.0000',
                'updated_at' => now(),
            ]);
        app(HospitalityService::class)->refundReservationDeposit(
            (int) $workspace->getKey(),
            (int) $branchA->getKey(),
            $refundReservationId,
            $owner,
            (int) $currencyAccounts[$branchA->getKey().':USD']->getKey(),
            'hotel-ai-refund-A-USD-0001',
        );

        $readProvider = app(VerticalOperationsReadToolProvider::class);
        $readContext = [
            ...$context,
            'conversation_scope' => 'workspace',
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
        ];
        $availableReadKeys = array_column($readProvider->definitions($readContext), 'key');
        $this->assertContains('hospitality.reports.read', $availableReadKeys);

        $ownerResult = $readProvider->preview(
            'hospitality.reports.read',
            [
                'from' => $today,
                'to' => $today,
                'branch_name' => 'شعبه مجاز گزارش هتل',
            ],
            $readContext,
        );

        $this->assertSame('hospitality', $ownerResult['module']);
        $this->assertTrue($ownerResult['financial_details_available']);
        $this->assertSame([
            [
                'currency' => 'EUR',
                'gross_amount' => '15.0000',
                'gross_count' => 2,
                'refund_amount' => '0.0000',
                'refund_count' => 0,
                'net_amount' => '15.0000',
            ],
            [
                'currency' => 'USD',
                'gross_amount' => '60.0000',
                'gross_count' => 2,
                'refund_amount' => '15.0000',
                'refund_count' => 1,
                'net_amount' => '45.0000',
            ],
        ], $ownerResult['financial_totals']);
        $ownerJson = json_encode($ownerResult, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'PRIVATE_HOTEL_GUEST',
            'private.hotel.guest@example.test',
            '+490000000000',
            'PRIVATE_HOTEL_ROOM_NOTE',
            'PRIVATE_HOTEL_DEPOSIT_LEDGER',
            'PRIVATE_HOTEL_PAYMENT_LEDGER',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $ownerJson);
        }

        $reader = User::factory()->create();
        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        WorkspaceRole::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'hotel-report-reader',
            'name' => 'مشاهده‌گر گزارش هتل بدون اطلاعات مالی',
            'permissions' => ['reports.view', 'operations.view', 'hospitality.view'],
            'created_by' => $owner->getKey(),
        ]);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'hotel-report-reader',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branchA->getKey(),
            'user_id' => $reader->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $readerContext = [
            ...$readContext,
            'user' => $reader,
        ];
        $readerAvailableKeys = array_column($readProvider->definitions($readerContext), 'key');
        $this->assertContains('hospitality.reports.read', $readerAvailableKeys);
        $readerResult = $readProvider->preview(
            'hospitality.reports.read',
            [
                'from' => $today,
                'to' => $today,
                'branch_name' => 'شعبه مجاز گزارش هتل',
            ],
            $readerContext,
        );

        $this->assertFalse($readerResult['financial_details_available']);
        $this->assertSame([], $readerResult['financial_totals']);
        $this->assertStringContainsString('finance.view', $readerResult['financial_note']);
        $this->assertStringNotContainsString('gross_amount', json_encode($readerResult, JSON_THROW_ON_ERROR));
    }

    public function test_hospitality_folio_summary_is_complete_branch_scoped_and_finance_gated(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext('hotel');
        $branchA = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز فولیو',
            'code' => 'HOTEL-FOLIO-A',
            'status' => 'active',
        ]);
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خارج از دسترس فولیو',
            'code' => 'HOTEL-FOLIO-B',
            'status' => 'active',
        ]);

        $roomTypeId = DB::table('hospitality_room_types')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'AI-FOLIO-ROOM',
            'name' => 'نوع اتاق خصوصی فولیو',
            'description' => null,
            'capacity' => 2,
            'bed_configuration' => null,
            'amenities' => json_encode([], JSON_THROW_ON_ERROR),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $seedFolio = function (
            $branch,
            string $key,
            string $currency,
            string $status,
            string $total,
            string $paid,
            string $depositApplied,
        ) use ($tenant, $workspace, $owner, $roomTypeId): void {
            $now = now();
            $today = today()->toDateString();
            $tomorrow = today()->addDay()->toDateString();
            $roomId = DB::table('hospitality_rooms')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'room_type_id' => $roomTypeId,
                'room_number' => 'PRIVATE-FOLIO-'.$key,
                'floor' => '1',
                'operational_status' => 'occupied',
                'revision' => 1,
                'internal_note' => 'PRIVATE_FOLIO_ROOM_NOTE',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $rateId = DB::table('hospitality_room_rates')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'room_type_id' => $roomTypeId,
                'name' => 'نرخ فولیو '.$key,
                'nightly_rate' => $total,
                'currency' => $currency,
                'valid_from' => $today,
                'valid_until' => $tomorrow,
                'minimum_nights' => 1,
                'max_occupancy' => 2,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $reservationId = DB::table('hospitality_reservations')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'room_type_id' => $roomTypeId,
                'room_id' => $roomId,
                'rate_id' => $rateId,
                'guest_name' => 'PRIVATE_FOLIO_GUEST_'.$key,
                'guest_email' => 'private.folio.'.$key.'@example.test',
                'guest_phone' => '+490000000000',
                'guest_count' => 1,
                'arrival_date' => $today,
                'departure_date' => $tomorrow,
                'status' => 'checked_in',
                'revision' => 1,
                'nightly_rate_snapshot' => $total,
                'minimum_nights_snapshot' => 1,
                'total_amount' => $total,
                'currency' => $currency,
                'idempotency_key' => 'ai-folio-reservation-'.$key.'-0001',
                'payload_hash' => hash('sha256', 'ai-folio-reservation-'.$key),
                'created_by' => $owner->getKey(),
                'subtotal_amount' => $total,
                'tax_rate' => '0.0000',
                'tax_amount' => '0.0000',
                'deposit_amount' => $depositApplied,
                'deposit_financial_account_id' => null,
                'deposit_ledger_entry_id' => null,
                'penalty_amount' => '0.0000',
                'penalty_ledger_entry_id' => null,
                'deposit_refundable_amount' => '0.0000',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $stayId = DB::table('hospitality_stays')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'reservation_id' => $reservationId,
                'room_id' => $roomId,
                'guest_name' => 'PRIVATE_FOLIO_GUEST_'.$key,
                'status' => 'active',
                'revision' => 1,
                'checked_in_at' => $now,
                'checked_in_by' => $owner->getKey(),
                'checked_out_at' => null,
                'checked_out_by' => null,
                'check_in_idempotency_key' => 'ai-folio-checkin-'.$key.'-0001',
                'check_out_idempotency_key' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('hospitality_folios')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'stay_id' => $stayId,
                'status' => $status,
                'currency' => $currency,
                'total_amount' => $total,
                'paid_amount' => $paid,
                'ledger_entry_id' => null,
                'settled_at' => $status === 'settled' ? $now : null,
                'settlement_idempotency_key' => null,
                'settlement_payload_hash' => null,
                'revision' => 1,
                'subtotal_amount' => $total,
                'tax_amount' => '0.0000',
                'deposit_applied' => $depositApplied,
                'recognized_at' => $status === 'settled' ? $now : null,
                'recognition_ledger_entry_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        };

        $seedFolio($branchA, 'A-USD-PARTIAL', 'USD', 'partial', '100.0000', '40.0000', '20.0000');
        $seedFolio($branchA, 'A-USD-SETTLED', 'USD', 'settled', '50.0000', '50.0000', '0.0000');
        $seedFolio($branchA, 'A-EUR-OPEN', 'EUR', 'open', '70.0000', '0.0000', '0.0000');
        $seedFolio($branchB, 'B-EUR-OUTSIDE', 'EUR', 'partial', '900.0000', '100.0000', '25.0000');

        $readProvider = app(VerticalOperationsReadToolProvider::class);
        $readContext = [
            ...$context,
            'conversation_scope' => 'workspace',
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
        ];
        $availableKeys = array_column($readProvider->definitions($readContext), 'key');
        $this->assertContains('hospitality.folios.summary.read', $availableKeys);

        $ownerResult = $readProvider->preview(
            'hospitality.folios.summary.read',
            ['branch_name' => 'شعبه مجاز فولیو'],
            $readContext,
        );

        $this->assertSame(3, $ownerResult['folio_count']);
        $this->assertSame([
            ['status' => 'open', 'count' => 1],
            ['status' => 'partial', 'count' => 1],
            ['status' => 'settled', 'count' => 1],
        ], $ownerResult['by_status']);
        $this->assertTrue($ownerResult['financial_details_available']);
        $this->assertSame([
            [
                'currency' => 'EUR',
                'folio_count' => 1,
                'billed_total' => '70.0000',
                'paid_total' => '0.0000',
                'deposit_applied_total' => '0.0000',
                'outstanding_total' => '70.0000',
            ],
            [
                'currency' => 'USD',
                'folio_count' => 2,
                'billed_total' => '150.0000',
                'paid_total' => '90.0000',
                'deposit_applied_total' => '20.0000',
                'outstanding_total' => '60.0000',
            ],
        ], $ownerResult['financial_totals_by_currency']);

        $ownerJson = json_encode($ownerResult, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'PRIVATE_FOLIO_GUEST',
            'private.folio.',
            '+490000000000',
            'PRIVATE-FOLIO-',
            'PRIVATE_FOLIO_ROOM_NOTE',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $ownerJson);
        }

        $reader = User::factory()->create();
        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        WorkspaceRole::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'hotel-folio-reader',
            'name' => 'مشاهده‌گر فولیو بدون اطلاعات مالی',
            'permissions' => ['hospitality.view'],
            'created_by' => $owner->getKey(),
        ]);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'hotel-folio-reader',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branchA->getKey(),
            'user_id' => $reader->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $readerContext = [...$readContext, 'user' => $reader];
        $readerKeys = array_column($readProvider->definitions($readerContext), 'key');
        $this->assertContains('hospitality.folios.summary.read', $readerKeys);

        $readerResult = $readProvider->preview(
            'hospitality.folios.summary.read',
            ['branch_name' => 'شعبه مجاز فولیو'],
            $readerContext,
        );

        $this->assertSame(3, $readerResult['folio_count']);
        $this->assertSame($ownerResult['by_status'], $readerResult['by_status']);
        $this->assertFalse($readerResult['financial_details_available']);
        $this->assertSame([], $readerResult['financial_totals_by_currency']);
        $this->assertStringContainsString('finance.view', $readerResult['financial_note']);
        $this->assertStringNotContainsString(
            'billed_total',
            json_encode($readerResult, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );
    }

    public function test_restaurant_report_returns_currency_separated_branch_scoped_settlements_only_to_finance_readers(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext('restaurant');
        app(CurrentTenant::class)->set($tenant);

        $branchA = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز گزارش رستوران',
            'code' => 'RESTAURANT-REPORT-A',
            'status' => 'active',
        ]);
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خارج از گزارش رستوران',
            'code' => 'RESTAURANT-REPORT-B',
            'status' => 'active',
        ]);

        $accounts = [];
        foreach ([
            ['branch' => $branchA, 'currency' => 'USD', 'name' => 'صندوق دلار رستوران الف'],
            ['branch' => $branchA, 'currency' => 'EUR', 'name' => 'صندوق یورو رستوران الف'],
            ['branch' => $branchB, 'currency' => 'USD', 'name' => 'صندوق دلار رستوران ب'],
        ] as $accountData) {
            $accounts[$accountData['branch']->getKey().':'.$accountData['currency']] = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
                'name' => $accountData['name'],
                'type' => 'cash',
                'currency' => $accountData['currency'],
                'branch_id' => $accountData['branch']->getKey(),
            ]);
        }
        $incomeCategory = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد تسویه رستوران',
        );

        $seedSettlement = function (
            $branch,
            string $key,
            string $currency,
            string $amount,
            $account,
        ) use ($tenant, $workspace, $owner, $incomeCategory): void {
            $now = now();
            $orderId = DB::table('restaurant_orders')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'table_id' => null,
                'created_by' => $owner->getKey(),
                'channel' => 'takeaway',
                'status' => 'completed',
                'revision' => 1,
                'currency' => $currency,
                'idempotency_key' => 'restaurant-report-order-'.$key,
                'payload_hash' => hash('sha256', 'restaurant-report-order-'.$key),
                'notes' => 'PRIVATE_RESTAURANT_ORDER_NOTE',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $ledgerEntry = app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
                'type' => 'income',
                'amount' => $amount,
                'currency' => $currency,
                'branch_id' => $branch->getKey(),
                'financial_account_id' => $account->getKey(),
                'category_id' => $incomeCategory->getKey(),
                'description' => 'PRIVATE_RESTAURANT_LEDGER_DESCRIPTION',
                'idempotency_key' => 'restaurant-report-settlement-'.$key,
                'occurred_at' => $now->toDateTimeString(),
            ]);

            DB::table('restaurant_order_settlements')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'order_id' => $orderId,
                'financial_account_id' => $account->getKey(),
                'category_id' => $incomeCategory->getKey(),
                'ledger_entry_id' => $ledgerEntry->getKey(),
                'amount' => $amount,
                'currency' => $currency,
                'idempotency_key' => 'restaurant-report-settlement-'.$key,
                'payload_hash' => hash('sha256', 'restaurant-report-settlement-'.$key),
                'created_by' => $owner->getKey(),
                'settled_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        };

        $seedSettlement($branchA, 'A-USD-01', 'USD', '120.5000', $accounts[$branchA->getKey().':USD']);
        $seedSettlement($branchA, 'A-EUR-01', 'EUR', '45.2500', $accounts[$branchA->getKey().':EUR']);
        $seedSettlement($branchB, 'B-USD-01', 'USD', '900.0000', $accounts[$branchB->getKey().':USD']);

        $readProvider = app(VerticalOperationsReadToolProvider::class);
        $readContext = [
            ...$context,
            'conversation_scope' => 'workspace',
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
        ];
        $availableReadKeys = array_column($readProvider->definitions($readContext), 'key');
        $this->assertContains('restaurant.reports.read', $availableReadKeys);

        $today = today()->toDateString();
        $ownerResult = $readProvider->preview(
            'restaurant.reports.read',
            [
                'from' => $today,
                'to' => $today,
                'branch_name' => 'شعبه مجاز گزارش رستوران',
            ],
            $readContext,
        );

        $this->assertSame('restaurant', $ownerResult['module']);
        $this->assertTrue($ownerResult['financial_details_available']);
        $this->assertSame([
            [
                'currency' => 'EUR',
                'settled_amount' => '45.2500',
                'settlement_count' => 1,
            ],
            [
                'currency' => 'USD',
                'settled_amount' => '120.5000',
                'settlement_count' => 1,
            ],
        ], $ownerResult['financial_totals']);
        $ownerJson = json_encode($ownerResult, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            '900.0000',
            'PRIVATE_RESTAURANT_ORDER_NOTE',
            'PRIVATE_RESTAURANT_LEDGER_DESCRIPTION',
            'restaurant-report-settlement',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $ownerJson);
        }

        $reader = User::factory()->create();
        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        WorkspaceRole::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'restaurant-report-reader',
            'name' => 'مشاهده‌گر گزارش رستوران بدون اطلاعات مالی',
            'permissions' => ['reports.view', 'restaurant.view'],
            'created_by' => $owner->getKey(),
        ]);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role' => 'restaurant-report-reader',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branchA->getKey(),
            'user_id' => $reader->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $readerContext = [...$readContext, 'user' => $reader];
        $readerKeys = array_column($readProvider->definitions($readerContext), 'key');
        $this->assertContains('restaurant.reports.read', $readerKeys);
        $readerResult = $readProvider->preview(
            'restaurant.reports.read',
            [
                'from' => $today,
                'to' => $today,
                'branch_name' => 'شعبه مجاز گزارش رستوران',
            ],
            $readerContext,
        );

        $this->assertFalse($readerResult['financial_details_available']);
        $this->assertSame([], $readerResult['financial_totals']);
        $this->assertStringNotContainsString('settled_amount', json_encode($readerResult, JSON_THROW_ON_ERROR));

        $this->expectException(AuthorizationException::class);
        $readProvider->preview(
            'restaurant.reports.read',
            [
                'from' => $today,
                'to' => $today,
                'branch_name' => 'شعبه خارج از گزارش رستوران',
            ],
            $readerContext,
        );
    }

    public function test_branch_required_vertical_report_rejects_missing_branch_id(): void
    {
        [, , , $context] = $this->createBusinessContext();

        $this->expectException(ValidationException::class);
        app(ToolRegistry::class)->preview(
            'vertical.report.read',
            ['vertical' => 'restaurant'],
            $context,
        );
    }

    public function test_vertical_report_accepts_the_maximum_ninety_three_calendar_days(): void
    {
        [, , , $context] = $this->createBusinessContext();

        $result = app(ToolRegistry::class)->preview(
            'vertical.report.read',
            [
                'vertical' => 'store',
                'from' => '2026-01-01',
                'to' => '2026-04-03',
            ],
            $context,
        );

        $this->assertSame('2026-01-01', $result['from']);
        $this->assertSame('2026-04-03', $result['to']);
    }

    public function test_vertical_report_rejects_ranges_longer_than_ninety_three_days(): void
    {
        [, , , $context] = $this->createBusinessContext();

        $this->expectException(ValidationException::class);
        app(ToolRegistry::class)->preview(
            'vertical.report.read',
            [
                'vertical' => 'store',
                'from' => '2026-01-01',
                'to' => '2026-04-04',
            ],
            $context,
        );
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace, 3: array<string, mixed>} */
    private function createBusinessContext(string $businessType = 'retail'): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $organization = [
            'name' => 'سازمان گزارش عمودی AI',
            'business_type' => $businessType,
            'currency' => 'USD',
        ];

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای گزارش عمودی AI'],
            $organization,
        );
        app(\App\Support\Tenancy\CurrentTenant::class)->set($tenant);
        app(\App\Services\Financial\ManageWorkspaceExchangeRates::class)->record(
            $workspace,
            $owner,
            [
                'quote_currency' => 'EUR',
                'rate' => '1.0800',
                'effective_on' => '2020-01-01',
                'source' => 'manual',
            ],
        );
        $this->workspaceContext->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'request_id' => 'vertical-report-owner-request',
            ],
        ];
    }
}

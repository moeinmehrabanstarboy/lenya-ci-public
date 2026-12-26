<?php

namespace Tests\Feature\Financial;

use App\Models\LedgerEntry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\ChequeManagementService;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ChequeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_register_a_scoped_cheque_book_and_view_the_cheque_register(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace();

        $bookId = app(ChequeManagementService::class)->createBook(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $account->id,
                'branch_id' => $branch->id,
                'bank_name' => 'بانک آزمایشی',
                'account_reference' => 'ACCT-TEST-01',
                'series' => 'الف',
                'first_number' => 100,
                'last_number' => 109,
            ],
        );

        $this->assertDatabaseHas('financial_cheque_books', [
            'id' => $bookId,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branch->id,
            'financial_account_id' => $account->id,
            'next_number' => 100,
            'status' => 'active',
        ]);

        $this->actingAs($owner)
            ->get(route('workspaces.cheques.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/cheques/index')
                ->where('workspace.id', $workspace->id)
                ->where('canManage', true)
                ->has('books', 1)
                ->where('books.0.id', $bookId)
                ->where('books.0.financial_account_id', $account->id)
            );
    }

    public function test_cheque_book_cannot_reference_another_workspaces_branch(): void
    {
        [$owner, $tenant, $workspace, , $account] = $this->createChequeWorkspace('فضای چک اول');
        [, , , $foreignBranch] = $this->createChequeWorkspace('فضای چک دوم');
        app(CurrentTenant::class)->set($tenant);

        try {
            app(ChequeManagementService::class)->createBook(
                (int) $workspace->getKey(),
                $owner,
                [
                    'financial_account_id' => $account->id,
                    'branch_id' => $foreignBranch->id,
                    'bank_name' => 'بانک آزمایشی',
                    'account_reference' => 'ACCT-FOREIGN',
                    'first_number' => 1,
                    'last_number' => 10,
                ],
            );

            $this->fail('A cheque book must not reference another Workspace branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch_id', $exception->errors());
        }

        $this->assertDatabaseCount('financial_cheque_books', 0);
    }

    public function test_incoming_cheque_partially_settles_receivable_once_through_the_ledger(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace();
        DB::table('organizations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->update(['currency' => 'USD', 'currency_precision' => 2, 'rounding_mode' => 'half_up']);
        $operations = app(SharedOperationsService::class);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری چک آزمایشی',
            'type' => 'customer',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'cheque-test-product-0001',
            'sku' => 'CHQ-SVC-001',
            'name' => 'خدمت آزمایشی چک',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'CHQ-WH',
            'name' => 'انبار خدمات چک',
            'branch_id' => $branch->id,
        ]);
        $orderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'cheque-test-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '10.0000',
            ]],
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'دریافت چک آزمایشی',
        );
        // Leave an open balance so cheque settlement proves partial invoice collection.
        $operations->postSale($workspace->getKey(), $orderId, $owner, [
            'payment_amount' => '2.0000',
            'financial_account_id' => $account->id,
            'category_id' => $category->id,
        ]);

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('sale_order_id', $orderId)
            ->firstOrFail();
        $this->assertSame('2.0000', Decimal::add('0.0000', (string) $receivable->received_amount));
        $ledgerCountBeforeCheque = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->count();

        $chequeId = app(ChequeManagementService::class)->register(
            $workspace->getKey(),
            $owner,
            [
                'direction' => 'incoming',
                'financial_account_id' => $account->id,
                'branch_id' => $branch->id,
                'cheque_number' => 'IN-CHQ-0001',
                'bank_name' => 'بانک آزمایشی',
                'party_name' => 'مشتری چک آزمایشی',
                'amount' => '3.0000',
                'currency' => 'USD',
                'due_date' => now()->addDays(3)->toDateString(),
                'receivable_id' => $receivable->id,
                'idempotency_key' => 'cheque-test-incoming-0001',
            ],
        );

        $transferId = app(ChequeManagementService::class)->transferHolder(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'دارنده بعدی چک',
            'HOLDER-0001',
            'endorsement',
            'ظهرنویسی آزمایشی',
        );
        $this->assertDatabaseHas('financial_cheque_transfers', [
            'id' => $transferId,
            'cheque_id' => $chequeId,
            'transfer_type' => 'endorsement',
            'to_holder_name' => 'دارنده بعدی چک',
        ]);
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'current_holder_name' => 'دارنده بعدی چک',
            'current_holder_reference' => 'HOLDER-0001',
        ]);
        $this->assertDatabaseHas('financial_cheque_events', [
            'cheque_id' => $chequeId,
            'event_key' => 'endorsed',
            'from_status' => 'registered',
            'to_status' => 'registered',
        ]);
        try {
            DB::table('financial_cheque_transfers')
                ->where('id', $transferId)
                ->update(['note' => 'tampered']);
            $this->fail('Cheque endorsement history must be immutable.');
        } catch (QueryException) {
            $this->assertDatabaseHas('financial_cheque_transfers', [
                'id' => $transferId,
                'note' => 'ظهرنویسی آزمایشی',
            ]);
        }

        app(ChequeManagementService::class)->transition(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'deposited',
        );
        $paymentId = app(ChequeManagementService::class)->settle(
            $workspace->getKey(),
            $chequeId,
            $owner,
            app(FinancialDocumentService::class),
        );

        $this->assertDatabaseHas('financial_receivable_payments', [
            'id' => $paymentId,
            'receivable_id' => $receivable->id,
            'amount' => '3.0000',
            'currency' => 'USD',
        ]);
        $this->assertDatabaseHas('financial_receivables', [
            'id' => $receivable->id,
            'received_amount' => '5.0000',
            'status' => 'partially_paid',
        ]);
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'status' => 'cleared',
        ]);
        $this->assertSame($ledgerCountBeforeCheque + 1, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->count());

        try {
            app(ChequeManagementService::class)->settle(
                $workspace->getKey(),
                $chequeId,
                $owner,
                app(FinancialDocumentService::class),
            );
            $this->fail('A cleared cheque must not create another payment.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cheque', $exception->errors());
        }

        $this->assertSame('5.0000', Decimal::add('0.0000', (string) DB::table('financial_receivables')->where('id', $receivable->id)->value('received_amount')));
        $this->assertSame($ledgerCountBeforeCheque + 1, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->count());

        $reversalReason = 'برگشت آزمایشی تسویه چک';
        $reversalId = app(ChequeManagementService::class)->reverseSettlement(
            $workspace->getKey(),
            $chequeId,
            $owner,
            $reversalReason,
        );

        $this->assertGreaterThan(0, $reversalId);
        $this->assertDatabaseHas('financial_receivable_payments', [
            'id' => $paymentId,
            'reversed_by' => $owner->getKey(),
            'reversal_reason' => $reversalReason,
        ]);
        $this->assertDatabaseHas('financial_cheque_settlement_reversals', [
            'id' => $reversalId,
            'cheque_id' => $chequeId,
            'payment_id' => $paymentId,
            'reason' => $reversalReason,
            'created_by' => $owner->getKey(),
        ]);
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'status' => 'returned',
            'settlement_revision' => 1,
        ]);
        $this->assertSame(
            '2.0000',
            Decimal::add(
                '0.0000',
                (string) DB::table('financial_receivables')
                    ->where('id', $receivable->id)
                    ->value('received_amount'),
            ),
        );

    }

    public function test_cheque_event_history_is_append_only(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace();

        $bookId = app(ChequeManagementService::class)->createBook(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $account->id,
                'branch_id' => $branch->id,
                'bank_name' => 'بانک آزمایشی',
                'account_reference' => 'ACCT-TEST-02',
                'first_number' => 10,
                'last_number' => 19,
            ],
        );

        DB::table('financial_cheques')->insert([
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branch->id,
            'cheque_book_id' => null,
            'financial_account_id' => $account->id,
            'payable_id' => null,
            'receivable_id' => null,
            'direction' => 'incoming',
            'cheque_number' => 'IN-100',
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'مشتری آزمایشی',
            'amount' => '100.0000',
            'currency' => 'USD',
            'exchange_rate' => '1.0000',
            'issue_date' => null,
            'due_date' => now()->toDateString(),
            'status' => 'registered',
            'reference' => null,
            'note' => null,
            'idempotency_key' => 'cheque-event-test-100',
            'payload_hash' => hash('sha256', 'cheque-event-test-100'),
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $chequeId = (int) DB::table('financial_cheques')->where('cheque_number', 'IN-100')->value('id');

        DB::table('financial_cheque_events')->insert([
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'cheque_id' => $chequeId,
            'from_status' => null,
            'to_status' => 'registered',
            'event_key' => 'registered',
            'note' => null,
            'actor_user_id' => $owner->id,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            DB::table('financial_cheque_events')->where('cheque_id', $chequeId)->update(['note' => 'tampered']);
            $this->fail('Cheque event history must not be mutable.');
        } catch (QueryException) {
            $this->assertDatabaseHas('financial_cheque_events', [
                'cheque_id' => $chequeId,
                'event_key' => 'registered',
                'note' => null,
            ]);
        }

        try {
            DB::table('financial_cheque_events')->where('cheque_id', $chequeId)->delete();
            $this->fail('Cheque event history must not be deletable.');
        } catch (QueryException) {
            $this->assertDatabaseCount('financial_cheque_events', 1);
        }

        $this->assertDatabaseHas('financial_cheque_books', ['id' => $bookId]);
    }

    public function test_branch_manager_cannot_read_or_change_a_cheque_from_another_branch(): void
    {
        [$owner, $tenant, $workspace, $branchA] = $this->createChequeWorkspace('فضای محدودیت شعبه');
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم',
            'code' => 'CHQ2',
            'is_main' => false,
        ]);
        $manager = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $manager->id,
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'user_id' => $manager->id,
            'role' => 'manager',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branchA->id,
            'user_id' => $manager->id,
            'role' => 'branch_manager',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب شعبه دوم',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branchB->id,
        ]);
        DB::table('financial_cheques')->insert([
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branchB->id,
            'cheque_book_id' => null,
            'financial_account_id' => $otherAccount->id,
            'payable_id' => null,
            'receivable_id' => null,
            'direction' => 'incoming',
            'cheque_number' => 'IN-BRANCH-B',
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'مشتری شعبه دوم',
            'amount' => '10.0000',
            'currency' => 'USD',
            'exchange_rate' => '1.0000',
            'issue_date' => null,
            'due_date' => now()->toDateString(),
            'status' => 'registered',
            'reference' => null,
            'note' => null,
            'idempotency_key' => 'cheque-branch-b-test',
            'payload_hash' => hash('sha256', 'cheque-branch-b-test'),
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $chequeId = (int) DB::table('financial_cheques')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('cheque_number', 'IN-BRANCH-B')
            ->value('id');

        app(CurrentTenant::class)->set($tenant);

        $this->actingAs($manager)
            ->get(route('workspaces.cheques.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/cheques/index')
                ->has('cheques', 0)
                ->where('canManage', true)
            );

        $this->actingAs($manager)
            ->get(route('workspaces.cheques.aging', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/cheques/aging')
                ->has('buckets', 0)
                ->has('weightedMaturities', 0)
            );

        try {
            app(ChequeManagementService::class)->transition(
                (int) $workspace->getKey(),
                $chequeId,
                $manager,
                'deposited',
            );
            $this->fail('A branch manager must not change another branch cheque.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('financial_cheques', [
                'id' => $chequeId,
                'status' => 'registered',
            ]);
        }
    }

    public function test_aging_report_groups_open_cheques_by_direction_currency_and_due_bucket(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createChequeWorkspace('گزارش سررسید چک');

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->value('timezone');
        $asOf = Carbon::now($timezone)->startOfDay();
        $base = [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branch->id,
            'cheque_book_id' => null,
            'financial_account_id' => DB::table('financial_accounts')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->value('id'),
            'payable_id' => null,
            'receivable_id' => null,
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'طرف حساب گزارش',
            'exchange_rate' => null,
            'issue_date' => $asOf->copy()->subDays(10)->toDateString(),
            'reference' => null,
            'note' => null,
            'payload_hash' => hash('sha256', 'aging-report-test'),
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        foreach ([
            ['direction' => 'incoming', 'cheque_number' => 'AGING-IRR-1', 'amount' => '125.0000', 'currency' => 'IRR', 'due_date' => $asOf->copy()->subDays(9)->toDateString(), 'status' => 'registered', 'idempotency_key' => 'aging-report-incoming-0001'],
            ['direction' => 'incoming', 'cheque_number' => 'AGING-USD-1', 'amount' => '50.0000', 'currency' => 'USD', 'due_date' => $asOf->copy()->addDays(3)->toDateString(), 'status' => 'deposited', 'idempotency_key' => 'aging-report-incoming-0002'],
            ['direction' => 'incoming', 'cheque_number' => 'AGING-USD-3', 'amount' => '50.0000', 'currency' => 'USD', 'due_date' => $asOf->copy()->addDays(4)->toDateString(), 'status' => 'deposited', 'idempotency_key' => 'aging-report-incoming-0003'],
            ['direction' => 'outgoing', 'cheque_number' => 'AGING-USD-2', 'amount' => '75.0000', 'currency' => 'USD', 'due_date' => $asOf->copy()->addDays(20)->toDateString(), 'status' => 'issued', 'idempotency_key' => 'aging-report-outgoing-0001'],
            ['direction' => 'incoming', 'cheque_number' => 'AGING-RETURNED', 'amount' => '20.0000', 'currency' => 'IRR', 'due_date' => now()->subDays(2)->toDateString(), 'status' => 'returned', 'idempotency_key' => 'aging-report-returned-0001'],
            ['direction' => 'incoming', 'cheque_number' => 'AGING-CLEARED', 'amount' => '999.0000', 'currency' => 'IRR', 'due_date' => now()->subDays(2)->toDateString(), 'status' => 'cleared', 'idempotency_key' => 'aging-report-cleared-0001'],
        ] as $row) {
            DB::table('financial_cheques')->insert(array_merge($base, $row));
        }

        $this->actingAs($owner)
            ->get(route('workspaces.cheques.aging', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/cheques/aging')
                ->where('workspace.id', $workspace->id)
                ->has('buckets', 4)
                ->where('buckets.0.count', 1)
                ->where('dayCountBasis', 'calendar_days')
                ->where('roundingPolicy', 'half_up_to_whole_day')
                ->has('weightedMaturities', 3)
                ->where('weightedMaturities.0.direction', 'incoming')
                ->where('weightedMaturities.0.currency', 'IRR')
                ->where('weightedMaturities.0.weightedDayOffset', -9)
                ->where('weightedMaturities.1.direction', 'incoming')
                ->where('weightedMaturities.1.currency', 'USD')
                ->where('weightedMaturities.1.count', 2)
                ->where('weightedMaturities.1.amount', '100.0000')
                ->where('weightedMaturities.1.weightedDayOffset', 4)
                ->where('weightedMaturities.1.weightedDate', $asOf->copy()->addDays(4)->toDateString())
                ->where('weightedMaturities.2.direction', 'outgoing')
                ->where('weightedMaturities.2.weightedDayOffset', 20)
            );
    }

    public function test_aging_report_uses_the_organization_timezone_for_weighted_maturity(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-01 12:00:00', 'UTC'));

        try {
            [$owner, $tenant, $workspace, $branch] = $this->createChequeWorkspace('گزارش منطقه زمانی');

            DB::table('organizations')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->update(['timezone' => 'Pacific/Kiritimati']);

            $accountId = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->value('id');

            DB::table('financial_cheques')->insert([
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'branch_id' => $branch->id,
                'cheque_book_id' => null,
                'financial_account_id' => $accountId,
                'payable_id' => null,
                'receivable_id' => null,
                'direction' => 'incoming',
                'cheque_number' => 'AGING-TZ-001',
                'bank_name' => 'بانک آزمایشی',
                'party_name' => 'طرف حساب منطقه زمانی',
                'amount' => '100.0000',
                'currency' => 'USD',
                'exchange_rate' => null,
                'issue_date' => '2026-01-01',
                'due_date' => '2026-01-03',
                'status' => 'registered',
                'reference' => null,
                'note' => null,
                'idempotency_key' => 'aging-timezone-0001',
                'payload_hash' => hash('sha256', 'aging-timezone-0001'),
                'created_by' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->actingAs($owner)
                ->get(route('workspaces.cheques.aging', $workspace))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('asOf', '2026-01-02')
                    ->has('weightedMaturities', 1)
                    ->where('weightedMaturities.0.weightedDayOffset', 1)
                    ->where('weightedMaturities.0.weightedDate', '2026-01-03')
                );
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_cheque_manager_without_compensation_access_cannot_view_or_attach_salary_payables(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace('محرمانگی پرداختنی حقوق');
        app(CurrentTenant::class)->set($tenant);

        $bookId = app(ChequeManagementService::class)->createBook(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $account->getKey(),
                'branch_id' => $branch->getKey(),
                'bank_name' => 'بانک آزمایشی',
                'account_reference' => 'PAYROLL-CHEQUE-SEC',
                'series' => 'SEC',
                'first_number' => 700,
                'last_number' => 710,
            ],
        );

        $employeeId = (int) DB::table('payroll_employees')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'cost_center_id' => null,
            'employee_code' => 'PAYROLL-PRIVATE-SEC',
            'full_name' => 'پرسنل آزمایشی محرمانه',
            'national_id' => null,
            'national_id_fingerprint' => null,
            'mobile_phone' => null,
            'work_email' => null,
            'birth_date' => null,
            'hired_at' => '2026-01-01',
            'terminated_at' => null,
            'employment_status' => 'active',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $contractId = (int) DB::table('payroll_contracts')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'employee_id' => $employeeId,
            'branch_id' => $branch->getKey(),
            'cost_center_id' => null,
            'contract_number' => 'PAYROLL-PRIVATE-CONT-001',
            'employment_type' => 'full_time',
            'job_title' => 'کارمند آزمایشی',
            'department_name' => null,
            'starts_on' => '2026-01-01',
            'ends_on' => null,
            'pay_frequency' => 'monthly',
            'base_salary' => '500.0000',
            'currency' => 'USD',
            'weekly_working_hours' => 44,
            'status' => 'active',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $periodId = (int) DB::table('payroll_periods')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'period_code' => 'PAYROLL-PRIVATE-PERIOD',
            'title' => 'دوره آزمایشی محرمانه',
            'starts_on' => '2026-03-01',
            'ends_on' => '2026-03-31',
            'payable_on' => '2026-04-05',
            'pay_frequency' => 'monthly',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $runId = (int) DB::table('payroll_runs')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'period_id' => $periodId,
            'tax_rule_set_id' => null,
            'insurance_rule_set_id' => null,
            'branch_id' => $branch->getKey(),
            'run_scope_key' => 'branch:'.$branch->getKey().':USD',
            'revision' => 1,
            'status' => 'calculated',
            'currency' => 'USD',
            'employee_count' => 1,
            'gross_total' => '500.0000',
            'deduction_total' => '0.0000',
            'tax_total' => '0.0000',
            'employee_insurance_total' => '0.0000',
            'employer_insurance_total' => '0.0000',
            'net_total' => '500.0000',
            'journal_entry_id' => null,
            'calculation_hash' => hash('sha256', 'payroll-private-run'),
            'idempotency_key' => 'payroll-private-run-001',
            'idempotency_hash' => hash('sha256', 'payroll-private-run-001'),
            'generated_by' => $owner->getKey(),
            'approved_by' => null,
            'approved_at' => null,
            'locked_by' => null,
            'locked_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $slipId = (int) DB::table('payroll_slips')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'run_id' => $runId,
            'employee_id' => $employeeId,
            'contract_id' => $contractId,
            'branch_id' => $branch->getKey(),
            'cost_center_id' => null,
            'currency' => 'USD',
            'gross_amount' => '500.0000',
            'deduction_amount' => '0.0000',
            'tax_amount' => '0.0000',
            'employee_insurance_amount' => '0.0000',
            'employer_insurance_amount' => '0.0000',
            'net_amount' => '500.0000',
            'status' => 'draft',
            'issued_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $salaryPayableId = (int) DB::table('financial_payables')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'supplier_party_id' => null,
            'purchase_order_id' => null,
            'purchase_receipt_id' => null,
            'payroll_slip_id' => $slipId,
            'journal_entry_id' => null,
            'document_number' => 'PAYROLL-PRIVATE-001',
            'issue_date' => '2026-03-01',
            'due_date' => '2026-03-31',
            'currency' => 'USD',
            'exchange_rate' => null,
            'total_amount' => '500.0000',
            'base_total' => '500.0000',
            'paid_amount' => '0.0000',
            'status' => 'open',
            'idempotency_key' => 'payroll-private-cheque-001',
            'payload_hash' => hash('sha256', 'payroll-private-cheque-001'),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $salaryChequeId = (int) DB::table('financial_cheques')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'cheque_book_id' => $bookId,
            'financial_account_id' => $account->getKey(),
            'payable_id' => $salaryPayableId,
            'receivable_id' => null,
            'direction' => 'outgoing',
            'cheque_number' => 'PAYROLL-PRIVATE-CHEQUE-700',
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'پرداخت‌کننده حقوق',
            'amount' => '500.0000',
            'currency' => 'USD',
            'exchange_rate' => '1.0000',
            'issue_date' => '2026-03-01',
            'due_date' => '2026-03-31',
            'status' => 'registered',
            'reference' => null,
            'note' => null,
            'idempotency_key' => 'payroll-private-cheque-insert-001',
            'payload_hash' => hash('sha256', 'payroll-private-cheque-insert-001'),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $operator = User::factory()->create();
        $tenant->users()->attach($operator->getKey(), ['role' => 'member']);
        $roleKey = (string) Str::uuid();

        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'مدیر چک بدون مشاهده حقوق',
            'permissions' => json_encode([
                'finance.view',
                'finance.manage',
                'cheques.view',
                'cheques.manage',
                'reports.view',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $operator->getKey(),
            'role' => $roleKey,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $operator->getKey(),
            'role' => 'branch_manager',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(ChequeManagementService::class);
        $pageData = $service->pageData((int) $workspace->getKey(), $operator);

        $this->assertTrue($pageData['canManage']);
        $this->assertSame([], $pageData['allocatablePayables']);
        $this->assertSame([], $pageData['cheques']);
        $analytics = app(FinancialDocumentService::class)->analytics((int) $workspace->getKey(), $operator);
        $analyticsJson = json_encode($analytics, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('PAYROLL-PRIVATE-001', $analyticsJson);
        $this->assertStringNotContainsString('PAYROLL-PRIVATE-CHEQUE-700', $analyticsJson);

        try {
            $service->printData((int) $workspace->getKey(), $salaryChequeId, $operator);
            $this->fail('A cheque linked to a salary payable must not be printable without compensation visibility.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('financial_cheques', [
                'id' => $salaryChequeId,
                'payable_id' => $salaryPayableId,
            ]);
        }

        DB::table('financial_cheque_books')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $bookId)
            ->update(['next_number' => 701]);

        try {
            $service->register((int) $workspace->getKey(), $operator, [
                'direction' => 'outgoing',
                'cheque_book_id' => $bookId,
                'financial_account_id' => $account->getKey(),
                'cheque_number' => '701',
                'bank_name' => 'بانک آزمایشی',
                'party_name' => 'پرداخت‌کننده',
                'amount' => '100.00',
                'currency' => 'USD',
                'exchange_rate' => '1.0000',
                'issue_date' => '2026-03-01',
                'due_date' => '2026-03-15',
                'payable_id' => $salaryPayableId,
                'receivable_id' => null,
                'idempotency_key' => 'payroll-private-outgoing-001',
            ]);

            $this->fail('A cheque manager without payroll compensation access must not attach a salary payable by ID.');
        } catch (AuthorizationException $exception) {
            $this->assertStringContainsString('جبران خدمات', $exception->getMessage());
        }

        $this->assertDatabaseMissing('financial_cheques', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'cheque_number' => '701',
        ]);
    }

    public function test_single_incoming_cheque_supports_a_third_bank_currency_and_reconciliation(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createChequeWorkspace('چک تک‌سندی چندارزی');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $bankAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب دریافت ین',
            'type' => 'bank',
            'currency' => 'JPY',
            'branch_id' => $branch->getKey(),
        ]);
        $operations = app(SharedOperationsService::class);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری چک یورویی',
            'type' => 'customer',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'third-cheque-product-0001',
            'sku' => 'THIRD-CHQ-001',
            'name' => 'خدمت یورویی',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'THIRD-CHQ-WH',
            'name' => 'انبار چک یورویی',
            'branch_id' => $branch->getKey(),
        ]);
        $saleId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'EUR',
            'idempotency_key' => 'third-cheque-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleId, $owner, [
            'exchange_rate' => '1.1000',
        ]);

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();

        $chequeId = app(ChequeManagementService::class)->register(
            $workspace->getKey(),
            $owner,
            [
                'direction' => 'incoming',
                'financial_account_id' => $bankAccount->getKey(),
                'branch_id' => $branch->getKey(),
                'cheque_number' => 'IN-THIRD-CURRENCY-0001',
                'bank_name' => 'بانک ین',
                'party_name' => 'مشتری چک یورویی',
                'amount' => '4.0000',
                'currency' => 'EUR',
                'exchange_rate' => '1.1000',
                'due_date' => now()->addDays(3)->toDateString(),
                'receivable_id' => (int) $receivable->id,
                'idempotency_key' => 'third-cheque-register-0001',
            ],
        );

        app(ChequeManagementService::class)->transition(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'deposited',
        );

        try {
            app(ChequeManagementService::class)->settle(
                $workspace->getKey(),
                $chequeId,
                $owner,
                app(FinancialDocumentService::class),
            );
            $this->fail('A third-currency cheque settlement must require its account-side amount and exchange rate.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('account_amount', $exception->errors());
        }

        $paymentId = app(ChequeManagementService::class)->settle(
            $workspace->getKey(),
            $chequeId,
            $owner,
            app(FinancialDocumentService::class),
            [
                'account_amount' => '440',
                'account_exchange_rate' => '0.0100',
            ],
        );
        $payment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();

        $this->assertSame('EUR', $payment->currency);
        $this->assertSame('JPY', $payment->account_currency);
        $this->assertSame('440.0000', Decimal::add('0', (string) $payment->account_amount));
        $this->assertSame('4.4000', Decimal::add('0', (string) $payment->base_amount));
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $payment->journal_entry_id,
            'currency' => 'USD',
            'amount' => '4.4000',
        ]);

        $analytics = app(FinancialDocumentService::class)->analytics(
            (int) $workspace->getKey(),
            $owner,
        );
        $bankBalance = collect($analytics['bankBalances'])->firstWhere('accountId', $bankAccount->getKey());
        $this->assertNotNull($bankBalance);
        $this->assertSame('JPY', $bankBalance['currency']);
        $this->assertSame('440.0000', $bankBalance['balance']);

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $bankDate = now($timezone)->toDateString();
        $bankCsv = implode("\n", [
            'date,amount,currency,description,reference',
            $bankDate.',440,JPY,دریافت چک,IN-THIRD-CURRENCY-0001',
        ]);
        $bankImport = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('third-currency-cheque-bank.csv', $bankCsv),
            (int) $bankAccount->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $bankImport['importId'])
            ->value('id');

        $bankPage = app(FinancialDocumentService::class)->bankPageData(
            (int) $workspace->getKey(),
            $owner,
        );
        $bankRow = collect($bankPage['transactions']->items())->firstWhere('id', $bankTransactionId);
        $this->assertNotNull($bankRow);
        $this->assertTrue($bankRow['chequeMatchable']);

        app(FinancialDocumentService::class)->matchBankTransactionToCheque(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
        );
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'matched',
            'matched_ledger_entry_id' => $payment->journal_entry_id,
        ]);
    }

    public function test_outgoing_cheque_supports_a_third_bank_currency_and_reconciliation(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createChequeWorkspace('چک پرداختی چندارزی');
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $bankAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب پرداخت ین',
            'type' => 'bank',
            'currency' => 'JPY',
            'branch_id' => $branch->getKey(),
        ]);
        $cheques = app(ChequeManagementService::class);
        $bookId = $cheques->createBook($workspace->getKey(), $owner, [
            'financial_account_id' => $bankAccount->getKey(),
            'branch_id' => $branch->getKey(),
            'bank_name' => 'بانک ین',
            'account_reference' => 'JPY-0042',
            'series' => 'FX',
            'first_number' => 700,
            'last_number' => 709,
        ]);

        $operations = app(SharedOperationsService::class);
        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده چک چندارزی',
            'type' => 'supplier',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'outgoing-third-cheque-product-0001',
            'sku' => 'OUT-THIRD-CHQ-001',
            'name' => 'خدمت خریداری‌شده',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'OUT-THIRD-CHQ-WH',
            'name' => 'انبار خرید چک',
            'branch_id' => $branch->getKey(),
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'EUR',
            'idempotency_key' => 'outgoing-third-cheque-purchase-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $purchaseItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'outgoing-third-cheque-receipt-0001',
            'items' => [[
                'order_item_id' => $purchaseItemId,
                'quantity' => '1.0000',
            ]],
        ]);

        $payableId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');
        $this->assertGreaterThan(0, $payableId);

        $documents = app(FinancialDocumentService::class);
        $documents->postPayable($workspace->getKey(), $payableId, $owner, [
            'exchange_rate' => '1.1000',
        ]);

        $chequeId = $cheques->register($workspace->getKey(), $owner, [
            'direction' => 'outgoing',
            'cheque_book_id' => $bookId,
            'financial_account_id' => $bankAccount->getKey(),
            'branch_id' => $branch->getKey(),
            'cheque_number' => '700',
            'bank_name' => 'بانک ین',
            'party_name' => 'تأمین‌کننده چک چندارزی',
            'amount' => '4.0000',
            'currency' => 'EUR',
            'exchange_rate' => '1.1000',
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(3)->toDateString(),
            'payable_id' => $payableId,
            'idempotency_key' => 'outgoing-third-cheque-register-0001',
        ]);
        $cheques->transition($workspace->getKey(), $chequeId, $owner, 'issued');

        try {
            $cheques->settle(
                $workspace->getKey(),
                $chequeId,
                $owner,
                $documents,
            );
            $this->fail('A third-currency outgoing cheque must require its account-side amount and exchange rate.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('account_amount', $exception->errors());
        }

        $paymentId = $cheques->settle(
            $workspace->getKey(),
            $chequeId,
            $owner,
            $documents,
            [
                'account_amount' => '550',
                'account_exchange_rate' => '0.0080',
            ],
        );
        $payment = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $paymentId)
            ->firstOrFail();

        $this->assertSame('EUR', $payment->currency);
        $this->assertSame('JPY', $payment->account_currency);
        $this->assertSame('550.0000', Decimal::add('0', (string) $payment->account_amount));
        $this->assertSame('4.4000', Decimal::add('0', (string) $payment->base_amount));
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'direction' => 'outgoing',
            'status' => 'cleared',
            'currency' => 'EUR',
        ]);
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $payment->journal_entry_id,
            'currency' => 'USD',
            'amount' => '4.4000',
        ]);

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $bankDate = now($timezone)->toDateString();
        $bankCsv = implode("\n", [
            'date,amount,currency,description,reference',
            $bankDate.',-550,JPY,پرداخت چک,700',
        ]);
        $bankImport = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('third-currency-outgoing-cheque.csv', $bankCsv),
            (int) $bankAccount->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $bankImport['importId'])
            ->value('id');

        $bankPage = $documents->bankPageData((int) $workspace->getKey(), $owner);
        $bankRow = collect($bankPage['transactions']->items())->firstWhere('id', $bankTransactionId);
        $this->assertNotNull($bankRow);
        $this->assertTrue($bankRow['chequeMatchable']);

        $documents->matchBankTransactionToCheque(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
        );
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'matched',
            'matched_ledger_entry_id' => $payment->journal_entry_id,
        ]);

        $analytics = $documents->analytics((int) $workspace->getKey(), $owner);
        $bankBalance = collect($analytics['bankBalances'])->firstWhere('accountId', $bankAccount->getKey());
        $this->assertNotNull($bankBalance);
        $this->assertSame('JPY', $bankBalance['currency']);
        $this->assertSame('-550.0000', $bankBalance['balance']);

        $cheques->reverseSettlement(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'برگشت آزمایشی چک چندارزی خروجی',
        );

        $reversedAnalytics = $documents->analytics((int) $workspace->getKey(), $owner);
        $reversedBankBalance = collect($reversedAnalytics['bankBalances'])
            ->firstWhere('accountId', $bankAccount->getKey());
        $this->assertNotNull($reversedBankBalance);
        $this->assertSame('JPY', $reversedBankBalance['currency']);
        $this->assertSame('0.0000', $reversedBankBalance['balance']);
    }

    public function test_multi_document_cheque_settlement_reverses_each_allocation_atomically(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace('تسویه چندسندی چک');
        DB::table('organizations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->update(['currency' => 'USD', 'currency_precision' => 2, 'rounding_mode' => 'half_up']);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب چندسندی ین',
            'type' => 'bank',
            'currency' => 'JPY',
            'branch_id' => $branch->id,
        ]);

        $operations = app(SharedOperationsService::class);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری چندسندی',
            'type' => 'customer',
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'cheque-multi-product-0001',
            'sku' => 'CHQ-MULTI-001',
            'name' => 'خدمت چندسندی',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'CHQ-MULTI-WH',
            'name' => 'انبار چندسندی',
            'branch_id' => $branch->id,
        ]);

        $receivableIds = [];
        foreach ([10, 5] as $index => $amount) {
            $orderId = $operations->createSale($workspace->getKey(), $owner, [
                'party_id' => $partyId,
                'warehouse_id' => $warehouseId,
                'currency' => 'USD',
                'idempotency_key' => 'cheque-multi-sale-000'.($index + 1),
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '1.0000',
                    'unit_price' => number_format((float) $amount, 4, '.', ''),
                ]],
            ]);
            $operations->postSale($workspace->getKey(), $orderId, $owner, []);

            $receivableIds[] = (int) DB::table('financial_receivables')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->where('sale_order_id', $orderId)
                ->value('id');
        }

        $this->assertCount(2, $receivableIds);
        $this->assertNotSame($receivableIds[0], $receivableIds[1]);

        $chequeId = app(ChequeManagementService::class)->register(
            $workspace->getKey(),
            $owner,
            [
                'direction' => 'incoming',
                'financial_account_id' => $account->id,
                'branch_id' => $branch->id,
                'cheque_number' => 'IN-MULTI-CHQ-0001',
                'bank_name' => 'بانک آزمایشی',
                'party_name' => 'مشتری چندسندی',
                'amount' => '8.0000',
                'currency' => 'USD',
                'due_date' => now()->addDays(3)->toDateString(),
                'receivable_id' => $receivableIds[0],
                'idempotency_key' => 'cheque-multi-incoming-0001',
            ],
        );

        app(ChequeManagementService::class)->transition(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'deposited',
        );

        $settledAllocationCount = app(ChequeManagementService::class)->settleWithAllocations(
            $workspace->getKey(),
            $chequeId,
            $owner,
            [
                [
                    'document_id' => $receivableIds[0],
                    'amount' => '5.0000',
                    'account_amount' => '500',
                    'account_exchange_rate' => '0.0100',
                ],
                [
                    'document_id' => $receivableIds[1],
                    'amount' => '3.0000',
                    'account_amount' => '300',
                    'account_exchange_rate' => '0.0100',
                ],
            ],
            app(FinancialDocumentService::class),
        );

        $this->assertSame(2, $settledAllocationCount);
        $this->assertDatabaseCount('financial_cheque_settlement_allocations', 2);
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'status' => 'cleared',
            'settlement_revision' => 1,
        ]);
        $this->assertSame('5.0000', Decimal::add('0.0000', (string) DB::table('financial_receivables')->where('id', $receivableIds[0])->value('received_amount')));
        $this->assertSame('3.0000', Decimal::add('0.0000', (string) DB::table('financial_receivables')->where('id', $receivableIds[1])->value('received_amount')));

        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->value('timezone');
        $bankDate = now($timezone)->toDateString();
        $bankCsv = implode("\n", [
            'date,amount,currency,description,reference',
            $bankDate.',800.0000,JPY,دریافت چک چندسندی,IN-MULTI-CHQ-0001',
        ]);
        $bankImport = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('multi-cheque-reconciliation.csv', $bankCsv),
            (int) $account->id,
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('import_id', $bankImport['importId'])
            ->value('id');

        app(FinancialDocumentService::class)->matchBankTransactionToCheque(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
        );

        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'matched',
            'matched_ledger_entry_id' => null,
        ]);
        $this->assertDatabaseHas('financial_bank_cheque_reconciliations', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'bank_transaction_id' => $bankTransactionId,
            'cheque_id' => $chequeId,
            'settlement_sequence' => 1,
            'allocation_count' => 2,
            'amount' => '800.0000',
            'currency' => 'JPY',
        ]);
        $this->assertDatabaseCount('financial_bank_cheque_reconciliation_items', 2);
        $reconciliationId = (int) DB::table('financial_bank_cheque_reconciliations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('bank_transaction_id', $bankTransactionId)
            ->value('id');
        $bankAllocationAmounts = DB::table('financial_bank_cheque_reconciliation_items')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('reconciliation_id', $reconciliationId)
            ->orderBy('id')
            ->pluck('amount')
            ->map(static fn ($amount): string => Decimal::add('0', (string) $amount))
            ->all();
        $this->assertSame(['500.0000', '300.0000'], $bankAllocationAmounts);

        $bankPage = app(FinancialDocumentService::class)->bankPageData(
            (int) $workspace->getKey(),
            $owner,
        );
        $bankRow = collect($bankPage['transactions']->items())->firstWhere('id', $bankTransactionId);
        $this->assertNotNull($bankRow);
        $this->assertTrue($bankRow['chequeMatchable']);

        $firstAllocation = DB::table('financial_cheque_settlement_allocations')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('cheque_id', $chequeId)
            ->where('settlement_sequence', 1)
            ->orderBy('id')
            ->firstOrFail();
        $firstPayment = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('id', $firstAllocation->payment_id)
            ->firstOrFail();
        $paymentEntry = LedgerEntry::query()
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->whereKey((int) $firstPayment->journal_entry_id)
            ->firstOrFail();

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $paymentEntry,
                $owner,
                'تلاش برای برگشت عمومی پرداخت تسویه چک',
            );
            $this->fail('A cheque-settled payment must only be reversed through its cheque settlement workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'reversal_of_id' => $paymentEntry->getKey(),
        ]);

        $reversalId = app(ChequeManagementService::class)->reverseSettlement(
            $workspace->getKey(),
            $chequeId,
            $owner,
            'برگشت آزمایشی تسویه چندسندی چک',
        );

        $this->assertGreaterThan(0, $reversalId);
        $this->assertDatabaseCount('financial_cheque_settlement_reversals', 2);
        $this->assertDatabaseHas('financial_cheques', [
            'id' => $chequeId,
            'status' => 'returned',
            'settlement_revision' => 1,
        ]);
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) DB::table('financial_receivables')->where('id', $receivableIds[0])->value('received_amount')));
        $this->assertSame('0.0000', Decimal::add('0.0000', (string) DB::table('financial_receivables')->where('id', $receivableIds[1])->value('received_amount')));
        $this->assertSame(2, DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->whereNotNull('reversed_at')
            ->count());
        $this->assertSame(2, DB::table('financial_cheque_settlement_reversals')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('cheque_id', $chequeId)
            ->where('settlement_sequence', 1)
            ->count());

        // Reconciliation is a historical record: reversing a later cheque
        // settlement must not erase or mutate the original bank statement match.
        $this->assertDatabaseCount('financial_bank_cheque_reconciliations', 1);
        $this->assertDatabaseCount('financial_bank_cheque_reconciliation_items', 2);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'matched',
            'matched_ledger_entry_id' => null,
        ]);
        $this->assertSame(2, DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->id)
            ->where('workspace_id', $workspace->id)
            ->where('reversed_by', $owner->getKey())
            ->where('reversal_reason', 'برگشت آزمایشی تسویه چندسندی چک')
            ->count());

    }

    public function test_bank_csv_preserves_identical_statement_rows_and_deduplicates_reuploads(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace('ورود تکراری تراکنش بانکی');

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            '2026-12-01,-12.50,USD,Bank fee,REF-IMPORT-001',
            '2026-12-01,-12.50,USD,Bank fee,REF-IMPORT-001',
        ]);

        $firstFile = UploadedFile::fake()->createWithContent('bank-statement.csv', $csv);
        $service = app(FinancialDocumentService::class);
        $firstImport = $service->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            $firstFile,
            (int) $account->getKey(),
        );

        $this->assertSame(2, $firstImport['rows']);
        $this->assertSame(2, $firstImport['imported']);
        $this->assertSame(0, $firstImport['duplicates']);
        $this->assertDatabaseCount('financial_bank_transactions', 2);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'financial_account_id' => $account->getKey(),
            'transaction_date' => '2026-12-01',
            'amount' => '-12.5000',
            'currency' => 'USD',
            'external_reference' => 'REF-IMPORT-001',
            'status' => 'unmatched',
        ]);

        $secondFile = UploadedFile::fake()->createWithContent('bank-statement-retry.csv', $csv);
        $secondImport = $service->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            $secondFile,
            (int) $account->getKey(),
        );

        $this->assertSame(2, $secondImport['rows']);
        $this->assertSame(0, $secondImport['imported']);
        $this->assertSame(2, $secondImport['duplicates']);
        $this->assertDatabaseCount('financial_bank_transactions', 2);
        $this->assertDatabaseCount('financial_bank_imports', 2);
    }

    public function test_cheque_reminder_command_notifies_once_and_keeps_workspace_owner_inbox_private(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-06 09:00:00', 'UTC'));

        try {
            [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace('یادآوری سررسید چک');
            app(CurrentTenant::class)->set($tenant);
            DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->update(['currency' => 'USD', 'currency_precision' => 2, 'rounding_mode' => 'half_up']);

            $operations = app(SharedOperationsService::class);
            $partyId = $operations->storeParty($workspace->getKey(), $owner, [
                'name' => 'مشتری یادآوری',
                'type' => 'customer',
            ]);
            $productId = $operations->storeProduct($workspace->getKey(), $owner, [
                'idempotency_key' => 'cheque-reminder-product-001',
                'sku' => 'CHQ-REMIND-001',
                'name' => 'خدمت یادآوری',
                'type' => 'service',
                'unit' => 'عدد',
                'track_inventory' => false,
            ]);
            $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
                'code' => 'CHQ-REMIND-WH',
                'name' => 'انبار یادآوری',
                'branch_id' => $branch->getKey(),
            ]);
            $orderId = $operations->createSale($workspace->getKey(), $owner, [
                'party_id' => $partyId,
                'warehouse_id' => $warehouseId,
                'currency' => 'USD',
                'idempotency_key' => 'cheque-reminder-sale-0001',
                'items' => [[
                    'product_id' => $productId,
                    'quantity' => '1.0000',
                    'unit_price' => '10.0000',
                ]],
            ]);
            $operations->postSale($workspace->getKey(), $orderId, $owner, []);
            $receivableId = (int) DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('sale_order_id', $orderId)
                ->value('id');

            $cheques = app(ChequeManagementService::class);
            $chequeId = $cheques->register($workspace->getKey(), $owner, [
                'direction' => 'incoming',
                'financial_account_id' => $account->getKey(),
                'branch_id' => $branch->getKey(),
                'cheque_number' => 'IN-REMINDER-0001',
                'bank_name' => 'بانک آزمایشی',
                'party_name' => 'مشتری یادآوری',
                'amount' => '10.0000',
                'currency' => 'USD',
                'due_date' => '2026-12-10',
                'receivable_id' => $receivableId,
                'idempotency_key' => 'cheque-reminder-incoming-0001',
            ]);

            $timezone = (string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('timezone');
            $remindOn = Carbon::now($timezone)->toDateString();
            $reminderId = $cheques->createReminder(
                (int) $workspace->getKey(),
                $chequeId,
                $owner,
                $remindOn,
                'یادآوری آزمون',
            );

            $branchManager = User::factory()->create();
            $unassignedManager = User::factory()->create();

            foreach ([$branchManager, $unassignedManager] as $member) {
                DB::table('tenant_user')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'user_id' => $member->getKey(),
                    'role' => 'member',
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
            }

            DB::table('branch_memberships')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'user_id' => $branchManager->getKey(),
                'role' => 'branch_manager',
                'status' => 'active',
                'is_default' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->assertSame(0, Artisan::call('cheques:deliver-reminders', ['--limit' => 100]));
            $this->assertSame(0, Artisan::call('cheques:deliver-reminders', ['--limit' => 100]));

            $this->assertDatabaseHas('financial_cheque_reminders', [
                'id' => $reminderId,
                'status' => 'pending',
            ]);
            $this->assertNotNull(DB::table('financial_cheque_reminders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reminderId)
                ->value('notified_at'));
            $this->assertDatabaseCount('financial_cheque_reminder_inbox', 2);
            $this->assertDatabaseHas('financial_cheque_reminder_inbox', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'reminder_id' => $reminderId,
                'recipient_user_id' => $owner->getKey(),
            ]);
            $this->assertDatabaseHas('financial_cheque_reminder_inbox', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'reminder_id' => $reminderId,
                'recipient_user_id' => $branchManager->getKey(),
            ]);
            $this->assertDatabaseMissing('financial_cheque_reminder_inbox', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'reminder_id' => $reminderId,
                'recipient_user_id' => $unassignedManager->getKey(),
            ]);
            $this->assertSame(1, DB::table('financial_cheque_reminder_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('reminder_id', $reminderId)
                ->where('event_key', 'notified')
                ->count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_adjusted_maturity_uses_following_working_day_and_workspace_holiday_override(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-20 12:00:00', 'UTC'));

        try {
            [$owner, $tenant, $workspace, $branch, $account] = $this->createChequeWorkspace('تقویم تعدیل سررسید');

            DB::table('organizations')
                ->where('tenant_id', $tenant->id)
                ->where('workspace_id', $workspace->id)
                ->update(['timezone' => 'Asia/Tehran']);

            $service = app(ChequeManagementService::class);
            $service->saveWorkingDays((int) $workspace->getKey(), $owner, [1, 2, 3, 4, 5]);
            $overrideId = $service->saveCalendarOverride(
                (int) $workspace->getKey(),
                $owner,
                [
                    'calendar_date' => '2026-03-23',
                    'is_working_day' => false,
                    'label' => 'تعطیلی سازمانی',
                ],
            );

            DB::table('financial_cheques')->insert([
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'branch_id' => $branch->id,
                'cheque_book_id' => null,
                'financial_account_id' => $account->id,
                'payable_id' => null,
                'receivable_id' => null,
                'direction' => 'incoming',
                'cheque_number' => 'MATURITY-FOLLOWING-001',
                'bank_name' => 'بانک آزمایشی',
                'party_name' => 'طرف حساب تقویم',
                'amount' => '125.0000',
                'currency' => 'USD',
                'exchange_rate' => null,
                'issue_date' => '2026-03-01',
                'due_date' => '2026-03-21',
                'status' => 'registered',
                'reference' => null,
                'note' => null,
                'idempotency_key' => 'maturity-following-001',
                'payload_hash' => hash('sha256', 'maturity-following-001'),
                'created_by' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $report = $service->agingData((int) $workspace->getKey(), $owner);
            $adjusted = $report['adjustedMaturities'];

            $this->assertSame('2026-03-20', $report['asOf']);
            $this->assertSame('Asia/Tehran', $report['workspace']['timezone']);
            $this->assertSame('following_working_day', $adjusted['shiftPolicy']);
            $this->assertFalse($adjusted['truncated']);
            $this->assertSame(1, $adjusted['totalOpenCheques']);
            $this->assertSame(1, $adjusted['includedCheques']);
            $this->assertCount(1, $adjusted['rows']);
            $this->assertSame([
                'direction' => 'incoming',
                'currency' => 'USD',
                'adjustedDueDate' => '2026-03-24',
                'businessDayOffset' => 1,
                'count' => 1,
                'amount' => '125.0000',
                'shiftedCount' => 1,
                'maxCalendarShiftDays' => 3,
            ], $adjusted['rows'][0]);
            $this->assertDatabaseHas('financial_working_calendar_overrides', [
                'id' => $overrideId,
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
                'calendar_date' => '2026-03-23',
                'is_working_day' => false,
                'is_active' => true,
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    private function createChequeWorkspace(string $name = 'فضای چک'): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->id]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' سازمان', 'business_type' => 'retail'],
        );
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی',
            'code' => 'CHQ',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی چک',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->id,
        ]);

        return [$owner, $tenant, $workspace, $branch, $account];
    }
}

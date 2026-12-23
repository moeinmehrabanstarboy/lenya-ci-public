<?php

namespace Tests\Feature\DataExchange;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\DataExchange\DataExportService;
use App\Services\DataExchange\ExportAdapterRegistry;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class FinancialChequesExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_cheque_register_export_obeys_branch_filters_and_excludes_payroll_linked_instruments(): void
    {
        Bus::fake();
        [$owner, $tenant, $workspace, $branch, $account] = $this->business();

        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم چک',
            'code' => 'CHQ-02',
            'is_main' => false,
        ]);

        $this->insertCheque($tenant, $workspace, $branch, $account, [
            'cheque_number' => 'IN-1001',
            'direction' => 'incoming',
            'status' => 'registered',
            'amount' => '125.0000',
            'currency' => 'USD',
            'reference' => 'CUSTOMER-REF-01',
        ]);
        $this->insertCheque($tenant, $workspace, $otherBranch, $account, [
            'cheque_number' => 'IN-2001',
            'direction' => 'incoming',
            'status' => 'deposited',
            'amount' => '75.0000',
            'currency' => 'USD',
        ]);

        $payrollPayableId = $this->createPayrollPayable(
            $tenant,
            $workspace,
            $branch,
            $owner,
        );
        $this->insertCheque($tenant, $workspace, $branch, $account, [
            'cheque_number' => 'OUT-PAYROLL-01',
            'direction' => 'outgoing',
            'status' => 'issued',
            'payable_id' => $payrollPayableId,
            'amount' => '900.0000',
            'currency' => 'USD',
            'reference' => 'SALARY-REF',
        ]);

        $allocationOnlyChequeId = $this->insertCheque($tenant, $workspace, $branch, $account, [
            'cheque_number' => 'OUT-PAYROLL-ALLOC',
            'direction' => 'outgoing',
            'status' => 'issued',
            'payable_id' => null,
            'amount' => '900.0000',
            'currency' => 'USD',
            'reference' => 'ALLOC-SALARY-REF',
        ]);

        $journalEntryId = (int) DB::table('ledger_entries')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'type' => 'expense',
            'amount' => '900.0000',
            'currency' => 'USD',
            'description' => 'پرداخت حقوق آزمایشی',
            'occurred_at' => now(),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $paymentId = (int) DB::table('financial_payable_payments')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'payable_id' => $payrollPayableId,
            'financial_account_id' => $account->getKey(),
            'journal_entry_id' => $journalEntryId,
            'amount' => '900.0000',
            'base_amount' => '900.0000',
            'currency' => 'USD',
            'idempotency_key' => 'cheque-export-payroll-payment-01',
            'payload_hash' => hash('sha256', 'cheque-export-payroll-payment-01'),
            'note' => null,
            'created_by' => $owner->getKey(),
            'paid_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('financial_cheque_settlement_allocations')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'cheque_id' => $allocationOnlyChequeId,
            'settlement_sequence' => 1,
            'direction' => 'outgoing',
            'document_type' => 'payable',
            'payable_id' => $payrollPayableId,
            'receivable_id' => null,
            'payment_id' => $paymentId,
            'journal_entry_id' => $journalEntryId,
            'amount' => '900.0000',
            'currency' => 'USD',
            'created_by' => $owner->getKey(),
            'settled_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $catalog = app(DataExportService::class)->resourceCatalog();
        $this->assertArrayHasKey('financial_cheques', $catalog);
        $this->assertSame('cheques.view', $catalog['financial_cheques']['permission']);

        $adapter = app(ExportAdapterRegistry::class)->get('financial_cheques');
        $workspaceRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            null,
        ));

        $this->assertCount(2, $workspaceRows);
        $this->assertSame(['IN-1001', 'IN-2001'], array_column($workspaceRows, 'cheque_number'));
        $this->assertNotContains('OUT-PAYROLL-01', array_column($workspaceRows, 'cheque_number'));
        $this->assertNotContains('OUT-PAYROLL-ALLOC', array_column($workspaceRows, 'cheque_number'));
        $this->assertArrayNotHasKey('payable_id', $workspaceRows[0]);
        $this->assertArrayNotHasKey('note', $workspaceRows[0]);
        $this->assertSame('نام حساب بانکی چک', $workspaceRows[0]['account_name']);

        $branchRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            ['direction' => 'incoming', 'currency' => 'usd', 'status' => 'registered'],
            [(int) $branch->getKey()],
        ));

        $this->assertCount(1, $branchRows);
        $this->assertSame('IN-1001', $branchRows[0]['cheque_number']);
        $this->assertSame('USD', $branchRows[0]['currency']);
        $this->assertSame((string) $branch->code, $branchRows[0]['branch_code']);

        $noBranchRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            [],
        ));
        $this->assertCount(0, $noBranchRows);

        $exportId = app(DataExportService::class)->create(
            (int) $workspace->getKey(),
            $owner,
            'financial_cheques',
            'csv',
            [
                'direction' => 'incoming',
                'currency' => 'usd',
                'from' => '2026-01-01',
                'to' => '2026-12-31',
            ],
            [],
            'cheque-register-export-0001',
        );

        $filters = json_decode(
            (string) DB::table('data_exports')->where('id', $exportId)->value('filters'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame('incoming', $filters['direction']);
        $this->assertSame('USD', $filters['currency']);
        $this->assertSame('2026-01-01', $filters['from']);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: \App\Models\Branch, 4: \App\Models\FinancialAccount}
     */
    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری خروجی چک'],
            ['name' => 'سازمان خروجی چک', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی چک',
            'code' => 'CHQ',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'نام حساب بانکی چک',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);

        return [$owner, $tenant, $workspace, $branch, $account];
    }

    private function insertCheque(
        Tenant $tenant,
        Workspace $workspace,
        object $branch,
        object $account,
        array $overrides = [],
    ): int {
        $now = now();
        $defaults = [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'cheque_book_id' => null,
            'financial_account_id' => $account->getKey(),
            'payable_id' => null,
            'receivable_id' => null,
            'direction' => 'incoming',
            'cheque_number' => 'IN-DEFAULT',
            'bank_name' => 'بانک آزمایشی',
            'party_name' => 'طرف چک آزمایشی',
            'current_holder_name' => 'دارنده فعلی',
            'current_holder_reference' => null,
            'amount' => '100.0000',
            'currency' => 'USD',
            'exchange_rate' => null,
            'issue_date' => '2026-01-01',
            'due_date' => '2026-02-01',
            'status' => 'registered',
            'reference' => null,
            'note' => 'یادداشت خصوصی نباید صادر شود',
            'idempotency_key' => bin2hex(random_bytes(16)),
            'payload_hash' => hash('sha256', bin2hex(random_bytes(16))),
            'created_by' => $tenant->users()->firstOrFail()->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ];

        return (int) DB::table('financial_cheques')->insertGetId([
            ...$defaults,
            ...$overrides,
        ]);
    }

    private function createPayrollPayable(
        Tenant $tenant,
        Workspace $workspace,
        object $branch,
        User $owner,
    ): int {
        $now = now();
        $periodId = (int) DB::table('payroll_periods')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'period_code' => 'EXPORT-PAYROLL-01',
            'title' => 'دوره حقوق آزمون خروجی',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-01-31',
            'status' => 'draft',
            'created_by' => $owner->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $runId = (int) DB::table('payroll_runs')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'period_id' => $periodId,
            'branch_id' => $branch->getKey(),
            'revision' => 1,
            'status' => 'locked',
            'currency' => 'USD',
            'employee_count' => 1,
            'gross_total' => '900.0000',
            'deduction_total' => '0.0000',
            'tax_total' => '0.0000',
            'employee_insurance_total' => '0.0000',
            'employer_insurance_total' => '0.0000',
            'net_total' => '900.0000',
            'journal_entry_id' => null,
            'calculation_hash' => hash('sha256', 'export-payroll-calculation'),
            'idempotency_key' => 'export-payroll-run-0001',
            'idempotency_hash' => hash('sha256', 'export-payroll-run-payload'),
            'generated_by' => $owner->getKey(),
            'approved_by' => $owner->getKey(),
            'approved_at' => $now,
            'locked_by' => $owner->getKey(),
            'locked_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $employeeId = (int) DB::table('payroll_employees')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'cost_center_id' => null,
            'employee_code' => 'EXPORT-PAYROLL-EMP',
            'full_name' => 'نام کارمند حقوق',
            'national_id' => null,
            'national_id_fingerprint' => null,
            'mobile_phone' => null,
            'work_email' => null,
            'birth_date' => null,
            'hired_at' => '2025-01-01',
            'terminated_at' => null,
            'employment_status' => 'active',
            'created_by' => $owner->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $contractId = (int) DB::table('payroll_contracts')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'employee_id' => $employeeId,
            'branch_id' => $branch->getKey(),
            'cost_center_id' => null,
            'contract_number' => 'EXPORT-PAYROLL-CONTRACT',
            'employment_type' => 'full_time',
            'job_title' => 'کارمند آزمون',
            'department_name' => null,
            'starts_on' => '2025-01-01',
            'ends_on' => null,
            'pay_frequency' => 'monthly',
            'base_salary' => '900.0000',
            'currency' => 'USD',
            'weekly_working_hours' => '40.0000',
            'status' => 'active',
            'created_by' => $owner->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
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
            'gross_amount' => '900.0000',
            'deduction_amount' => '0.0000',
            'tax_amount' => '0.0000',
            'employee_insurance_amount' => '0.0000',
            'employer_insurance_amount' => '0.0000',
            'net_amount' => '900.0000',
            'status' => 'issued',
            'issued_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) DB::table('financial_payables')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'supplier_party_id' => null,
            'purchase_order_id' => null,
            'purchase_receipt_id' => null,
            'payroll_slip_id' => $slipId,
            'journal_entry_id' => null,
            'document_number' => 'PAYROLL-EXPORT-001',
            'issue_date' => '2026-01-31',
            'due_date' => '2026-02-05',
            'currency' => 'USD',
            'exchange_rate' => null,
            'total_amount' => '900.0000',
            'base_total' => '900.0000',
            'paid_amount' => '0.0000',
            'status' => 'open',
            'idempotency_key' => 'payroll-export-payable-001',
            'payload_hash' => hash('sha256', 'payroll-export-payable'),
            'created_by' => $owner->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}

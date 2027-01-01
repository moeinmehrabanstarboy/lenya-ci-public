<?php

namespace Tests\Feature\DataExchange;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\DataExchange\DataExportService;
use App\Services\DataExchange\ExportAdapterRegistry;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class FinancialBankReconciliationRunsExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_closed_reconciliation_snapshots_export_with_exact_branch_scope_and_private_keys_omitted(): void
    {
        [$owner, $tenant, $workspace, $mainBranch, $mainAccount, $otherBranch, $otherAccount] = $this->business();
        $documents = app(FinancialDocumentService::class);
        $date = '2026-12-20';

        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent(
                'reconciliation-export.csv',
                "date,amount,currency,description,reference\n{$date},5.00,USD,Unmatched bank row,RECON-EXPORT-05\n",
            ),
            (int) $mainAccount->getKey(),
        );

        $discrepantRunId = $documents->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $mainAccount->getKey(),
                'period_start' => $date,
                'period_end' => $date,
                'opening_statement_balance' => '10.0000',
                'closing_statement_balance' => '14.0000',
                'discrepancy_reason' => 'یک ردیف بانکی هنوز به سند دفترکل متصل نشده است.',
                'idempotency_key' => 'bank-recon-export-discrepancy-01',
            ],
        );
        $balancedRunId = $documents->createBankReconciliationRun(
            (int) $workspace->getKey(),
            $owner,
            [
                'financial_account_id' => $otherAccount->getKey(),
                'period_start' => $date,
                'period_end' => $date,
                'opening_statement_balance' => '0.0000',
                'closing_statement_balance' => '0.0000',
                'idempotency_key' => 'bank-recon-export-balanced-01',
            ],
        );

        $catalog = app(DataExportService::class)->resourceCatalog();
        $this->assertArrayHasKey('financial_bank_reconciliation_runs', $catalog);
        $this->assertSame('finance.view', $catalog['financial_bank_reconciliation_runs']['permission']);

        $adapter = app(ExportAdapterRegistry::class)->get('financial_bank_reconciliation_runs');
        $workspaceRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            null,
        ));
        $this->assertCount(2, $workspaceRows);
        $this->assertSame(
            ['closed_with_discrepancy', 'closed_balanced'],
            array_column($workspaceRows, 'status'),
        );

        foreach ($workspaceRows as $row) {
            $this->assertArrayNotHasKey('id', $row);
            $this->assertArrayNotHasKey('idempotency_key', $row);
            $this->assertArrayNotHasKey('payload_hash', $row);
            $this->assertArrayNotHasKey('created_by', $row);
        }

        $discrepantRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [
                'currency' => 'usd',
                'status' => 'closed_with_discrepancy',
                'from' => $date,
                'to' => $date,
                'search' => 'حساب بانکی شعبه اصلی',
            ],
            [(int) $mainBranch->getKey()],
        ));
        $this->assertCount(1, $discrepantRows);
        $this->assertSame('حساب بانکی شعبه اصلی', $discrepantRows[0]['account_name']);
        $this->assertSame($mainBranch->code, $discrepantRows[0]['branch_code']);
        $this->assertSame('10.0000', $discrepantRows[0]['opening_statement_balance']);
        $this->assertSame('5.0000', $discrepantRows[0]['statement_movement']);
        $this->assertSame('15.0000', $discrepantRows[0]['calculated_statement_balance']);
        $this->assertSame('14.0000', $discrepantRows[0]['closing_statement_balance']);
        $this->assertSame(1, $discrepantRows[0]['unmatched_count']);
        $this->assertSame(
            'یک ردیف بانکی هنوز به سند دفترکل متصل نشده است.',
            $discrepantRows[0]['discrepancy_reason'],
        );

        $branchOnlyRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            [(int) $otherBranch->getKey()],
        ));
        $this->assertCount(1, $branchOnlyRows);
        $this->assertSame('closed_balanced', $branchOnlyRows[0]['status']);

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
            'financial_bank_reconciliation_runs',
            'csv',
            [
                'currency' => 'usd',
                'status' => 'closed_with_discrepancy',
                'from' => $date,
                'to' => $date,
                'branch_id' => $mainBranch->getKey(),
            ],
            [],
            'bank-recon-snapshot-export-001',
        );

        $filters = json_decode(
            (string) DB::table('data_exports')->where('id', $exportId)->value('filters'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame('USD', $filters['currency']);
        $this->assertSame('closed_with_discrepancy', $filters['status']);
        $this->assertSame((int) $mainBranch->getKey(), $filters['branch_id']);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'import_id' => $import['importId'],
            'external_reference' => 'RECON-EXPORT-05',
        ]);
        $this->assertDatabaseHas('financial_bank_reconciliation_runs', [
            'id' => $discrepantRunId,
            'status' => 'closed_with_discrepancy',
        ]);
        $this->assertDatabaseHas('financial_bank_reconciliation_runs', [
            'id' => $balancedRunId,
            'status' => 'closed_balanced',
        ]);
    }

    public function test_reconciliation_snapshot_export_rejects_unknown_status_and_invalid_currency(): void
    {
        [$owner, , $workspace] = $this->business();
        $exports = app(DataExportService::class);

        try {
            $exports->create(
                (int) $workspace->getKey(),
                $owner,
                'financial_bank_reconciliation_runs',
                'csv',
                ['status' => 'open'],
                [],
                'bank-recon-snapshot-invalid-01',
            );
            $this->fail('Only terminal closed-period statuses may be exported.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        try {
            $exports->create(
                (int) $workspace->getKey(),
                $owner,
                'financial_bank_reconciliation_runs',
                'csv',
                ['currency' => 'US'],
                [],
                'bank-recon-snapshot-invalid-02',
            );
            $this->fail('A snapshot currency filter must be a valid three-letter code.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('currency', $exception->errors());
        }
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: \App\Models\Branch, 4: \App\Models\FinancialAccount, 5: \App\Models\Branch, 6: \App\Models\FinancialAccount}
     */
    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری خروجی تطبیق بانکی'],
            ['name' => 'سازمان خروجی تطبیق بانکی', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $mainBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی تطبیق',
            'code' => 'RECON-01',
            'is_main' => true,
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم تطبیق',
            'code' => 'RECON-02',
            'is_main' => false,
        ]);

        $mainAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی شعبه اصلی',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $mainBranch->getKey(),
        ]);
        $otherAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی شعبه دوم',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $otherBranch->getKey(),
        ]);

        return [$owner, $tenant, $workspace, $mainBranch, $mainAccount, $otherBranch, $otherAccount];
    }
}

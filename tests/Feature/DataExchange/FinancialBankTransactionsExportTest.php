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
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class FinancialBankTransactionsExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_bank_transaction_export_is_tenant_scoped_branch_scoped_and_excludes_internal_metadata(): void
    {
        [$owner, $tenant, $workspace, $mainBranch, $mainAccount, $otherBranch, $otherAccount] = $this->business();

        $documents = app(FinancialDocumentService::class);
        $date = '2026-12-20';

        $mainImport = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent(
                'main-bank.csv',
                "date,amount,currency,description,reference\n{$date},-125.00,USD,Monthly bank fee,MAIN-REF-125\n{$date},250.00,USD,Customer deposit,MAIN-REF-250\n",
            ),
            (int) $mainAccount->getKey(),
        );
        $otherImport = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent(
                'other-bank.csv',
                "date,amount,currency,description,reference\n{$date},75.00,USD,Branch two deposit,OTHER-REF-075\n",
            ),
            (int) $otherAccount->getKey(),
        );

        $catalog = app(DataExportService::class)->resourceCatalog();
        $this->assertArrayHasKey('financial_bank_transactions', $catalog);
        $this->assertSame('finance.view', $catalog['financial_bank_transactions']['permission']);

        $adapter = app(ExportAdapterRegistry::class)->get('financial_bank_transactions');
        $workspaceRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            null,
        ));

        $this->assertCount(3, $workspaceRows);
        $this->assertSame(
            ['-125.0000', '250.0000', '75.0000'],
            array_map(
                static fn ($amount): string => Decimal::add('0.0000', (string) $amount),
                array_column($workspaceRows, 'amount'),
            ),
        );
        $this->assertSame('unmatched', $workspaceRows[0]['status']);
        $this->assertSame('unmatched', $workspaceRows[0]['match_type']);
        $this->assertSame('USD', $workspaceRows[0]['currency']);
        $this->assertSame($mainBranch->code, $workspaceRows[0]['branch_code']);
        $this->assertSame('حساب بانکی شعبه اصلی', $workspaceRows[0]['account_name']);

        foreach ($workspaceRows as $row) {
            $this->assertArrayNotHasKey('id', $row);
            $this->assertArrayNotHasKey('fingerprint', $row);
            $this->assertArrayNotHasKey('matched_ledger_entry_id', $row);
            $this->assertArrayNotHasKey('matched_by', $row);
            $this->assertArrayNotHasKey('last_ignore_reason', $row);
        }

        $mainBranchRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            [(int) $mainBranch->getKey()],
        ));
        $this->assertCount(2, $mainBranchRows);
        $this->assertSame(
            ['MAIN-REF-125', 'MAIN-REF-250'],
            array_column($mainBranchRows, 'external_reference'),
        );

        $filteredRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [
                'currency' => 'usd',
                'status' => 'unmatched',
                'from' => $date,
                'to' => $date,
                'search' => 'MAIN-REF-250',
            ],
            [(int) $mainBranch->getKey()],
        ));
        $this->assertCount(1, $filteredRows);
        $this->assertSame('MAIN-REF-250', $filteredRows[0]['external_reference']);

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
            'financial_bank_transactions',
            'csv',
            [
                'currency' => 'usd',
                'status' => 'unmatched',
                'from' => $date,
                'to' => $date,
                'branch_id' => $mainBranch->getKey(),
            ],
            [],
            'bank-transaction-export-0001',
        );

        $storedFilters = json_decode(
            (string) DB::table('data_exports')->where('id', $exportId)->value('filters'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame('USD', $storedFilters['currency']);
        $this->assertSame('unmatched', $storedFilters['status']);
        $this->assertSame((int) $mainBranch->getKey(), $storedFilters['branch_id']);
        $this->assertSame($mainImport['importId'], DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('external_reference', 'MAIN-REF-125')
            ->value('import_id'));
        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'import_id' => $otherImport['importId'],
            'financial_account_id' => $otherAccount->getKey(),
        ]);
    }

    public function test_bank_transaction_export_rejects_unknown_match_status_and_invalid_currency_filter(): void
    {
        [$owner, , $workspace] = $this->business();

        try {
            app(DataExportService::class)->create(
                (int) $workspace->getKey(),
                $owner,
                'financial_bank_transactions',
                'csv',
                ['status' => 'deleted'],
                [],
                'bank-transaction-export-invalid-01',
            );
            $this->fail('Unknown bank reconciliation statuses must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        try {
            app(DataExportService::class)->create(
                (int) $workspace->getKey(),
                $owner,
                'financial_bank_transactions',
                'csv',
                ['currency' => 'US'],
                [],
                'bank-transaction-export-invalid-02',
            );
            $this->fail('Invalid currency filters must be rejected.');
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
            ['name' => 'فضای کاری خروجی صورت‌حساب'],
            ['name' => 'سازمان خروجی صورت‌حساب', 'business_type' => 'retail'],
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
            'name' => 'شعبه اصلی خروجی',
            'code' => 'BANK-01',
            'is_main' => true,
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم خروجی',
            'code' => 'BANK-02',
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

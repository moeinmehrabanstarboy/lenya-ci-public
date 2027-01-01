<?php

namespace Tests\Feature\DataExchange;

use App\Models\LedgerEntry;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\DataExchange\DataExportService;
use App\Services\DataExchange\ExportAdapterRegistry;
use App\Services\DataExchange\ImportAdapterRegistry;
use App\Services\Financial\ChartOfAccounts;
use App\Services\Financial\ReverseFinancialTransaction;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class FinancialBalanceItemsDataExchangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_balance_import_posts_a_balanced_journal_and_stable_reference_replays_safely(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->business();
        $accounts = collect(app(ChartOfAccounts::class)->ensure($workspace, $owner))->keyBy('code');
        $asset = $accounts->get('1500');
        $equity = $accounts->get('3000');
        $this->assertNotNull($asset);
        $this->assertNotNull($equity);

        $registry = app(ImportAdapterRegistry::class);
        $catalog = $registry->catalog();
        $this->assertArrayHasKey('financial_balance_items', $catalog);

        $adapter = $registry->get('financial_balance_items');
        $this->assertSame('finance.manage', $adapter->requiredPermission());

        $row = $this->balanceRow(
            'asset',
            'دارایی افتتاحیه تجهیزات',
            'ERP-OPENING-ASSET-001',
            (string) $asset->code,
            (string) $equity->code,
            '1250.0000',
            $branch->code,
        );
        $this->assertSame([], $adapter->validateRow(
            $row,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        ));

        $result = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            $row,
            null,
            'reject',
            'balance-import-test-row-0001',
        );

        $this->assertSame('imported', $result['status']);
        $balanceId = (int) $result['resource_id'];
        $balance = DB::table('financial_balance_items')->where('id', $balanceId)->first();

        $this->assertNotNull($balance);
        $this->assertSame('asset', $balance->kind);
        $this->assertSame('ERP-OPENING-ASSET-001', $balance->reference);
        $this->assertSame('1250.0000', Decimal::add('0.0000', (string) $balance->amount));
        $this->assertSame((int) $branch->getKey(), (int) $balance->branch_id);

        $journal = DB::table('ledger_entries')->where('id', $balance->journal_entry_id)->first();
        $this->assertNotNull($journal);
        $this->assertSame('journal', $journal->type);

        $journalEntry = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $journal->id)
            ->firstOrFail();

        try {
            app(ReverseFinancialTransaction::class)->execute(
                $workspace,
                $journalEntry,
                $owner,
                'تلاش برای برگشت عمومی مانده افتتاحیه',
            );
            $this->fail('An opening-balance journal must not be reversed without its balance-item workflow.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entry', $exception->errors());
        }

        $this->assertDatabaseMissing('ledger_entries', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'reversal_of_id' => $journal->id,
        ]);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.balance_item.created',
            'subject_type' => 'financial_balance_item',
            'subject_id' => $balanceId,
            'actor_user_id' => $owner->getKey(),
        ]);

        $lines = DB::table('ledger_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('ledger_entry_id', $journal->id)
            ->orderBy('line_number')
            ->get();

        $this->assertCount(2, $lines);
        $this->assertSame('debit', $lines[0]->side);
        $this->assertSame('credit', $lines[1]->side);
        $this->assertSame((string) $asset->id, (string) $lines[0]->chart_account_id);
        $this->assertSame((string) $equity->id, (string) $lines[1]->chart_account_id);
        $this->assertSame($lines[0]->amount, $lines[1]->amount);

        $replay = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            $row,
            null,
            'skip',
            'balance-import-test-row-0002',
        );
        $this->assertSame('skipped', $replay['status']);
        $this->assertSame($balanceId, (int) $replay['resource_id']);

        $changed = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            [...$row, 'amount' => '1500.0000'],
            null,
            'skip',
            'balance-import-test-row-0003',
        );
        $this->assertSame('rejected', $changed['status']);
        $this->assertDatabaseCount('financial_balance_items', 1);
        $this->assertDatabaseCount('ledger_entries', 1);
        $this->assertDatabaseCount('ledger_lines', 2);
    }

    public function test_opening_balance_import_rejects_invalid_codes_dates_and_a_branch_deactivated_after_dry_run(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->business();
        $accounts = collect(app(ChartOfAccounts::class)->ensure($workspace, $owner))->keyBy('code');
        $asset = $accounts->get('1500');
        $equity = $accounts->get('3000');
        $adapter = app(ImportAdapterRegistry::class)->get('financial_balance_items');

        $invalid = $adapter->validateRow([
            ...$this->balanceRow(
                'asset',
                'مانده نامعتبر',
                'ERP-OPENING-INVALID',
                (string) $asset->code,
                (string) $equity->code,
                '-1.0000',
                $branch->code,
            ),
            'kind' => 'expense',
            'effective_date' => '2026-02-31',
        ], (int) $tenant->getKey(), (int) $workspace->getKey());
        $this->assertArrayHasKey('kind', $invalid);
        $this->assertArrayHasKey('amount', $invalid);
        $this->assertArrayHasKey('effective_date', $invalid);

        $row = $this->balanceRow(
            'asset',
            'مانده شعبه غیرفعال',
            'ERP-OPENING-INACTIVE',
            (string) $asset->code,
            (string) $equity->code,
            '50.0000',
            $branch->code,
        );
        $this->assertSame([], $adapter->validateRow(
            $row,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        ));

        DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $branch->getKey())
            ->update(['status' => 'inactive']);

        $result = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            $row,
            null,
            'reject',
            'balance-import-test-row-0004',
        );

        $this->assertSame('rejected', $result['status']);
        $this->assertArrayHasKey('branch_code', $result['errors']);
        $this->assertDatabaseCount('financial_balance_items', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
    }

    public function test_opening_balance_import_and_export_are_workspace_and_branch_scoped(): void
    {
        [$owner, $tenant, $workspace, $mainBranch, $otherBranch] = $this->business();
        $accounts = collect(app(ChartOfAccounts::class)->ensure($workspace, $owner))->keyBy('code');
        $asset = $accounts->get('1500');
        $liability = $accounts->get('2000');
        $equity = $accounts->get('3000');
        $this->assertNotNull($asset);
        $this->assertNotNull($liability);
        $this->assertNotNull($equity);

        $adapter = app(ImportAdapterRegistry::class)->get('financial_balance_items');
        foreach ([
            $this->balanceRow('asset', 'دارایی شعبه اصلی', 'ERP-BAL-ASSET-001', $asset->code, $equity->code, '125.0000', $mainBranch->code),
            $this->balanceRow('liability', 'بدهی شعبه دوم', 'ERP-BAL-LIAB-001', $liability->code, $equity->code, '75.0000', $otherBranch->code),
        ] as $index => $row) {
            $result = $adapter->importRow(
                app(SharedOperationsService::class),
                (int) $workspace->getKey(),
                $owner,
                $row,
                null,
                'reject',
                'balance-import-export-row-000'.$index,
            );
            $this->assertSame('imported', $result['status']);
        }

        $exports = app(ExportAdapterRegistry::class);
        $catalog = app(DataExportService::class)->resourceCatalog();
        $this->assertArrayHasKey('financial_balance_items', $catalog);
        $this->assertSame('finance.view', $catalog['financial_balance_items']['permission']);

        $workspaceRows = iterator_to_array($exports->get('financial_balance_items')->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            null,
        ));
        $this->assertCount(2, $workspaceRows);
        $this->assertSame(['asset', 'liability'], array_column($workspaceRows, 'kind'));
        foreach ($workspaceRows as $row) {
            foreach (['id', 'journal_entry_id', 'created_by', 'idempotency_key', 'payload_hash'] as $privateKey) {
                $this->assertArrayNotHasKey($privateKey, $row);
            }
        }

        $mainRows = iterator_to_array($exports->get('financial_balance_items')->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            ['kind' => 'asset'],
            [(int) $mainBranch->getKey()],
        ));
        $this->assertCount(1, $mainRows);
        $this->assertSame('ERP-BAL-ASSET-001', $mainRows[0]['reference']);

        $noBranchRows = iterator_to_array($exports->get('financial_balance_items')->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            [],
        ));
        $this->assertCount(0, $noBranchRows);

        $organizationCurrency = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency');

        $exportId = app(DataExportService::class)->create(
            (int) $workspace->getKey(),
            $owner,
            'financial_balance_items',
            'csv',
            [
                'kind' => 'asset',
                'currency' => strtolower($organizationCurrency),
                'branch_id' => $mainBranch->getKey(),
            ],
            [],
            'balance-items-export-0001',
        );
        $filters = json_decode(
            (string) DB::table('data_exports')->where('id', $exportId)->value('filters'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame('asset', $filters['kind']);
        $this->assertSame($organizationCurrency, $filters['currency']);
        $this->assertSame((int) $mainBranch->getKey(), $filters['branch_id']);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: \App\Models\Branch, 4: \App\Models\Branch}
     */
    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری تبادل مانده افتتاحیه'],
            ['name' => 'سازمان تبادل مانده افتتاحیه', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $mainBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی مانده',
            'code' => 'BAL-01',
            'is_main' => true,
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم مانده',
            'code' => 'BAL-02',
            'is_main' => false,
        ]);

        return [$owner, $tenant, $workspace, $mainBranch, $otherBranch];
    }

    private function balanceRow(
        string $kind,
        string $name,
        string $reference,
        string $accountCode,
        string $counterAccountCode,
        string $amount,
        string $branchCode,
    ): array {
        return [
            'kind' => $kind,
            'name' => $name,
            'reference' => $reference,
            'account_code' => $accountCode,
            'counter_account_code' => $counterAccountCode,
            'amount' => $amount,
            'effective_date' => '2026-12-01',
            'branch_code' => $branchCode,
        ];
    }
}

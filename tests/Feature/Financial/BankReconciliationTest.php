<?php

namespace Tests\Feature\Financial;

use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BankReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_bank_transaction_allocations_require_exact_total_and_match_each_ledger_entry_once(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createBankWorkspace();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        app(CurrentTenant::class)->set($tenant);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'واریز بانکی آزمایشی',
        );
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $occurredAt = now($timezone);
        $record = app(RecordFinancialTransaction::class);

        $firstEntry = $record->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '5.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'واریز اول',
            'idempotency_key' => 'bank-recon-entry-000001',
            'occurred_at' => $occurredAt,
        ]);
        $secondEntry = $record->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '7.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'واریز دوم',
            'idempotency_key' => 'bank-recon-entry-000002',
            'occurred_at' => $occurredAt,
        ]);

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $occurredAt->toDateString().',13.0000,USD,Combined bank deposit mismatch,REF-BANK-13',
            $occurredAt->toDateString().',12.0000,USD,Combined bank deposit,REF-BANK-12',
        ]);
        $file = UploadedFile::fake()->createWithContent('bank-reconciliation.csv', $csv);
        $documents = app(FinancialDocumentService::class);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            $file,
            (int) $account->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->where('amount', '13.0000')
            ->value('id');

        try {
            $documents->allocateBankTransaction(
                (int) $workspace->getKey(),
                $bankTransactionId,
                $owner,
                [
                    ['ledger_entry_id' => $firstEntry->getKey(), 'amount' => '5.0000'],
                    ['ledger_entry_id' => $secondEntry->getKey(), 'amount' => '7.0000'],
                ],
            );

            $this->fail('A bank transaction must not match when allocation totals differ from the imported amount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('allocations', $exception->errors());
        }

        $this->assertDatabaseCount('financial_bank_transaction_allocations', 0);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'unmatched',
            'matched_ledger_entry_id' => null,
        ]);

        $matchingBankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->where('amount', '12.0000')
            ->value('id');

        $this->assertGreaterThan(0, $matchingBankTransactionId);

        $count = $documents->allocateBankTransaction(
            (int) $workspace->getKey(),
            $matchingBankTransactionId,
            $owner,
            [
                ['ledger_entry_id' => $firstEntry->getKey(), 'amount' => '5.0000'],
                ['ledger_entry_id' => $secondEntry->getKey(), 'amount' => '7.0000'],
            ],
        );

        $this->assertSame(2, $count);
        $this->assertDatabaseCount('financial_bank_transaction_allocations', 2);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $matchingBankTransactionId,
            'status' => 'matched',
            'matched_ledger_entry_id' => null,
        ]);
        $this->assertDatabaseHas('financial_bank_transaction_allocations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'bank_transaction_id' => $matchingBankTransactionId,
            'journal_entry_id' => $firstEntry->getKey(),
            'amount' => '5.0000',
        ]);
        $this->assertDatabaseHas('financial_bank_transaction_allocations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'bank_transaction_id' => $matchingBankTransactionId,
            'journal_entry_id' => $secondEntry->getKey(),
            'amount' => '7.0000',
        ]);

        try {
            $documents->allocateBankTransaction(
                (int) $workspace->getKey(),
                $matchingBankTransactionId,
                $owner,
                [
                    ['ledger_entry_id' => $firstEntry->getKey(), 'amount' => '5.0000'],
                    ['ledger_entry_id' => $secondEntry->getKey(), 'amount' => '7.0000'],
                ],
            );

            $this->fail('A matched bank transaction cannot be allocated a second time.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transaction', $exception->errors());
        }

        $this->assertDatabaseCount('financial_bank_transaction_allocations', 2);

        try {
            $documents->ignoreBankTransaction(
                (int) $workspace->getKey(),
                $matchingBankTransactionId,
                $owner,
                'تراکنش قبلاً تطبیق داده شده است.',
            );
            $this->fail('A matched bank transaction must not be hidden from reconciliation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transaction', $exception->errors());
        }

        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $matchingBankTransactionId,
            'status' => 'matched',
        ]);
    }

    public function test_multiple_bank_statement_rows_can_allocate_to_one_ledger_entry_without_overallocating_it(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createBankWorkspace();

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        app(CurrentTenant::class)->set($tenant);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'واریزهای تجمیعی',
        );
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $occurredAt = now($timezone);

        $entry = app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '12.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'واریز تجمیعی با دو گردش',
            'idempotency_key' => 'bank-many-to-one-entry-001',
            'occurred_at' => $occurredAt,
        ]);

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $occurredAt->toDateString().',5.0000,USD,قسط اول,REF-MANY-ONE-5',
            $occurredAt->toDateString().',7.0000,USD,قسط دوم,REF-MANY-ONE-7',
            $occurredAt->toDateString().',1.0000,USD,مازاد,REF-MANY-ONE-1',
        ]);
        $documents = app(FinancialDocumentService::class);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('bank-many-to-one.csv', $csv),
            (int) $account->getKey(),
        );

        $bankTransactions = DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        $this->assertCount(3, $bankTransactions);
        $bankByAmount = [];
        foreach (['5.0000', '7.0000', '1.0000'] as $expectedAmount) {
            $bankByAmount[$expectedAmount] = $bankTransactions->first(
                fn (object $bank): bool => Decimal::compare((string) $bank->amount, $expectedAmount) === 0,
            );
            $this->assertNotNull($bankByAmount[$expectedAmount]);
        }

        foreach ([
            '5.0000' => '5.0000',
            '7.0000' => '7.0000',
        ] as $bankAmount => $allocationAmount) {
            $bank = $bankByAmount[$bankAmount];
            $this->assertNotNull($bank);

            $this->assertSame(
                1,
                $documents->allocateBankTransaction(
                    (int) $workspace->getKey(),
                    (int) $bank->id,
                    $owner,
                    [['ledger_entry_id' => $entry->getKey(), 'amount' => $allocationAmount]],
                ),
            );
        }

        $this->assertDatabaseCount('financial_bank_transaction_allocations', 2);
        $this->assertDatabaseHas('financial_bank_transaction_allocations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'bank_transaction_id' => $bankByAmount['5.0000']->id,
            'journal_entry_id' => $entry->getKey(),
            'amount' => '5.0000',
        ]);
        $this->assertDatabaseHas('financial_bank_transaction_allocations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'bank_transaction_id' => $bankByAmount['7.0000']->id,
            'journal_entry_id' => $entry->getKey(),
            'amount' => '7.0000',
        ]);

        try {
            $documents->allocateBankTransaction(
                (int) $workspace->getKey(),
                (int) $bankByAmount['1.0000']->id,
                $owner,
                [['ledger_entry_id' => $entry->getKey(), 'amount' => '1.0000']],
            );

            $this->fail('A ledger entry must not be allocated beyond its recorded amount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('allocations.0.amount', $exception->errors());
        }

        $this->assertDatabaseCount('financial_bank_transaction_allocations', 2);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankByAmount['1.0000']->id,
            'status' => 'unmatched',
        ]);
    }

    public function test_bank_reconciliation_page_includes_currency_precision_and_scoped_suggestions(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createBankWorkspace();

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        app(CurrentTenant::class)->set($tenant);
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $date = now($timezone)->toDateString();

        $documents = app(FinancialDocumentService::class);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('bank-page-data.csv', implode("\n", [
                'date,amount,currency,description,reference',
                $date.',23.00,USD,گردش برای نمایش صفحه,REF-BANK-PAGE',
            ])),
            (int) $account->getKey(),
        );

        $page = $documents->bankPageData((int) $workspace->getKey(), $owner);
        $rows = $page['transactions']->items();

        $this->assertCount(1, $rows);
        $this->assertSame(2, $rows[0]['currencyPrecision']);
        $this->assertSame((int) $account->getKey(), $rows[0]['accountId']);
        $this->assertArrayHasKey('candidateSuggestions', $rows[0]);
        $this->assertSame([], $rows[0]['candidateSuggestions']);
        $this->assertSame('USD', $rows[0]['currency']);
        $this->assertSame('unmatched', $rows[0]['status']);
    }

    public function test_bank_import_auto_matches_only_one_exact_ledger_candidate(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createBankWorkspace();

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        app(CurrentTenant::class)->set($tenant);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'واریزهای یکتا',
        );
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $occurredAt = now($timezone);

        $entry = app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '19.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'واریز دقیق و یکتا',
            'idempotency_key' => 'bank-auto-exact-entry-001',
            'occurred_at' => $occurredAt,
        ]);

        $documents = app(FinancialDocumentService::class);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('bank-auto-exact.csv', implode("\n", [
                'date,amount,currency,description,reference',
                $occurredAt->toDateString().',19.0000,USD,واریز متناظر,REF-AUTO-EXACT',
            ])),
            (int) $account->getKey(),
        );

        $matched = $documents->autoMatchImportedBankTransactions(
            (int) $workspace->getKey(),
            (int) $import['importId'],
            $owner,
        );

        $this->assertSame(1, $matched);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'import_id' => $import['importId'],
            'status' => 'matched',
            'matched_ledger_entry_id' => $entry->getKey(),
        ]);
    }

    public function test_bank_import_leaves_ambiguous_exact_ledger_candidates_unmatched(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createBankWorkspace();

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        app(CurrentTenant::class)->set($tenant);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'واریزهای مبهم',
        );
        $occurredAt = now((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone'));

        $record = app(RecordFinancialTransaction::class);
        foreach (['bank-auto-ambiguous-entry-01', 'bank-auto-ambiguous-entry-02'] as $key) {
            $record->execute($workspace, $owner, [
                'type' => 'income',
                'amount' => '21.0000',
                'currency' => 'USD',
                'financial_account_id' => $account->getKey(),
                'destination_account_id' => null,
                'category_id' => $category->getKey(),
                'cost_center_id' => null,
                'branch_id' => $branch->getKey(),
                'description' => 'واریز مبهم',
                'idempotency_key' => $key,
                'occurred_at' => $occurredAt,
            ]);
        }

        $documents = app(FinancialDocumentService::class);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('bank-auto-ambiguous.csv', implode("\n", [
                'date,amount,currency,description,reference',
                $occurredAt->toDateString().',21.0000,USD,واریز دارای دو نامزد,REF-AUTO-AMBIGUOUS',
            ])),
            (int) $account->getKey(),
        );

        $matched = $documents->autoMatchImportedBankTransactions(
            (int) $workspace->getKey(),
            (int) $import['importId'],
            $owner,
        );

        $this->assertSame(0, $matched);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'import_id' => $import['importId'],
            'status' => 'unmatched',
            'matched_ledger_entry_id' => null,
        ]);
    }

    public function test_bank_import_leaves_duplicate_statement_rows_unmatched_even_with_one_exact_ledger_candidate(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createBankWorkspace();

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        app(CurrentTenant::class)->set($tenant);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'واریزهای تکراری',
        );
        $occurredAt = now((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone'));

        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '23.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'یک سند دفترکل',
            'idempotency_key' => 'bank-auto-duplicate-entry-01',
            'occurred_at' => $occurredAt,
        ]);

        $documents = app(FinancialDocumentService::class);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('bank-auto-duplicate.csv', implode("\n", [
                'date,amount,currency,description,reference',
                $occurredAt->toDateString().',23.0000,USD,گردش اول,REF-AUTO-DUP-1',
                $occurredAt->toDateString().',23.0000,USD,گردش دوم,REF-AUTO-DUP-2',
            ])),
            (int) $account->getKey(),
        );

        $matched = $documents->autoMatchImportedBankTransactions(
            (int) $workspace->getKey(),
            (int) $import['importId'],
            $owner,
        );

        $this->assertSame(0, $matched);
        $this->assertSame(2, DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->where('status', 'unmatched')
            ->count());
    }

    public function test_a_ledger_entry_can_only_be_directly_matched_to_one_bank_transaction(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createBankWorkspace();

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        app(CurrentTenant::class)->set($tenant);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'واریز بانکی یکتا',
        );
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $occurredAt = now($timezone);

        $entry = app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '9.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'واریز متناظر',
            'idempotency_key' => 'bank-direct-match-0001',
            'occurred_at' => $occurredAt,
        ]);

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $occurredAt->toDateString().',9.0000,USD,واریز اول,REF-DIRECT-ONE',
            $occurredAt->toDateString().',9.0000,USD,واریز دوم,REF-DIRECT-TWO',
        ]);
        $documents = app(FinancialDocumentService::class);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('bank-direct-match.csv', $csv),
            (int) $account->getKey(),
        );

        $bankTransactionIds = DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->orderBy('id')
            ->pluck('id');

        $this->assertCount(2, $bankTransactionIds);

        $documents->matchBankTransaction(
            (int) $workspace->getKey(),
            (int) $bankTransactionIds[0],
            (int) $entry->getKey(),
            $owner,
        );

        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionIds[0],
            'status' => 'matched',
            'matched_ledger_entry_id' => $entry->getKey(),
        ]);

        try {
            DB::table('financial_bank_transactions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bankTransactionIds[1])
                ->update([
                    'status' => 'matched',
                    'matched_ledger_entry_id' => $entry->getKey(),
                    'matched_by' => $owner->getKey(),
                    'matched_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->fail('The database must reject linking one ledger entry to multiple bank transactions.');
        } catch (QueryException) {
            $this->assertDatabaseHas('financial_bank_transactions', [
                'id' => $bankTransactionIds[1],
                'status' => 'unmatched',
                'matched_ledger_entry_id' => null,
            ]);
        }
    }

    public function test_direct_bank_match_can_be_unmatched_with_an_audit_trail(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createBankWorkspace();

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        app(CurrentTenant::class)->set($tenant);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'واریز برای لغو تطبیق',
        );
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $occurredAt = now($timezone);

        $entry = app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '9.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'واریز متناظر برای آزمون',
            'idempotency_key' => 'bank-unmatch-entry-0001',
            'occurred_at' => $occurredAt,
        ]);

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $occurredAt->toDateString().',9.0000,USD,واریز قابل اصلاح,REF-UNMATCH-ONE',
        ]);
        $documents = app(FinancialDocumentService::class);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('bank-unmatch.csv', $csv),
            (int) $account->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->value('id');

        $documents->matchBankTransaction(
            (int) $workspace->getKey(),
            $bankTransactionId,
            (int) $entry->getKey(),
            $owner,
        );
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'matched',
            'matched_ledger_entry_id' => $entry->getKey(),
        ]);

        $documents->unmatchBankTransaction(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
            'اصلاح تطبیق پس از بررسی',
        );

        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'unmatched',
            'matched_ledger_entry_id' => null,
            'matched_by' => null,
            'matched_at' => null,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'actor_user_id' => $owner->getKey(),
            'event_key' => 'financial.bank.transaction_unmatched',
            'subject_type' => 'financial_bank_transaction',
            'subject_id' => $bankTransactionId,
        ]);
    }

    public function test_ignored_bank_transaction_can_be_restored_with_complete_audit_history(): void
    {
        [$owner, $tenant, $workspace, , $account] = $this->createBankWorkspace();
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $date = now($timezone)->toDateString();
        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $date.',17.0000,USD,تراکنش نیازمند بررسی,REF-IGNORE-RESTORE',
        ]);

        $documents = app(FinancialDocumentService::class);
        $import = $documents->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('bank-ignore-restore.csv', $csv),
            (int) $account->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->value('id');

        $reason = 'این ردیف نیازمند بررسی دستی است.';
        $documents->ignoreBankTransaction(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
            $reason,
        );

        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'ignored',
            'last_ignored_by' => $owner->getKey(),
            'last_ignore_reason' => $reason,
        ]);

        $documents->restoreIgnoredBankTransaction(
            (int) $workspace->getKey(),
            $bankTransactionId,
            $owner,
        );

        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'status' => 'unmatched',
            'last_ignored_by' => $owner->getKey(),
            'last_ignore_reason' => $reason,
        ]);

        $ignoreMetadata = json_decode((string) DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.bank.transaction_ignored')
            ->value('metadata'), true, 512, JSON_THROW_ON_ERROR);
        $restoreMetadata = json_decode((string) DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.bank.transaction_restored')
            ->value('metadata'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($reason, $ignoreMetadata['reason']);
        $this->assertSame($reason, $restoreMetadata['previous_ignore_reason']);
        $this->assertSame($owner->getKey(), (int) $restoreMetadata['previous_ignored_by']);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch, 4: FinancialAccount}
     */
    private function createBankWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای تطبیق بانکی'],
            ['name' => 'سازمان تطبیق بانکی', 'business_type' => 'retail'],
        );
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه بانکی',
            'code' => 'BANK-REC',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی تطبیق',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);

        return [$owner, $tenant, $workspace, $branch, $account];
    }
}

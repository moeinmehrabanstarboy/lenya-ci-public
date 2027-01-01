<?php

namespace Tests\Feature\DataExchange;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\DataExchange\DataExportService;
use App\Services\DataExchange\ExportAdapterRegistry;
use App\Services\DataExchange\ImportAdapterRegistry;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class FinancialAccountsDataExchangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_account_import_creates_chart_mappings_and_rechecks_duplicate_scope(): void
    {
        [$owner, $tenant, $workspace, $mainBranch] = $this->business();
        $registry = app(ImportAdapterRegistry::class);
        $catalog = $registry->catalog();

        $this->assertArrayHasKey('financial_accounts', $catalog);
        $adapter = $registry->get('financial_accounts');
        $this->assertSame('finance.manage', $adapter->requiredPermission());

        $row = [
            'name' => 'حساب بانکی واردشده',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_code' => $mainBranch->code,
        ];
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
            'financial-account-import-row-0001',
        );

        $this->assertSame('imported', $result['status']);
        $accountId = (int) $result['resource_id'];

        $this->assertDatabaseHas('financial_accounts', [
            'id' => $accountId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $mainBranch->getKey(),
            'name' => 'حساب بانکی واردشده',
            'type' => 'bank',
            'currency' => 'USD',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('financial_chart_accounts', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'financial_account_id' => $accountId,
            'account_type' => 'asset',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.account.created',
            'subject_type' => 'financial_account',
            'subject_id' => $accountId,
            'actor_user_id' => $owner->getKey(),
        ]);

        // Simulate an expired Dry Run duplicate view. The apply step must
        // re-read the current composite name/type/currency/branch identity.
        $replay = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            $row,
            null,
            'skip',
            'financial-account-import-row-0002',
        );
        $this->assertSame('skipped', $replay['status']);
        $this->assertSame($accountId, (int) $replay['resource_id']);

        $separateAccountImport = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            [...$row, 'name' => 'تغییر حساب قطعی'],
            null,
            'update',
            'financial-account-import-row-0003',
        );

        $this->assertSame('imported', $separateAccountImport['status']);
        $this->assertNotSame($accountId, (int) $separateAccountImport['resource_id']);

        $rejectedDuplicate = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            $row,
            null,
            'update',
            'financial-account-import-row-0004',
        );
        $this->assertSame('rejected', $rejectedDuplicate['status']);

        $this->assertDatabaseCount('financial_accounts', 2);
    }

    public function test_financial_account_import_rejects_invalid_values_and_deactivated_branch_after_dry_run(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->business();
        $adapter = app(ImportAdapterRegistry::class)->get('financial_accounts');

        $invalid = $adapter->validateRow([
            'name' => str_repeat('x', 121),
            'type' => 'credit_card',
            'currency' => 'US',
            'branch_code' => 'NOT-A-BRANCH',
        ], (int) $tenant->getKey(), (int) $workspace->getKey());

        foreach (['name', 'type', 'currency', 'branch_code'] as $field) {
            $this->assertArrayHasKey($field, $invalid);
        }

        $row = [
            'name' => 'حساب شعبه غیرفعال',
            'type' => 'cash',
            'currency' => 'USD',
            'branch_code' => $branch->code,
        ];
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

        try {
            $adapter->importRow(
                app(SharedOperationsService::class),
                (int) $workspace->getKey(),
                $owner,
                $row,
                null,
                'reject',
                'financial-account-import-inactive-0001',
            );
            $this->fail('A branch deactivated after Dry Run must not receive an imported account.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch_code', $exception->errors());
        }

        $this->assertDatabaseCount('financial_accounts', 0);
        $this->assertDatabaseCount('financial_chart_accounts', 0);
    }

    public function test_financial_account_export_is_finance_only_branch_scoped_and_excludes_account_references(): void
    {
        [$owner, $tenant, $workspace, $mainBranch, $otherBranch] = $this->business();
        $adapter = app(ImportAdapterRegistry::class)->get('financial_accounts');
        $operations = app(SharedOperationsService::class);

        $main = $adapter->importRow(
            $operations,
            (int) $workspace->getKey(),
            $owner,
            ['name' => 'بانک شعبه اصلی', 'type' => 'bank', 'currency' => 'USD', 'branch_code' => $mainBranch->code],
            null,
            'reject',
            'financial-account-export-main-0001',
        );
        $other = $adapter->importRow(
            $operations,
            (int) $workspace->getKey(),
            $owner,
            ['name' => 'کیف پول شعبه دوم', 'type' => 'wallet', 'currency' => 'EUR', 'branch_code' => $otherBranch->code],
            null,
            'reject',
            'financial-account-export-other-0001',
        );

        DB::table('financial_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $main['resource_id'])
            ->update([
                'institution_name' => 'Private Bank Name',
                'reference_hint' => 'PRIVATE-LAST-FOUR',
            ]);

        $exportService = app(DataExportService::class);
        $catalog = $exportService->resourceCatalog();
        $this->assertArrayHasKey('financial_accounts', $catalog);
        $this->assertSame('finance.view', $catalog['financial_accounts']['permission']);

        $exports = app(ExportAdapterRegistry::class);
        $allRows = iterator_to_array($exports->get('financial_accounts')->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            null,
        ));
        $this->assertCount(2, $allRows);

        foreach ($allRows as $row) {
            foreach (['id', 'shared_account_id', 'institution_name', 'reference_hint', 'account_number'] as $privateField) {
                $this->assertArrayNotHasKey($privateField, $row);
            }
        }

        $mainRows = iterator_to_array($exports->get('financial_accounts')->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [
                'currency' => 'usd',
                'status' => 'active',
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
                'search' => 'بانک',
            ],
            [(int) $mainBranch->getKey()],
        ));
        $this->assertCount(1, $mainRows);
        $this->assertSame('بانک شعبه اصلی', $mainRows[0]['name']);
        $this->assertSame('USD', $mainRows[0]['currency']);
        $this->assertSame($mainBranch->code, $mainRows[0]['branch_code']);
        $this->assertSame(0, $mainRows[0]['has_shared_identity']);

        $noBranchRows = iterator_to_array($exports->get('financial_accounts')->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            [],
        ));
        $this->assertCount(0, $noBranchRows);

        $exportId = $exportService->create(
            (int) $workspace->getKey(),
            $owner,
            'financial_accounts',
            'csv',
            [
                'currency' => 'usd',
                'status' => 'active',
                'branch_id' => $mainBranch->getKey(),
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
            ],
            [],
            'financial-account-export-0001',
        );
        $filters = json_decode(
            (string) DB::table('data_exports')->where('id', $exportId)->value('filters'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame('USD', $filters['currency']);
        $this->assertSame('active', $filters['status']);
        $this->assertSame((int) $mainBranch->getKey(), $filters['branch_id']);
        $this->assertSame(now()->toDateString(), $filters['from']);
        $this->assertSame(now()->toDateString(), $filters['to']);
        $this->assertGreaterThan(0, (int) $other['resource_id']);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: \App\Models\Branch, 4: \App\Models\Branch}
     */
    public function test_financial_account_export_rejects_unknown_status_and_invalid_currency(): void
    {
        [$owner, , $workspace] = $this->business();
        $exports = app(DataExportService::class);

        try {
            $exports->create(
                (int) $workspace->getKey(),
                $owner,
                'financial_accounts',
                'csv',
                ['status' => 'suspended'],
                [],
                'financial-account-export-invalid-01',
            );
            $this->fail('Financial account export must reject an unknown active status.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        try {
            $exports->create(
                (int) $workspace->getKey(),
                $owner,
                'financial_accounts',
                'csv',
                ['currency' => 'US'],
                [],
                'financial-account-export-invalid-02',
            );
            $this->fail('Financial account export must reject an invalid currency code.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('currency', $exception->errors());
        }
    }

    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری تبادل حساب مالی'],
            ['name' => 'سازمان تبادل حساب مالی', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $mainBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی حساب مالی',
            'code' => 'FA-01',
            'is_main' => true,
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم حساب مالی',
            'code' => 'FA-02',
            'is_main' => false,
        ]);

        return [$owner, $tenant, $workspace, $mainBranch, $otherBranch];
    }
}

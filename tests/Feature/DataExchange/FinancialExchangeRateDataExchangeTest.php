<?php

namespace Tests\Feature\DataExchange;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\DataExchange\DataExportService;
use App\Services\DataExchange\ExportAdapterRegistry;
use App\Services\DataExchange\ImportAdapterRegistry;
use App\Services\Financial\ManageWorkspaceExchangeRates;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\ManageBranchMembers;
use App\Services\Workspaces\ManageWorkspaceRoles;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class FinancialExchangeRateDataExchangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_exchange_rate_import_appends_revisions_and_skips_identical_immutable_rows(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $adapter = app(ImportAdapterRegistry::class)->get('financial_exchange_rates');
        $row = [
            'base_currency' => 'USD',
            'quote_currency' => 'EUR',
            'rate' => '1.0800',
            'effective_on' => '2026-01-01',
            'source' => 'manual',
        ];

        $this->assertSame([], $adapter->validateRow(
            $row,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        ));

        $first = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            $row,
            null,
            'reject',
            'exchange-rate-import-row-0001',
        );

        $this->assertSame('imported', $first['status']);
        $this->assertDatabaseHas('financial_exchange_rates', [
            'id' => $first['resource_id'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'base_currency' => 'USD',
            'quote_currency' => 'EUR',
            'rate' => '1.0800',
            'effective_on' => '2026-01-01',
            'revision' => 1,
            'source' => 'manual',
        ]);

        $identical = $adapter->findDuplicate(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $row,
        );
        $this->assertNotNull($identical);

        $replay = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            $row,
            $identical,
            'skip',
            'exchange-rate-import-row-0002',
        );
        $this->assertSame('skipped', $replay['status']);
        $this->assertSame((int) $first['resource_id'], (int) $replay['resource_id']);

        $revisedRow = [...$row, 'rate' => '1.0950'];
        $this->assertNull($adapter->findDuplicate(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $revisedRow,
        ));

        $second = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            $revisedRow,
            null,
            'reject',
            'exchange-rate-import-row-0003',
        );

        $this->assertSame('imported', $second['status']);
        $this->assertDatabaseHas('financial_exchange_rates', [
            'id' => $second['resource_id'],
            'rate' => '1.0950',
            'revision' => 2,
        ]);
        $this->assertSame(2, DB::table('financial_exchange_rates')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('base_currency', 'USD')
            ->where('quote_currency', 'EUR')
            ->where('effective_on', '2026-01-01')
            ->count());
    }

    public function test_exchange_rate_import_rejects_bad_dates_sources_and_non_positive_rates(): void
    {
        [, $tenant, $workspace] = $this->business();
        $adapter = app(ImportAdapterRegistry::class)->get('financial_exchange_rates');

        $errors = $adapter->validateRow([
            'base_currency' => 'USD',
            'quote_currency' => 'USD',
            'rate' => '0',
            'effective_on' => '2026-02-31',
            'expires_on' => '2026-02-31',
            'source' => 'licensed_provider_reference',
        ], (int) $tenant->getKey(), (int) $workspace->getKey());

        $this->assertArrayHasKey('quote_currency', $errors);
        $this->assertArrayHasKey('rate', $errors);
        $this->assertArrayHasKey('effective_on', $errors);
        $this->assertArrayHasKey('expires_on', $errors);
        $this->assertArrayHasKey('source_reference', $errors);
    }

    public function test_exchange_rate_import_rejects_file_base_currency_changed_after_dry_run(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $adapter = app(ImportAdapterRegistry::class)->get('financial_exchange_rates');
        $row = [
            'base_currency' => 'USD',
            'quote_currency' => 'EUR',
            'rate' => '1.0800',
            'effective_on' => '2026-03-01',
            'source' => 'manual',
        ];

        $this->assertSame([], $adapter->validateRow(
            $row,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
        ));

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'GBP']);

        $result = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            $row,
            null,
            'reject',
            'exchange-rate-base-currency-0001',
        );

        $this->assertSame('rejected', $result['status']);
        $this->assertArrayHasKey('base_currency', $result['errors']);
        $this->assertDatabaseCount('financial_exchange_rates', 0);
    }

    public function test_exchange_rate_export_is_finance_only_workspace_scoped_and_filters_history(): void
    {
        Bus::fake();
        [$owner, $tenant, $workspace] = $this->business();
        $manager = app(ManageWorkspaceExchangeRates::class);
        $manager->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.0800',
            'effective_on' => '2026-01-01',
            'source' => 'manual',
        ]);
        $manager->record($workspace, $owner, [
            'quote_currency' => 'EUR',
            'rate' => '1.0950',
            'effective_on' => '2026-02-01',
            'source' => 'contractual_reference',
            'source_reference' => 'pricing-schedule-2026',
        ]);

        $catalog = app(DataExportService::class)->resourceCatalog();
        $this->assertArrayHasKey('financial_exchange_rates', $catalog);
        $this->assertSame('finance.view', $catalog['financial_exchange_rates']['permission']);

        $adapter = app(ExportAdapterRegistry::class)->get('financial_exchange_rates');
        $rows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            ['quote_currency' => 'EUR', 'from' => '2026-02-01'],
            null,
        ));

        $this->assertCount(1, $rows);
        $this->assertSame('USD', $rows[0]['base_currency']);
        $this->assertSame('EUR', $rows[0]['quote_currency']);
        $this->assertSame('1.0950', $rows[0]['rate']);
        $this->assertSame('pricing-schedule-2026', $rows[0]['source_reference']);

        $branchOnlyRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            [999],
        ));
        $this->assertCount(0, $branchOnlyRows);

        $exportId = app(DataExportService::class)->create(
            (int) $workspace->getKey(),
            $owner,
            'financial_exchange_rates',
            'csv',
            [
                'base_currency' => 'usd',
                'quote_currency' => 'eur',
                'source' => 'manual',
            ],
            [],
            'exchange-rate-export-filter-0001',
        );

        $filters = json_decode(
            (string) DB::table('data_exports')->where('id', $exportId)->value('filters'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame('USD', $filters['base_currency']);
        $this->assertSame('EUR', $filters['quote_currency']);
        $this->assertSame('manual', $filters['source']);
    }

    public function test_branch_restricted_finance_viewer_cannot_export_workspace_wide_exchange_rates(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه محدود نرخ ارز',
            'code' => 'FX-BRANCH',
            'is_main' => true,
        ]);

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'مشاهده‌گر مالی شعبه',
            ['operations.view', 'finance.view'],
        );
        $role = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'مشاهده‌گر مالی شعبه')
            ->firstOrFail();

        $staff = User::factory()->create();
        $tenant->users()->attach($staff->getKey(), ['role' => 'member']);
        $workspace->users()->attach($staff->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $role->role_key,
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add($branch, $owner, (int) $staff->getKey(), 'employee');
        app(CurrentTenant::class)->set($tenant);

        $dashboard = app(DataExportService::class)->dashboard(
            (int) $workspace->getKey(),
            $staff,
        );
        $this->assertArrayNotHasKey('financial_exchange_rates', $dashboard['exportResources']);

        $this->expectException(AuthorizationException::class);
        app(DataExportService::class)->create(
            (int) $workspace->getKey(),
            $staff,
            'financial_exchange_rates',
            'csv',
            [],
            [],
            'exchange-rate-branch-block-0001',
        );
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growth->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری Data Exchange نرخ ارز'],
            ['name' => 'سازمان Data Exchange نرخ ارز', 'business_type' => 'retail'],
        );

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD']);
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }
}

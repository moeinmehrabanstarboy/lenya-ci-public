<?php

namespace Tests\Feature\DataExchange;

use App\Models\FixedAsset;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\DataExchange\DataExportService;
use App\Services\DataExchange\ExportAdapterRegistry;
use App\Services\FixedAssets\WorkspaceFixedAssetService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class FixedAssetsExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_fixed_asset_export_respects_branch_scope_and_omits_private_notes_and_disposal_reason(): void
    {
        [$owner, $tenant, $workspace, $mainBranch, $otherBranch] = $this->business();
        $service = app(WorkspaceFixedAssetService::class);

        $active = $service->create($workspace, $owner, $this->assetData(
            'LAP-001',
            'رایانه دفتر اصلی',
            $mainBranch->getKey(),
        ));
        $disposed = $service->create($workspace, $owner, $this->assetData(
            'PRN-002',
            'چاپگر شعبه دوم',
            $otherBranch->getKey(),
        ));
        $service->transition($workspace, $disposed, $owner, [
            'to_status' => 'disposed',
            'reason' => 'پایان عمر مفید؛ یادداشت خصوصی نباید صادر شود.',
            'disposed_at' => '2026-12-20',
        ]);

        $catalog = app(DataExportService::class)->resourceCatalog();
        $this->assertArrayHasKey('fixed_assets', $catalog);
        $this->assertSame('finance.view', $catalog['fixed_assets']['permission']);

        $adapter = app(ExportAdapterRegistry::class)->get('fixed_assets');
        $workspaceRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            null,
        ));

        $this->assertCount(2, $workspaceRows);
        $this->assertSame(['LAP-001', 'PRN-002'], array_column($workspaceRows, 'asset_code'));

        foreach ($workspaceRows as $row) {
            $this->assertArrayNotHasKey('id', $row);
            $this->assertArrayNotHasKey('created_by', $row);
            $this->assertArrayNotHasKey('custodian_user_id', $row);
            $this->assertArrayNotHasKey('notes', $row);
            $this->assertArrayNotHasKey('disposed_reason', $row);
        }

        $disposedRow = $workspaceRows[1];
        $this->assertSame('disposed', $disposedRow['status']);
        $this->assertSame('2026-12-20', $disposedRow['disposed_at']);
        $this->assertSame(1, $disposedRow['has_disposal_reason']);
        $this->assertSame(2, $disposedRow['revision']);

        $mainBranchRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [],
            [(int) $mainBranch->getKey()],
        ));
        $this->assertCount(1, $mainBranchRows);
        $this->assertSame('LAP-001', $mainBranchRows[0]['asset_code']);

        $filteredRows = iterator_to_array($adapter->rows(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            [
                'currency' => 'usd',
                'status' => 'active',
                'from' => '2026-11-01',
                'to' => '2026-11-30',
                'search' => 'LAP-001',
            ],
            [(int) $mainBranch->getKey()],
        ));
        $this->assertCount(1, $filteredRows);
        $this->assertSame('USD', $filteredRows[0]['currency']);
        $this->assertSame('رایانه دفتر اصلی', $filteredRows[0]['name']);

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
            'fixed_assets',
            'csv',
            [
                'currency' => 'usd',
                'status' => 'disposed',
                'branch_id' => $otherBranch->getKey(),
                'from' => '2026-12-01',
                'to' => '2026-12-31',
            ],
            [],
            'fixed-assets-export-0001',
        );
        $filters = json_decode(
            (string) DB::table('data_exports')->where('id', $exportId)->value('filters'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame('USD', $filters['currency']);
        $this->assertSame('disposed', $filters['status']);
        $this->assertSame((int) $otherBranch->getKey(), $filters['branch_id']);
        $this->assertSame('disposed', DB::table('fixed_assets')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $disposed->getKey())
            ->value('status'));
        $this->assertDatabaseHas('fixed_assets', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $active->getKey(),
            'status' => 'active',
        ]);
    }

    public function test_fixed_asset_export_rejects_unknown_status_and_invalid_currency(): void
    {
        [$owner, , $workspace] = $this->business();
        $exports = app(DataExportService::class);

        try {
            $exports->create(
                (int) $workspace->getKey(),
                $owner,
                'fixed_assets',
                'csv',
                ['status' => 'deleted'],
                [],
                'fixed-assets-export-invalid-01',
            );
            $this->fail('Unknown fixed asset statuses must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        try {
            $exports->create(
                (int) $workspace->getKey(),
                $owner,
                'fixed_assets',
                'csv',
                ['currency' => 'US'],
                [],
                'fixed-assets-export-invalid-02',
            );
            $this->fail('Invalid fixed asset currency filters must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('currency', $exception->errors());
        }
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
            ['name' => 'فضای کاری خروجی دارایی'],
            ['name' => 'سازمان خروجی دارایی', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $mainBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی دارایی',
            'code' => 'ASSET-01',
            'is_main' => true,
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم دارایی',
            'code' => 'ASSET-02',
            'is_main' => false,
        ]);

        return [$owner, $tenant, $workspace, $mainBranch, $otherBranch];
    }

    private function assetData(string $code, string $name, int $branchId): array
    {
        return [
            'asset_code' => $code,
            'name' => $name,
            'category' => 'تجهیزات فناوری',
            'manufacturer' => 'Lenya Hardware',
            'model' => 'Workstation',
            'serial_number' => 'SN-'.$code,
            'acquired_on' => '2026-11-20',
            'acquisition_cost' => '1250.0000',
            'currency' => 'USD',
            'branch_id' => $branchId,
            'location' => 'دفتر اصلی',
            'custodian_user_id' => null,
            'source_reference' => 'ERP-FA-'.$code,
            'notes' => 'یادداشت خصوصی دارایی',
        ];
    }
}

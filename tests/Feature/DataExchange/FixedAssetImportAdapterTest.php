<?php

namespace Tests\Feature\DataExchange;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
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

final class FixedAssetImportAdapterTest extends TestCase
{
    use RefreshDatabase;

    public function test_fixed_asset_import_creates_immutable_registration_history_and_rechecks_duplicates(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->business();
        $registry = app(ImportAdapterRegistry::class);
        $catalog = $registry->catalog();

        $this->assertArrayHasKey('fixed_assets', $catalog);
        $adapter = $registry->get('fixed_assets');
        $this->assertInstanceOf(\App\Services\DataExchange\PermissionAwareImportAdapter::class, $adapter);
        $this->assertSame('finance.manage', $adapter->requiredPermission());

        $row = $this->assetRow('LAP-IMP-001', 'دارایی واردشده', $branch->code);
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
            'fixed-asset-import-row-0001',
        );

        $this->assertSame('imported', $result['status']);
        $assetId = (int) $result['resource_id'];

        $this->assertDatabaseHas('fixed_assets', [
            'id' => $assetId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'asset_code' => 'LAP-IMP-001',
            'name' => 'دارایی واردشده',
            'category' => 'تجهیزات فناوری',
            'acquisition_cost' => '1250.0000',
            'currency' => 'USD',
            'source_reference' => 'ERP-FA-001',
            'status' => 'active',
            'revision' => 1,
        ]);
        $this->assertDatabaseHas('fixed_asset_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'fixed_asset_id' => $assetId,
            'revision' => 1,
            'event_type' => 'registered',
            'to_status' => 'active',
            'actor_id' => $owner->getKey(),
        ]);

        // Simulate a stale Dry Run snapshot: no duplicate object is supplied,
        // but the same asset code now exists when the row is applied.
        $replay = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            $row,
            null,
            'skip',
            'fixed-asset-import-row-0002',
        );
        $this->assertSame('skipped', $replay['status']);
        $this->assertSame($assetId, (int) $replay['resource_id']);

        $rejectedUpdate = $adapter->importRow(
            app(SharedOperationsService::class),
            (int) $workspace->getKey(),
            $owner,
            [...$row, 'name' => 'نام جدید نباید جایگزین شود'],
            null,
            'update',
            'fixed-asset-import-row-0003',
        );
        $this->assertSame('rejected', $rejectedUpdate['status']);

        $this->assertDatabaseHas('fixed_assets', [
            'id' => $assetId,
            'name' => 'دارایی واردشده',
            'revision' => 1,
        ]);
        $this->assertSame(1, DB::table('fixed_asset_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('fixed_asset_id', $assetId)
            ->count());
    }

    public function test_fixed_asset_import_rejects_invalid_values_and_branch_deactivated_after_dry_run(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->business();
        $adapter = app(ImportAdapterRegistry::class)->get('fixed_assets');

        $invalid = $adapter->validateRow([
            ...$this->assetRow('BAD CODE', 'نام نامعتبر', $branch->code),
            'name' => str_repeat('x', 161),
            'category' => str_repeat('c', 101),
            'acquired_on' => '2026-02-31',
            'acquisition_cost' => '-1.0000',
            'currency' => 'US',
        ], (int) $tenant->getKey(), (int) $workspace->getKey());

        foreach (['asset_code', 'name', 'category', 'acquired_on', 'acquisition_cost', 'currency'] as $field) {
            $this->assertArrayHasKey($field, $invalid);
        }

        $row = $this->assetRow('LAP-IMP-002', 'دارایی شعبه غیرفعال', $branch->code);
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
                'fixed-asset-import-inactive-0001',
            );
            $this->fail('A branch deactivated after Dry Run must not receive imported fixed assets.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch_code', $exception->errors());
        }

        $this->assertDatabaseMissing('fixed_assets', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'asset_code' => 'LAP-IMP-002',
        ]);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: \App\Models\Branch}
     */
    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری ورود دارایی ثابت'],
            ['name' => 'سازمان ورود دارایی ثابت', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه ورود دارایی',
            'code' => 'FA-IMPORT',
            'is_main' => true,
        ]);

        return [$owner, $tenant, $workspace, $branch];
    }

    private function assetRow(string $assetCode, string $name, string $branchCode): array
    {
        return [
            'asset_code' => $assetCode,
            'name' => $name,
            'category' => 'تجهیزات فناوری',
            'manufacturer' => 'Lenya Hardware',
            'model' => 'Workstation',
            'serial_number' => 'SN-'.$assetCode,
            'acquired_on' => '2026-11-20',
            'acquisition_cost' => '1250.0000',
            'currency' => 'USD',
            'source_reference' => 'ERP-FA-001',
            'branch_code' => $branchCode,
            'location' => 'دفتر اصلی',
        ];
    }
}

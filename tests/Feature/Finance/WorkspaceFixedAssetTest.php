<?php

namespace Tests\Feature\Finance;

use App\Models\Branch;
use App\Models\FixedAssetEvent;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\FixedAssets\WorkspaceFixedAssetService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class WorkspaceFixedAssetTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_register_transfer_and_dispose_an_asset_with_immutable_history(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();
        $origin = $this->branch($workspace, $owner, 'دارایی مرکزی', 'ASSET-CENTRAL', true);
        $destination = $this->branch($workspace, $owner, 'دارایی شعبه دوم', 'ASSET-SECOND', false);
        $service = app(WorkspaceFixedAssetService::class);
        $ledgerEntriesBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $asset = $service->create($workspace, $owner, $this->assetData($origin));

        $this->assertDatabaseHas('fixed_assets', [
            'id' => $asset->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $origin->getKey(),
            'asset_code' => 'LNY-ASSET-001',
            'status' => 'active',
            'revision' => 1,
        ]);
        $this->assertDatabaseHas('fixed_asset_events', [
            'fixed_asset_id' => $asset->getKey(),
            'revision' => 1,
            'event_type' => 'registered',
            'to_status' => 'active',
        ]);

        $asset = $service->update($workspace, $asset, $owner, [
            'name' => 'رایانه مهندسی به‌روزشده',
            'location' => 'اتاق فنی',
        ]);
        $this->assertSame(2, (int) $asset->revision);

        $asset = $service->transfer($workspace, $asset, $owner, [
            'branch_id' => $destination->getKey(),
            'custodian_user_id' => null,
            'location' => 'اتاق سرور شعبه دوم',
            'reason' => 'انتقال برای استفاده عملیاتی شعبه دوم',
        ]);
        $this->assertSame((int) $destination->getKey(), (int) $asset->branch_id);
        $this->assertSame(3, (int) $asset->revision);
        $this->assertDatabaseHas('fixed_asset_events', [
            'fixed_asset_id' => $asset->getKey(),
            'event_type' => 'transferred',
            'revision' => 3,
        ]);

        $asset = $service->transition($workspace, $asset, $owner, [
            'to_status' => 'maintenance',
            'reason' => 'بازبینی دوره‌ای',
        ]);
        $this->assertSame('maintenance', $asset->status);

        $asset = $service->transition($workspace, $asset, $owner, [
            'to_status' => 'active',
            'reason' => 'پایان سرویس دوره‌ای',
        ]);
        $this->assertSame('active', $asset->status);

        $disposedAt = now()->addMonth()->toDateString();
        $asset = $service->transition($workspace, $asset, $owner, [
            'to_status' => 'disposed',
            'disposed_at' => $disposedAt,
            'reason' => 'پایان عمر مفید و خروج از چرخه استفاده',
        ]);

        $this->assertSame('disposed', $asset->status);
        $this->assertSame($disposedAt, $asset->disposed_at->toDateString());
        $this->assertSame(6, (int) $asset->revision);
        $this->assertSame(6, FixedAssetEvent::query()->where('fixed_asset_id', $asset->getKey())->count());
        $this->assertSame(
            $ledgerEntriesBefore,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'Fixed-asset register operations must not silently post accounting entries.',
        );

        try {
            $service->transition($workspace, $asset, $owner, [
                'to_status' => 'active',
                'reason' => 'تلاش برای فعال‌سازی دارایی اسقاط‌شده',
            ]);
            $this->fail('Disposed assets must remain terminal.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('to_status', $exception->errors());
        }

        $event = FixedAssetEvent::query()
            ->where('fixed_asset_id', $asset->getKey())
            ->orderBy('revision')
            ->firstOrFail();

        try {
            $event->update(['event_type' => 'tampered']);
            $this->fail('Fixed-asset history must be immutable.');
        } catch (LogicException) {
            $this->assertDatabaseHas('fixed_asset_events', [
                'id' => $event->getKey(),
                'event_type' => 'registered',
            ]);
        }

        try {
            $event->delete();
            $this->fail('Fixed-asset history must not be deletable.');
        } catch (LogicException) {
            $this->assertDatabaseHas('fixed_asset_events', [
                'id' => $event->getKey(),
                'event_type' => 'registered',
            ]);
        }
    }

    public function test_asset_code_and_acquisition_amount_validation_prevent_invalid_register_rows(): void
    {
        [$owner, , $workspace] = $this->businessWorkspace();
        $branch = $this->branch($workspace, $owner, 'شعبه اعتبارسنجی', 'ASSET-VALIDATION', true);
        $service = app(WorkspaceFixedAssetService::class);
        $data = $this->assetData($branch);

        $asset = $service->create($workspace, $owner, $data);
        $this->assertSame('LNY-ASSET-001', $asset->asset_code);

        try {
            $service->create($workspace, $owner, $data);
            $this->fail('Duplicate asset codes must be rejected inside the Workspace.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('asset_code', $exception->errors());
        }

        $invalidAmount = $this->assetData($branch);
        $invalidAmount['asset_code'] = 'LNY-ASSET-NEGATIVE';
        $invalidAmount['acquisition_cost'] = '-1.0000';

        try {
            $service->create($workspace, $owner, $invalidAmount);
            $this->fail('A negative acquisition amount must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('acquisition_cost', $exception->errors());
        }

        $this->assertDatabaseCount('fixed_assets', 1);
    }

    public function test_branch_and_tenant_boundaries_prevent_asset_idor(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();
        $allowedBranch = $this->branch($workspace, $owner, 'شعبه مجاز اموال', 'ASSET-ALLOWED', true);
        $restrictedBranch = $this->branch($workspace, $owner, 'شعبه غیرمجاز اموال', 'ASSET-RESTRICTED', false);
        $service = app(WorkspaceFixedAssetService::class);

        $restrictedAsset = $service->create($workspace, $owner, $this->assetData($restrictedBranch));

        $branchManager = User::factory()->create();
        $tenant->users()->attach($branchManager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($branchManager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $allowedBranch->getKey(),
            'user_id' => $branchManager->getKey(),
            'role' => 'branch_manager',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $service->update($workspace, $restrictedAsset, $branchManager, [
                'name' => 'تغییر غیرمجاز از شعبه دیگر',
            ]);
            $this->fail('A branch manager must not update an asset in another branch.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('fixed_assets', [
                'id' => $restrictedAsset->getKey(),
                'branch_id' => $restrictedBranch->getKey(),
                'name' => 'رایانه مهندسی',
                'revision' => 1,
            ]);
        }

        [$foreignOwner, , $foreignWorkspace] = $this->businessWorkspace();

        try {
            $service->update($workspace, $restrictedAsset, $foreignOwner, [
                'name' => 'تغییر بین Tenantها',
            ]);
            $this->fail('A foreign Tenant must not mutate another Workspace asset.');
        } catch (ModelNotFoundException) {
            $this->assertDatabaseHas('fixed_assets', [
                'id' => $restrictedAsset->getKey(),
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'revision' => 1,
            ]);
        }

        $this->assertNotSame((int) $workspace->getKey(), (int) $foreignWorkspace->getKey());
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function businessWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری ثبت اموال'],
            [
                'name' => 'سازمان ثبت اموال',
                'business_type' => 'retail',
            ],
        );

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function branch(
        Workspace $workspace,
        User $owner,
        string $name,
        string $code,
        bool $main,
    ): Branch {
        return app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => $name,
            'code' => $code,
            'is_main' => $main,
        ]);
    }

    private function assetData(Branch $branch): array
    {
        return [
            'asset_code' => 'LNY-ASSET-001',
            'name' => 'رایانه مهندسی',
            'category' => 'تجهیزات فناوری اطلاعات',
            'manufacturer' => 'Lenya Lab',
            'model' => 'Workstation',
            'serial_number' => 'SERIAL-001',
            'acquired_on' => now()->subYear()->toDateString(),
            'acquisition_cost' => '2500.0000',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
            'custodian_user_id' => null,
            'location' => 'ساختمان مرکزی',
            'notes' => 'دارایی آزمایشی',
        ];
    }
}

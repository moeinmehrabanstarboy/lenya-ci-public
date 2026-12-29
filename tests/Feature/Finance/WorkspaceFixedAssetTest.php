<?php

namespace Tests\Feature\Finance;

use App\Models\Branch;
use App\Models\FixedAssetEvent;
use App\Models\FixedAssetStocktakeItem;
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
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class WorkspaceFixedAssetTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabled_account_cannot_register_fixed_asset_through_service(): void
    {
        [$owner, , $workspace] = $this->businessWorkspace();
        $branch = $this->branch($workspace, $owner, 'شعبه آزمون حساب غیرفعال', 'ASSET-DISABLED', true);
        $owner->forceFill(['disabled_at' => now()])->save();

        $this->expectException(AuthorizationException::class);

        app(WorkspaceFixedAssetService::class)->create(
            $workspace,
            $owner,
            $this->assetData($branch),
        );
    }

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

        $registration = $this->assetData($origin);
        $registration['source_reference'] = 'PO-REF-001';
        $asset = $service->create($workspace, $owner, $registration);

        $this->assertDatabaseHas('fixed_assets', [
            'id' => $asset->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $origin->getKey(),
            'asset_code' => 'LNY-ASSET-001',
            'source_reference' => 'PO-REF-001',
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
            'source_reference' => 'PO-REF-UPDATED',
        ]);
        $this->assertSame(2, (int) $asset->revision);
        $this->assertSame('PO-REF-UPDATED', $asset->source_reference);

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
        $allowedData = $this->assetData($allowedBranch);
        $allowedData['asset_code'] = 'ASSET-ALLOWED-EXPORT';
        $allowedData['serial_number'] = 'SERIAL-ALLOWED-EXPORT';
        $allowedAsset = $service->create($workspace, $owner, $allowedData);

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

        $registerExport = $this->actingAs($branchManager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.fixed-assets.export', [
                'workspace' => $workspace->getKey(),
            ]));
        $registerExport->assertOk();
        $registerCsv = $registerExport->streamedContent();
        $this->assertStringContainsString('ASSET-ALLOWED-EXPORT', $registerCsv);
        $this->assertStringNotContainsString($restrictedAsset->asset_code, $registerCsv);

        // HTTP dispatch clears request-scoped services; re-establish the
        // fixture tenant before continuing with direct domain-service calls.
        app(CurrentTenant::class)->set($tenant);
        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری دیگر در همان Tenant'],
            [
                'name' => 'سازمان دوم همان Tenant',
                'business_type' => 'retail',
            ],
        );

        $this->actingAs($branchManager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.fixed-assets.index', [
                'workspace' => $otherWorkspace->getKey(),
            ]))
            ->assertForbidden();

        app(CurrentTenant::class)->set($tenant);

        try {
            $service->update($otherWorkspace, $restrictedAsset, $owner, [
                'name' => 'تغییر از Workspace دیگر همان Tenant',
            ]);
            $this->fail('A Workspace must not mutate an asset owned by another Workspace in the same Tenant.');
        } catch (ModelNotFoundException) {
            $this->assertDatabaseHas('fixed_assets', [
                'id' => $restrictedAsset->getKey(),
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'revision' => 1,
            ]);
        }

        [$foreignOwner, $foreignTenant, $foreignWorkspace] = $this->businessWorkspace();

        $this->actingAs($foreignOwner)
            ->withSession(['current_tenant_id' => $foreignTenant->getKey()])
            ->get(route('workspaces.fixed-assets.index', [
                'workspace' => $workspace->getKey(),
            ]))
            ->assertNotFound();

        app(CurrentTenant::class)->set($foreignTenant);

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

    public function test_registration_rejects_invalid_date_currency_and_nonmember_custodian(): void
    {
        [$owner, , $workspace] = $this->businessWorkspace();
        $branch = $this->branch($workspace, $owner, 'شعبه اعتبارسنجی تکمیلی', 'ASSET-VALIDATION-2', true);
        $service = app(WorkspaceFixedAssetService::class);

        $invalidDate = $this->assetData($branch);
        $invalidDate['asset_code'] = 'LNY-ASSET-BAD-DATE';
        $invalidDate['acquired_on'] = '2026-02-31';

        try {
            $service->create($workspace, $owner, $invalidDate);
            $this->fail('Impossible acquisition dates must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('acquired_on', $exception->errors());
        }

        $invalidCurrency = $this->assetData($branch);
        $invalidCurrency['asset_code'] = 'LNY-ASSET-BAD-CURRENCY';
        $invalidCurrency['currency'] = 'US';

        try {
            $service->create($workspace, $owner, $invalidCurrency);
            $this->fail('Invalid currency codes must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('currency', $exception->errors());
        }

        $outsider = User::factory()->create();
        $invalidCustodian = $this->assetData($branch);
        $invalidCustodian['asset_code'] = 'LNY-ASSET-OUTSIDER';
        $invalidCustodian['custodian_user_id'] = $outsider->getKey();

        try {
            $service->create($workspace, $owner, $invalidCustodian);
            $this->fail('A user outside the active Tenant and Workspace must not be assigned as custodian.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('custodian_user_id', $exception->errors());
        }

        $this->assertDatabaseCount('fixed_assets', 0);
    }

    public function test_branch_viewer_cannot_mutate_an_asset_even_with_misconfigured_finance_manage_grant(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();
        $branch = $this->branch($workspace, $owner, 'شعبه مشاهده‌گر دارایی', 'ASSET-VIEWER', true);
        $asset = app(WorkspaceFixedAssetService::class)->create(
            $workspace,
            $owner,
            $this->assetData($branch),
        );

        $viewer = User::factory()->create();
        $tenant->users()->attach($viewer->getKey(), ['role' => 'member']);
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'fixed-asset-branch-viewer',
            'name' => 'Fixed asset branch viewer',
            'permissions' => json_encode(['finance.view', 'finance.manage'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $workspace->users()->attach($viewer->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'fixed-asset-branch-viewer',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $viewer->getKey(),
            'role' => 'viewer',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            app(WorkspaceFixedAssetService::class)->update($workspace, $asset, $viewer, [
                'name' => 'تغییر غیرمجاز توسط مشاهده‌گر',
            ]);
            $this->fail('Branch viewers must not mutate fixed assets, even if a custom role is over-granted.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('fixed_assets', [
                'id' => $asset->getKey(),
                'name' => 'رایانه مهندسی',
                'revision' => 1,
            ]);
        }

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.fixed-assets.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', false)
                ->where('assets.0.canManage', false)
            );
    }

    public function test_fixed_asset_index_filters_by_branch_category_and_status(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();
        $branchOne = $this->branch($workspace, $owner, 'شعبه فیلتر یک', 'ASSET-FILTER-1', true);
        $branchTwo = $this->branch($workspace, $owner, 'شعبه فیلتر دو', 'ASSET-FILTER-2', false);
        $service = app(WorkspaceFixedAssetService::class);

        $first = $this->assetData($branchOne);
        $first['asset_code'] = 'ASSET-FILTER-IT-01';
        $first['category'] = 'تجهیزات فناوری اطلاعات';
        $service->create($workspace, $owner, $first);

        $second = $this->assetData($branchTwo);
        $second['asset_code'] = 'ASSET-FILTER-ADMIN-02';
        $second['category'] = 'تجهیزات اداری';
        $second['name'] = 'چاپگر اداری';
        $second['serial_number'] = 'SERIAL-ADMIN-02';
        $secondAsset = $service->create($workspace, $owner, $second);
        $service->transition($workspace, $secondAsset, $owner, [
            'to_status' => 'maintenance',
            'reason' => 'آزمون فیلتر وضعیت',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.fixed-assets.index', [
                'workspace' => $workspace->getKey(),
                'category' => 'تجهیزات اداری',
                'branch_id' => (string) $branchTwo->getKey(),
                'status' => 'maintenance',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/fixed-assets/index')
                ->where('filters.category', 'تجهیزات اداری')
                ->where('filters.branchId', (string) $branchTwo->getKey())
                ->where('filters.status', 'maintenance')
                ->has('assets', 1)
                ->where('assets.0.assetCode', 'ASSET-FILTER-ADMIN-02')
                ->where('assets.0.status', 'maintenance')
                ->where('assets.0.sourceReference', null)
            );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.fixed-assets.index', [
                'workspace' => $workspace->getKey(),
                'branch_id' => 'unassigned',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('assets', 0)
                ->where('filters.branchId', 'unassigned')
            );
    }

    public function test_fixed_asset_register_export_is_branch_filtered_formula_safe_and_excludes_financial_notes(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();
        $branchOne = $this->branch($workspace, $owner, 'شعبه خروجی یک', 'ASSET-EXPORT-1', true);
        $branchTwo = $this->branch($workspace, $owner, 'شعبه خروجی دو', 'ASSET-EXPORT-2', false);
        $service = app(WorkspaceFixedAssetService::class);

        $firstData = $this->assetData($branchOne);
        $firstData['asset_code'] = 'ASSET-EXPORT-001';
        $firstData['location'] = '=1+1';
        $firstData['notes'] = 'یادداشت خصوصی آزمایشی';
        $service->create($workspace, $owner, $firstData);

        $secondData = $this->assetData($branchTwo);
        $secondData['asset_code'] = 'ASSET-EXPORT-002';
        $secondData['name'] = 'دارایی شعبه دوم';
        $secondData['serial_number'] = 'SERIAL-EXPORT-002';
        $service->create($workspace, $owner, $secondData);

        $export = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.fixed-assets.export', [
                'workspace' => $workspace->getKey(),
                'branch_id' => (string) $branchOne->getKey(),
                'category' => 'تجهیزات فناوری اطلاعات',
            ]));

        $export->assertOk();
        $cacheControl = strtolower((string) $export->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('text/csv', (string) $export->headers->get('Content-Type'));
        $csv = $export->streamedContent();

        $this->assertStringContainsString('ASSET-EXPORT-001', $csv);
        $this->assertStringNotContainsString('ASSET-EXPORT-002', $csv);
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringNotContainsString('یادداشت خصوصی آزمایشی', $csv);
        $this->assertStringNotContainsString('2500.0000', $csv);
        $this->assertStringNotContainsString('source_reference', $csv);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    public function test_physical_stocktake_snapshots_assets_requires_discrepancy_review_and_never_posts_finance(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();
        $branch = $this->branch($workspace, $owner, 'شعبه شمارش فیزیکی', 'ASSET-STOCKTAKE', true);
        $service = app(WorkspaceFixedAssetService::class);

        $firstData = $this->assetData($branch);
        $firstData['asset_code'] = 'ASSET-STOCKTAKE-001';
        $firstData['name'] = '=2+2';
        $first = $service->create($workspace, $owner, $firstData);

        $secondData = $this->assetData($branch);
        $secondData['asset_code'] = 'ASSET-STOCKTAKE-002';
        $secondData['serial_number'] = 'SERIAL-STOCKTAKE-002';
        $secondData['name'] = 'رایانه ثبت‌شده دوم';
        $second = $service->create($workspace, $owner, $secondData);

        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $stocktake = $service->createStocktake($workspace, $owner, [
            'branch_id' => $branch->getKey(),
            'title' => 'شمارش دوره‌ای تجهیزات فناوری',
            'notes' => 'شمارش و بررسی وضعیت فیزیکی دارایی‌ها',
        ]);

        $this->assertSame(2, (int) $stocktake->asset_count);
        $this->assertSame('in_progress', $stocktake->status);

        $items = FixedAssetStocktakeItem::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('stocktake_id', $stocktake->getKey())
            ->get()
            ->keyBy('fixed_asset_id');

        $firstItem = $items->get($first->getKey());
        $secondItem = $items->get($second->getKey());
        $this->assertNotNull($firstItem);
        $this->assertNotNull($secondItem);
        $this->assertSame('ASSET-STOCKTAKE-001', $firstItem->asset_code_snapshot);
        $this->assertSame('pending', $firstItem->result);

        try {
            $service->completeStocktake($workspace, $stocktake, $owner);
            $this->fail('A stocktake with pending items cannot be completed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('stocktake', $exception->errors());
        }

        $foundPayload = [
            'revision' => 1,
            'result' => 'found',
            'observed_condition' => 'good',
            'observed_location' => 'اتاق تجهیزات، طبقه دوم',
            'notes' => '=1+1',
            'idempotency_key' => 'fixed-stocktake-found-item-0001',
        ];
        $countedFirst = $service->recordStocktakeItem(
            $workspace,
            $stocktake,
            $firstItem,
            $owner,
            $foundPayload,
        );
        $eventCountAfterFirstCount = DB::table('fixed_asset_stocktake_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('stocktake_id', $stocktake->getKey())
            ->count();

        $replayedFirst = $service->recordStocktakeItem(
            $workspace,
            $stocktake,
            $firstItem,
            $owner,
            $foundPayload,
        );
        $this->assertSame((int) $countedFirst->revision, (int) $replayedFirst->revision);
        $this->assertSame($eventCountAfterFirstCount, DB::table('fixed_asset_stocktake_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('stocktake_id', $stocktake->getKey())
            ->count());

        try {
            $service->recordStocktakeItem($workspace, $stocktake, $firstItem, $owner, [
                ...$foundPayload,
                'observed_location' => 'محل متفاوت با همان کلید',
            ]);
            $this->fail('An idempotency key cannot be replayed with a different count payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $countedSecond = $service->recordStocktakeItem($workspace, $stocktake, $secondItem, $owner, [
            'revision' => 1,
            'result' => 'missing',
            'notes' => 'دارایی در محل ثبت‌شده یافت نشد.',
            'idempotency_key' => 'fixed-stocktake-missing-item-0001',
        ]);
        $this->assertSame('open', $countedSecond->resolution_status);

        $stocktake->refresh();
        $this->assertSame(2, (int) $stocktake->counted_count);
        $this->assertSame(1, (int) $stocktake->found_count);
        $this->assertSame(1, (int) $stocktake->missing_count);

        try {
            $service->completeStocktake($workspace, $stocktake, $owner);
            $this->fail('An unresolved missing-asset discrepancy must block completion.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('stocktake', $exception->errors());
        }

        $resolutionPayload = [
            'revision' => (int) $countedSecond->resolution_revision,
            'resolution_action' => 'no_change_required',
            'resolution_reference' => null,
            'resolution_note' => 'مدیر محل جایگزین و مسئول نگهداری را بررسی کرد؛ ثبت مغایرت بدون تغییر دارایی بسته شد.',
            'idempotency_key' => 'fixed-stocktake-resolution-0001',
        ];
        $resolved = $service->resolveStocktakeItem(
            $workspace,
            $stocktake,
            $countedSecond,
            $owner,
            $resolutionPayload,
        );
        $resolutionEventCount = DB::table('fixed_asset_stocktake_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('stocktake_id', $stocktake->getKey())
            ->where('event_type', 'item_discrepancy_resolved')
            ->count();

        $replayedResolution = $service->resolveStocktakeItem(
            $workspace,
            $stocktake,
            $countedSecond,
            $owner,
            $resolutionPayload,
        );
        $this->assertSame('resolved', $resolved->resolution_status);
        $this->assertSame((int) $resolved->resolution_revision, (int) $replayedResolution->resolution_revision);
        $this->assertSame(1, $resolutionEventCount);
        $this->assertSame(1, DB::table('fixed_asset_stocktake_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('stocktake_id', $stocktake->getKey())
            ->where('event_type', 'item_discrepancy_resolved')
            ->count());

        $completed = $service->completeStocktake($workspace, $stocktake, $owner);
        $this->assertSame('completed', $completed->status);
        $this->assertSame(2, (int) $completed->asset_count);
        $this->assertSame(1, (int) $completed->found_count);
        $this->assertSame(1, (int) $completed->missing_count);

        $this->assertDatabaseHas('fixed_assets', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $first->getKey(),
            'status' => $first->status,
            'acquisition_cost' => $first->acquisition_cost,
            'last_verification_status' => 'found',
        ]);
        $this->assertDatabaseHas('fixed_assets', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $second->getKey(),
            'status' => $second->status,
            'acquisition_cost' => $second->acquisition_cost,
            'last_verification_status' => 'missing',
        ]);
        $this->assertSame($ledgerCountBefore, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame(2, DB::table('fixed_asset_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_type', 'physical_verification')
            ->whereIn('fixed_asset_id', [$first->getKey(), $second->getKey()])
            ->count());
        $this->assertSame(5, DB::table('fixed_asset_stocktake_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('stocktake_id', $stocktake->getKey())
            ->count());

        $export = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.fixed-assets.stocktakes.export', [
                'workspace' => $workspace->getKey(),
                'stocktake' => $stocktake->getKey(),
            ]));

        $export->assertOk();
        $this->assertEqualsCanonicalizing(
            ['private', 'no-store'],
            array_map('trim', explode(',', (string) $export->headers->get('Cache-Control'))),
        );
        $this->assertStringContainsString('text/csv', (string) $export->headers->get('Content-Type'));
        $csv = $export->streamedContent();
        $this->assertStringContainsString("'=2+2", $csv);
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringNotContainsString('2500.0000', $csv);
    }

    private function businessWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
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

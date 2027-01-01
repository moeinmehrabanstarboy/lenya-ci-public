<?php

namespace Tests\Feature\Financial;

use App\Models\Branch;
use App\Models\FixedAsset;
use App\Models\FixedAssetEvent;
use App\Models\Plan;
use App\Models\User;
use App\Services\FixedAssets\WorkspaceFixedAssetService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Financial\DecimalAmount;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class FixedAssetRegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_open_the_register_and_create_an_asset_with_a_registration_event(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createFixedAssetWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.fixed-assets.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/fixed-assets/index')
                ->where('workspace.id', (int) $workspace->getKey())
                ->where('statusCounts.active', 0)
                ->has('assets', 0)
                ->where('canManage', true)
                ->where('canManageWorkspaceWide', true));

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.fixed-assets.store', $workspace), $this->assetData($branch))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $asset = DB::table('fixed_assets')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('asset_code', 'LAP-001')
            ->first();

        $this->assertNotNull($asset);
        $this->assertSame('active', $asset->status);
        $this->assertSame(
            '1250.0000',
            DecimalAmount::format((string) $asset->acquisition_cost),
        );
        $this->assertDatabaseHas('fixed_asset_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'fixed_asset_id' => $asset->id,
            'revision' => 1,
            'event_type' => 'registered',
            'to_status' => 'active',
            'actor_id' => $owner->getKey(),
        ]);
    }

    public function test_fixed_asset_scanner_resolves_qr_codes_and_respects_branch_scope(): void
    {
        [$owner, $tenant, $workspace, $mainBranch] = $this->createFixedAssetWorkspace();
        $otherBranch = app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            ['name' => 'شعبه اسکن محدود', 'code' => 'ASSET-SCAN-OTHER', 'is_main' => false],
        );

        app(CurrentTenant::class)->set($tenant);
        $service = app(WorkspaceFixedAssetService::class);
        $visible = $service->create($workspace, $owner, [
            ...$this->assetData($mainBranch),
            'asset_code' => 'LAP-SCAN-001',
            'serial_number' => 'SERIAL-SCAN-001',
        ]);
        $hidden = $service->create($workspace, $owner, [
            ...$this->assetData($otherBranch),
            'asset_code' => 'LAP-SCAN-HIDDEN',
            'serial_number' => 'SERIAL-SCAN-HIDDEN',
        ]);
        $hiddenGrai = $service->create($workspace, $owner, [
            ...$this->assetData($otherBranch),
            'asset_code' => 'GRAI-SCAN-HIDDEN',
            'serial_number' => '00036000291452ASSET-RETURN-HIDDEN',
        ]);

        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $mainBranch->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $eventCount = DB::table('fixed_asset_events')
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $this->actingAs($manager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->postJson(route('workspaces.fixed-assets.scanner.resolve', $workspace), [
                'value' => 'LENYA-ASSET:LAP-SCAN-001',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'matched')
            ->assertJsonPath('product.id', (int) $visible->getKey())
            ->assertJsonPath('product.asset_code', 'LAP-SCAN-001')
            ->assertJsonPath('product.type', 'fixed_asset')
            ->assertJsonMissingPath('product.acquisition_cost');

        $this->actingAs($manager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->postJson(route('workspaces.fixed-assets.scanner.resolve', $workspace), [
                'value' => 'SERIAL-SCAN-001',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'matched')
            ->assertJsonPath('product.id', (int) $visible->getKey());

        $this->actingAs($manager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->postJson(route('workspaces.fixed-assets.scanner.resolve', $workspace), [
                'value' => 'LAP-SCAN-HIDDEN',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'unknown');

        $this->actingAs($manager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->postJson(route('workspaces.fixed-assets.scanner.resolve', $workspace), [
                'value' => '(8003)00036000291452ASSET-RETURN-HIDDEN',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'unknown');

        $this->actingAs($manager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->postJson(route('workspaces.fixed-assets.scanner.resolve', $workspace), [
                'value' => 'UNKNOWN-ASSET-QR',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'unknown');

        $this->assertSame(
            $eventCount,
            DB::table('fixed_asset_events')->where('workspace_id', $workspace->getKey())->count(),
            'Asset lookup is read-only and must not append lifecycle events.',
        );
        $this->assertDatabaseHas('fixed_assets', [
            'id' => $hidden->getKey(),
            'asset_code' => 'LAP-SCAN-HIDDEN',
        ]);
        $this->assertDatabaseHas('fixed_assets', [
            'id' => $hiddenGrai->getKey(),
            'asset_code' => 'GRAI-SCAN-HIDDEN',
            'serial_number' => '00036000291452ASSET-RETURN-HIDDEN',
        ]);
    }

    public function test_fixed_asset_scanner_resolves_gs1_giai_grai_and_mobile_equipment_identifiers(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createFixedAssetWorkspace();
        app(CurrentTenant::class)->set($tenant);
        $service = app(WorkspaceFixedAssetService::class);

        $giaiAsset = $service->create($workspace, $owner, [
            ...$this->assetData($branch),
            'asset_code' => 'GIAI-ASSET-001',
            'serial_number' => 'GIAI-SERIAL-001',
        ]);
        $graiAsset = $service->create($workspace, $owner, [
            ...$this->assetData($branch),
            'asset_code' => 'GRAI-ASSET-001',
            'serial_number' => '00036000291452ASSET-RETURN-01',
        ]);
        $mobileAsset = $service->create($workspace, $owner, [
            ...$this->assetData($branch),
            'asset_code' => 'MOBILE-ASSET-001',
            'serial_number' => '359881234567890',
        ]);

        $eventsBefore = DB::table('fixed_asset_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->postJson(route('workspaces.fixed-assets.scanner.resolve', $workspace), [
                'value' => '(8004)GIAI-SERIAL-001',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'matched')
            ->assertJsonPath('product.id', (int) $giaiAsset->getKey())
            ->assertJsonPath('product.gs1.8004', 'GIAI-SERIAL-001');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->postJson(route('workspaces.fixed-assets.scanner.resolve', $workspace), [
                'value' => ']C1800300036000291452ASSET-RETURN-01',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'matched')
            ->assertJsonPath('product.id', (int) $graiAsset->getKey())
            ->assertJsonPath('product.gs1.8003', '00036000291452ASSET-RETURN-01');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->postJson(route('workspaces.fixed-assets.scanner.resolve', $workspace), [
                'value' => '(8002)359881234567890',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'matched')
            ->assertJsonPath('product.id', (int) $mobileAsset->getKey())
            ->assertJsonPath('product.gs1.8002', '359881234567890');

        $this->assertSame(
            $eventsBefore,
            DB::table('fixed_asset_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'GS1 asset lookup must stay read-only.',
        );
    }

    public function test_fixed_asset_serial_lookup_returns_ambiguous_when_multiple_assets_share_the_exact_serial(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createFixedAssetWorkspace();
        app(CurrentTenant::class)->set($tenant);
        $service = app(WorkspaceFixedAssetService::class);

        $service->create($workspace, $owner, [
            ...$this->assetData($branch),
            'asset_code' => 'DUPLICATE-SERIAL-ASSET-1',
            'serial_number' => 'SHARED-SERIAL-001',
        ]);
        $service->create($workspace, $owner, [
            ...$this->assetData($branch),
            'asset_code' => 'DUPLICATE-SERIAL-ASSET-2',
            'serial_number' => 'SHARED-SERIAL-001',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->postJson(route('workspaces.fixed-assets.scanner.resolve', $workspace), [
                'value' => 'SHARED-SERIAL-001',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'ambiguous');
    }

    public function test_fixed_asset_gs1_scan_does_not_guess_when_multiple_identifiers_match_different_assets(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createFixedAssetWorkspace();
        app(CurrentTenant::class)->set($tenant);
        $service = app(WorkspaceFixedAssetService::class);

        $giaiAsset = $service->create($workspace, $owner, [
            ...$this->assetData($branch),
            'asset_code' => 'GIAI-CONFLICT-001',
        ]);
        $graiAsset = $service->create($workspace, $owner, [
            ...$this->assetData($branch),
            'asset_code' => 'GRAI-CONFLICT-001',
            'serial_number' => '00036000291452ASSET-01',
        ]);

        self::assertNotSame($giaiAsset->getKey(), $graiAsset->getKey());

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->postJson(route('workspaces.fixed-assets.scanner.resolve', $workspace), [
                'value' => '(8004)GIAI-CONFLICT-001(8003)00036000291452ASSET-01',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'ambiguous');
    }

    public function test_fixed_asset_serial_lookup_filters_all_collation_candidates_before_selecting_an_exact_match(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('This regression specifically covers MySQL case-insensitive serial-number collations.');
        }

        [$owner, $tenant, $workspace, $branch] = $this->createFixedAssetWorkspace();
        app(CurrentTenant::class)->set($tenant);
        $service = app(WorkspaceFixedAssetService::class);

        $serialVariants = [
            'serial-case-match-01',
            'Serial-Case-Match-01',
            'sErIaL-cAsE-mAtCh-01',
            'SERIAL-CASE-MATCH-01',
        ];
        $assets = [];
        foreach ($serialVariants as $index => $serialNumber) {
            $assets[] = $service->create($workspace, $owner, [
                ...$this->assetData($branch),
                'asset_code' => 'SERIAL-COLLATION-ASSET-'.($index + 1),
                'serial_number' => $serialNumber,
            ]);
        }

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->postJson(route('workspaces.fixed-assets.scanner.resolve', $workspace), [
                'value' => 'SERIAL-CASE-MATCH-01',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'matched')
            ->assertJsonPath('product.id', (int) $assets[3]->getKey())
            ->assertJsonPath('product.asset_code', 'SERIAL-COLLATION-ASSET-4');
    }

    public function test_negative_acquisition_cost_and_duplicate_asset_codes_are_rejected(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createFixedAssetWorkspace();
        $data = $this->assetData($branch);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.fixed-assets.index', $workspace))
            ->post(route('workspaces.fixed-assets.store', $workspace), [
                ...$data,
                'acquisition_cost' => '-1.0000',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('acquisition_cost');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.fixed-assets.store', $workspace), $data)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.fixed-assets.index', $workspace))
            ->post(route('workspaces.fixed-assets.store', $workspace), [
                ...$data,
                'asset_code' => 'lap-001',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('asset_code');

        $this->assertSame(1, DB::table('fixed_assets')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_asset_lifecycle_is_audited_and_disposal_is_terminal(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createFixedAssetWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.fixed-assets.store', $workspace), $this->assetData($branch))
            ->assertRedirect();

        $assetId = (int) DB::table('fixed_assets')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('id');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.fixed-assets.transition', [$workspace, $assetId]), [
                'to_status' => 'maintenance',
                'reason' => 'سرویس دوره‌ای',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.fixed-assets.transition', [$workspace, $assetId]), [
                'to_status' => 'disposed',
                'reason' => 'پایان عمر مفید',
                'disposed_at' => now()->toDateString(),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('fixed_assets', [
            'id' => $assetId,
            'status' => 'disposed',
            'disposed_reason' => 'پایان عمر مفید',
        ]);
        $this->assertSame(3, DB::table('fixed_asset_events')
            ->where('fixed_asset_id', $assetId)
            ->count());

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.fixed-assets.index', $workspace))
            ->post(route('workspaces.fixed-assets.transition', [$workspace, $assetId]), [
                'to_status' => 'active',
                'reason' => 'تلاش برای فعال‌سازی مجدد',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('to_status');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.fixed-assets.index', $workspace))
            ->post(route('workspaces.fixed-assets.transfer', [$workspace, $assetId]), [
                'branch_id' => $branch->getKey(),
                'location' => 'اتاق جدید',
                'custodian_user_id' => null,
                'reason' => 'تلاش برای انتقال دارایی اسقاط‌شده',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('asset');

        app(CurrentTenant::class)->set($tenant);
        $event = FixedAssetEvent::query()
            ->where('fixed_asset_id', $assetId)
            ->orderBy('revision')
            ->firstOrFail();

        try {
            $event->update(['event_type' => 'tampered']);
            $this->fail('Fixed asset events must reject model updates.');
        } catch (LogicException) {
            $this->assertDatabaseHas('fixed_asset_events', [
                'id' => $event->getKey(),
                'event_type' => 'registered',
            ]);
        }

        try {
            $event->delete();
            $this->fail('Fixed asset events must reject model deletes.');
        } catch (LogicException) {
            $this->assertDatabaseHas('fixed_asset_events', [
                'id' => $event->getKey(),
            ]);
        }
    }

    public function test_branch_and_custodian_ids_must_belong_to_the_active_workspace(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createFixedAssetWorkspace();
        [$foreignOwner, $foreignTenant, $foreignWorkspace, $foreignBranch] = $this->createFixedAssetWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.fixed-assets.index', $workspace))
            ->post(route('workspaces.fixed-assets.store', $workspace), [
                ...$this->assetData($branch),
                'branch_id' => $foreignBranch->getKey(),
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('branch_id');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.fixed-assets.index', $workspace))
            ->post(route('workspaces.fixed-assets.store', $workspace), [
                ...$this->assetData($branch),
                'custodian_user_id' => $foreignOwner->getKey(),
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('custodian_user_id');

        $this->assertSame(0, DB::table('fixed_assets')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame(0, DB::table('fixed_assets')
            ->where('tenant_id', $foreignTenant->getKey())
            ->where('workspace_id', $foreignWorkspace->getKey())
            ->count());
    }

    public function test_branch_scoped_manager_only_sees_and_assigns_assets_within_their_branch(): void
    {
        [$owner, $tenant, $workspace, $mainBranch] = $this->createFixedAssetWorkspace();
        $otherBranch = app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            ['name' => 'شعبه دوم', 'code' => 'ASSET-SECONDARY', 'is_main' => false],
        );

        app(CurrentTenant::class)->set($tenant);
        $service = app(WorkspaceFixedAssetService::class);
        $visibleAsset = $service->create($workspace, $owner, [
            ...$this->assetData($mainBranch),
            'asset_code' => 'MAIN-ASSET',
        ]);
        $hiddenAsset = $service->create($workspace, $owner, [
            ...$this->assetData($otherBranch),
            'asset_code' => 'OTHER-ASSET',
        ]);

        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $mainBranch->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($manager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.fixed-assets.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', true)
                ->where('canManageWorkspaceWide', false)
                ->has('assets', 1)
                ->where('assets.0.id', (int) $visibleAsset->getKey())
                ->has('branches', 1)
                ->where('branches.0.id', (int) $mainBranch->getKey())
                ->has('custodians', 1)
                ->where('custodians.0.id', (int) $manager->getKey()));

        $this->actingAs($manager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.fixed-assets.store', $workspace), [
                ...$this->assetData($otherBranch),
                'asset_code' => 'DENIED-ASSET',
            ])
            ->assertForbidden();

        $this->actingAs($manager)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.fixed-assets.store', $workspace), [
                ...$this->assetData($mainBranch),
                'asset_code' => 'OWN-BRANCH-ASSET',
                'custodian_user_id' => $manager->getKey(),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('fixed_assets', [
            'id' => $hiddenAsset->getKey(),
            'branch_id' => $otherBranch->getKey(),
            'asset_code' => 'OTHER-ASSET',
        ]);
        $this->assertDatabaseHas('fixed_assets', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'asset_code' => 'OWN-BRANCH-ASSET',
            'custodian_user_id' => $manager->getKey(),
        ]);
    }

    public function test_foreign_tenant_cannot_update_an_asset_from_another_workspace(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createFixedAssetWorkspace();

        app(CurrentTenant::class)->set($tenant);
        $asset = FixedAsset::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'custodian_user_id' => null,
            'created_by' => $owner->getKey(),
            'asset_code' => 'ISOLATED-001',
            'name' => 'دارایی ایزوله',
            'category' => 'تجهیزات',
            'acquired_on' => now()->toDateString(),
            'acquisition_cost' => '100.0000',
            'currency' => 'USD',
            'status' => 'active',
            'revision' => 1,
        ]);

        $foreignOwner = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($foreignOwner);

        try {
            app(WorkspaceFixedAssetService::class)
                ->update($workspace, $asset, $owner, ['name' => 'تغییر غیرمجاز']);

            $this->fail('A foreign active Tenant must not update this Workspace asset.');
        } catch (ModelNotFoundException) {
            $this->assertDatabaseHas('fixed_assets', [
                'id' => $asset->getKey(),
                'tenant_id' => $tenant->getKey(),
                'name' => 'دارایی ایزوله',
                'revision' => 1,
            ]);
        }
    }

    public function test_database_rejects_mutation_and_deletion_of_fixed_asset_event_history(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createFixedAssetWorkspace();
        app(CurrentTenant::class)->set($tenant);

        $asset = app(WorkspaceFixedAssetService::class)->create(
            $workspace,
            $owner,
            $this->assetData($branch),
        );
        $event = DB::table('fixed_asset_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('fixed_asset_id', $asset->getKey())
            ->firstOrFail();

        try {
            DB::table('fixed_asset_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $event->id)
                ->update(['event_type' => 'tampered']);
            $this->fail('Fixed asset event history must reject direct database updates.');
        } catch (QueryException) {
            $this->assertDatabaseHas('fixed_asset_events', [
                'id' => $event->id,
                'event_type' => 'registered',
                'revision' => 1,
            ]);
        }

        try {
            DB::table('fixed_asset_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $event->id)
                ->delete();
            $this->fail('Fixed asset event history must reject direct database deletes.');
        } catch (QueryException) {
            $this->assertDatabaseHas('fixed_asset_events', [
                'id' => $event->id,
                'event_type' => 'registered',
                'revision' => 1,
            ]);
        }

        try {
            (require database_path('migrations/2026_12_26_000300_enforce_fixed_asset_event_immutability.php'))->down();
            $this->fail('Retained fixed asset events must prevent rollback of their immutability guard.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('immutable audit evidence', $exception->getMessage());
        }
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch}
     */
    private function createFixedAssetWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری دارایی‌ها'],
            [
                'name' => 'سازمان دارایی‌ها',
                'business_type' => 'retail',
            ],
        );
        $branch = app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'شعبه دارایی‌ها',
                'code' => 'ASSET-MAIN',
                'is_main' => true,
            ],
        );

        return [$owner, $tenant, $workspace, $branch];
    }

    /**
     * @return array<string, mixed>
     */
    private function assetData(Branch $branch): array
    {
        return [
            'asset_code' => 'LAP-001',
            'name' => 'رایانه دفتر',
            'category' => 'تجهیزات فناوری',
            'manufacturer' => 'Lenya Hardware',
            'model' => 'Workstation',
            'serial_number' => 'SN-001',
            'acquired_on' => now()->subMonth()->toDateString(),
            'acquisition_cost' => '1250.0000',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
            'location' => 'دفتر مرکزی',
            'custodian_user_id' => null,
            'notes' => 'ثبت آزمایشی',
        ];
    }
}

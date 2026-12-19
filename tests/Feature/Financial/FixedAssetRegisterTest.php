<?php

namespace Tests\Feature\Financial;

use App\Models\FixedAsset;
use App\Models\FixedAssetEvent;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
        $this->assertSame('1250.0000', $asset->acquisition_cost);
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
            app(\App\Services\FixedAssets\WorkspaceFixedAssetService::class)
                ->update($workspace, $asset, $owner, ['name' => 'تغییر غیرمجاز']);

            $this->fail('A foreign active Tenant must not update this Workspace asset.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertDatabaseHas('fixed_assets', [
                'id' => $asset->getKey(),
                'tenant_id' => $tenant->getKey(),
                'name' => 'دارایی ایزوله',
                'revision' => 1,
            ]);
        }
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: \App\Models\Branch}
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
    private function assetData(\App\Models\Branch $branch): array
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

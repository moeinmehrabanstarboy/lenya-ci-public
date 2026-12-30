<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Models\WorkspaceBrand;
use App\Models\WorkspaceBrandAsset;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\UpdateWorkspaceBrand;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

final class WorkspaceBrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_brand_updates_are_workspace_scoped_and_audited(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $brand = app(UpdateWorkspaceBrand::class)->execute($workspace, $owner, [
            'display_name' => 'فروشگاه آفتاب',
            'slogan' => 'کیفیت در انتخاب',
            'description' => 'معرفی کوتاه فروشگاه',
        ]);

        $this->assertSame('فروشگاه آفتاب', $brand->display_name);
        $this->assertSame('کیفیت در انتخاب', $brand->slogan);
        $this->assertSame(1, (int) $brand->revision);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.brand.updated',
            'subject_type' => 'workspace_brand',
            'subject_id' => $brand->getKey(),
        ]);

        $this->assertDatabaseHas('organizations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'سازمان برند',
        ]);
    }

    public function test_disabled_account_cannot_update_workspace_brand_through_service(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->assertNull($owner->disabled_at, 'The fixture intentionally retains a stale service-actor User instance.');

        $this->expectException(AuthorizationException::class);

        app(UpdateWorkspaceBrand::class)->execute($workspace, $owner, [
            'display_name' => 'نباید ذخیره شود',
            'slogan' => null,
            'description' => null,
        ]);
    }

    public function test_user_from_another_tenant_cannot_change_workspace_brand(): void
    {
        [, , $workspace] = $this->createBusinessWorkspace();

        $otherOwner = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);
        app(CurrentTenant::class)->set($otherTenant);

        $this->actingAs($otherOwner)
            ->withSession(['current_tenant_id' => $otherTenant->getKey()])
            ->get(route('workspaces.branding.edit', [
                'workspace' => $workspace->getKey(),
            ]))
            ->assertNotFound();

        app(CurrentTenant::class)->set($otherTenant);
        $this->expectException(NotFoundHttpException::class);

        app(UpdateWorkspaceBrand::class)->execute($workspace, $otherOwner, [
            'display_name' => 'غیرمجاز',
            'slogan' => null,
            'description' => null,
        ]);
    }

    public function test_workspace_logo_upload_accepts_validated_raster_and_keeps_private_versioned_asset(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        Storage::fake('local');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.branding.assets.store', $workspace), [
                'variant' => 'primary',
                'file' => UploadedFile::fake()->image('brand.jpg', 12, 12),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $brand = WorkspaceBrand::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        $asset = WorkspaceBrandAsset::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('variant', 'primary')
            ->firstOrFail();

        $this->assertSame($asset->getKey(), $brand->primary_logo_asset_id);
        $this->assertSame('image/jpeg', $asset->mime_type);
        $this->assertSame('local', $asset->disk);
        $this->assertSame(1, (int) $asset->revision);
        $this->assertStringStartsWith(
            sprintf('workspaces/%d/%d/branding/primary/', $tenant->getKey(), $workspace->getKey()),
            $asset->path,
        );
        Storage::disk('local')->assertExists($asset->path);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.brand.logo_uploaded',
            'subject_type' => 'workspace_brand_asset',
            'subject_id' => $asset->getKey(),
        ]);
    }

    public function test_dashboard_projects_workspace_logos_for_each_theme_variant(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $assets = [];

        foreach (['primary', 'light', 'dark', 'symbol'] as $variant) {
            $assets[$variant] = WorkspaceBrandAsset::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'variant' => $variant,
                'revision' => 1,
                'disk' => 'local',
                'path' => sprintf(
                    'workspaces/%d/%d/branding/%s/%s.png',
                    $tenant->getKey(),
                    $workspace->getKey(),
                    $variant,
                    $variant,
                ),
                'mime_type' => 'image/png',
                'size_bytes' => 128,
                'sha256' => hash('sha256', $variant),
                'original_name' => $variant.'.png',
                'width' => 24,
                'height' => 24,
                'created_by' => $owner->getKey(),
            ]);
        }

        WorkspaceBrand::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'primary_logo_asset_id' => $assets['primary']->getKey(),
            'light_logo_asset_id' => $assets['light']->getKey(),
            'dark_logo_asset_id' => $assets['dark']->getKey(),
            'symbol_logo_asset_id' => $assets['symbol']->getKey(),
            'revision' => 1,
            'created_by' => $owner->getKey(),
            'updated_by' => $owner->getKey(),
        ]);

        $this->actingAs($owner)
            ->withSession([
                'current_tenant_id' => $tenant->getKey(),
                'current_workspace_id' => $workspace->getKey(),
            ])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('workspaceBrand.workspaceId', $workspace->getKey())
                ->where('workspaceBrand.logoUrl', route('workspaces.branding.assets.show', [
                    'workspace' => $workspace->getKey(),
                    'asset' => $assets['primary']->getKey(),
                ]))
                ->where('workspaceBrand.lightLogoUrl', route('workspaces.branding.assets.show', [
                    'workspace' => $workspace->getKey(),
                    'asset' => $assets['light']->getKey(),
                ]))
                ->where('workspaceBrand.darkLogoUrl', route('workspaces.branding.assets.show', [
                    'workspace' => $workspace->getKey(),
                    'asset' => $assets['dark']->getKey(),
                ]))
                ->where('workspaceBrand.symbolLogoUrl', route('workspaces.branding.assets.show', [
                    'workspace' => $workspace->getKey(),
                    'asset' => $assets['symbol']->getKey(),
                ]))
            );
    }

    public function test_quota_read_only_workspace_hides_brand_write_controls_and_rejects_updates(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $this->mock(EntitlementService::class, function ($mock): void {
            $mock->shouldReceive('snapshotForTenant')
                ->zeroOrMoreTimes()
                ->andReturn(['subscription' => null, 'features' => [], 'writable_business_workspace_ids' => [], 'quotas' => []]);
            $mock->shouldReceive('assertCanWriteBusinessWorkspace')
                ->twice()
                ->andThrow(new AuthorizationException('Workspace is read-only because of plan quota.'));
        });

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.branding.edit', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/branding/edit')
                ->where('canManage', false)
            );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.branding.update', $workspace), [
                'display_name' => 'برند در فضای فقط‌خواندنی',
                'slogan' => 'این تغییر نباید ذخیره شود',
                'description' => 'آزمون محدودیت سهمیه',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('workspace_brands', 0);
    }

    public function test_workspace_logo_rejects_svg_and_other_non_raster_content(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.branding.edit', $workspace))
            ->post(route('workspaces.branding.assets.store', $workspace), [
                'variant' => 'primary',
                'file' => UploadedFile::fake()->createWithContent(
                    'brand.svg',
                    '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
                ),
            ])
            ->assertRedirect(route('workspaces.branding.edit', $workspace))
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('workspace_brand_assets', 0);
    }

    public function test_workspace_members_can_view_the_current_brand_logo_but_cannot_edit_brand_settings(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        Storage::fake('local');

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $path = sprintf(
            'workspaces/%d/%d/branding/primary/test.jpg',
            $tenant->getKey(),
            $workspace->getKey(),
        );
        $image = UploadedFile::fake()->image('brand.jpg', 12, 12);
        $imageContents = file_get_contents($image->getRealPath());

        $this->assertIsString($imageContents);
        Storage::disk('local')->put($path, $imageContents);

        $asset = WorkspaceBrandAsset::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'variant' => 'primary',
            'revision' => 1,
            'disk' => 'local',
            'path' => $path,
            'mime_type' => 'image/jpeg',
            'size_bytes' => strlen($imageContents),
            'sha256' => hash('sha256', $imageContents),
            'original_name' => 'brand.jpg',
            'width' => 1,
            'height' => 1,
            'created_by' => $owner->getKey(),
        ]);

        WorkspaceBrand::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'primary_logo_asset_id' => $asset->getKey(),
            'revision' => 1,
            'created_by' => $owner->getKey(),
            'updated_by' => $owner->getKey(),
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.branding.assets.show', [
                'workspace' => $workspace->getKey(),
                'asset' => $asset->getKey(),
            ]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.branding.edit', $workspace))
            ->assertForbidden();
    }

    private function createBusinessWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فروشگاه برند', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان برند', 'business_type' => 'retail'],
        );

        return [$owner, $tenant, $workspace];
    }
}

<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Models\WorkspaceBrand;
use App\Models\WorkspaceBrandAsset;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\UpdateWorkspaceBrand;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

    public function test_user_from_another_tenant_cannot_change_workspace_brand(): void
    {
        [, , $workspace] = $this->createBusinessWorkspace();

        $otherOwner = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);
        app(CurrentTenant::class)->set($otherTenant);

        $this->expectException(AuthorizationException::class);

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

        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l3sAAAAASUVORK5CYII=',
            true,
        );

        $this->assertIsString($png);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.branding.assets.store', $workspace), [
                'variant' => 'primary',
                'file' => UploadedFile::fake()->createWithContent('brand.png', $png),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $brand = WorkspaceBrand::query()
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        $asset = WorkspaceBrandAsset::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('variant', 'primary')
            ->firstOrFail();

        $this->assertSame($asset->getKey(), $brand->primary_logo_asset_id);
        $this->assertSame('image/png', $asset->mime_type);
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
            'workspaces/%d/%d/branding/primary/test.png',
            $tenant->getKey(),
            $workspace->getKey(),
        );
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l3sAAAAASUVORK5CYII=',
            true,
        );
        Storage::disk('local')->put($path, $png);

        $asset = WorkspaceBrandAsset::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'variant' => 'primary',
            'revision' => 1,
            'disk' => 'local',
            'path' => $path,
            'mime_type' => 'image/png',
            'size_bytes' => strlen($png),
            'sha256' => hash('sha256', $png),
            'original_name' => 'brand.png',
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
            ->assertHeader('Content-Type', 'image/png')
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

<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthIndustry;
use App\Models\Growth\GrowthLandingPage;
use App\Models\Growth\GrowthMediaAsset;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GrowthMediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_growth_admin_can_upload_download_update_and_delete_private_media_with_audit_trail(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $this->actingAs($admin)
            ->post('/admin/growth/media', [
                'file' => UploadedFile::fake()->image('hero.png'),
                'alt_text' => 'تصویر سربرگ',
                'caption' => 'تصویر اصلی صفحه فرود',
                'retention_days' => 180,
            ])
            ->assertRedirect();

        $asset = GrowthMediaAsset::query()->firstOrFail();
        $this->assertSame('local', $asset->disk);
        $this->assertStringStartsWith('growth/media/', $asset->path);
        $this->assertSame(64, strlen($asset->sha256));
        $this->assertSame('تصویر سربرگ', $asset->alt_text);
        $this->assertNotNull($asset->retention_until);
        Storage::disk('local')->assertExists($asset->path);
        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'media.asset_uploaded',
            'subject_type' => GrowthMediaAsset::class,
            'subject_id' => $asset->id,
        ]);

        $this->get('/admin/growth/media/'.$asset->id.'/download')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'media.asset_downloaded',
            'subject_id' => $asset->id,
        ]);

        $this->get('/admin/growth/media/'.$asset->id.'/preview')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'media.asset_previewed',
            'subject_id' => $asset->id,
        ]);

        $this->patch('/admin/growth/media/'.$asset->id, [
            'alt_text' => 'متن جایگزین اصلاح‌شده',
            'caption' => 'توضیح جدید',
            'retention_days' => 365,
        ])->assertRedirect();

        $asset->refresh();
        $this->assertSame('متن جایگزین اصلاح‌شده', $asset->alt_text);
        $this->assertSame('توضیح جدید', $asset->caption);
        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'media.asset_updated',
            'subject_id' => $asset->id,
        ]);

        $this->delete('/admin/growth/media/'.$asset->id)->assertRedirect();
        Storage::disk('local')->assertMissing($asset->path);
        $this->assertDatabaseMissing('growth_media_assets', ['id' => $asset->id]);
        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'media.asset_deleted',
            'subject_id' => $asset->id,
        ]);
    }

    public function test_server_upload_quota_rejects_growth_media_before_writing_a_file(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        config([
            'growth.platform_admin_ids' => [$admin->id],
            'upload.server_quota_bytes' => 1,
        ]);

        $this->actingAs($admin)
            ->post('/admin/growth/media', [
                'file' => UploadedFile::fake()->image('quota-full.png'),
                'alt_text' => 'آزمایش سهمیه',
                'retention_days' => 365,
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('growth_media_assets', 0);
        $this->assertDatabaseCount('growth_audit_logs', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('growth/media'));
    }

    public function test_media_is_public_only_when_referenced_by_a_published_landing_page(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $this->actingAs($admin)->post('/admin/growth/media', [
            'file' => UploadedFile::fake()->image('public-hero.png'),
            'alt_text' => 'تصویر صفحه',
            'retention_days' => 365,
        ])->assertRedirect();

        $asset = GrowthMediaAsset::query()->firstOrFail();
        $this->get('/growth/media/'.$asset->id.'/published-preview')->assertNotFound();

        $industry = GrowthIndustry::query()->create([
            'slug' => 'media-publication-test',
            'name' => 'Media test',
            'name_fa' => 'آزمایش رسانه',
            'status' => 'active',
        ]);
        $page = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'media-publication-test',
            'title' => 'صفحه رسانه',
            'sections' => [['title' => 'بخش تصویر', 'media_asset_id' => $asset->id]],
            'status' => 'draft',
        ]);

        $this->get('/growth/media/'.$asset->id.'/published-preview')->assertNotFound();
        $page->update(['status' => 'published', 'published_at' => now()]);

        $this->get('/growth/media/'.$asset->id.'/published-preview')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($admin)
            ->delete('/admin/growth/media/'.$asset->id)
            ->assertConflict();

        $page->update(['status' => 'draft', 'published_at' => null]);
        $this->get('/growth/media/'.$asset->id.'/published-preview')->assertNotFound();
    }

    public function test_retention_pruning_skips_media_referenced_by_published_pages(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);
        Storage::disk('local')->put('growth/media/live.png', 'live');

        $asset = GrowthMediaAsset::query()->create([
            'disk' => 'local',
            'path' => 'growth/media/live.png',
            'original_name' => 'live.png',
            'mime_type' => 'image/png',
            'size_bytes' => 4,
            'sha256' => hash('sha256', 'live'),
            'retention_until' => now()->subDay(),
            'created_by' => $admin->id,
        ]);
        $industry = GrowthIndustry::query()->create([
            'slug' => 'media-retention-test',
            'name' => 'Retention test',
            'name_fa' => 'آزمایش نگهداری',
            'status' => 'active',
        ]);
        GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'media-retention-test',
            'title' => 'صفحه فعال',
            'sections' => [['media_asset_id' => $asset->id]],
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->artisan('growth:media-prune --limit=100')
            ->expectsOutputToContain('referenced by a published landing page')
            ->expectsOutput('Pruned 0 expired Growth media asset(s).')
            ->assertExitCode(0);

        Storage::disk('local')->assertExists($asset->path);
        $this->assertDatabaseHas('growth_media_assets', ['id' => $asset->id]);
    }

    public function test_growth_media_rejects_unsafe_file_types_and_invalid_retention(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $this->actingAs($admin)
            ->post('/admin/growth/media', [
                'file' => UploadedFile::fake()->create('active.svg', 10, 'image/svg+xml'),
                'alt_text' => 'SVG',
                'retention_days' => 365,
            ])
            ->assertSessionHasErrors('file');

        $this->post('/admin/growth/media', [
            'file' => UploadedFile::fake()->image('valid.png'),
            'alt_text' => 'PNG',
            'retention_days' => 29,
        ])->assertSessionHasErrors('retention_days');

        $this->assertDatabaseCount('growth_media_assets', 0);
    }

    public function test_only_configured_growth_admins_can_access_the_media_library(): void
    {
        $admin = User::factory()->create();
        $other = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $this->actingAs($other)
            ->get('/admin/growth/media')
            ->assertForbidden();

        $this->actingAs($other)
            ->post('/admin/growth/media', [
                'file' => UploadedFile::fake()->image('forbidden.png'),
                'retention_days' => 365,
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('growth_media_assets', 0);
    }

    public function test_growth_media_paths_cannot_escape_private_directory_for_read_delete_or_retention_prune(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        Storage::disk('local')->put('exports/private-export.png', 'private export bytes');
        $asset = GrowthMediaAsset::query()->create([
            'disk' => 'local',
            'path' => 'growth/media/../../exports/private-export.png',
            'original_name' => 'private-export.png',
            'mime_type' => 'image/png',
            'size_bytes' => 20,
            'sha256' => hash('sha256', 'private export bytes'),
            'retention_until' => now()->subDay(),
            'created_by' => $admin->id,
        ]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'media-path-traversal-test',
            'name' => 'Media path test',
            'name_fa' => 'آزمون مسیر رسانه',
            'status' => 'active',
        ]);
        $page = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'media-path-traversal-test',
            'title' => 'صفحه منتشرشده',
            'sections' => [['media_asset_id' => $asset->id]],
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->assertFalse($asset->hasSafePrivateStoragePath());
        $this->actingAs($admin)
            ->get('/growth/media/'.$asset->id.'/published-preview')
            ->assertNotFound();

        $page->update(['status' => 'draft']);

        $this->actingAs($admin)
            ->get('/admin/growth/media/'.$asset->id.'/preview')
            ->assertNotFound();
        $this->actingAs($admin)
            ->get('/admin/growth/media/'.$asset->id.'/download')
            ->assertNotFound();
        $this->actingAs($admin)
            ->delete('/admin/growth/media/'.$asset->id)
            ->assertNotFound();

        $this->artisan('growth:media-prune --limit=100')
            ->expectsOutput('Pruned 0 expired Growth media asset(s).')
            ->assertExitCode(0);

        Storage::disk('local')->assertExists('exports/private-export.png');
        $this->assertDatabaseHas('growth_media_assets', ['id' => $asset->id]);
    }

    public function test_growth_media_prune_dry_run_counts_only_unreferenced_private_assets_without_mutating_data(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        Storage::disk('local')->put('growth/media/dry-run-eligible.png', 'eligible');
        Storage::disk('local')->put('growth/media/dry-run-published.png', 'published');

        $eligible = GrowthMediaAsset::query()->create([
            'disk' => 'local',
            'path' => 'growth/media/dry-run-eligible.png',
            'original_name' => 'dry-run-eligible.png',
            'mime_type' => 'image/png',
            'size_bytes' => 8,
            'sha256' => hash('sha256', 'eligible'),
            'retention_until' => now()->subDay(),
            'created_by' => $admin->id,
        ]);
        $published = GrowthMediaAsset::query()->create([
            'disk' => 'local',
            'path' => 'growth/media/dry-run-published.png',
            'original_name' => 'dry-run-published.png',
            'mime_type' => 'image/png',
            'size_bytes' => 9,
            'sha256' => hash('sha256', 'published'),
            'retention_until' => now()->subDay(),
            'created_by' => $admin->id,
        ]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'media-dry-run-retention',
            'name' => 'Media dry run',
            'name_fa' => 'پیش‌نمایش نگهداری رسانه',
            'status' => 'active',
        ]);
        GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'media-dry-run-retention',
            'title' => 'صفحه منتشرشده',
            'sections' => [['media_asset_id' => $published->id]],
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->artisan('growth:media-prune --dry-run --limit=100')
            ->expectsOutput('Dry run: 1 of 2 selected expired Growth media asset(s) are eligible for pruning; no files or records were deleted.')
            ->assertExitCode(0);

        Storage::disk('local')->assertExists($eligible->path);
        Storage::disk('local')->assertExists($published->path);
        $this->assertDatabaseHas('growth_media_assets', ['id' => $eligible->id]);
        $this->assertDatabaseHas('growth_media_assets', ['id' => $published->id]);
        $this->assertDatabaseMissing('growth_audit_logs', [
            'action' => 'media.asset_pruned',
            'subject_id' => $eligible->id,
        ]);
        $this->assertDatabaseHas('platform_retention_status', [
            'job_key' => 'growth_media_assets',
            'last_run_status' => 'succeeded',
            'last_run_mode' => 'dry_run',
            'last_run_selected_count' => 2,
            'last_run_eligible_count' => 1,
            'last_run_affected_count' => 0,
        ]);
    }

    public function test_expired_private_media_is_pruned_and_audited_by_the_scheduled_command(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        Storage::disk('local')->put('growth/media/expired.png', 'expired');
        Storage::disk('local')->put('growth/media/current.png', 'current');

        $expired = GrowthMediaAsset::query()->create([
            'disk' => 'local',
            'path' => 'growth/media/expired.png',
            'original_name' => 'expired.png',
            'mime_type' => 'image/png',
            'size_bytes' => 7,
            'sha256' => hash('sha256', 'expired'),
            'retention_until' => now()->subDay(),
            'created_by' => $admin->id,
        ]);
        $current = GrowthMediaAsset::query()->create([
            'disk' => 'local',
            'path' => 'growth/media/current.png',
            'original_name' => 'current.png',
            'mime_type' => 'image/png',
            'size_bytes' => 7,
            'sha256' => hash('sha256', 'current'),
            'retention_until' => now()->addDay(),
            'created_by' => $admin->id,
        ]);

        $this->artisan('growth:media-prune --limit=100')
            ->expectsOutput('Pruned 1 expired Growth media asset(s).')
            ->assertExitCode(0);

        Storage::disk('local')->assertMissing($expired->path);
        Storage::disk('local')->assertExists($current->path);
        $this->assertDatabaseMissing('growth_media_assets', ['id' => $expired->id]);
        $this->assertDatabaseHas('growth_media_assets', ['id' => $current->id]);
        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'media.asset_pruned',
            'subject_id' => $expired->id,
        ]);
    }

    public function test_growth_admin_can_upload_multiple_private_media_files_in_one_batch(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $this->actingAs($admin)
            ->post('/admin/growth/media', [
                'files' => [
                    UploadedFile::fake()->image('multi-one.png', 640, 480),
                    UploadedFile::fake()->image('multi-two.png', 960, 540),
                ],
                'alt_text' => 'تصاویر مجموعه',
                'caption' => 'رسانه‌های بارگذاری‌شده به‌صورت گروهی',
                'retention_days' => 365,
            ])
            ->assertRedirect();

        $assets = GrowthMediaAsset::query()->orderBy('id')->get();
        $this->assertCount(2, $assets);
        $this->assertDatabaseCount('growth_audit_logs', 2);

        foreach ($assets as $asset) {
            $this->assertSame('local', $asset->disk);
            $this->assertStringStartsWith('growth/media/', $asset->path);
            $this->assertSame('تصاویر مجموعه', $asset->alt_text);
            $this->assertSame('رسانه‌های بارگذاری‌شده به‌صورت گروهی', $asset->caption);
            Storage::disk('local')->assertExists($asset->path);
            $this->assertDatabaseHas('growth_audit_logs', [
                'action' => 'media.asset_uploaded',
                'subject_id' => $asset->id,
            ]);
        }
    }

    public function test_growth_media_batch_rolls_back_all_files_when_shared_quota_is_exceeded(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        $firstFile = UploadedFile::fake()->image('quota-first.png', 640, 480);
        $secondFile = UploadedFile::fake()->image('quota-second.png', 640, 480);
        config([
            'growth.platform_admin_ids' => [$admin->id],
            'upload.server_quota_bytes' => (int) $firstFile->getSize(),
        ]);

        $this->actingAs($admin)
            ->post('/admin/growth/media', [
                'files' => [$firstFile, $secondFile],
                'retention_days' => 365,
            ])
            ->assertSessionHasErrors('files.1');

        $this->assertDatabaseCount('growth_media_assets', 0);
        $this->assertDatabaseCount('growth_audit_logs', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('growth/media'));
    }

}

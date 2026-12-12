<?php

namespace Tests\Feature\Growth;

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
            ->assertHeader('Cache-Control', 'private, no-store, max-age=0')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'media.asset_downloaded',
            'subject_id' => $asset->id,
        ]);

        $this->get('/admin/growth/media/'.$asset->id.'/preview')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'private, no-store, max-age=0')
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
}

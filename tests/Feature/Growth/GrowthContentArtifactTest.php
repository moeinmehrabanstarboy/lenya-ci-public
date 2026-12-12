<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthIndustry;
use App\Models\Growth\GrowthLandingPage;
use App\Models\Growth\GrowthMediaAsset;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GrowthContentArtifactTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_generate_a_printable_poster_from_published_content(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('growth/media/feature.png', 'feature-image');

        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'poster-industry',
            'name' => 'Poster industry',
            'name_fa' => 'صنعت آزمایشی',
            'status' => 'active',
        ]);
        $asset = GrowthMediaAsset::query()->create([
            'disk' => 'local',
            'path' => 'growth/media/feature.png',
            'original_name' => 'feature.png',
            'mime_type' => 'image/png',
            'size_bytes' => 13,
            'sha256' => hash('sha256', 'feature-image'),
            'alt_text' => 'تصویر قابلیت',
            'caption' => 'نمایی از قابلیت',
            'retention_until' => now()->addYear(),
            'created_by' => $admin->id,
        ]);
        $page = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'poster-industry-page',
            'title' => 'پوستر راهکار آزمایشی',
            'meta_title' => 'پوستر راهکار',
            'meta_description' => 'توضیح کوتاه برای پوستر',
            'sections' => [
                ['title' => 'مدیریت هوشمند', 'body' => 'شرح قابلیت', 'items' => [
                    ['title' => 'گزارش‌گیری', 'body' => 'گزارش روشن و دقیق'],
                ], 'media_asset_id' => $asset->id],
            ],
            'status' => 'published',
            'published_at' => now(),
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/growth/content/'.$page->id.'/artifacts/poster');

        $response
            ->assertOk()
            ->assertViewIs('growth.content-artifact')
            ->assertSee('پوستر راهکار آزمایشی')
            ->assertSee('گزارش‌گیری')
            ->assertSee('/admin/growth/media/'.$asset->id.'/preview')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $cacheControl = collect(explode(',', (string) $response->headers->get('Cache-Control')))
            ->map(fn (string $directive): string => strtolower(trim($directive)))
            ->all();

        $this->assertContains('private', $cacheControl);
        $this->assertContains('no-store', $cacheControl);
        $this->assertContains('max-age=0', $cacheControl);

        $this->assertDatabaseHas('growth_audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'content.artifact_generated',
            'subject_id' => $page->id,
        ]);
    }

    public function test_admin_can_generate_full_catalog_from_published_sections(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'catalog-industry',
            'name' => 'Catalog industry',
            'name_fa' => 'صنعت کاتالوگ',
            'status' => 'active',
        ]);
        $page = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'catalog-industry-page',
            'title' => 'کاتالوگ راهکار',
            'meta_description' => 'توضیح کاتالوگ',
            'sections' => [
                ['title' => 'بخش اول', 'body' => 'متن بخش اول'],
                ['title' => 'بخش دوم', 'items' => [
                    ['title' => 'امکان دوم', 'body' => 'شرح امکان دوم'],
                ]],
            ],
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get('/admin/growth/content/'.$page->id.'/artifacts/catalog')
            ->assertOk()
            ->assertSee('کاتالوگ راهکار')
            ->assertSee('بخش اول')
            ->assertSee('بخش دوم')
            ->assertSee('امکان دوم');
    }

    public function test_private_artifacts_require_admin_and_never_render_unpublished_pages(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'private-artifact',
            'name' => 'Private artifact',
            'name_fa' => 'خصوصی',
            'status' => 'active',
        ]);
        $draft = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'private-artifact-draft',
            'title' => 'پیش‌نویس نباید نمایش داده شود',
            'sections' => [['title' => 'پیش‌نویس مخفی']],
            'status' => 'draft',
            'published_at' => null,
        ]);
        $published = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'private-artifact-published',
            'title' => 'صفحه منتشرشده',
            'sections' => [['title' => 'محتوای امن']],
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->get('/admin/growth/content/'.$published->id.'/artifacts/poster')
            ->assertRedirect('/login');

        $this->actingAs($admin)
            ->get('/admin/growth/content/'.$draft->id.'/artifacts/catalog')
            ->assertNotFound();

        $this->actingAs($admin)
            ->get('/admin/growth/content/'.$published->id.'/artifacts/unknown')
            ->assertNotFound();

        $this->assertDatabaseMissing('growth_audit_logs', [
            'action' => 'content.artifact_generated',
            'subject_id' => $draft->id,
        ]);
    }
}

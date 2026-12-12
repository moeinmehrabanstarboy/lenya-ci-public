<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthIndustry;
use App\Models\Growth\GrowthLandingPage;
use App\Models\Growth\GrowthMediaAsset;
use App\Models\User;
use App\Services\Growth\GrowthLandingPageSeoAnalyzer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrowthContentSeoReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_seo_analyzer_reports_advisory_checks_for_complete_content(): void
    {
        $report = app(GrowthLandingPageSeoAnalyzer::class)->analyze([
            'title' => str_repeat('الف', 35),
            'meta_title' => str_repeat('الف', 35),
            'meta_description' => str_repeat('ب', 100),
            'sections' => [
                ['title' => 'بخش اصلی', 'media_asset_id' => 7],
            ],
        ], ['عنوان صفحه دیگر'], [7 => 'تصویر نمای کلی محصول']);

        $this->assertSame(100, $report['score']);
        $statuses = collect($report['checks'])->pluck('status')->all();
        $this->assertSame(['good', 'good', 'good', 'good', 'good', 'good'], $statuses);
        $this->assertStringContainsString('تضمین رتبه نیست', $report['notice']);
    }

    public function test_seo_analyzer_flags_duplicate_titles_missing_description_headings_and_alt_text(): void
    {
        $report = app(GrowthLandingPageSeoAnalyzer::class)->analyze([
            'title' => 'عنوان تکراری',
            'meta_title' => 'عنوان تکراری',
            'meta_description' => '',
            'sections' => [
                ['body' => 'متن بدون تیتر', 'media_asset_id' => 11],
            ],
        ], ['عنوان تکراری'], [11 => null]);

        $statuses = collect($report['checks'])->keyBy('key');
        $this->assertSame('attention', $statuses['meta_title_unique']['status']);
        $this->assertSame('attention', $statuses['meta_description_length']['status']);
        $this->assertSame('attention', $statuses['section_headings']['status']);
        $this->assertSame('attention', $statuses['image_alt_text']['status']);
        $this->assertLessThan(100, $report['score']);
    }

    public function test_version_history_exposes_current_snapshot_and_independent_reviewer_capability(): void
    {
        $editor = User::factory()->create();
        $reviewer = User::factory()->create();
        config(['growth.platform_admin_ids' => [$editor->id, $reviewer->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'content-review-seo',
            'name' => 'Content review SEO',
            'name_fa' => 'بازبینی سئو',
            'status' => 'active',
        ]);

        $asset = GrowthMediaAsset::query()->create([
            'disk' => 'local',
            'path' => 'growth/media/review.png',
            'original_name' => 'review.png',
            'mime_type' => 'image/png',
            'size_bytes' => 100,
            'sha256' => hash('sha256', 'review-image'),
            'alt_text' => 'تصویر نسخه بررسی',
            'retention_until' => now()->addDays(90),
            'created_by' => $editor->id,
        ]);

        $page = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'content-review-seo',
            'title' => 'عنوان عمومی فعلی',
            'meta_title' => 'عنوان متای فعلی',
            'meta_description' => 'توضیح متای فعلی',
            'sections' => [['title' => 'بخش فعلی', 'media_asset_id' => $asset->id]],
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $page->versions()->create([
            'version_number' => 1,
            'snapshot' => [
                'title' => 'عنوان پیشنهادی',
                'meta_title' => 'عنوان متای پیشنهادی',
                'meta_description' => 'توضیح متای پیشنهادی',
                'sections' => [['title' => 'بخش پیشنهادی', 'media_asset_id' => $asset->id]],
                'status' => 'published',
                'published_at' => null,
            ],
            'editor_id' => $editor->id,
            'review_status' => 'pending',
            'submitted_by' => $editor->id,
            'submitted_at' => now(),
        ]);

        $this->actingAs($editor)
            ->getJson('/admin/growth/content/'.$page->id.'/versions')
            ->assertOk()
            ->assertJsonPath('current_snapshot.title', 'عنوان عمومی فعلی')
            ->assertJsonPath('current_snapshot.meta_description', 'توضیح متای فعلی')
            ->assertJsonPath('versions.0.snapshot.title', 'عنوان پیشنهادی')
            ->assertJsonPath('versions.0.can_review', false)
            ->assertJsonPath('media_assets.0.id', $asset->id)
            ->assertJsonPath('media_assets.0.alt_text', 'تصویر نسخه بررسی');

        $this->actingAs($reviewer)
            ->getJson('/admin/growth/content/'.$page->id.'/versions')
            ->assertOk()
            ->assertJsonPath('versions.0.can_review', true);
    }
}

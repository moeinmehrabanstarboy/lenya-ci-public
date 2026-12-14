<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthLandingPage;
use Database\Seeders\GrowthIndustrySeeder;
use Database\Seeders\GrowthLandingPageReviewPreparationSeeder;
use Database\Seeders\GrowthLandingPageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrowthLandingPageReviewPreparationSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_prepares_all_ten_solution_pages_for_independent_review_without_publishing_them(): void
    {
        $this->seed([
            GrowthIndustrySeeder::class,
            GrowthLandingPageSeeder::class,
            GrowthLandingPageReviewPreparationSeeder::class,
        ]);

        $this->assertDatabaseCount('growth_landing_pages', 10);
        $this->assertDatabaseCount('growth_content_versions', 10);
        $this->assertDatabaseCount('growth_audit_logs', 10);

        foreach (GrowthLandingPage::query()->with('versions')->get() as $page) {
            $version = $page->versions->firstOrFail();

            $this->assertSame('draft', $page->status);
            $this->assertNull($page->published_at);
            $this->assertSame('draft', $version->review_status);
            $this->assertNull($version->editor_id);
            $this->assertNull($version->submitted_by);
            $this->assertSame('published', $version->snapshot['status']);
            $this->assertNull($version->snapshot['published_at']);
            $this->assertCount(6, $version->snapshot['sections']);
        }

        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'content.initial_review_version_prepared',
        ]);
    }

    public function test_it_is_idempotent_and_preserves_existing_editorial_or_published_content(): void
    {
        $this->seed([
            GrowthIndustrySeeder::class,
            GrowthLandingPageSeeder::class,
        ]);

        $customPage = GrowthLandingPage::query()->where('slug', 'retail')->firstOrFail();
        $customSnapshot = [
            'title' => 'پیش‌نویس ویرایش‌شده توسط مدیر',
            'meta_title' => 'عنوان ویرایش‌شده',
            'meta_description' => 'توضیح ویرایش‌شده',
            'sections' => [['title' => 'بخش مدیر', 'body' => 'محتوای اختصاصی مدیر']],
            'status' => 'draft',
            'published_at' => null,
        ];

        $customVersion = $customPage->versions()->create([
            'version_number' => 1,
            'snapshot' => $customSnapshot,
            'editor_id' => null,
            'review_status' => 'draft',
            'change_note' => 'نسخه موجود و اختصاصی',
        ]);

        $publishedPage = GrowthLandingPage::query()->where('slug', 'personal')->firstOrFail();
        $publishedPage->update([
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $this->seed(GrowthLandingPageReviewPreparationSeeder::class);
        $this->seed(GrowthLandingPageReviewPreparationSeeder::class);

        $this->assertDatabaseCount('growth_content_versions', 9);
        $this->assertDatabaseCount('growth_audit_logs', 8);

        $this->assertEquals($customSnapshot, $customVersion->fresh()->snapshot);
        $this->assertSame('پیش‌نویس ویرایش‌شده توسط مدیر', $customVersion->fresh()->snapshot['title']);
        $this->assertSame('عنوان ویرایش‌شده', $customVersion->fresh()->snapshot['meta_title']);
        $this->assertSame('توضیح ویرایش‌شده', $customVersion->fresh()->snapshot['meta_description']);
        $this->assertSame('محتوای اختصاصی مدیر', $customVersion->fresh()->snapshot['sections'][0]['body']);
        $this->assertSame(1, $customPage->versions()->count());
        $this->assertSame(0, $publishedPage->versions()->count());

        $this->assertDatabaseHas('growth_landing_pages', [
            'id' => $publishedPage->id,
            'status' => 'published',
        ]);
    }

    public function test_it_rolls_back_all_prepared_versions_when_any_seeded_page_is_incomplete(): void
    {
        $this->seed([
            GrowthIndustrySeeder::class,
            GrowthLandingPageSeeder::class,
        ]);

        GrowthLandingPage::query()
            ->where('slug', 'finance')
            ->update(['sections' => json_encode([])]);

        try {
            $this->seed(GrowthLandingPageReviewPreparationSeeder::class);
            $this->fail('The incomplete page should prevent review preparation.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('finance', $exception->getMessage());
        }

        $this->assertDatabaseCount('growth_content_versions', 0);
        $this->assertDatabaseCount('growth_audit_logs', 0);
    }
}

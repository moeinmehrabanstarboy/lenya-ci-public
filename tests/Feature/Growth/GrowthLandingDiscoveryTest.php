<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthIndustry;
use App\Models\Growth\GrowthLandingPage;
use Database\Seeders\GrowthLandingPageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrowthLandingDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_lists_only_approved_published_pages_for_active_industries(): void
    {
        $activeIndustry = GrowthIndustry::query()->create([
            'slug' => 'retail-discovery',
            'name' => 'Retail',
            'name_fa' => 'فروشگاه',
            'status' => 'active',
        ]);

        $livePage = GrowthLandingPage::query()->create([
            'industry_id' => $activeIndustry->id,
            'slug' => 'retail-discovery-live',
            'title' => 'صفحه راهکار منتشرشده فروشگاه',
            'meta_description' => 'توضیح صفحه عمومی فروشگاه',
            'sections' => [['title' => 'راهکار', 'body' => 'محتوای عمومی']],
            'status' => 'published',
            'published_at' => now()->subMinute(),
        ]);

        $draftPage = GrowthLandingPage::query()->create([
            'industry_id' => $activeIndustry->id,
            'slug' => 'retail-discovery-draft',
            'title' => 'صفحه پیش‌نویس فروشگاه',
            'sections' => [['title' => 'پیش‌نویس']],
            'status' => 'draft',
        ]);

        $scheduledPage = GrowthLandingPage::query()->create([
            'industry_id' => $activeIndustry->id,
            'slug' => 'retail-discovery-scheduled',
            'title' => 'صفحه زمان‌بندی‌شده فروشگاه',
            'sections' => [['title' => 'زمان‌بندی']],
            'status' => 'published',
            'published_at' => now()->addDay(),
        ]);

        $inactiveIndustry = GrowthIndustry::query()->create([
            'slug' => 'inactive-discovery',
            'name' => 'Inactive',
            'name_fa' => 'صنعت غیرفعال',
            'status' => 'archived',
        ]);

        GrowthLandingPage::query()->create([
            'industry_id' => $inactiveIndustry->id,
            'slug' => 'inactive-discovery-live',
            'title' => 'صفحه صنعت بایگانی‌شده',
            'sections' => [['title' => 'بایگانی']],
            'status' => 'published',
            'published_at' => now()->subMinute(),
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee($livePage->title)
            ->assertSee(route('growth.landing.show', ['slug' => $livePage->slug]), false)
            ->assertDontSee($draftPage->title)
            ->assertDontSee($scheduledPage->title)
            ->assertDontSee('صفحه صنعت بایگانی‌شده');
    }

    public function test_reseeding_does_not_reset_admin_approved_solution_content(): void
    {
        $industry = GrowthIndustry::query()->create([
            'slug' => 'retail',
            'name' => 'Retail',
            'name_fa' => 'فروشگاه',
            'status' => 'active',
        ]);

        $page = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'retail',
            'title' => 'عنوان تأییدشده توسط مدیر',
            'meta_title' => 'SEO title retained',
            'meta_description' => 'SEO description retained',
            'sections' => [['title' => 'محتوای نهایی مدیر', 'body' => 'این محتوا نباید بازنویسی شود.']],
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        app(GrowthLandingPageSeeder::class)->run();

        $page->refresh();

        $this->assertSame('published', $page->status);
        $this->assertSame('عنوان تأییدشده توسط مدیر', $page->title);
        $this->assertSame('محتوای نهایی مدیر', $page->sections[0]['title']);
        $this->assertNotNull($page->published_at);
        $this->assertDatabaseCount('growth_landing_pages', 1);
    }
}

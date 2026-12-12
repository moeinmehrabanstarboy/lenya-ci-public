<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthIndustry;
use App\Models\Growth\GrowthLandingPage;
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
}

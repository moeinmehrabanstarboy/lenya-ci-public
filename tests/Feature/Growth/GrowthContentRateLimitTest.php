<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthContentVersion;
use App\Models\Growth\GrowthIndustry;
use App\Models\Growth\GrowthLandingPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrowthContentRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_studio_reads_do_not_consume_the_version_submission_allowance(): void
    {
        $submitter = User::factory()->create();
        $reviewer = User::factory()->create();

        config([
            'growth.platform_admin_ids' => [$submitter->id, $reviewer->id],
            'cache.default' => 'array',
        ]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'growth-rate-limit',
            'name' => 'Growth rate limit',
            'name_fa' => 'محدودیت نرخ رشد',
            'status' => 'active',
        ]);

        $pages = [];

        for ($index = 1; $index <= 7; $index++) {
            $page = GrowthLandingPage::query()->create([
                'industry_id' => $industry->id,
                'slug' => 'growth-rate-limit-'.$index,
                'title' => 'صفحه آزمایشی '.$index,
                'meta_title' => 'عنوان سئو '.$index,
                'meta_description' => 'توضیح صفحه آزمایشی '.$index,
                'sections' => [['title' => 'بخش آزمایشی', 'body' => 'متن آزمایشی']],
                'status' => 'draft',
            ]);

            $page->versions()->create([
                'version_number' => 1,
                'snapshot' => [
                    'title' => 'صفحه آزمایشی '.$index,
                    'meta_title' => 'عنوان سئو '.$index,
                    'meta_description' => 'توضیح صفحه آزمایشی '.$index,
                    'sections' => [['title' => 'بخش آزمایشی', 'body' => 'متن آزمایشی']],
                    'status' => 'published',
                    'published_at' => null,
                ],
                'editor_id' => null,
                'review_status' => 'draft',
                'change_note' => 'نسخه آماده ارسال برای بازبینی مستقل',
            ]);

            $pages[] = $page;
        }

        $this->actingAs($submitter);

        // Browsing the studio and version history must not consume the submit quota.
        for ($index = 0; $index < 6; $index++) {
            $this->get('/admin/growth/content')->assertOk();
        }

        foreach ($pages as $page) {
            $this->getJson('/admin/growth/content/'.$page->id.'/versions')
                ->assertOk();
        }

        foreach ($pages as $page) {
            $version = GrowthContentVersion::query()
                ->where('landing_page_id', $page->id)
                ->firstOrFail();

            $this->post(
                '/admin/growth/content/'.$page->id.'/versions/'.$version->id.'/submit'
            )->assertRedirect();

            $this->assertDatabaseHas('growth_content_versions', [
                'id' => $version->id,
                'review_status' => 'pending',
                'submitted_by' => $submitter->id,
            ]);

            $this->assertDatabaseHas('growth_landing_pages', [
                'id' => $page->id,
                'status' => 'draft',
                'published_at' => null,
            ]);
        }
    }

    public function test_growth_admin_and_content_submit_routes_use_separate_named_rate_limiters(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $adminRoute = \Illuminate\Support\Facades\Route::getRoutes()
            ->getByName('admin.growth.content.index');
        $submitRoute = \Illuminate\Support\Facades\Route::getRoutes()
            ->getByName('admin.growth.content.versions.submit');
        $reviewRoute = \Illuminate\Support\Facades\Route::getRoutes()
            ->getByName('admin.growth.content.versions.review');

        $this->assertNotNull($adminRoute);
        $this->assertNotNull($submitRoute);
        $this->assertNotNull($reviewRoute);

        $this->assertContains('throttle:growth-admin', $adminRoute->gatherMiddleware());
        $this->assertContains('throttle:growth-admin', $submitRoute->gatherMiddleware());
        $this->assertContains('throttle:growth-content-submit', $submitRoute->gatherMiddleware());
        $this->assertContains('throttle:growth-admin', $reviewRoute->gatherMiddleware());
        $this->assertContains('throttle:growth-content-review', $reviewRoute->gatherMiddleware());
    }
}

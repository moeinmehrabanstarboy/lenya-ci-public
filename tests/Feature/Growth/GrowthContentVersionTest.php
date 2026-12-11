<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthIndustry;
use App\Models\Growth\GrowthLandingPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrowthContentVersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_updates_create_auditable_versions_and_history_is_admin_only(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'retail',
            'name' => 'Retail',
            'name_fa' => 'خرده‌فروشی',
            'status' => 'active',
        ]);

        $page = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'retail-demo',
            'title' => 'عنوان اولیه',
            'meta_title' => 'عنوان سئو',
            'meta_description' => 'توضیح اولیه',
            'sections' => [['title' => 'بخش اول', 'body' => 'متن اولیه']],
            'status' => 'draft',
        ]);

        $this->actingAs($admin)
            ->patch('/admin/growth/content/'.$page->id, [
                'title' => 'عنوان به‌روزشده',
                'meta_title' => 'عنوان سئوی جدید',
                'meta_description' => 'توضیح به‌روزشده',
                'sections' => [['title' => 'بخش جدید', 'body' => 'متن جدید']],
                'status' => 'published',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('growth_content_versions', [
            'landing_page_id' => $page->id,
            'version_number' => 1,
            'editor_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->getJson('/admin/growth/content/'.$page->id.'/versions')
            ->assertOk()
            ->assertJsonPath('versions.0.snapshot.title', 'عنوان به‌روزشده');

        $otherUser = User::factory()->create();
        $this->actingAs($otherUser)
            ->getJson('/admin/growth/content/'.$page->id.'/versions')
            ->assertForbidden();
    }

    public function test_restoring_a_content_version_creates_a_new_draft_and_is_scoped_to_its_page(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'hospitality',
            'name' => 'Hospitality',
            'name_fa' => 'اقامت',
            'status' => 'active',
        ]);
        $page = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'hospitality-restore',
            'title' => 'نسخه پایه',
            'meta_title' => 'SEO پایه',
            'meta_description' => 'توضیح پایه',
            'sections' => [['title' => 'بخش پایه', 'body' => 'متن پایه']],
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->actingAs($admin)->patch('/admin/growth/content/'.$page->id, [
            'title' => 'نسخه اول',
            'meta_title' => 'SEO اول',
            'meta_description' => 'توضیح اول',
            'sections' => [['title' => 'بخش اول', 'body' => 'متن اول']],
            'status' => 'published',
        ])->assertRedirect();

        $this->actingAs($admin)->patch('/admin/growth/content/'.$page->id, [
            'title' => 'نسخه دوم',
            'meta_title' => 'SEO دوم',
            'meta_description' => 'توضیح دوم',
            'sections' => [['title' => 'بخش دوم', 'body' => 'متن دوم']],
            'status' => 'published',
        ])->assertRedirect();

        $sourceVersion = $page->versions()->where('version_number', 1)->firstOrFail();
        $this->actingAs($admin)
            ->post('/admin/growth/content/'.$page->id.'/versions/'.$sourceVersion->id.'/restore')
            ->assertRedirect();

        $this->assertDatabaseHas('growth_landing_pages', [
            'id' => $page->id,
            'title' => 'نسخه پایه',
            'status' => 'published',
        ]);
        $this->assertDatabaseHas('growth_content_versions', [
            'landing_page_id' => $page->id,
            'version_number' => 3,
            'editor_id' => $admin->id,
            'review_status' => 'draft',
        ]);

        $restoredVersion = $page->versions()->where('version_number', 3)->firstOrFail();
        $this->assertSame('نسخه اول', $restoredVersion->snapshot['title']);
        $this->assertSame('published', $restoredVersion->snapshot['status']);
        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'content.version_restored',
            'subject_id' => $restoredVersion->id,
        ]);

        $otherPage = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'other-hospitality-restore',
            'title' => 'صفحه دیگر',
            'sections' => [['title' => 'بخش', 'body' => 'متن']],
            'status' => 'draft',
        ]);

        $this->actingAs($admin)
            ->post('/admin/growth/content/'.$otherPage->id.'/versions/'.$sourceVersion->id.'/restore')
            ->assertNotFound();
    }

}

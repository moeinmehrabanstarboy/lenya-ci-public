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
}

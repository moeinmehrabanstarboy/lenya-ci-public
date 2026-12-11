<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthContentVersion;
use App\Models\Growth\GrowthIndustry;
use App\Models\Growth\GrowthLandingPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrowthContentApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_revision_requires_a_different_allowlisted_admin_to_publish(): void
    {
        $author = User::factory()->create();
        $submitter = User::factory()->create();
        $reviewer = User::factory()->create();
        config(['growth.platform_admin_ids' => [$author->id, $submitter->id, $reviewer->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'retail-approval',
            'name' => 'Retail',
            'name_fa' => 'خرده‌فروشی',
            'status' => 'active',
        ]);
        $page = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'retail-approval-page',
            'title' => 'محتوای عمومی فعلی',
            'meta_title' => 'عنوان فعلی',
            'meta_description' => 'توضیح فعلی',
            'sections' => [['title' => 'بخش عمومی', 'body' => 'متن عمومی']],
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $this->actingAs($author)->patch('/admin/growth/content/'.$page->id, [
            'title' => 'نسخه جدید در انتظار تأیید',
            'meta_title' => 'عنوان پیشنهادی',
            'meta_description' => 'توضیح پیشنهادی',
            'sections' => [['title' => 'بخش پیشنهادی', 'body' => 'متن پیشنهادی']],
            'status' => 'published',
        ])->assertRedirect();

        $this->assertDatabaseHas('growth_landing_pages', [
            'id' => $page->id,
            'title' => 'محتوای عمومی فعلی',
            'status' => 'published',
        ]);

        $version = GrowthContentVersion::query()
            ->where('landing_page_id', $page->id)
            ->firstOrFail();

        $this->assertSame('draft', $version->review_status);
        $this->assertSame('نسخه جدید در انتظار تأیید', $version->snapshot['title']);

        $this->actingAs($submitter)
            ->post('/admin/growth/content/'.$page->id.'/versions/'.$version->id.'/submit')
            ->assertRedirect();

        $this->assertDatabaseHas('growth_content_versions', [
            'id' => $version->id,
            'review_status' => 'pending',
            'submitted_by' => $submitter->id,
        ]);

        $this->actingAs($author)
            ->patch('/admin/growth/content/'.$page->id.'/versions/'.$version->id.'/review', [
                'decision' => 'approve',
            ])
            ->assertForbidden();

        $this->actingAs($submitter)
            ->patch('/admin/growth/content/'.$page->id.'/versions/'.$version->id.'/review', [
                'decision' => 'approve',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('growth_landing_pages', [
            'id' => $page->id,
            'title' => 'محتوای عمومی فعلی',
            'status' => 'published',
        ]);

        $this->actingAs($reviewer)
            ->patch('/admin/growth/content/'.$page->id.'/versions/'.$version->id.'/review', [
                'decision' => 'approve',
                'review_note' => 'محتوا بررسی و تأیید شد.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('growth_landing_pages', [
            'id' => $page->id,
            'title' => 'نسخه جدید در انتظار تأیید',
            'meta_title' => 'عنوان پیشنهادی',
            'status' => 'published',
        ]);
        $this->assertDatabaseHas('growth_content_versions', [
            'id' => $version->id,
            'review_status' => 'approved',
            'reviewed_by' => $reviewer->id,
        ]);
        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'content.version_approved',
            'subject_id' => $version->id,
        ]);
    }

    public function test_rejected_content_revision_never_changes_the_live_page(): void
    {
        $author = User::factory()->create();
        $reviewer = User::factory()->create();
        config(['growth.platform_admin_ids' => [$author->id, $reviewer->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'shop-approval',
            'name' => 'Shop',
            'name_fa' => 'فروشگاه',
            'status' => 'active',
        ]);
        $page = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'shop-approval-page',
            'title' => 'عنوان منتشرشده',
            'sections' => [['title' => 'اصلی', 'body' => 'محتوای اصلی']],
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->actingAs($author)->patch('/admin/growth/content/'.$page->id, [
            'title' => 'عنوان پیشنهادی ردشونده',
            'meta_title' => null,
            'meta_description' => null,
            'sections' => [['title' => 'پیشنهادی', 'body' => 'محتوای پیشنهادی']],
            'status' => 'published',
        ])->assertRedirect();

        $version = GrowthContentVersion::query()
            ->where('landing_page_id', $page->id)
            ->firstOrFail();

        $this->actingAs($author)
            ->post('/admin/growth/content/'.$page->id.'/versions/'.$version->id.'/submit')
            ->assertRedirect();

        $this->actingAs($reviewer)
            ->patch('/admin/growth/content/'.$page->id.'/versions/'.$version->id.'/review', [
                'decision' => 'reject',
                'review_note' => 'نیازمند بازنگری محتوایی است.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('growth_landing_pages', [
            'id' => $page->id,
            'title' => 'عنوان منتشرشده',
            'status' => 'published',
        ]);
        $this->assertDatabaseHas('growth_content_versions', [
            'id' => $version->id,
            'review_status' => 'rejected',
            'reviewed_by' => $reviewer->id,
            'review_note' => 'نیازمند بازنگری محتوایی است.',
        ]);
    }
}

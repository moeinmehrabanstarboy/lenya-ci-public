<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthContentVersion;
use App\Models\Growth\GrowthIndustry;
use App\Models\Growth\GrowthLandingPage;
use App\Models\Growth\GrowthMediaAsset;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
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

    public function test_content_editor_media_is_exposed_only_after_two_person_publication(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('growth/media/approved.png', 'approved-image');

        $author = User::factory()->create();
        $submitter = User::factory()->create();
        $reviewer = User::factory()->create();
        config(['growth.platform_admin_ids' => [$author->id, $submitter->id, $reviewer->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'media-approval',
            'name' => 'Media approval',
            'name_fa' => 'تأیید رسانه',
            'status' => 'active',
        ]);
        $asset = GrowthMediaAsset::query()->create([
            'disk' => 'local',
            'path' => 'growth/media/approved.png',
            'original_name' => 'approved.png',
            'mime_type' => 'image/png',
            'size_bytes' => 15,
            'sha256' => hash('sha256', 'approved-image'),
            'alt_text' => 'تصویر تأییدشده',
            'retention_until' => now()->addYear(),
            'created_by' => $author->id,
        ]);
        $page = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'media-approval-page',
            'title' => 'صفحه بدون رسانه',
            'sections' => [['title' => 'بخش قبلی']],
            'status' => 'draft',
        ]);

        $this->get('/growth/media/'.$asset->id.'/published-preview')->assertNotFound();

        $this->actingAs($author)->patch('/admin/growth/content/'.$page->id, [
            'title' => 'صفحه دارای رسانه',
            'meta_title' => 'صفحه دارای رسانه',
            'meta_description' => 'توضیح',
            'sections' => [['title' => 'بخش تصویر', 'media_asset_id' => $asset->id]],
            'status' => 'published',
        ])->assertRedirect();

        $version = GrowthContentVersion::query()
            ->where('landing_page_id', $page->id)
            ->firstOrFail();

        $this->actingAs($submitter)
            ->post('/admin/growth/content/'.$page->id.'/versions/'.$version->id.'/submit')
            ->assertRedirect();

        $this->actingAs($reviewer)
            ->patch('/admin/growth/content/'.$page->id.'/versions/'.$version->id.'/review', [
                'decision' => 'approve',
            ])
            ->assertRedirect();

        $this->get('/solutions/media-approval-page')
            ->assertOk()
            ->assertSee('/growth/media/'.$asset->id.'/published-preview');

        $this->get('/growth/media/'.$asset->id.'/published-preview')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $page->refresh();
        $this->assertSame($asset->id, $page->sections[0]['media_asset_id']);
    }

    public function test_content_editor_rejects_non_image_media_and_malformed_sections(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'media-validation',
            'name' => 'Media validation',
            'name_fa' => 'اعتبارسنجی رسانه',
            'status' => 'active',
        ]);
        $pdf = GrowthMediaAsset::query()->create([
            'disk' => 'local',
            'path' => 'growth/media/catalog.pdf',
            'original_name' => 'catalog.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 100,
            'sha256' => hash('sha256', 'pdf'),
            'retention_until' => now()->addYear(),
            'created_by' => $admin->id,
        ]);
        $page = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'media-validation-page',
            'title' => 'صفحه آزمایشی',
            'sections' => [['title' => 'بخش']],
            'status' => 'draft',
        ]);

        $this->actingAs($admin)->patch('/admin/growth/content/'.$page->id, [
            'title' => 'صفحه آزمایشی',
            'meta_title' => null,
            'meta_description' => null,
            'sections' => [['title' => 'بخش', 'media_asset_id' => $pdf->id]],
            'status' => 'draft',
        ])->assertSessionHasErrors('sections');

        $this->patch('/admin/growth/content/'.$page->id, [
            'title' => 'صفحه آزمایشی',
            'meta_title' => null,
            'meta_description' => null,
            'sections' => ['not-an-object'],
            'status' => 'draft',
        ])->assertSessionHasErrors('sections.0');

        $this->assertDatabaseCount('growth_content_versions', 0);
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

    public function test_content_review_controls_are_only_available_to_an_independent_admin(): void
    {
        $editor = User::factory()->create();
        $submitter = User::factory()->create();
        $reviewer = User::factory()->create();
        config(['growth.platform_admin_ids' => [$editor->id, $submitter->id, $reviewer->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'independent-review',
            'name' => 'Independent review',
            'name_fa' => 'بازبینی مستقل',
            'status' => 'active',
        ]);
        $page = GrowthLandingPage::query()->create([
            'industry_id' => $industry->id,
            'slug' => 'independent-review-page',
            'title' => 'صفحه در انتظار بازبینی',
            'meta_title' => 'عنوان صفحه',
            'meta_description' => 'توضیح صفحه',
            'sections' => [['title' => 'بخش', 'body' => 'محتوا']],
            'status' => 'draft',
        ]);
        $version = $page->versions()->create([
            'version_number' => 1,
            'snapshot' => [
                'title' => 'صفحه در انتظار بازبینی',
                'meta_title' => 'عنوان صفحه',
                'meta_description' => 'توضیح صفحه',
                'sections' => [['title' => 'بخش', 'body' => 'محتوا']],
                'status' => 'published',
                'published_at' => null,
            ],
            'editor_id' => $editor->id,
            'review_status' => 'pending',
            'submitted_by' => $submitter->id,
            'submitted_at' => now(),
            'change_note' => 'آماده بازبینی مستقل',
        ]);

        $this->actingAs($submitter)
            ->get('/admin/growth/content')
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/growth/content/index')
                ->where('pages.data.0.working_can_review', false));

        $this->actingAs($editor)
            ->getJson('/admin/growth/content/'.$page->id.'/versions')
            ->assertOk()
            ->assertJsonPath('versions.0.can_review', false);

        $this->actingAs($reviewer)
            ->get('/admin/growth/content')
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/growth/content/index')
                ->where('pages.data.0.working_can_review', true));

        $this->actingAs($reviewer)
            ->getJson('/admin/growth/content/'.$page->id.'/versions')
            ->assertOk()
            ->assertJsonPath('versions.0.can_review', true);

        $this->assertSame('pending', $version->fresh()->review_status);
        $this->assertDatabaseHas('growth_landing_pages', [
            'id' => $page->id,
            'status' => 'draft',
        ]);
    }

}

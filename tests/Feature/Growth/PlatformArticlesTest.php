<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthMediaAsset;
use App\Models\PlatformArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class PlatformArticlesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        return $admin;
    }

    /**
     * @return array<string, mixed>
     */
    private function articlePayload(array $overrides = []): array
    {
        return array_replace([
            'title' => 'راهنمای نوشتن مقاله در لنیا',
            'slug' => 'lenya-editorial-guide',
            'excerpt' => 'راهنمایی کاربردی برای نوشتن و انتشار مقاله‌های مفید در مجله لنیا.',
            'body' => "# تجربه بهتر با لنیا\n\nاین یک مقاله آزمایشی برای بررسی مسیر انتشار عمومی محتوا در مجله لنیا است.\n\n## شروع\n\nدر این بخش راهکارها و نکته‌های کاربردی با خواننده به اشتراک گذاشته می‌شوند.",
            'category' => 'آموزش',
            'tags' => 'لنیا، آموزش، محتوا',
            'cover_media_asset_id' => null,
            'cover_alt_text' => 'تصویر جلد راهنمای لنیا',
            'cover_caption' => 'راهنمای انتشار مقاله در لنیا',
            'remove_cover_image' => false,
            'seo_title' => 'راهنمای مقاله‌نویسی در لنیا',
            'seo_description' => 'راهنمای نوشتن و انتشار مقاله در مجله لنیا.',
            'social_title' => 'راهنمای مقاله‌نویسی',
            'social_description' => 'مقاله‌های خود را با امکانات کامل منتشر کنید.',
            'canonical_url' => null,
            'is_featured' => true,
            'status' => 'published',
            'scheduled_at' => null,
        ], $overrides);
    }

    public function test_only_platform_admins_can_open_the_editorial_studio(): void
    {
        $user = User::factory()->create();
        config(['growth.platform_admin_ids' => []]);

        $this->actingAs($user)
            ->get('/admin/growth/articles')
            ->assertForbidden();

        auth()->logout();

        $this->get('/admin/growth/articles')
            ->assertRedirect(route('login'));
    }

    public function test_platform_admin_can_publish_an_article_and_it_appears_in_the_public_journal(): void
    {
        $admin = $this->admin();

        $body = "# تجربه بهتر با لنیا\n\n"
            ."این یک مقاله آزمایشی برای بررسی مسیر انتشار عمومی محتوا در مجله لنیا است.\n\n"
            ."## شروع\n\n"
            ."در این بخش راهکارها و نکته‌های کاربردی با خواننده به اشتراک گذاشته می‌شوند.\n\n"
            ."<a href=\"javascript:alert(1)\">لینک نامعتبر</a>\n\n<script>alert('xss')</script>";

        $this->actingAs($admin)
            ->post('/admin/growth/articles', $this->articlePayload(['body' => $body]))
            ->assertRedirect(route('admin.growth.articles.index', absolute: false));

        $article = PlatformArticle::query()->firstOrFail();

        $this->assertSame('published', $article->status);
        $this->assertNotNull($article->published_at);
        $this->assertSame(['لنیا', 'آموزش', 'محتوا'], $article->tags);
        $this->assertSame('راهنمای مقاله‌نویسی در لنیا', $article->seo_title);

        $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
        ])
            ->get('/articles')
            ->assertOk()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'articles/index')
            ->assertJsonPath('props.featuredArticle.title', 'راهنمای نوشتن مقاله در لنیا');

        $articleResponse = $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
        ])->get('/articles/lenya-editorial-guide');

        $articleResponse
            ->assertOk()
            ->assertJsonPath('component', 'articles/show')
            ->assertJsonPath('props.article.slug', 'lenya-editorial-guide')
            ->assertJsonPath('props.article.seo_title', 'راهنمای مقاله‌نویسی در لنیا')
            ->assertJsonPath('props.article.cover_image_alt', 'تصویر جلد راهنمای لنیا');

        $renderedBody = (string) $articleResponse->json('props.article.bodyHtml');
        $this->assertStringContainsString('<h1', $renderedBody);
        $this->assertStringNotContainsString('<script', $renderedBody);
        $this->assertStringNotContainsString('javascript:', $renderedBody);
    }

    public function test_article_cover_upload_uses_private_media_and_only_becomes_public_after_publication(): void
    {
        Storage::fake('local');
        $admin = $this->admin();

        $upload = $this->actingAs($admin)
            ->postJson('/admin/growth/articles/media', [
                'file' => UploadedFile::fake()->image('lenya-cover.png', 1200, 675),
                'alt_text' => 'تصویر جلد آزمایشی',
                'caption' => 'توضیح تصویر',
            ])
            ->assertCreated()
            ->assertJsonPath('original_name', 'lenya-cover.png');

        $assetId = (int) $upload->json('id');
        $this->assertSame('/growth/media/'.$assetId.'/published-preview', $upload->json('public_url'));
        $asset = GrowthMediaAsset::query()->findOrFail($assetId);

        $this->assertSame('local', $asset->disk);
        $this->assertStringStartsWith('growth/media/', $asset->path);
        Storage::disk('local')->assertExists($asset->path);

        $this->post('/admin/growth/articles', $this->articlePayload([
            'slug' => 'private-cover-article',
            'cover_media_asset_id' => $assetId,
            'status' => 'draft',
            'is_featured' => false,
        ]))->assertRedirect();

        $article = PlatformArticle::query()->where('slug', 'private-cover-article')->firstOrFail();
        $this->assertSame('/admin/growth/media/'.$assetId.'/preview', $article->cover_image_url);

        $this->get('/growth/media/'.$assetId.'/published-preview')->assertNotFound();
        $this->get('/admin/growth/media/'.$assetId.'/preview')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->patch('/admin/growth/articles/'.$article->id.'/status', ['status' => 'published'])
            ->assertRedirect();

        $article->refresh();
        $this->assertSame('/growth/media/'.$assetId.'/published-preview', $article->cover_image_url);

        $publicArticlePage = $this->get('/articles/private-cover-article')->assertOk()->viewData('page');
        $this->assertSame(
            '/growth/media/'.$assetId.'/published-preview',
            data_get($publicArticlePage, 'props.article.cover_image_url'),
        );

        $publishedImage = $this->get('/growth/media/'.$assetId.'/published-preview')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'inline; filename="lenya-media.png"')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertSame(
            Storage::disk('local')->get($asset->path),
            $publishedImage->streamedContent(),
        );

        $this->delete('/admin/growth/media/'.$assetId)->assertConflict();
    }

    public function test_admin_can_preview_a_private_draft_and_non_admins_cannot_open_that_preview(): void
    {
        Storage::fake('local');
        $admin = $this->admin();

        $image = UploadedFile::fake()->image('draft-preview.png', 1200, 675);
        $path = 'growth/media/draft-preview.png';
        Storage::disk('local')->put($path, file_get_contents($image->getRealPath()));

        $asset = GrowthMediaAsset::query()->create([
            'disk' => 'local',
            'path' => $path,
            'original_name' => 'draft-preview.png',
            'mime_type' => 'image/png',
            'size_bytes' => (int) Storage::disk('local')->size($path),
            'sha256' => hash_file('sha256', $image->getRealPath()),
            'alt_text' => 'تصویر پیش‌نمایش خصوصی',
            'caption' => 'زیرنویس پیش‌نمایش',
            'retention_until' => now()->addYear(),
            'created_by' => $admin->getKey(),
        ]);

        $imageUrl = '/growth/media/'.$asset->id.'/published-preview';
        $article = PlatformArticle::query()->create([
            'title' => 'مقاله پیش‌نمایش خصوصی',
            'slug' => 'private-draft-preview',
            'excerpt' => 'خلاصه مقاله برای بررسی پیش‌نمایش خصوصی در مدیریت لنیا.',
            'body' => "# نسخه پیش‌نمایش\n\n![تصویر خصوصی](".$imageUrl.' "توضیح تصویر")',
            'category' => 'آزمایشی',
            'tags' => [],
            'cover_media_asset_id' => $asset->id,
            'cover_alt_text' => 'تصویر پیش‌نمایش خصوصی',
            'cover_caption' => 'زیرنویس پیش‌نمایش',
            'is_featured' => false,
            'status' => 'draft',
            'published_at' => null,
            'author_id' => $admin->getKey(),
        ]);

        $previewResponse = $this->actingAs($admin)
            ->get('/admin/growth/articles/'.$article->id.'/preview')
            ->assertOk();

        $page = $previewResponse->viewData('page');
        $this->assertTrue(data_get($page, 'props.isPreview'));
        $this->assertSame(
            '/admin/growth/media/'.$asset->id.'/preview',
            data_get($page, 'props.article.cover_image_url'),
        );
        $this->assertStringContainsString(
            '/admin/growth/media/'.$asset->id.'/preview',
            (string) data_get($page, 'props.article.bodyHtml'),
        );
        $this->get($imageUrl)->assertNotFound();

        auth()->logout();
        $nonAdmin = User::factory()->create();
        $this->actingAs($nonAdmin)
            ->get('/admin/growth/articles/'.$article->id.'/preview')
            ->assertForbidden();
    }

    public function test_draft_autosave_updates_content_without_creating_revisions_and_rejects_published_articles(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post('/admin/growth/articles', $this->articlePayload([
                'slug' => 'autosave-draft-guide',
                'status' => 'draft',
                'is_featured' => false,
            ]))
            ->assertRedirect();

        $article = PlatformArticle::query()->where('slug', 'autosave-draft-guide')->firstOrFail();
        $payload = $this->articlePayload([
            'title' => 'عنوان ذخیره‌شده خودکار مقاله',
            'slug' => 'autosave-draft-guide',
            'excerpt' => 'خلاصه به‌روزشده برای ذخیره خودکار پیش‌نویس این مقاله.',
            'body' => str_repeat('متن به‌روزشده برای آزمون ذخیره خودکار پیش‌نویس مقاله. ', 4),
            'status' => 'draft',
            'is_featured' => false,
        ]);

        $this->patchJson('/admin/growth/articles/'.$article->id.'/autosave', $payload)
            ->assertOk()
            ->assertJsonStructure(['article_id', 'saved_at']);

        $article->refresh();
        $this->assertSame('عنوان ذخیره‌شده خودکار مقاله', $article->title);
        $this->assertSame('draft', $article->status);
        $this->assertNull($article->published_at);
        $this->assertSame(0, $article->revisions()->count());

        $this->patch('/admin/growth/articles/'.$article->id.'/status', ['status' => 'published'])
            ->assertRedirect();

        $this->patchJson('/admin/growth/articles/'.$article->id.'/autosave', $payload)
            ->assertStatus(409);

        $article->refresh();
        $this->assertSame('عنوان ذخیره‌شده خودکار مقاله', $article->title);
        $this->assertSame('published', $article->status);
    }

    public function test_inline_article_images_become_public_only_after_the_article_is_published(): void
    {
        Storage::fake('local');
        $admin = $this->admin();

        $image = UploadedFile::fake()->image('inline-cover.png', 1200, 675);
        $path = 'growth/media/inline-cover.png';
        Storage::disk('local')->put($path, file_get_contents($image->getRealPath()));

        $asset = GrowthMediaAsset::query()->create([
            'disk' => 'local',
            'path' => $path,
            'original_name' => 'inline-cover.png',
            'mime_type' => 'image/png',
            'size_bytes' => (int) Storage::disk('local')->size($path),
            'sha256' => hash_file('sha256', $image->getRealPath()),
            'alt_text' => 'تصویر داخل مقاله',
            'caption' => 'زیرنویس تصویر',
            'retention_until' => now()->addYear(),
            'created_by' => $admin->getKey(),
        ]);

        $imageUrl = '/growth/media/'.$asset->id.'/published-preview';
        $article = PlatformArticle::query()->create([
            'title' => 'مقاله دارای تصویر در متن',
            'slug' => 'article-with-inline-image',
            'excerpt' => 'این خلاصه برای بررسی انتشار تصویر در متن مقاله نوشته شده است.',
            'body' => "این متن معرفی تصویر است.\n\n![تصویر داخل مقاله](".$imageUrl.' "زیرنویس تصویر")',
            'category' => 'آزمایشی',
            'tags' => [],
            'is_featured' => false,
            'status' => 'draft',
            'published_at' => null,
            'author_id' => $admin->getKey(),
        ]);

        $this->get($imageUrl)->assertNotFound();

        $article->forceFill([
            'status' => 'published',
            'published_at' => now(),
        ])->save();

        $publicArticlePage = $this->get('/articles/article-with-inline-image')->assertOk()->viewData('page');
        $this->assertStringContainsString(
            $imageUrl,
            (string) data_get($publicArticlePage, 'props.article.bodyHtml'),
        );

        $publishedImage = $this->get($imageUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'inline; filename="lenya-media.png"')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertSame(
            Storage::disk('local')->get($asset->path),
            $publishedImage->streamedContent(),
        );
    }

    public function test_legacy_cover_images_are_streamed_without_a_public_storage_symlink(): void
    {
        Storage::fake('public');
        $admin = $this->admin();

        $image = UploadedFile::fake()->image('legacy.png', 900, 600);
        Storage::disk('public')->put('platform-articles/legacy.png', file_get_contents($image->getRealPath()));

        $article = PlatformArticle::query()->create([
            'title' => 'مقاله قدیمی',
            'slug' => 'legacy-cover',
            'excerpt' => 'این یک خلاصه معتبر برای بررسی نمایش تصویر مقاله‌های قدیمی است.',
            'body' => str_repeat('متن آزمایشی برای مقاله قدیمی. ', 4),
            'category' => 'آزمایشی',
            'tags' => [],
            'cover_image_path' => 'platform-articles/legacy.png',
            'is_featured' => false,
            'status' => 'published',
            'published_at' => now(),
            'author_id' => $admin->getKey(),
        ]);

        $this->get('/articles/'.$article->slug.'/cover')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_scheduled_articles_are_not_public_until_the_scheduler_publishes_them(): void
    {
        $admin = $this->admin();
        $scheduledAt = now()->addHour()->startOfMinute();

        $this->actingAs($admin)
            ->post('/admin/growth/articles', $this->articlePayload([
                'slug' => 'scheduled-lenya-story',
                'status' => 'scheduled',
                'scheduled_at' => $scheduledAt->toDateTimeString(),
                'is_featured' => false,
            ]))
            ->assertRedirect();

        $article = PlatformArticle::query()->where('slug', 'scheduled-lenya-story')->firstOrFail();
        $this->assertSame('scheduled', $article->status);
        $this->assertNull($article->published_at);
        $this->get('/articles/scheduled-lenya-story')->assertNotFound();

        $this->travelTo($scheduledAt->copy()->addMinutes(2));
        $this->artisan('articles:publish-scheduled')->assertExitCode(0);

        $article->refresh();
        $this->assertSame('published', $article->status);
        $this->assertNotNull($article->published_at);
        $this->assertNull($article->scheduled_at);
        $this->get('/articles/scheduled-lenya-story')->assertOk();
    }

    public function test_article_edits_create_revisions_and_restore_previous_content_without_changing_publication_state(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $path = 'growth/media/revision-cover.png';
        Storage::disk('local')->put($path, 'revision image bytes');

        $asset = GrowthMediaAsset::query()->create([
            'disk' => 'local',
            'path' => $path,
            'original_name' => 'revision-cover.png',
            'mime_type' => 'image/png',
            'size_bytes' => 20,
            'sha256' => hash('sha256', 'revision image bytes'),
            'alt_text' => 'تصویر نسخه قبلی',
            'caption' => null,
            'retention_until' => now()->addYear(),
            'created_by' => $admin->getKey(),
        ]);

        $this->actingAs($admin)
            ->post('/admin/growth/articles', $this->articlePayload([
                'slug' => 'revision-article',
                'cover_media_asset_id' => $asset->id,
                'status' => 'draft',
                'is_featured' => false,
            ]))
            ->assertRedirect();

        $article = PlatformArticle::query()->where('slug', 'revision-article')->firstOrFail();
        $originalTitle = $article->title;

        $this->patch('/admin/growth/articles/'.$article->id, $this->articlePayload([
            'title' => 'عنوان اصلاح‌شده برای مقاله لنیا',
            'slug' => 'revision-article',
            'cover_media_asset_id' => null,
            'remove_cover_image' => true,
            'status' => 'draft',
            'is_featured' => false,
        ]))->assertRedirect();

        $revisions = $this->getJson('/admin/growth/articles/'.$article->id.'/revisions')
            ->assertOk()
            ->assertJsonCount(1, 'revisions');

        $revisionId = (int) $revisions->json('revisions.0.id');

        $this->assertDatabaseHas('platform_article_revision_media', [
            'revision_id' => $revisionId,
            'media_asset_id' => $asset->id,
        ]);

        $article->refresh();
        $this->assertNull($article->cover_media_asset_id);
        $this->delete('/admin/growth/media/'.$asset->id)->assertConflict();
        Storage::disk('local')->assertExists($path);

        $this->post('/admin/growth/articles/'.$article->id.'/revisions/'.$revisionId.'/restore')
            ->assertRedirect();

        $article->refresh();
        $this->assertSame($originalTitle, $article->title);
        $this->assertSame($asset->id, $article->cover_media_asset_id);
        $this->assertSame('draft', $article->status);
        $this->assertNull($article->published_at);
    }

    public function test_retention_pruning_preserves_images_referenced_by_unpublished_articles(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $path = 'growth/media/draft-cover.png';
        Storage::disk('local')->put($path, 'private draft image');

        $asset = GrowthMediaAsset::query()->create([
            'disk' => 'local',
            'path' => $path,
            'original_name' => 'draft-cover.png',
            'mime_type' => 'image/png',
            'size_bytes' => 19,
            'sha256' => hash('sha256', 'private draft image'),
            'alt_text' => 'تصویر پیش‌نویس',
            'caption' => null,
            'retention_until' => now()->subDay(),
            'created_by' => $admin->getKey(),
        ]);

        PlatformArticle::query()->create([
            'title' => 'مقاله پیش‌نویس دارای تصویر',
            'slug' => 'draft-with-private-cover',
            'excerpt' => 'این خلاصه برای پیش‌نویس دارای تصویر نوشته شده است.',
            'body' => str_repeat('این متن صرفاً برای آزمون نگهداری تصویر پیش‌نویس است. ', 3),
            'category' => 'آزمایشی',
            'tags' => [],
            'cover_media_asset_id' => $asset->id,
            'is_featured' => false,
            'status' => 'draft',
            'published_at' => null,
            'author_id' => $admin->getKey(),
        ]);

        $this->artisan('growth:media-prune --limit=100')
            ->expectsOutputToContain('referenced by a published landing page or an article')
            ->assertExitCode(0);

        Storage::disk('local')->assertExists($path);
        $this->assertDatabaseHas('growth_media_assets', ['id' => $asset->id]);
    }

    public function test_draft_articles_are_not_visible_on_public_routes(): void
    {
        $admin = $this->admin();

        $article = PlatformArticle::query()->create([
            'title' => 'پیش‌نویس خصوصی',
            'slug' => 'private-draft',
            'excerpt' => 'این خلاصه برای پیش‌نویس خصوصی است و نباید عمومی باشد.',
            'body' => str_repeat('این متن آزمایشی فقط برای بررسی وضعیت پیش‌نویس است. ', 3),
            'category' => 'آزمایشی',
            'tags' => [],
            'is_featured' => false,
            'status' => 'draft',
            'published_at' => null,
            'author_id' => $admin->getKey(),
        ]);

        $this->get('/articles/private-draft')->assertNotFound();

        $this->assertSame('draft', $article->fresh()->status);
    }

    public function test_article_inline_media_upload_accepts_a_batch_and_keeps_each_asset_private(): void
    {
        Storage::fake('local');
        $admin = $this->admin();

        $response = $this->actingAs($admin)
            ->postJson('/admin/growth/articles/media', [
                'files' => [
                    UploadedFile::fake()->image('inline-one.png', 800, 600),
                    UploadedFile::fake()->image('inline-two.png', 800, 600),
                ],
                'alt_texts' => ['تصویر یک', 'تصویر دو'],
                'captions' => ['', ''],
            ])
            ->assertCreated()
            ->assertJsonCount(2, 'assets');

        $assets = $response->json('assets');
        $this->assertDatabaseCount('growth_media_assets', 2);
        $this->assertDatabaseCount('growth_audit_logs', 2);

        foreach ($assets as $index => $payload) {
            $asset = GrowthMediaAsset::query()->findOrFail($payload['id']);
            $this->assertSame('تصویر '.($index === 0 ? 'یک' : 'دو'), $asset->alt_text);
            $this->assertStringStartsWith('growth/media/', $asset->path);
            Storage::disk('local')->assertExists($asset->path);
            $this->get($payload['public_url'])->assertNotFound();
        }
    }

    public function test_article_inline_media_batch_uses_shared_quota_and_rolls_back_partial_storage(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $firstFile = UploadedFile::fake()->image('article-quota-one.png', 800, 600);
        $secondFile = UploadedFile::fake()->image('article-quota-two.png', 800, 600);
        config(['upload.server_quota_bytes' => (int) $firstFile->getSize()]);

        $this->actingAs($admin)
            ->postJson('/admin/growth/articles/media', [
                'files' => [$firstFile, $secondFile],
                'alt_texts' => ['اول', 'دوم'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('files.1');

        $this->assertDatabaseCount('growth_media_assets', 0);
        $this->assertDatabaseCount('growth_audit_logs', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('growth/media'));
    }

}

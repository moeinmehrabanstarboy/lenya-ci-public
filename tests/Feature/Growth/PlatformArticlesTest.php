<?php

namespace Tests\Feature\Growth;

use App\Models\PlatformArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PlatformArticlesTest extends TestCase
{
    use RefreshDatabase;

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
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $body = "# تجربه بهتر با لنیا\n\n"
            ."این یک مقاله آزمایشی برای بررسی مسیر انتشار عمومی محتوا در مجله لنیا است.\n\n"
            ."## شروع\n\n"
            ."در این بخش راهکارها و نکته‌های کاربردی با خواننده به اشتراک گذاشته می‌شوند.\n\n"
            ."<a href=\"javascript:alert(1)\">لینک نامعتبر</a>\n\n<script>alert('xss')</script>";

        $this->actingAs($admin)
            ->post('/admin/growth/articles', [
                'title' => 'راهنمای نوشتن مقاله در لنیا',
                'slug' => 'lenya-editorial-guide',
                'excerpt' => 'راهنمایی کاربردی برای نوشتن و انتشار مقاله‌های مفید در مجله لنیا.',
                'body' => $body,
                'category' => 'آموزش',
                'tags' => 'لنیا، آموزش، محتوا',
                'is_featured' => true,
                'status' => 'published',
            ])
            ->assertRedirect(route('admin.growth.articles.index', absolute: false));

        $article = PlatformArticle::query()->firstOrFail();

        $this->assertSame('published', $article->status);
        $this->assertNotNull($article->published_at);
        $this->assertSame(['لنیا', 'آموزش', 'محتوا'], $article->tags);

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
            ->assertJsonPath('props.article.slug', 'lenya-editorial-guide');

        $renderedBody = (string) $articleResponse->json('props.article.bodyHtml');
        $this->assertStringContainsString('<h1', $renderedBody);
        $this->assertStringNotContainsString('<script', $renderedBody);
        $this->assertStringNotContainsString('javascript:', $renderedBody);
    }

    public function test_draft_articles_are_not_visible_on_public_routes(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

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
}

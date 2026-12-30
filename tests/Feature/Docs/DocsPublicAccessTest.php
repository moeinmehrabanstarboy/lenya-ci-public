<?php

namespace Tests\Feature\Docs;

use App\Services\Docs\DocsCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DocsPublicAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_docs_home_is_available_without_authentication(): void
    {
        $this->get('/docs')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('docs/index')
                ->has('categories')
                ->has('articles')
                ->where('query', '')
            );
    }

    public function test_article_is_available_without_authentication_and_has_navigation_data(): void
    {
        $this->get('/docs/flame-assistant')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('docs/show')
                ->where('article.slug', 'flame-assistant')
                ->has('article.bodyHtml')
                ->has('article.toc')
                ->has('categories')
                ->has('relatedArticles')
                ->missing('articles')
                ->missing('article.searchText')
                ->missing('article.bodyText')
                ->missing('article.related')
            );
    }

    public function test_unknown_article_slug_returns_not_found(): void
    {
        $this->get('/docs/not-a-real-guide')->assertNotFound();
    }

    public function test_invalid_slug_characters_are_not_routed_to_an_article(): void
    {
        $this->get('/docs/UPPER_CASE')->assertNotFound();
    }

    public function test_published_public_articles_expose_metadata_and_related_links_resolve(): void
    {
        $articles = app(DocsCatalog::class)->articles();
        $slugs = array_column($articles, 'slug');

        $this->assertCount(29, $articles);

        foreach ($articles as $article) {
            $this->assertSame('published', $article['status']);
            $this->assertSame('public', $article['access']);
            $this->assertNotEmpty($article['publishedAt']);
            $this->assertNotEmpty($article['updatedAt']);
            $this->assertGreaterThanOrEqual(1, $article['readingMinutes']);

            foreach ($article['related'] as $relatedSlug) {
                $this->assertContains($relatedSlug, $slugs, $article['slug'].' links to an unknown related article.');
            }
        }
    }


    public function test_catalog_reuses_markdown_reads_and_keeps_navigation_summaries_lightweight(): void
    {
        $filename = 'docs-catalog-cache-test.md';
        $path = resource_path('docs/articles/'.$filename);

        Config::set('docs.categories', [
            ['slug' => 'getting-started', 'title' => 'شروع کار', 'description' => 'آغاز راهنماها', 'icon' => 'book'],
        ]);
        Config::set('docs.articles', [
            [
                'slug' => 'cached-guide',
                'title' => 'راهنمای ذخیره‌شده',
                'excerpt' => 'آزمون استفاده مجدد از متن Markdown.',
                'category' => 'getting-started',
                'file' => $filename,
                'published_at' => '2026-12-19',
                'updated_at' => '2026-12-19',
                'status' => 'published',
                'access' => 'public',
                'tags' => ['آزمون'],
                'related' => [],
            ],
        ]);

        File::shouldReceive('isFile')->once()->with($path)->andReturnTrue();
        File::shouldReceive('get')->once()->with($path)->andReturn("# راهنمای آزمایشی\n\nمتن Markdown برای بررسی کش.");

        $catalog = new DocsCatalog;
        $articles = $catalog->articles();
        $categories = $catalog->categories();
        $detail = $catalog->find('cached-guide');
        $related = $catalog->related('cached-guide');
        $adjacent = $catalog->adjacent('cached-guide');

        $this->assertCount(1, $articles);
        $this->assertStringContainsString('متن Markdown', $articles[0]['searchText']);
        $this->assertCount(1, $categories[0]['items']);
        $this->assertArrayNotHasKey('searchText', $detail);
        $this->assertArrayNotHasKey('bodyText', $detail);
        $this->assertSame([], $related);
        $this->assertNull($adjacent['previousArticle']);
        $this->assertNull($adjacent['nextArticle']);
    }

    public function test_published_article_markdown_links_resolve_to_public_guides(): void
    {
        $definitions = config('docs.articles', []);
        $slugs = array_column(app(DocsCatalog::class)->articles(), 'slug');

        foreach ($definitions as $definition) {
            if (($definition['status'] ?? 'draft') !== 'published' || ($definition['access'] ?? 'private') !== 'public') {
                continue;
            }

            $markdown = File::get(resource_path('docs/articles/'.$definition['file']));
            preg_match_all('~\\]\\(/docs/([a-z0-9]+(?:-[a-z0-9]+)*)(?:#[^)]+)?\\)~', $markdown, $matches);

            foreach ($matches[1] as $targetSlug) {
                $this->assertContains(
                    $targetSlug,
                    $slugs,
                    $definition['slug'].' links to an unknown or non-public article: '.$targetSlug,
                );
            }
        }
    }

    public function test_draft_and_private_articles_are_not_listed_or_accessible(): void
    {
        Config::set('docs.articles', [
            ...config('docs.articles'),
            [
                'slug' => 'unpublished-draft',
                'title' => 'پیش‌نویس منتشرنشده',
                'excerpt' => 'این محتوا نباید عمومی باشد.',
                'category' => 'getting-started',
                'file' => 'start-with-lenya.md',
                'published_at' => '2026-12-19',
                'updated_at' => '2026-12-19',
                'status' => 'draft',
                'access' => 'public',
                'tags' => [],
                'related' => [],
            ],
            [
                'slug' => 'private-guide',
                'title' => 'راهنمای خصوصی',
                'excerpt' => 'این محتوا نباید عمومی باشد.',
                'category' => 'getting-started',
                'file' => 'start-with-lenya.md',
                'published_at' => '2026-12-19',
                'updated_at' => '2026-12-19',
                'status' => 'published',
                'access' => 'private',
                'tags' => [],
                'related' => [],
            ],
        ]);

        $slugs = array_column(app(DocsCatalog::class)->articles(), 'slug');

        $this->assertNotContains('unpublished-draft', $slugs);
        $this->assertNotContains('private-guide', $slugs);
        $this->get('/docs/unpublished-draft')->assertNotFound();
        $this->get('/docs/private-guide')->assertNotFound();
    }

    public function test_guest_feedback_is_persisted_without_account_or_ip_identifiers(): void
    {
        $url = '/docs/flame-assistant/feedback';

        $this->from('/docs/flame-assistant')
            ->post($url, ['helpful' => true])
            ->assertRedirect(route('docs.show', ['slug' => 'flame-assistant']));

        $this->assertDatabaseCount('docs_article_feedback', 1);

        $row = DB::table('docs_article_feedback')->first();
        $this->assertNotNull($row);
        $this->assertSame('flame-assistant', $row->article_slug);
        $this->assertTrue((bool) $row->helpful);
        $this->assertMatchesRegularExpression('/\\A[a-f0-9]{64}\\z/', $row->session_fingerprint);
        $this->assertFalse(Schema::hasColumn('docs_article_feedback', 'user_id'));
        $this->assertFalse(Schema::hasColumn('docs_article_feedback', 'ip_address'));

    }

    public function test_private_or_draft_articles_cannot_receive_public_feedback(): void
    {
        Config::set('docs.articles', [
            ...config('docs.articles'),
            [
                'slug' => 'unpublished-feedback-draft',
                'title' => 'پیش‌نویس بازخورد',
                'excerpt' => 'نباید عمومی باشد.',
                'category' => 'getting-started',
                'file' => 'start-with-lenya.md',
                'published_at' => '2026-12-19',
                'updated_at' => '2026-12-19',
                'status' => 'draft',
                'access' => 'public',
                'tags' => [],
                'related' => [],
            ],
        ]);

        $this->post('/docs/unpublished-feedback-draft/feedback', ['helpful' => true])->assertNotFound();
    }

    public function test_markdown_renderer_strips_raw_html_and_rejects_unsafe_links(): void
    {
        $filename = 'docs-rendering-security-test.md';
        $path = resource_path('docs/articles/'.$filename);
        File::put($path, <<<'MARKDOWN'
<script>alert('xss')</script>

[unsafe link](javascript:alert('xss'))

<img src=x onerror=alert('xss')>
MARKDOWN
        );

        Config::set('docs.articles', [
            ...config('docs.articles'),
            [
                'slug' => 'markdown-rendering-security-test',
                'title' => 'آزمون ایمنی رندر Markdown',
                'excerpt' => 'محتوای آزمایشی برای بررسی HTML و لینک‌های ناامن.',
                'category' => 'troubleshooting',
                'file' => $filename,
                'published_at' => '2026-12-19',
                'updated_at' => '2026-12-19',
                'status' => 'published',
                'access' => 'public',
                'tags' => [],
                'related' => [],
            ],
        ]);

        try {
            $html = strtolower(app(DocsCatalog::class)->find('markdown-rendering-security-test')['bodyHtml']);

            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringNotContainsString('<img', $html);
            $this->assertStringNotContainsString('javascript:', $html);
        } finally {
            File::delete($path);
        }
    }

    public function test_search_query_is_validated_and_shared_as_a_page_prop(): void
    {
        $this->get('/docs?q=workspace')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('docs/index')
                ->where('query', 'workspace')
                ->has('articles')
            );

        $this->get('/docs?q='.str_repeat('x', 101))->assertSessionHasErrors('q');
    }
}

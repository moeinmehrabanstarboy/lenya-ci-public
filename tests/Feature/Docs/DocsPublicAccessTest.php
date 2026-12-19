<?php

namespace Tests\Feature\Docs;

use App\Services\Docs\DocsCatalog;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DocsPublicAccessTest extends TestCase
{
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

        $this->assertCount(21, $articles);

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

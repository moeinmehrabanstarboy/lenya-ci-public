<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\PlatformArticle;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class PublicArticleController extends Controller
{
    public function index(): Response
    {
        $tableReady = Schema::hasTable('platform_articles');
        $featuredArticle = $tableReady
            ? PlatformArticle::query()
                ->published()
                ->where('is_featured', true)
                ->with('author:id,name')
                ->orderByDesc('published_at')
                ->first()
            : null;

        $articles = $tableReady
            ? PlatformArticle::query()
                ->published()
                ->with('author:id,name')
                ->when($featuredArticle, fn ($query) => $query->where('id', '!=', $featuredArticle->getKey()))
                ->orderByDesc('published_at')
                ->paginate(9)
                ->through(fn (PlatformArticle $article): array => $this->card($article))
                ->withQueryString()
            : ['data' => [], 'links' => [], 'total' => 0];

        return Inertia::render('articles/index', [
            'featuredArticle' => $featuredArticle ? $this->card($featuredArticle) : null,
            'articles' => $articles,
        ]);
    }

    public function show(string $slug): Response
    {
        abort_unless(Schema::hasTable('platform_articles'), 404);

        $article = PlatformArticle::query()
            ->published()
            ->with('author:id,name')
            ->where('slug', $slug)
            ->firstOrFail();

        return Inertia::render('articles/show', [
            'article' => [
                ...$article->toArray(),
                'bodyHtml' => Str::markdown($article->body, [
                    'html_input' => 'strip',
                    'allow_unsafe_links' => false,
                ]),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function card(PlatformArticle $article): array
    {
        return [
            'id' => $article->getKey(),
            'title' => $article->title,
            'slug' => $article->slug,
            'excerpt' => $article->excerpt,
            'category' => $article->category,
            'tags' => $article->tags,
            'cover_image_url' => $article->cover_image_url,
            'is_featured' => $article->is_featured,
            'published_at' => $article->published_at,
            'reading_minutes' => $article->reading_minutes,
            'author' => $article->author
                ? ['id' => $article->author->getKey(), 'name' => $article->author->name]
                : null,
        ];
    }
}

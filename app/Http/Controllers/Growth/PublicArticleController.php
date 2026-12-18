<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\PlatformArticle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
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

    public function show(Request $request, string $slug): Response
    {
        abort_unless(Schema::hasTable('platform_articles'), 404);

        $article = PlatformArticle::query()
            ->published()
            ->with(['author:id,name', 'coverMedia'])
            ->where('slug', $slug)
            ->firstOrFail();

        return Inertia::render('articles/show', [
            'article' => [
                ...$article->toArray(),
                'cover_image_absolute_url' => $article->cover_image_url
                    ? $request->getSchemeAndHttpHost().$article->cover_image_url
                    : null,
                'bodyHtml' => Str::markdown($article->body, [
                    'html_input' => 'strip',
                    'allow_unsafe_links' => false,
                ]),
            ],
        ]);
    }

    public function legacyCover(string $slug)
    {
        abort_unless(Schema::hasTable('platform_articles'), 404);

        $article = PlatformArticle::query()
            ->published()
            ->where('slug', $slug)
            ->firstOrFail();

        abort_unless(
            $article->cover_image_path
            && str_starts_with($article->cover_image_path, 'platform-articles/'),
            404,
        );

        $disk = Storage::disk('public');
        abort_unless($disk->exists($article->cover_image_path), 404);
        $mimeType = (string) $disk->mimeType($article->cover_image_path);
        abort_unless(in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        $stream = $disk->readStream($article->cover_image_path);
        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }, 200, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=300, stale-while-revalidate=60',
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
            'cover_image_alt' => $article->cover_image_alt,
            'cover_caption' => $article->cover_caption,
            'is_featured' => $article->is_featured,
            'published_at' => $article->published_at,
            'reading_minutes' => $article->reading_minutes,
            'author' => $article->author
                ? ['id' => $article->author->getKey(), 'name' => $article->author->name]
                : null,
        ];
    }
}

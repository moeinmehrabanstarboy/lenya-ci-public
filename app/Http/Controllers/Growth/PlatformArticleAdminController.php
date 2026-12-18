<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\PlatformArticle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final class PlatformArticleAdminController extends Controller
{
    public function index(): Response
    {
        $tableReady = Schema::hasTable('platform_articles');

        return Inertia::render('admin/growth/articles/index', [
            'articles' => $tableReady
                ? PlatformArticle::query()
                    ->with('author:id,name')
                    ->orderByDesc('updated_at')
                    ->paginate(12)
                : ['data' => [], 'links' => [], 'total' => 0],
            'stats' => [
                'total' => $tableReady ? PlatformArticle::query()->count() : 0,
                'published' => $tableReady ? PlatformArticle::query()->where('status', 'published')->count() : 0,
                'drafts' => $tableReady ? PlatformArticle::query()->where('status', 'draft')->count() : 0,
                'featured' => $tableReady ? PlatformArticle::query()->where('is_featured', true)->count() : 0,
            ],
            'setupRequired' => ! $tableReady,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Schema::hasTable('platform_articles'), 503);

        $data = $this->validated($request);
        $coverPath = $request->file('cover_image')?->storePublicly('platform-articles', 'public');

        try {
            PlatformArticle::query()->create([
                'title' => $data['title'],
                'slug' => $this->uniqueSlug($data['slug'] ?: $data['title']),
                'excerpt' => $data['excerpt'],
                'body' => $data['body'],
                'category' => $data['category'],
                'tags' => $this->parseTags($data['tags'] ?? ''),
                'cover_image_path' => $coverPath,
                'is_featured' => $data['is_featured'],
                'status' => $data['status'],
                'published_at' => $data['status'] === 'published' ? now() : null,
                'author_id' => $request->user()->getKey(),
            ]);
        } catch (Throwable $exception) {
            if ($coverPath) {
                Storage::disk('public')->delete($coverPath);
            }

            throw $exception;
        }

        return to_route('admin.growth.articles.index')->with('success', 'مقاله با موفقیت ذخیره شد.');
    }

    public function update(Request $request, PlatformArticle $article): RedirectResponse
    {
        abort_unless(Schema::hasTable('platform_articles'), 503);

        $data = $this->validated($request);
        $newCoverPath = $request->file('cover_image')?->storePublicly('platform-articles', 'public');
        $oldCoverPath = $article->cover_image_path;
        $wasPublished = $article->status === 'published';
        $previousPublishedAt = $article->published_at;

        try {
            $article->fill([
                'title' => $data['title'],
                'slug' => $this->uniqueSlug($data['slug'] ?: $data['title'], $article->getKey()),
                'excerpt' => $data['excerpt'],
                'body' => $data['body'],
                'category' => $data['category'],
                'tags' => $this->parseTags($data['tags'] ?? ''),
                'cover_image_path' => $newCoverPath ?? $oldCoverPath,
                'is_featured' => $data['is_featured'],
                'status' => $data['status'],
            ]);
            $article->published_at = $data['status'] === 'published'
                ? ($wasPublished ? ($previousPublishedAt ?? now()) : now())
                : null;
            $article->save();
        } catch (Throwable $exception) {
            if ($newCoverPath) {
                Storage::disk('public')->delete($newCoverPath);
            }

            throw $exception;
        }

        if ($newCoverPath && $oldCoverPath) {
            Storage::disk('public')->delete($oldCoverPath);
        }

        return to_route('admin.growth.articles.index')->with('success', 'تغییرات مقاله ذخیره شد.');
    }

    public function updateStatus(Request $request, PlatformArticle $article): RedirectResponse
    {
        abort_unless(Schema::hasTable('platform_articles'), 503);

        $data = $request->validate([
            'status' => ['required', Rule::in(['draft', 'published'])],
        ]);

        $wasPublished = $article->status === 'published';
        $article->status = $data['status'];
        $article->published_at = $data['status'] === 'published'
            ? ($wasPublished ? ($article->published_at ?? now()) : now())
            : null;
        $article->save();

        return to_route('admin.growth.articles.index')->with(
            'success',
            $data['status'] === 'published' ? 'مقاله منتشر شد.' : 'مقاله به پیش‌نویس برگشت.',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'min:4', 'max:180'],
            'slug' => ['nullable', 'string', 'max:180', 'regex:/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*$/'],
            'excerpt' => ['required', 'string', 'min:20', 'max:320'],
            'body' => ['required', 'string', 'min:60', 'max:60000'],
            'category' => ['required', 'string', 'max:80'],
            'tags' => ['nullable', 'string', 'max:500'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'is_featured' => ['required', 'boolean'],
            'status' => ['required', Rule::in(['draft', 'published'])],
        ]);
    }

    private function uniqueSlug(string $value, ?int $ignoreId = null): string
    {
        $base = Str::slug($value);

        if ($base === '') {
            $base = 'article-' . Str::lower(Str::random(10));
        }

        $slug = $base;
        $suffix = 2;

        while (true) {
            $query = PlatformArticle::query()->where('slug', $slug);

            if ($ignoreId !== null) {
                $query->where('id', '<>', $ignoreId);
            }

            if (! $query->exists()) {
                return $slug;
            }

            $slug = $base . '-' . $suffix++;
        }
    }

    /**
     * @return array<int, string>
     */
    private function parseTags(string $tags): array
    {
        return array_slice(
            array_values(array_unique(array_filter(array_map(
                fn (string $tag): string => trim($tag),
                preg_split('/[,،٬]/u', $tags) ?: [],
            )))),
            0,
            8,
        );
    }
}

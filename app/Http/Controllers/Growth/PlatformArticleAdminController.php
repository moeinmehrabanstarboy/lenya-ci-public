<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthMediaAsset;
use App\Models\PlatformArticle;
use App\Models\PlatformArticleRevision;
use App\Services\Growth\PlatformAdminAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

final class PlatformArticleAdminController extends Controller
{
    public function __construct(
        private readonly PlatformAdminAuthorization $platformAdmins,
    ) {}

    private const SNAPSHOT_FIELDS = [
        'title',
        'slug',
        'excerpt',
        'body',
        'category',
        'tags',
        'cover_image_path',
        'cover_media_asset_id',
        'cover_alt_text',
        'cover_caption',
        'seo_title',
        'seo_description',
        'social_title',
        'social_description',
        'canonical_url',
        'is_featured',
    ];

    public function index(Request $request): Response
    {
        $tableReady = Schema::hasTable('platform_articles')
            && Schema::hasTable('platform_article_revisions')
            && Schema::hasTable('growth_media_assets');
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 120);
        $status = (string) $request->query('status', 'all');

        if (in_array($status, ['all', 'draft', 'published', 'scheduled'], true) === false) {
            $status = 'all';
        }

        $articleQuery = PlatformArticle::query()
            ->with('author:id,name')
            ->withCount('revisions')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($nested) use ($search): void {
                    $nested->where('title', 'like', '%'.$search.'%')
                        ->orWhere('slug', 'like', '%'.$search.'%')
                        ->orWhere('excerpt', 'like', '%'.$search.'%');
                });
            })
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->orderByDesc('updated_at');

        return Inertia::render('admin/growth/articles/index', [
            'articles' => $tableReady
                ? $articleQuery->paginate(12)->withQueryString()
                : ['data' => [], 'links' => [], 'total' => 0],
            'filters' => ['search' => $search, 'status' => $status],
            'mediaAssets' => Schema::hasTable('growth_media_assets')
                ? GrowthMediaAsset::query()
                    ->where('disk', 'local')
                    ->whereIn('mime_type', ['image/jpeg', 'image/png', 'image/webp'])
                    ->latest()
                    ->limit(60)
                    ->get(['id', 'original_name', 'mime_type', 'alt_text', 'caption'])
                    ->map(fn (GrowthMediaAsset $asset): array => [
                        'id' => $asset->id,
                        'original_name' => $asset->original_name,
                        'mime_type' => $asset->mime_type,
                        'alt_text' => $asset->alt_text,
                        'caption' => $asset->caption,
                        'preview_url' => '/admin/growth/media/'.$asset->id.'/preview',
                    ])
                    ->values()
                : [],
            'stats' => [
                'total' => $tableReady ? PlatformArticle::query()->count() : 0,
                'published' => $tableReady ? PlatformArticle::query()->where('status', 'published')->count() : 0,
                'drafts' => $tableReady ? PlatformArticle::query()->where('status', 'draft')->count() : 0,
                'scheduled' => $tableReady ? PlatformArticle::query()->where('status', 'scheduled')->count() : 0,
                'featured' => $tableReady ? PlatformArticle::query()->where('is_featured', true)->count() : 0,
            ],
            'setupRequired' => $tableReady === false,
        ]);
    }

    public function uploadMedia(Request $request): JsonResponse
    {
        $actorId = (int) $request->user()->getAuthIdentifier();
        $this->platformAdmins->assertEnabled($actorId);
        abort_unless(Schema::hasTable('growth_media_assets'), 503);

        $data = $request->validate([
            'file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:10240'],
            'alt_text' => ['nullable', 'string', 'max:180'],
            'caption' => ['nullable', 'string', 'max:1000'],
        ]);

        $file = $data['file'];
        $extension = strtolower((string) $file->guessExtension());
        abort_unless(in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true), 422, 'Unsupported image extension.');

        $path = $file->storeAs('growth/media', Str::uuid().'.'.$extension, 'local');
        abort_unless(is_string($path) && str_starts_with($path, 'growth/media/'), 500, 'Media storage failed.');

        try {
            $asset = DB::transaction(function () use ($request, $data, $file, $path, $actorId): GrowthMediaAsset {
                $actor = $this->platformAdmins->assertEnabled($actorId, true);
                $asset = GrowthMediaAsset::query()->create([
                    'disk' => 'local',
                    'path' => $path,
                    'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
                    'mime_type' => (string) $file->getMimeType(),
                    'size_bytes' => (int) $file->getSize(),
                    'sha256' => hash_file('sha256', $file->getRealPath()),
                    'alt_text' => $data['alt_text'] ?? null,
                    'caption' => $data['caption'] ?? null,
                    'retention_until' => now()->addDays(365),
                    'created_by' => $actor->getKey(),
                ]);

                GrowthAuditLog::query()->create([
                    'actor_id' => $actor->getKey(),
                    'action' => 'media.article_image_uploaded',
                    'subject_type' => GrowthMediaAsset::class,
                    'subject_id' => $asset->id,
                    'after' => [
                        'mime_type' => $asset->mime_type,
                        'size_bytes' => $asset->size_bytes,
                        'sha256' => $asset->sha256,
                    ],
                    'ip_address' => $request->ip(),
                    'request_id' => $request->header('X-Request-Id'),
                ]);

                return $asset;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);

            throw $exception;
        }

        return response()->json([
            'id' => $asset->id,
            'original_name' => $asset->original_name,
            'mime_type' => $asset->mime_type,
            'alt_text' => $asset->alt_text,
            'caption' => $asset->caption,
            'preview_url' => '/admin/growth/media/'.$asset->id.'/preview',
            'public_url' => '/growth/media/'.$asset->id.'/published-preview',
        ], 201);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Schema::hasTable('platform_articles'), 503);

        $data = $this->validated($request);
        $this->assertValidCoverMedia($data['cover_media_asset_id'] ?? null);

        $actorId = (int) $request->user()->getAuthIdentifier();
        $platformAdmins = $this->platformAdmins;
        DB::transaction(function () use ($request, $data, $platformAdmins, $actorId): void {
            $actor = $platformAdmins->assertEnabled($actorId, true);
            $article = new PlatformArticle;
            $article->fill($this->articleAttributes($data, $article));
            $article->author_id = $actor->getKey();
            $this->applyPublicationState($article, $data, false);
            $article->save();
        }, 3);

        return to_route('admin.growth.articles.index')->with('success', 'مقاله با موفقیت ذخیره شد.');
    }

    public function update(Request $request, PlatformArticle $article): RedirectResponse
    {
        abort_unless(Schema::hasTable('platform_articles'), 503);

        $data = $this->validated($request);
        $this->assertValidCoverMedia($data['cover_media_asset_id'] ?? null);

        $actorId = (int) $request->user()->getAuthIdentifier();
        $platformAdmins = $this->platformAdmins;
        DB::transaction(function () use ($article, $data, $request, $platformAdmins, $actorId): void {
            $actor = $platformAdmins->assertEnabled($actorId, true);
            $article = PlatformArticle::query()->lockForUpdate()->findOrFail($article->getKey());
            $this->storeRevision($article, $actor->getKey());
            $wasPublished = $article->status === 'published';
            $article->fill($this->articleAttributes($data, $article));
            $this->applyPublicationState($article, $data, $wasPublished);
            $article->save();
        }, 3);

        return to_route('admin.growth.articles.index')->with('success', 'تغییرات مقاله ذخیره شد.');
    }

    public function autosaveDraft(Request $request, PlatformArticle $article): JsonResponse
    {
        abort_unless(Schema::hasTable('platform_articles'), 503);

        $data = $this->validated($request);
        abort_unless($data['status'] === 'draft', 422, 'Only draft articles can be autosaved.');
        $this->assertValidCoverMedia($data['cover_media_asset_id'] ?? null);

        $actorId = (int) $request->user()->getAuthIdentifier();
        $platformAdmins = $this->platformAdmins;
        DB::transaction(function () use ($article, $data, $platformAdmins, $actorId): void {
            $platformAdmins->assertEnabled($actorId, true);
            $lockedArticle = PlatformArticle::query()->lockForUpdate()->findOrFail($article->getKey());
            abort_unless($lockedArticle->status === 'draft', 409, 'This article is no longer a draft.');

            $lockedArticle->fill($this->articleAttributes($data, $lockedArticle));
            $lockedArticle->status = 'draft';
            $lockedArticle->published_at = null;
            $lockedArticle->scheduled_at = null;
            $lockedArticle->save();
        }, 3);

        return response()->json([
            'article_id' => $article->getKey(),
            'saved_at' => now()->toIso8601String(),
        ]);
    }

    public function updateStatus(Request $request, PlatformArticle $article): RedirectResponse
    {
        abort_unless(Schema::hasTable('platform_articles'), 503);

        $data = $request->validate([
            'status' => ['required', Rule::in(['draft', 'published'])],
        ]);

        $actorId = (int) $request->user()->getAuthIdentifier();
        $platformAdmins = $this->platformAdmins;
        DB::transaction(function () use ($article, $data, $platformAdmins, $actorId): void {
            $platformAdmins->assertEnabled($actorId, true);
            $lockedArticle = PlatformArticle::query()->lockForUpdate()->findOrFail($article->getKey());
            $wasPublished = $lockedArticle->status === 'published';
            $lockedArticle->status = $data['status'];
            $lockedArticle->scheduled_at = null;
            $lockedArticle->published_at = $data['status'] === 'published'
                ? ($wasPublished ? ($lockedArticle->published_at ?? now()) : now())
                : null;
            $lockedArticle->save();
        }, 3);

        return to_route('admin.growth.articles.index')->with(
            'success',
            $data['status'] === 'published' ? 'مقاله منتشر شد.' : 'مقاله به پیش‌نویس برگشت.',
        );
    }

    public function cover(PlatformArticle $article)
    {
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

        $response = response()->stream(function () use ($stream): void {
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
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
        $response->setPrivate();

        return $response;
    }

    public function preview(Request $request, PlatformArticle $article): Response
    {
        $article->loadMissing(['author:id,name', 'coverMedia']);

        $coverImageUrl = $article->cover_media_asset_id
            ? '/admin/growth/media/'.$article->cover_media_asset_id.'/preview'
            : ($article->cover_image_path
                ? '/admin/growth/articles/'.$article->getKey().'/cover'
                : null);

        $bodyHtml = Str::markdown($article->body, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        $bodyHtml = preg_replace(
            '~src="/growth/media/(\d+)/published-preview"~',
            'src="/admin/growth/media/$1/preview"',
            $bodyHtml,
        ) ?? $bodyHtml;

        return Inertia::render('articles/show', [
            'article' => [
                ...$article->toArray(),
                'cover_image_url' => $coverImageUrl,
                'cover_image_absolute_url' => $coverImageUrl
                    ? $request->getSchemeAndHttpHost().$coverImageUrl
                    : null,
                'published_at' => $article->published_at?->toIso8601String()
                    ?? $article->updated_at?->toIso8601String()
                    ?? now()->toIso8601String(),
                'bodyHtml' => $bodyHtml,
            ],
            'isPreview' => true,
        ]);
    }

    public function revisions(PlatformArticle $article): JsonResponse
    {
        return response()->json([
            'revisions' => $article->revisions()
                ->orderByDesc('revision_number')
                ->with('editor:id,name')
                ->limit(30)
                ->get()
                ->map(fn (PlatformArticleRevision $revision): array => [
                    'id' => $revision->id,
                    'revision_number' => $revision->revision_number,
                    'created_at' => $revision->created_at?->toIso8601String(),
                    'editor' => $revision->editor?->name,
                    'title' => $revision->snapshot['title'] ?? null,
                ])
                ->values(),
        ]);
    }

    public function restoreRevision(Request $request, PlatformArticle $article, PlatformArticleRevision $revision): RedirectResponse
    {
        abort_unless($revision->article_id === $article->id, 404);

        $actorId = (int) $request->user()->getAuthIdentifier();
        $platformAdmins = $this->platformAdmins;
        DB::transaction(function () use ($request, $article, $revision, $platformAdmins, $actorId): void {
            $actor = $platformAdmins->assertEnabled($actorId, true);
            $article = PlatformArticle::query()->lockForUpdate()->findOrFail($article->getKey());
            $this->storeRevision($article, $actor->getKey());
            $snapshot = $revision->snapshot;
            $article->fill(array_intersect_key($snapshot, array_flip(self::SNAPSHOT_FIELDS)));
            $article->save();
        }, 3);

        return to_route('admin.growth.articles.index')->with('success', 'نسخه انتخاب‌شده بازیابی شد.');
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
            'cover_media_asset_id' => ['nullable', 'integer', 'exists:growth_media_assets,id'],
            'cover_alt_text' => ['nullable', 'string', 'max:180'],
            'cover_caption' => ['nullable', 'string', 'max:1000'],
            'remove_cover_image' => ['nullable', 'boolean'],
            'seo_title' => ['nullable', 'string', 'max:180'],
            'seo_description' => ['nullable', 'string', 'max:320'],
            'social_title' => ['nullable', 'string', 'max:180'],
            'social_description' => ['nullable', 'string', 'max:320'],
            'canonical_url' => ['nullable', 'url:http,https', 'max:1000'],
            'is_featured' => ['required', 'boolean'],
            'status' => ['required', Rule::in(['draft', 'published', 'scheduled'])],
            'scheduled_at' => ['nullable', 'required_if:status,scheduled', 'date', 'after:now'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function articleAttributes(array $data, PlatformArticle $article): array
    {
        $coverMediaId = array_key_exists('cover_media_asset_id', $data)
            ? $data['cover_media_asset_id']
            : $article->cover_media_asset_id;
        $removeCover = (bool) ($data['remove_cover_image'] ?? false);

        return [
            'title' => $data['title'],
            'slug' => $this->uniqueSlug($data['slug'] ?: $data['title'], $article->exists ? $article->getKey() : null),
            'excerpt' => $data['excerpt'],
            'body' => $data['body'],
            'category' => $data['category'],
            'tags' => array_key_exists('tags', $data) ? $this->parseTags($data['tags'] ?? '') : $article->tags,
            'cover_media_asset_id' => $coverMediaId,
            'cover_image_path' => $coverMediaId || $removeCover ? null : $article->cover_image_path,
            'cover_alt_text' => $data['cover_alt_text'] ?? $article->cover_alt_text,
            'cover_caption' => $data['cover_caption'] ?? $article->cover_caption,
            'seo_title' => $data['seo_title'] ?? $article->seo_title,
            'seo_description' => $data['seo_description'] ?? $article->seo_description,
            'social_title' => $data['social_title'] ?? $article->social_title,
            'social_description' => $data['social_description'] ?? $article->social_description,
            'canonical_url' => $data['canonical_url'] ?? $article->canonical_url,
            'is_featured' => $data['is_featured'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyPublicationState(PlatformArticle $article, array $data, bool $wasPublished): void
    {
        $article->status = $data['status'];

        if ($data['status'] === 'scheduled') {
            $article->published_at = null;
            $article->scheduled_at = $data['scheduled_at'];

            return;
        }

        $article->scheduled_at = null;
        $article->published_at = $data['status'] === 'published'
            ? ($wasPublished ? ($article->published_at ?? now()) : now())
            : null;
    }

    private function assertValidCoverMedia(?int $assetId): void
    {
        if ($assetId === null) {
            return;
        }

        $asset = GrowthMediaAsset::query()->findOrFail($assetId);
        abort_unless(
            $asset->disk === 'local'
            && str_starts_with($asset->path, 'growth/media/')
            && in_array($asset->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true)
            && Storage::disk('local')->exists($asset->path),
            422,
            'تصویر جلد باید از کتابخانه خصوصی تصاویر انتخاب شود.',
        );
    }

    private function uniqueSlug(string $value, ?int $ignoreId = null): string
    {
        $base = Str::slug($value);

        if ($base === '') {
            $base = 'article-'.Str::lower(Str::random(10));
        }

        $slug = $base;
        $suffix = 2;

        while (true) {
            $query = PlatformArticle::query()->where('slug', $slug);

            if ($ignoreId !== null) {
                $query->where('id', '<>', $ignoreId);
            }

            if ($query->exists() === false) {

                return $slug;
            }

            $suffix++;
            $slug = $base.'-'.$suffix;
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

    private function storeRevision(PlatformArticle $article, int $editorId): void
    {
        $snapshot = $article->only(self::SNAPSHOT_FIELDS);
        $snapshot['tags'] = $article->tags;

        $revision = PlatformArticleRevision::query()->create([
            'article_id' => $article->id,
            'revision_number' => (int) $article->revisions()->max('revision_number') + 1,
            'snapshot' => $snapshot,
            'editor_id' => $editorId,
            'created_at' => now(),
        ]);

        preg_match_all('~/growth/media/(\\d+)/published-preview~', $article->body, $matches);
        $mediaIds = collect([$article->cover_media_asset_id, ...($matches[1] ?? [])])
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $validMediaIds = GrowthMediaAsset::query()
            ->whereIn('id', $mediaIds)
            ->pluck('id');

        $revision->mediaAssets()->sync($validMediaIds);
    }
}

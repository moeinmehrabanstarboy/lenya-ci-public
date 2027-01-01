<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthLandingPage;
use App\Models\Growth\GrowthMediaAsset;
use App\Models\PlatformArticle;
use App\Services\Storage\ServerUploadQuota;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Throwable;

class GrowthMediaController extends Controller
{
    public function index(ServerUploadQuota $uploadQuota): InertiaResponse
    {
        return Inertia::render('admin/growth/media/index', [
            'assets' => GrowthMediaAsset::query()
                ->with('creator:id,name')
                ->latest()
                ->paginate(24)
                ->through(fn (GrowthMediaAsset $asset): array => [
                    'id' => $asset->id,
                    'original_name' => $asset->original_name,
                    'mime_type' => $asset->mime_type,
                    'size_bytes' => $asset->size_bytes,
                    'sha256' => $asset->sha256,
                    'alt_text' => $asset->alt_text,
                    'caption' => $asset->caption,
                    'retention_until' => $asset->retention_until?->toIso8601String(),
                    'created_at' => $asset->created_at?->toIso8601String(),
                    'creator' => $asset->creator?->name,
                    'preview_url' => in_array($asset->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true)
                        ? '/admin/growth/media/'.$asset->id.'/preview'
                        : null,
                ]),
            'storageQuota' => $uploadQuota->usage(),
        ]);
    }

    public function store(Request $request, ServerUploadQuota $uploadQuota): RedirectResponse
    {
        $validated = $request->validate([
            // Keep the legacy single-file field while the library uses one atomic batch.
            'file' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf'],
            'files' => ['nullable', 'array', 'min:1', 'max:10'],
            'files.*' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf'],
            'alt_text' => ['nullable', 'string', 'max:180'],
            'caption' => ['nullable', 'string', 'max:1000'],
            'retention_days' => ['nullable', 'integer', 'min:30', 'max:730'],
        ]);

        $isMultiUpload = isset($validated['files']);
        $files = $isMultiUpload
            ? array_values($validated['files'])
            : (isset($validated['file']) ? [$validated['file']] : []);

        if ($files === []) {
            throw ValidationException::withMessages([
                'files' => 'حداقل یک فایل برای بارگذاری انتخاب کنید.',
            ]);
        }

        $preparedFiles = [];
        $totalBytes = 0;
        // Validate the complete batch before writing any file to private storage.
        foreach ($files as $index => $file) {
            $fileSize = $file->getSize();
            $extension = strtolower((string) $file->guessExtension());
            if (
                ! $file->isValid()
                || ! is_int($fileSize)
                || $fileSize < 1
                || ! in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true)
            ) {
                throw ValidationException::withMessages([
                    ($isMultiUpload ? 'files.'.$index : 'file') => 'فایل انتخاب‌شده نامعتبر است.',
                ]);
            }
            $preparedFiles[] = ['file' => $file, 'size_bytes' => $fileSize, 'extension' => $extension];
            $totalBytes += $fileSize;
        }

        $storedPaths = [];
        try {
            DB::transaction(function () use ($request, $validated, $preparedFiles, $totalBytes, $uploadQuota, &$storedPaths): void {
                // A retried transaction must not leave the previous attempt's disk objects behind.
                if ($storedPaths !== []) {
                    Storage::disk('local')->delete($storedPaths);
                    $storedPaths = [];
                }

                // Reserve shared capacity once for the complete batch.
                $uploadQuota->assertCanStore($totalBytes);

                foreach ($preparedFiles as $prepared) {
                    $file = $prepared['file'];
                    $fileSize = $prepared['size_bytes'];
                    $extension = $prepared['extension'];
                    $path = $file->storeAs('growth/media', Str::uuid().'.'.$extension, 'local');
                    abort_unless(
                        is_string($path) && str_starts_with($path, 'growth/media/'),
                        500,
                        'Media storage failed.',
                    );
                    $storedPaths[] = $path;

                    $asset = GrowthMediaAsset::query()->create([
                        'disk' => 'local',
                        'path' => $path,
                        'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
                        'mime_type' => (string) $file->getMimeType(),
                        'size_bytes' => $fileSize,
                        'sha256' => hash_file('sha256', $file->getRealPath()),
                        'alt_text' => $validated['alt_text'] ?? null,
                        'caption' => $validated['caption'] ?? null,
                        'retention_until' => now()->addDays((int) ($validated['retention_days'] ?? 365)),
                        'created_by' => $request->user()->id,
                    ]);

                    GrowthAuditLog::query()->create([
                        'actor_id' => $request->user()->id,
                        'action' => 'media.asset_uploaded',
                        'subject_type' => GrowthMediaAsset::class,
                        'subject_id' => $asset->id,
                        'after' => [
                            'mime_type' => $asset->mime_type,
                            'size_bytes' => $asset->size_bytes,
                            'sha256' => $asset->sha256,
                            'retention_until' => $asset->retention_until?->toIso8601String(),
                        ],
                        'ip_address' => $request->ip(),
                        'request_id' => $request->header('X-Request-Id'),
                    ]);
                }
            }, 3);
        } catch (Throwable $exception) {
            // Database rollback cannot undo private-disk writes, so remove the files too.
            if ($storedPaths !== []) {
                Storage::disk('local')->delete($storedPaths);
            }
            throw $exception;
        }

        return back()->with('success', count($preparedFiles).' رسانه در فضای خصوصی ذخیره شد.');
    }

    public function update(Request $request, GrowthMediaAsset $asset): RedirectResponse
    {
        $validated = $request->validate([
            'alt_text' => ['nullable', 'string', 'max:180'],
            'caption' => ['nullable', 'string', 'max:1000'],
            'retention_days' => ['nullable', 'integer', 'min:30', 'max:730'],
        ]);

        $before = [
            'alt_text' => $asset->alt_text,
            'caption' => $asset->caption,
            'retention_until' => $asset->retention_until?->toIso8601String(),
        ];

        $asset->fill([
            'alt_text' => $validated['alt_text'] ?? null,
            'caption' => $validated['caption'] ?? null,
            'retention_until' => isset($validated['retention_days'])
                ? now()->addDays((int) $validated['retention_days'])
                : $asset->retention_until,
        ])->save();

        GrowthAuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'action' => 'media.asset_updated',
            'subject_type' => GrowthMediaAsset::class,
            'subject_id' => $asset->id,
            'before' => $before,
            'after' => [
                'alt_text' => $asset->alt_text,
                'caption' => $asset->caption,
                'retention_until' => $asset->retention_until?->toIso8601String(),
            ],
            'ip_address' => $request->ip(),
            'request_id' => $request->header('X-Request-Id'),
        ]);

        return back()->with('success', 'اطلاعات و مهلت نگهداری رسانه به‌روزرسانی شد.');
    }

    public function preview(Request $request, GrowthMediaAsset $asset)
    {
        abort_unless(
            in_array($asset->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true)
            && $asset->hasSafePrivateStoragePath(),
            404,
        );
        abort_unless(Storage::disk('local')->exists($asset->path), 404);

        GrowthAuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'action' => 'media.asset_previewed',
            'subject_type' => GrowthMediaAsset::class,
            'subject_id' => $asset->id,
            'after' => ['sha256' => $asset->sha256],
            'ip_address' => $request->ip(),
            'request_id' => $request->header('X-Request-Id'),
        ]);

        return $this->streamImage($asset, 'private, no-store, max-age=0');
    }

    private function isPublishedReference(GrowthMediaAsset $asset): bool
    {
        $landingPageTable = (new GrowthLandingPage)->getTable();

        if (Schema::hasTable($landingPageTable) && Schema::hasColumn($landingPageTable, 'sections')) {
            $isLandingPageReference = GrowthLandingPage::query()
                ->where('status', 'published')
                ->whereNotNull('published_at')
                ->where('published_at', '<=', now())
                ->get(['sections'])
                ->contains(function (GrowthLandingPage $page) use ($asset): bool {
                    return collect($page->sections ?? [])->contains(function ($section) use ($asset): bool {
                        return is_array($section)
                            && isset($section['media_asset_id'])
                            && (int) $section['media_asset_id'] === (int) $asset->id;
                    });
                });

            if ($isLandingPageReference) {
                return true;
            }
        }

        $publicPreviewUrl = '/growth/media/'.$asset->id.'/published-preview';

        if (! Schema::hasTable('platform_articles') || ! Schema::hasColumn('platform_articles', 'cover_media_asset_id')) {
            return false;
        }

        return PlatformArticle::query()
            ->published()
            ->where(function ($query) use ($asset, $publicPreviewUrl): void {
                $query->where('cover_media_asset_id', $asset->id)
                    ->orWhere('body', 'like', '%'.$publicPreviewUrl.'%');
            })
            ->exists();
    }

    private function isReferencedByAnyArticle(GrowthMediaAsset $asset): bool
    {
        $publicPreviewUrl = '/growth/media/'.$asset->id.'/published-preview';

        if (! Schema::hasTable('platform_articles') || ! Schema::hasColumn('platform_articles', 'cover_media_asset_id')) {
            return false;
        }

        $isCurrentArticleReference = PlatformArticle::query()
            ->where(function ($query) use ($asset, $publicPreviewUrl): void {
                $query->where('cover_media_asset_id', $asset->id)
                    ->orWhere('body', 'like', '%'.$publicPreviewUrl.'%');
            })
            ->exists();

        if ($isCurrentArticleReference) {
            return true;
        }

        return Schema::hasTable('platform_article_revision_media')
            && DB::table('platform_article_revision_media')
                ->where('media_asset_id', $asset->id)
                ->exists();
    }

    private function streamImage(GrowthMediaAsset $asset, string $cacheControl)
    {
        abort_unless($asset->hasSafePrivateStoragePath(), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($asset->path), 404);

        $stream = $disk->readStream($asset->path);
        abort_unless(is_resource($stream), 404);

        $extension = strtolower(pathinfo($asset->path, PATHINFO_EXTENSION));
        $filename = in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)
            ? 'lenya-media.'.$extension
            : 'lenya-media';

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }, 200, [
            'Content-Type' => $asset->mime_type,
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => $cacheControl,
        ]);
    }

    public function publicPreview(GrowthMediaAsset $asset)
    {
        abort_unless(
            $asset->hasSafePrivateStoragePath()
            && in_array($asset->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true),
            404,
        );

        abort_unless($this->isPublishedReference($asset), 404);

        return $this->streamImage($asset, 'public, max-age=300, stale-while-revalidate=60');
    }

    public function download(Request $request, GrowthMediaAsset $asset)
    {
        abort_unless($asset->hasSafePrivateStoragePath(), 404);
        abort_unless(Storage::disk('local')->exists($asset->path), 404);

        GrowthAuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'action' => 'media.asset_downloaded',
            'subject_type' => GrowthMediaAsset::class,
            'subject_id' => $asset->id,
            'after' => ['sha256' => $asset->sha256],
            'ip_address' => $request->ip(),
            'request_id' => $request->header('X-Request-Id'),
        ]);

        $response = response()->download(
            Storage::disk('local')->path($asset->path),
            $asset->original_name,
            [
                'X-Content-Type-Options' => 'nosniff',
                'Content-Type' => $asset->mime_type,
            ],
        );

        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }

    public function destroy(
        Request $request,
        GrowthMediaAsset $asset,
        ServerUploadQuota $uploadQuota,
    ): RedirectResponse {
        $assetId = (int) $asset->getKey();

        DB::transaction(function () use ($request, $assetId, $uploadQuota): void {
            $uploadQuota->lockForMutation();
            $lockedAsset = GrowthMediaAsset::query()->lockForUpdate()->findOrFail($assetId);

            $isPublishedReference = $this->isPublishedReference($lockedAsset);
            $isArticleReference = $this->isReferencedByAnyArticle($lockedAsset);
            abort_if(
                $isPublishedReference || $isArticleReference,
                409,
                'ابتدا رسانه را از محتوای مقاله‌ها یا صفحات منتشرشده جدا کنید.',
            );
            abort_unless(
                $lockedAsset->hasSafePrivateStoragePath(),
                404,
            );

            $before = [
                'original_name' => $lockedAsset->original_name,
                'sha256' => $lockedAsset->sha256,
                'size_bytes' => $lockedAsset->size_bytes,
            ];

            if (Storage::disk('local')->exists($lockedAsset->path)) {
                abort_unless(
                    Storage::disk('local')->delete($lockedAsset->path),
                    500,
                    'Media file could not be deleted.',
                );
            }

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'media.asset_deleted',
                'subject_type' => GrowthMediaAsset::class,
                'subject_id' => $lockedAsset->id,
                'before' => $before,
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);

            $lockedAsset->delete();
        }, 3);

        return back()->with('success', 'رسانه و فایل خصوصی آن حذف شد.');
    }
}

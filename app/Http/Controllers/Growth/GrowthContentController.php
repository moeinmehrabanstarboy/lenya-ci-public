<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthContentVersion;
use App\Models\Growth\GrowthLandingPage;
use App\Models\Growth\GrowthMediaAsset;
use App\Services\Growth\GrowthLandingPageSeoAnalyzer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class GrowthContentController extends Controller
{
    public function index(GrowthLandingPageSeoAnalyzer $seoAnalyzer): InertiaResponse
    {
        $pages = GrowthLandingPage::query()
            ->with('industry:id,name_fa')
            ->with(['versions' => fn ($query) => $query
                ->whereIn('review_status', ['draft', 'pending', 'rejected'])
                ->orderByDesc('version_number')
                ->limit(1)])
            ->withCount('versions')
            ->orderBy('title')
            ->paginate(20);

        $allEffectiveTitles = GrowthLandingPage::query()
            ->get(['id', 'title', 'meta_title'])
            ->mapWithKeys(fn (GrowthLandingPage $candidate): array => [
                $candidate->id => trim((string) ($candidate->meta_title ?: $candidate->title)),
            ])
            ->all();

        $referencedMediaIds = $pages->getCollection()
            ->flatMap(function (GrowthLandingPage $page): array {
                $workingSnapshot = $page->versions->first()?->snapshot ?? [];
                $workingSections = is_array($workingSnapshot) ? ($workingSnapshot['sections'] ?? []) : [];

                return collect(array_merge(
                    $page->sections ?? [],
                    is_array($workingSections) ? $workingSections : [],
                ))
                    ->pluck('media_asset_id')
                    ->filter(fn ($id): bool => is_numeric($id) && (int) $id > 0)
                    ->map(fn ($id): int => (int) $id)
                    ->all();
            })
            ->unique()
            ->values();

        $mediaAltTexts = $referencedMediaIds->isEmpty()
            ? []
            : GrowthMediaAsset::query()
                ->whereIn('id', $referencedMediaIds)
                ->pluck('alt_text', 'id')
                ->all();

        $pages->through(function (GrowthLandingPage $page) use ($seoAnalyzer, $allEffectiveTitles, $mediaAltTexts): array {
            $workingVersion = $page->versions->first();
            $editingContent = $workingVersion?->snapshot ?? [
                'title' => $page->title,
                'meta_title' => $page->meta_title,
                'meta_description' => $page->meta_description,
                'sections' => $page->sections,
                'status' => $page->status,
            ];
            $otherEffectiveTitles = array_values(array_filter(
                $allEffectiveTitles,
                fn (string $candidateTitle, int|string $candidateId): bool => (int) $candidateId !== (int) $page->id,
                ARRAY_FILTER_USE_BOTH,
            ));
            $liveSnapshot = [
                'title' => $page->title,
                'meta_title' => $page->meta_title,
                'meta_description' => $page->meta_description,
                'sections' => $page->sections,
                'status' => $page->status,
                'published_at' => $page->published_at?->toIso8601String(),
            ];

            return [
                'id' => $page->id,
                'slug' => $page->slug,
                'title' => $page->title,
                'meta_title' => $page->meta_title,
                'meta_description' => $page->meta_description,
                'sections' => $page->sections,
                'status' => $page->status,
                'published_at' => $page->published_at?->toIso8601String(),
                'versions_count' => $page->versions_count,
                'industry' => $page->industry?->name_fa,
                'editing_content' => $editingContent,
                'seo_report' => $seoAnalyzer->analyze($liveSnapshot, $otherEffectiveTitles, $mediaAltTexts),
                'editing_seo_report' => $seoAnalyzer->analyze($editingContent, $otherEffectiveTitles, $mediaAltTexts),
                'working_version_id' => $workingVersion?->id,
                'working_review_status' => $workingVersion?->review_status,
                'working_submitted_by' => $workingVersion?->submitted_by,
                'working_can_review' => $workingVersion?->review_status === 'pending'
                    && (int) $workingVersion->submitted_by !== (int) auth()->id()
                    && (int) $workingVersion->editor_id !== (int) auth()->id(),
            ];
        });

        return Inertia::render('admin/growth/content/index', [
            'mediaAssets' => GrowthMediaAsset::query()
                ->whereIn('mime_type', ['image/jpeg', 'image/png', 'image/webp'])
                ->latest()
                ->limit(100)
                ->get(['id', 'original_name', 'mime_type', 'alt_text'])
                ->map(fn (GrowthMediaAsset $asset): array => [
                    'id' => $asset->id,
                    'original_name' => $asset->original_name,
                    'mime_type' => $asset->mime_type,
                    'alt_text' => $asset->alt_text,
                    'preview_url' => '/admin/growth/media/'.$asset->id.'/preview',
                ]),
            'pages' => $pages,
        ]);
    }

    public function update(Request $request, GrowthLandingPage $page): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'meta_title' => ['nullable', 'string', 'max:180'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'sections' => ['required', 'array', 'min:1', 'max:20'],
            'sections.*' => ['required', 'array'],
            'sections.*.eyebrow' => ['nullable', 'string', 'max:120'],
            'sections.*.title' => ['nullable', 'string', 'max:240'],
            'sections.*.body' => ['nullable', 'string', 'max:5000'],
            'sections.*.media_asset_id' => ['nullable', 'integer', Rule::exists('growth_media_assets', 'id')],
            'sections.*.items' => ['nullable', 'array', 'max:12'],
            'sections.*.items.*.title' => ['required_with:sections.*.items', 'string', 'max:180'],
            'sections.*.items.*.body' => ['required_with:sections.*.items', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['draft', 'published'])],
        ]);

        $mediaIds = collect($validated['sections'])
            ->pluck('media_asset_id')
            ->filter()
            ->unique()
            ->values();

        if ($mediaIds->isNotEmpty()) {
            $validMediaCount = GrowthMediaAsset::query()
                ->whereIn('id', $mediaIds)
                ->whereIn('mime_type', ['image/jpeg', 'image/png', 'image/webp'])
                ->count();

            if ($validMediaCount !== $mediaIds->count()) {
                throw ValidationException::withMessages([
                    'sections' => 'فقط رسانه تصویری معتبر از کتابخانه قابل اتصال به صفحه است.',
                ]);
            }
        }

        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $page, $validated, $actorId): void {
            app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);
            $lockedPage = GrowthLandingPage::query()->lockForUpdate()->findOrFail($page->id);
            $nextVersion = ((int) $lockedPage->versions()->max('version_number')) + 1;
            $snapshot = [
                'title' => $validated['title'],
                'meta_title' => $validated['meta_title'] ?? null,
                'meta_description' => $validated['meta_description'] ?? null,
                'sections' => $validated['sections'],
                'status' => $validated['status'],
                'published_at' => null,
            ];

            $version = $lockedPage->versions()->create([
                'version_number' => $nextVersion,
                'snapshot' => $snapshot,
                'editor_id' => $request->user()->id,
                'review_status' => 'draft',
                'change_note' => 'ذخیره پیش‌نویس از استودیوی محتوای Growth',
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'content.version_drafted',
                'subject_type' => GrowthContentVersion::class,
                'subject_id' => $version->id,
                'before' => [
                    'live_title' => $lockedPage->title,
                    'live_status' => $lockedPage->status,
                ],
                'after' => [
                    'title' => $snapshot['title'],
                    'intended_status' => $snapshot['status'],
                    'version' => $nextVersion,
                    'review_status' => 'draft',
                ],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'پیش‌نویس ذخیره شد؛ نسخه عمومی تا تأیید مدیر دوم تغییر نمی‌کند.');
    }

    public function versions(GrowthLandingPage $page): JsonResponse
    {
        $versions = $page->versions()
            ->with('editor:id,name')
            ->limit(30)
            ->get();

        $mediaIds = collect($page->sections ?? [])
            ->pluck('media_asset_id')
            ->merge($versions->flatMap(
                fn (GrowthContentVersion $version) => collect($version->snapshot['sections'] ?? [])->pluck('media_asset_id'),
            ))
            ->filter(fn ($id): bool => is_numeric($id) && (int) $id > 0)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $mediaAssets = $mediaIds->isEmpty()
            ? collect()
            : GrowthMediaAsset::query()
                ->whereIn('id', $mediaIds)
                ->whereIn('mime_type', ['image/jpeg', 'image/png', 'image/webp'])
                ->get(['id', 'original_name', 'mime_type', 'alt_text'])
                ->map(fn (GrowthMediaAsset $asset): array => [
                    'id' => $asset->id,
                    'original_name' => $asset->original_name,
                    'mime_type' => $asset->mime_type,
                    'alt_text' => $asset->alt_text,
                    'preview_url' => '/admin/growth/media/'.$asset->id.'/preview',
                ])
                ->values();

        return response()->json([
            'current_snapshot' => [
                'title' => $page->title,
                'meta_title' => $page->meta_title,
                'meta_description' => $page->meta_description,
                'sections' => $page->sections ?? [],
                'status' => $page->status,
                'published_at' => $page->published_at?->toIso8601String(),
            ],
            'media_assets' => $mediaAssets,
            'versions' => $versions->map(fn (GrowthContentVersion $version): array => [
                'id' => $version->id,
                'version_number' => $version->version_number,
                'snapshot' => $version->snapshot,
                'editor' => $version->editor?->name,
                'change_note' => $version->change_note,
                'review_status' => $version->review_status,
                'submitted_by' => $version->submitted_by,
                'can_review' => $version->review_status === 'pending'
                    && (int) $version->submitted_by !== (int) auth()->id()
                    && (int) $version->editor_id !== (int) auth()->id(),
                'submitted_at' => $version->submitted_at?->toIso8601String(),
                'reviewed_by' => $version->reviewed_by,
                'reviewed_at' => $version->reviewed_at?->toIso8601String(),
                'review_note' => $version->review_note,
                'created_at' => $version->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function restoreVersion(Request $request, GrowthLandingPage $page, GrowthContentVersion $version): RedirectResponse
    {
        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $page, $version, $actorId): void {
            app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);
            $lockedPage = GrowthLandingPage::query()->lockForUpdate()->findOrFail($page->id);
            $source = GrowthContentVersion::query()
                ->where('landing_page_id', $lockedPage->id)
                ->whereKey($version->id)
                ->firstOrFail();
            $snapshot = $source->snapshot;

            abort_unless(
                is_array($snapshot)
                && isset($snapshot['title'], $snapshot['sections'])
                && is_array($snapshot['sections'])
                && count($snapshot['sections']) > 0,
                422,
                'The selected content version is invalid.',
            );

            $nextVersion = ((int) $lockedPage->versions()->max('version_number')) + 1;
            $intendedStatus = in_array($snapshot['status'] ?? 'draft', ['draft', 'published'], true)
                ? $snapshot['status']
                : 'draft';

            $restored = $lockedPage->versions()->create([
                'version_number' => $nextVersion,
                'snapshot' => [
                    'title' => $snapshot['title'],
                    'meta_title' => $snapshot['meta_title'] ?? null,
                    'meta_description' => $snapshot['meta_description'] ?? null,
                    'sections' => $snapshot['sections'],
                    'status' => $intendedStatus,
                    'published_at' => null,
                ],
                'editor_id' => $request->user()->id,
                'review_status' => 'draft',
                'change_note' => 'بازیابی پیش‌نویس از نسخه '.$source->version_number.'؛ انتشار نیازمند تأیید مدیر دوم است.',
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'content.version_restored',
                'subject_type' => GrowthContentVersion::class,
                'subject_id' => $restored->id,
                'before' => [
                    'live_title' => $lockedPage->title,
                    'live_status' => $lockedPage->status,
                ],
                'after' => [
                    'title' => $restored->snapshot['title'],
                    'intended_status' => $intendedStatus,
                    'source_version_id' => $source->id,
                    'source_version_number' => $source->version_number,
                    'new_version_number' => $nextVersion,
                    'review_status' => 'draft',
                ],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'نسخه به‌صورت پیش‌نویس بازیابی شد؛ صفحه عمومی تغییری نکرد.');
    }

    public function submitVersion(Request $request, GrowthLandingPage $page, GrowthContentVersion $version): RedirectResponse
    {
        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $page, $version, $actorId): void {
            app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);
            $lockedPage = GrowthLandingPage::query()->lockForUpdate()->findOrFail($page->id);
            $lockedVersion = GrowthContentVersion::query()
                ->where('landing_page_id', $lockedPage->id)
                ->whereKey($version->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(in_array($lockedVersion->review_status, ['draft', 'rejected'], true), 409);
            abort_unless(is_array($lockedVersion->snapshot), 422);

            $previous = $lockedVersion->review_status;
            $lockedVersion->forceFill([
                'review_status' => 'pending',
                'submitted_by' => $request->user()->id,
                'submitted_at' => now(),
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_note' => null,
            ])->save();

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'content.version_submitted',
                'subject_type' => GrowthContentVersion::class,
                'subject_id' => $lockedVersion->id,
                'before' => ['review_status' => $previous],
                'after' => ['review_status' => 'pending', 'submitted_by' => $request->user()->id],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'نسخه برای بررسی مدیر دوم ارسال شد.');
    }

    public function reviewVersion(Request $request, GrowthLandingPage $page, GrowthContentVersion $version): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'review_note' => ['nullable', 'string', 'min:5', 'max:500', 'required_if:decision,reject'],
        ]);

        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $page, $version, $validated, $actorId): void {
            app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);
            $lockedPage = GrowthLandingPage::query()->lockForUpdate()->findOrFail($page->id);
            $lockedVersion = GrowthContentVersion::query()
                ->where('landing_page_id', $lockedPage->id)
                ->whereKey($version->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedVersion->review_status === 'pending', 409);
            abort_if(
                (int) $lockedVersion->submitted_by === (int) $request->user()->id
                || (int) $lockedVersion->editor_id === (int) $request->user()->id,
                403,
                'The editor and submitter cannot review their own content version.',
            );

            $snapshot = $lockedVersion->snapshot;
            abort_unless(
                is_array($snapshot)
                && isset($snapshot['title'], $snapshot['sections'])
                && is_array($snapshot['sections'])
                && count($snapshot['sections']) > 0,
                422,
                'The selected content version is invalid.',
            );

            $before = [
                'title' => $lockedPage->title,
                'status' => $lockedPage->status,
            ];
            $approved = $validated['decision'] === 'approve';

            if ($approved) {
                $intendedStatus = in_array($snapshot['status'] ?? 'draft', ['draft', 'published'], true)
                    ? $snapshot['status']
                    : 'draft';

                $lockedPage->update([
                    'title' => $snapshot['title'],
                    'meta_title' => $snapshot['meta_title'] ?? null,
                    'meta_description' => $snapshot['meta_description'] ?? null,
                    'sections' => $snapshot['sections'],
                    'status' => $intendedStatus,
                    'published_at' => $intendedStatus === 'published' ? now() : null,
                    'updated_by' => $request->user()->id,
                ]);
            }

            $lockedVersion->forceFill([
                'review_status' => $approved ? 'approved' : 'rejected',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $validated['review_note'] ?? null,
            ])->save();

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => $approved ? 'content.version_approved' : 'content.version_rejected',
                'subject_type' => GrowthContentVersion::class,
                'subject_id' => $lockedVersion->id,
                'before' => [
                    'title' => $before['title'],
                    'status' => $before['status'],
                    'review_status' => 'pending',
                ],
                'after' => [
                    'title' => $approved ? $lockedPage->title : $snapshot['title'],
                    'status' => $approved ? $lockedPage->status : $before['status'],
                    'review_status' => $lockedVersion->review_status,
                    'reviewed_by' => $request->user()->id,
                    'review_note' => $lockedVersion->review_note,
                ],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with(
            'success',
            $validated['decision'] === 'approve'
                ? 'نسخه تأیید شد و وضعیت صفحه به‌روزرسانی شد.'
                : 'نسخه رد شد و صفحه عمومی بدون تغییر ماند.',
        );
    }

    public function artifact(Request $request, GrowthLandingPage $page, string $format): Response
    {
        abort_unless(in_array($format, ['poster', 'catalog'], true), 404);
        abort_unless($page->status === 'published' && $page->published_at !== null, 404);

        $page->loadMissing('industry');

        $sections = collect($page->sections ?? []);
        $mediaIds = $sections
            ->pluck('media_asset_id')
            ->filter(fn ($id): bool => is_numeric($id) && (int) $id > 0)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $assets = $mediaIds->isEmpty()
            ? collect()
            : GrowthMediaAsset::query()
                ->whereIn('id', $mediaIds)
                ->where('disk', 'local')
                ->where('path', 'like', 'growth/media/%')
                ->whereIn('mime_type', ['image/jpeg', 'image/png', 'image/webp'])
                ->get()
                ->keyBy('id');

        $preparedSections = $sections->map(function ($section) use ($assets): array {
            $section = is_array($section) ? $section : [];
            $asset = isset($section['media_asset_id'])
                ? $assets->get((int) $section['media_asset_id'])
                : null;
            $mediaAvailable = $asset !== null && Storage::disk('local')->exists($asset->path);

            return [
                'eyebrow' => $section['eyebrow'] ?? null,
                'title' => $section['title'] ?? null,
                'body' => $section['body'] ?? null,
                'items' => is_array($section['items'] ?? null) ? $section['items'] : [],
                'media_url' => $mediaAvailable ? route('admin.growth.media.preview', $asset) : null,
                'media_alt_text' => $mediaAvailable
                    ? ($asset->alt_text ?: $asset->caption ?: $asset->original_name)
                    : null,
                'media_caption' => $mediaAvailable ? $asset->caption : null,
            ];
        })->values();

        $highlights = $preparedSections
            ->flatMap(fn (array $section): array => collect($section['items'])
                ->filter(fn ($item): bool => is_array($item) && trim((string) ($item['title'] ?? '')) !== '')
                ->map(fn (array $item): array => [
                    'title' => $item['title'],
                    'body' => $item['body'] ?? '',
                ])->all())
            ->take(4)
            ->values();

        if ($highlights->isEmpty()) {
            $highlights = $preparedSections
                ->filter(fn (array $section): bool => trim((string) ($section['title'] ?? '')) !== '')
                ->take(4)
                ->map(fn (array $section): array => [
                    'title' => $section['title'],
                    'body' => $section['body'] ?? '',
                ])
                ->values();
        }

        $featuredImage = $preparedSections->first(
            fn (array $section): bool => filled($section['media_url']),
        );

        GrowthAuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'action' => 'content.artifact_generated',
            'subject_type' => GrowthLandingPage::class,
            'subject_id' => $page->id,
            'after' => [
                'format' => $format,
                'slug' => $page->slug,
                'section_count' => $preparedSections->count(),
                'highlight_count' => $highlights->count(),
                'source_status' => 'published',
            ],
            'ip_address' => $request->ip(),
            'request_id' => $request->header('X-Request-Id'),
        ]);

        return response()
            ->view('growth.content-artifact', [
                'page' => $page,
                'industry' => $page->industry,
                'format' => $format,
                'sections' => $preparedSections,
                'highlights' => $highlights,
                'featuredImage' => $featuredImage,
                'publicUrl' => route('growth.landing.show', $page->slug),
            ])
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    public function preview(GrowthLandingPage $page): View
    {
        $page->loadMissing('industry');

        return view('growth.landing-page', [
            'page' => $page,
            'industry' => $page->industry,
            'experiments' => collect(),
            'campaignId' => null,
            'campaignSlug' => null,
        ]);
    }
}

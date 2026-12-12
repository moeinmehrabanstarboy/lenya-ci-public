<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthContentVersion;
use App\Models\Growth\GrowthLandingPage;
use App\Models\Growth\GrowthMediaAsset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class GrowthContentController extends Controller
{
    public function index(): InertiaResponse
    {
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
            'pages' => GrowthLandingPage::query()
                ->with('industry:id,name_fa')
                ->with(['versions' => fn ($query) => $query
                    ->whereIn('review_status', ['draft', 'pending', 'rejected'])
                    ->orderByDesc('version_number')
                    ->limit(1)])
                ->withCount('versions')
                ->orderBy('title')
                ->paginate(20)
                ->through(function (GrowthLandingPage $page): array {
                    $workingVersion = $page->versions->first();
                    $editingContent = $workingVersion?->snapshot ?? [
                        'title' => $page->title,
                        'meta_title' => $page->meta_title,
                        'meta_description' => $page->meta_description,
                        'sections' => $page->sections,
                        'status' => $page->status,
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
                        'working_version_id' => $workingVersion?->id,
                        'working_review_status' => $workingVersion?->review_status,
                        'working_submitted_by' => $workingVersion?->submitted_by,
                        'working_can_review' => $workingVersion?->review_status === 'pending'
                            && (int) $workingVersion->submitted_by !== (int) auth()->id()
                            && (int) $workingVersion->editor_id !== (int) auth()->id(),
                    ];
                }),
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

        DB::transaction(function () use ($request, $page, $validated): void {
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
        return response()->json([
            'versions' => $page->versions()
                ->with('editor:id,name')
                ->limit(30)
                ->get()
                ->map(fn (GrowthContentVersion $version): array => [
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
        DB::transaction(function () use ($request, $page, $version): void {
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
        DB::transaction(function () use ($request, $page, $version): void {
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

        DB::transaction(function () use ($request, $page, $version, $validated): void {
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

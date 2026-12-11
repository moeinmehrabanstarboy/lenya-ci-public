<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthLandingPage;
use App\Models\Growth\GrowthContentVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class GrowthContentController extends Controller
{
    public function index(): InertiaResponse
    {
        return Inertia::render('admin/growth/content/index', [
            'pages' => GrowthLandingPage::query()
                ->with('industry:id,name_fa')
                ->withCount('versions')
                ->orderBy('title')
                ->paginate(20)
                ->through(fn (GrowthLandingPage $page): array => [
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
                ]),
        ]);
    }

    public function update(Request $request, GrowthLandingPage $page): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'meta_title' => ['nullable', 'string', 'max:180'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'sections' => ['required', 'array', 'min:1', 'max:20'],
            'sections.*.eyebrow' => ['nullable', 'string', 'max:120'],
            'sections.*.title' => ['nullable', 'string', 'max:240'],
            'sections.*.body' => ['nullable', 'string', 'max:5000'],
            'sections.*.items' => ['nullable', 'array', 'max:12'],
            'sections.*.items.*.title' => ['required_with:sections.*.items', 'string', 'max:180'],
            'sections.*.items.*.body' => ['required_with:sections.*.items', 'string', 'max:1000'],
            'status' => ['required', Rule::in(['draft', 'published'])],
        ]);

        DB::transaction(function () use ($request, $page, $validated): void {
            $lockedPage = GrowthLandingPage::query()->lockForUpdate()->findOrFail($page->id);
            $before = ['title' => $lockedPage->title, 'status' => $lockedPage->status];
            $nextVersion = ((int) $lockedPage->versions()->max('version_number')) + 1;
            $lockedPage->update([
                ...$validated,
                'published_at' => $validated['status'] === 'published'
                    ? ($page->published_at ?? now())
                    : null,
                'updated_by' => $request->user()->id,
            ]);

            $lockedPage->versions()->create([
                'version_number' => $nextVersion,
                'snapshot' => [
                    'title' => $page->title,
                    'meta_title' => $page->meta_title,
                    'meta_description' => $page->meta_description,
                    'sections' => $page->sections,
                    'status' => $page->status,
                    'published_at' => $page->published_at?->toIso8601String(),
                ],
                'editor_id' => $request->user()->id,
                'change_note' => 'ذخیره از استودیوی محتوای Growth',
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'content.landing_page_updated',
                'subject_type' => GrowthLandingPage::class,
                'subject_id' => $lockedPage->id,
                'before' => $before,
                'after' => ['title' => $page->title, 'status' => $page->status, 'version' => $nextVersion],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'محتوای صفحه ذخیره شد.');
    }

    public function versions(GrowthLandingPage $page): JsonResponse
    {
        return response()->json([
            'versions' => $page->versions()
                ->with('editor:id,name')
                ->limit(30)
                ->get()
                ->map(fn ($version): array => [
                    'id' => $version->id,
                    'version_number' => $version->version_number,
                    'snapshot' => $version->snapshot,
                    'editor' => $version->editor?->name,
                    'change_note' => $version->change_note,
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

            $before = [
                'title' => $lockedPage->title,
                'status' => $lockedPage->status,
            ];
            $nextVersion = ((int) $lockedPage->versions()->max('version_number')) + 1;

            $lockedPage->update([
                'title' => $snapshot['title'],
                'meta_title' => $snapshot['meta_title'] ?? null,
                'meta_description' => $snapshot['meta_description'] ?? null,
                'sections' => $snapshot['sections'],
                'status' => 'draft',
                'published_at' => null,
                'updated_by' => $request->user()->id,
            ]);

            $lockedPage->versions()->create([
                'version_number' => $nextVersion,
                'snapshot' => [
                    'title' => $lockedPage->title,
                    'meta_title' => $lockedPage->meta_title,
                    'meta_description' => $lockedPage->meta_description,
                    'sections' => $lockedPage->sections,
                    'status' => 'draft',
                    'published_at' => null,
                ],
                'editor_id' => $request->user()->id,
                'change_note' => 'بازگردانی امن از نسخه '.$source->version_number.'؛ محتوا به پیش‌نویس بازگشت.',
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'content.version_restored',
                'subject_type' => GrowthLandingPage::class,
                'subject_id' => $lockedPage->id,
                'before' => $before,
                'after' => [
                    'title' => $lockedPage->title,
                    'status' => 'draft',
                    'source_version_id' => $source->id,
                    'source_version_number' => $source->version_number,
                    'new_version_number' => $nextVersion,
                ],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'نسخه انتخاب‌شده به‌صورت پیش‌نویس بازیابی شد.');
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

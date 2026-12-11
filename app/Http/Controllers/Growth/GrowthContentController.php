<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthLandingPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Illuminate\View\View;

class GrowthContentController extends Controller
{
    public function index(): InertiaResponse
    {
        return Inertia::render('admin/growth/content/index', [
            'pages' => GrowthLandingPage::query()
                ->with('industry:id,name_fa')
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
            $before = ['title' => $page->title, 'status' => $page->status];
            $page->update([
                ...$validated,
                'published_at' => $validated['status'] === 'published'
                    ? ($page->published_at ?? now())
                    : null,
                'updated_by' => $request->user()->id,
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'content.landing_page_updated',
                'subject_type' => GrowthLandingPage::class,
                'subject_id' => $page->id,
                'before' => $before,
                'after' => ['title' => $page->title, 'status' => $page->status],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'محتوای صفحه ذخیره شد.');
    }

    public function preview(GrowthLandingPage $page): View
    {
        $page->loadMissing('industry');

        return view('growth.landing-page', [
            'page' => $page,
            'industry' => $page->industry,
            'experiments' => collect(),
            'campaignId' => null,
        ]);
    }
}

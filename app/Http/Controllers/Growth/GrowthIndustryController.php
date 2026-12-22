<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthIndustry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class GrowthIndustryController extends Controller
{
    public function index(): InertiaResponse
    {
        return Inertia::render('admin/growth/industries/index', [
            'industries' => GrowthIndustry::query()
                ->withCount(['leads', 'campaigns', 'landingPages'])
                ->orderBy('sort_order')
                ->paginate(20)
                ->through(fn (GrowthIndustry $industry): array => [
                    'id' => $industry->id,
                    'slug' => $industry->slug,
                    'name' => $industry->name,
                    'name_fa' => $industry->name_fa,
                    'description' => $industry->description,
                    'audience' => $industry->audience ?? [],
                    'pain_points' => $industry->pain_points ?? [],
                    'value_proposition' => $industry->value_proposition ?? [],
                    'capabilities' => $industry->capabilities ?? [],
                    'agent_scenarios' => $industry->agent_scenarios ?? [],
                    'status' => $industry->status,
                    'leads_count' => $industry->leads_count,
                    'campaigns_count' => $industry->campaigns_count,
                    'landing_pages_count' => $industry->landing_pages_count,
                ]),
        ]);
    }

    public function update(Request $request, GrowthIndustry $industry): RedirectResponse
    {
        $validated = $request->validate([
            'name_fa' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:3000'],
            'audience' => ['nullable', 'array', 'max:20'],
            'audience.*' => ['string', 'max:300'],
            'pain_points' => ['nullable', 'array', 'max:20'],
            'pain_points.*' => ['string', 'max:500'],
            'value_proposition' => ['nullable', 'array', 'max:20'],
            'value_proposition.*' => ['string', 'max:500'],
            'capabilities' => ['nullable', 'array', 'max:30'],
            'capabilities.*' => ['string', 'max:300'],
            'agent_scenarios' => ['nullable', 'array', 'max:30'],
            'agent_scenarios.*' => ['string', 'max:500'],
            'status' => ['required', Rule::in(['draft', 'active', 'archived'])],
        ]);

        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $industry, $validated, $actorId): void {
            app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);
            $before = $industry->only(['name_fa', 'status']);
            $industry->update($validated);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'industry.updated',
                'subject_type' => GrowthIndustry::class,
                'subject_id' => $industry->id,
                'before' => $before,
                'after' => $industry->only(['name_fa', 'status']),
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'اطلاعات صنعت به‌روزرسانی شد.');
    }
}

<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthExperiment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class GrowthExperimentController extends Controller
{
    public function index(): InertiaResponse
    {
        return Inertia::render('admin/growth/experiments/index', [
            'experiments' => GrowthExperiment::query()
                ->with('variants')
                ->withCount('assignments')
                ->latest()
                ->paginate(15)
                ->through(fn (GrowthExperiment $experiment): array => [
                    'id' => $experiment->id,
                    'name' => $experiment->name,
                    'slug' => $experiment->slug,
                    'goal_event' => $experiment->goal_event,
                    'status' => $experiment->status,
                    'traffic_allocation' => $experiment->traffic_allocation,
                    'assignments_count' => $experiment->assignments_count,
                    'variants' => $experiment->variants->map(fn ($variant): array => [
                        'key' => $variant->variant_key,
                        'name' => $variant->name,
                        'allocation' => $variant->allocation_basis_points,
                    ])->all(),
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:180'],
            'goal_event' => ['required', Rule::in(['page_view', 'cta_click', 'lead_submit', 'demo_request', 'trial_activation', 'purchase'])],
            'traffic_allocation' => ['required', 'integer', 'min:1', 'max:10000'],
            'variants' => ['required', 'array', 'min:2', 'max:4'],
            'variants.*.key' => ['required', 'string', 'alpha_dash', 'max:40'],
            'variants.*.name' => ['required', 'string', 'max:120'],
            'variants.*.allocation' => ['required', 'integer', 'min:1', 'max:10000'],
            'variants.*.content' => ['required', 'array'],
        ]);

        if (array_sum(array_column($validated['variants'], 'allocation')) !== 10000) {
            return back()->withErrors(['variants' => 'مجموع وزن نسخه‌ها باید دقیقاً ۱۰۰۰۰ باشد.'])->withInput();
        }

        $slug = Str::slug($validated['name']).'-'.Str::lower(Str::random(5));

        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $validated, $slug, $actorId): void {
            app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);
            $experiment = GrowthExperiment::query()->create([
                'name' => $validated['name'],
                'slug' => $slug,
                'goal_event' => $validated['goal_event'],
                'status' => 'draft',
                'traffic_allocation' => $validated['traffic_allocation'],
                'created_by' => $request->user()->id,
            ]);

            foreach ($validated['variants'] as $variant) {
                $experiment->variants()->create([
                    'variant_key' => $variant['key'],
                    'name' => $variant['name'],
                    'content' => $variant['content'],
                    'allocation_basis_points' => $variant['allocation'],
                ]);
            }

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'experiment.created',
                'subject_type' => GrowthExperiment::class,
                'subject_id' => $experiment->id,
                'after' => ['name' => $experiment->name, 'variants' => count($validated['variants'])],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'آزمایش A/B به‌صورت پیش‌نویس ساخته شد.');
    }

    public function updateStatus(Request $request, GrowthExperiment $experiment): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['draft', 'running', 'paused', 'completed'])],
        ]);

        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $experiment, $validated, $actorId): void {
            app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);
            $locked = GrowthExperiment::query()->with('variants')->lockForUpdate()->findOrFail($experiment->id);
            if ($validated['status'] === 'running') {
                abort_unless($locked->variants->count() >= 2, 422, 'At least two variants are required.');
                abort_unless((int) $locked->variants->sum('allocation_basis_points') === 10000, 422, 'Variant allocation must total 10000 basis points.');
            }

            $previous = $locked->status;
            $locked->update(['status' => $validated['status']]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'experiment.status_changed',
                'subject_type' => GrowthExperiment::class,
                'subject_id' => $locked->id,
                'before' => ['status' => $previous],
                'after' => ['status' => $locked->status],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'وضعیت آزمایش به‌روزرسانی شد.');
    }

    private function wilsonInterval95(int $assigned, int $conversions): ?array
    {
        if ($assigned < 1) {
            return null;
        }

        $z = 1.96;
        $proportion = min(1, max(0, $conversions / $assigned));
        $zSquared = $z * $z;
        $denominator = 1 + ($zSquared / $assigned);
        $center = ($proportion + ($zSquared / (2 * $assigned))) / $denominator;
        $margin = ($z * sqrt(
            ($proportion * (1 - $proportion) / $assigned)
            + ($zSquared / (4 * $assigned * $assigned)),
        )) / $denominator;

        return [
            'lower' => round(max(0, $center - $margin) * 100, 2),
            'upper' => round(min(1, $center + $margin) * 100, 2),
        ];
    }

    public function report(GrowthExperiment $experiment): JsonResponse
    {
        $variants = $experiment->variants()->withCount('assignments')->get();
        $report = $variants->map(function ($variant) use ($experiment): array {
            $assignments = DB::table('growth_experiment_assignments as assignments')
                ->leftJoin('growth_tracking_events as events', function ($join) use ($experiment): void {
                    $join->on('events.visitor_key', '=', 'assignments.visitor_key')
                        ->where('events.event_name', '=', $experiment->goal_event)
                        ->whereColumn('events.occurred_at', '>=', 'assignments.assigned_at');
                })
                ->where('assignments.variant_id', $variant->id)
                ->selectRaw('COUNT(DISTINCT assignments.id) as assigned')
                ->selectRaw('COUNT(DISTINCT CASE WHEN events.id IS NOT NULL THEN assignments.visitor_key END) as conversions')
                ->first();

            $assigned = (int) ($assignments->assigned ?? 0);
            $conversions = (int) ($assignments->conversions ?? 0);

            return [
                'variant' => $variant->name,
                'assigned' => $assigned,
                'conversions' => $conversions,
                'conversion_rate' => $assigned > 0 ? round($conversions / $assigned * 100, 2) : null,
                'confidence_interval_95' => $this->wilsonInterval95($assigned, $conversions),
                'sample_size_status' => $assigned < 100 ? 'insufficient' : 'directional',
                'minimum_sample_target' => 100,
            ];
        })->values();

        return response()->json([
            'experiment' => $experiment->name,
            'goal_event' => $experiment->goal_event,
            'variants' => $report,
            'note' => 'بازه اطمینان ۹۵٪ با روش ویلسون محاسبه شده است. کمتر از ۱۰۰ تخصیص برای هر نسخه صرفاً نمونه ناکافی محسوب می‌شود؛ این آستانه تضمین توان آماری نیست و به‌تنهایی اعلام برنده را مجاز نمی‌کند.',
        ]);
    }
}

<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthCampaign;
use App\Models\Growth\GrowthCampaignSpend;
use App\Models\Growth\GrowthCampaignSpendReversal;
use App\Models\Growth\GrowthIndustry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class GrowthCampaignController extends Controller
{
    public function index(): InertiaResponse
    {
        return Inertia::render('admin/growth/campaigns/index', [
            'campaigns' => GrowthCampaign::query()
                ->with('industry:id,name_fa')
                ->with(['spends' => fn ($query) => $query->latest()->limit(10)->withSum('reversals as reversed_minor', 'amount_minor')])
                ->withCount(['leads', 'trackingEvents', 'conversions'])
                ->withSum('spends as gross_spend_minor', 'amount_minor')
                ->withSum('spendReversals as reversed_spend_minor', 'amount_minor')
                ->latest()
                ->paginate(15)
                ->withQueryString()
                ->through(fn (GrowthCampaign $campaign): array => [
                    'id' => $campaign->id,
                    'name' => $campaign->name,
                    'slug' => $campaign->slug,
                    'industry' => $campaign->industry?->name_fa,
                    'channel' => $campaign->channel,
                    'objective' => $campaign->objective,
                    'status' => $campaign->status,
                    'budget_minor' => $campaign->budget_minor,
                    'gross_spend_minor' => (int) ($campaign->gross_spend_minor ?? 0),
                    'reversed_spend_minor' => (int) ($campaign->reversed_spend_minor ?? 0),
                    'actual_spend_minor' => max(0, (int) ($campaign->gross_spend_minor ?? 0) - (int) ($campaign->reversed_spend_minor ?? 0)),
                    'spends' => $campaign->spends->map(fn (GrowthCampaignSpend $spend): array => [
                        'id' => $spend->id,
                        'amount_minor' => (int) $spend->amount_minor,
                        'currency' => $spend->currency,
                        'spent_at' => $spend->spent_at?->toIso8601String(),
                        'description' => $spend->description,
                        'reference' => $spend->reference,
                        'reversed_minor' => (int) ($spend->reversed_minor ?? 0),
                        'remaining_minor' => max(0, (int) $spend->amount_minor - (int) ($spend->reversed_minor ?? 0)),
                    ])->all(),
                    'currency' => $campaign->currency,
                    'leads_count' => $campaign->leads_count,
                    'events_count' => $campaign->tracking_events_count,
                    'conversions_count' => $campaign->conversions_count,
                    'starts_at' => $campaign->starts_at?->toDateString(),
                    'ends_at' => $campaign->ends_at?->toDateString(),
                ]),
            'industries' => GrowthIndustry::query()->orderBy('sort_order')->get(['id', 'name_fa']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:180'],
            'industry_id' => ['nullable', 'integer', 'exists:growth_industries,id'],
            'objective' => ['required', 'string', 'max:80'],
            'channel' => ['required', 'string', 'max:80'],
            'budget_minor' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'currency' => ['required', 'string', 'size:3'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'utm_source' => ['nullable', 'string', 'max:120'],
            'utm_medium' => ['nullable', 'string', 'max:120'],
            'utm_campaign' => ['nullable', 'string', 'max:180'],
            'utm_term' => ['nullable', 'string', 'max:180'],
            'utm_content' => ['nullable', 'string', 'max:180'],
        ]);

        $slug = Str::slug($validated['name']);
        if ($slug === '') {
            $slug = 'campaign';
        }
        $baseSlug = $slug;
        $suffix = 2;
        while (GrowthCampaign::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        DB::transaction(function () use ($request, $validated, $slug): void {
            $campaign = GrowthCampaign::query()->create([
                ...$validated,
                'slug' => $slug,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'campaign.created',
                'subject_type' => GrowthCampaign::class,
                'subject_id' => $campaign->id,
                'after' => ['name' => $campaign->name, 'status' => $campaign->status],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'کمپین ایجاد شد و در وضعیت پیش‌نویس قرار گرفت.');
    }

    public function recordSpend(Request $request, GrowthCampaign $campaign): RedirectResponse
    {
        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'spent_at' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:500'],
            'reference' => ['nullable', 'string', 'max:160'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        DB::transaction(function () use ($request, $campaign, $validated): void {
            $locked = GrowthCampaign::query()->lockForUpdate()->findOrFail($campaign->id);
            $existing = GrowthCampaignSpend::query()
                ->where('idempotency_key', $validated['idempotency_key'])
                ->first();

            if ($existing) {
                abort_unless(
                    (int) $existing->campaign_id === (int) $locked->id
                    && (int) $existing->amount_minor === (int) $validated['amount_minor']
                    && $existing->spent_at?->toDateString() === substr((string) $validated['spent_at'], 0, 10)
                    && $existing->description === ($validated['description'] ?? null)
                    && $existing->reference === ($validated['reference'] ?? null),
                    409,
                );

                return;
            }

            $spend = $locked->spends()->create([
                'amount_minor' => $validated['amount_minor'],
                'currency' => $locked->currency,
                'spent_at' => $validated['spent_at'],
                'description' => $validated['description'] ?? null,
                'reference' => $validated['reference'] ?? null,
                'idempotency_key' => $validated['idempotency_key'],
                'recorded_by' => $request->user()->id,
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'campaign.spend_recorded',
                'subject_type' => GrowthCampaignSpend::class,
                'subject_id' => $spend->id,
                'after' => [
                    'campaign_id' => $locked->id,
                    'amount_minor' => $spend->amount_minor,
                    'currency' => $spend->currency,
                    'spent_at' => $spend->spent_at?->toIso8601String(),
                    'reference' => $spend->reference,
                ],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'هزینه کمپین ثبت شد.');
    }

    public function reverseSpend(Request $request, GrowthCampaign $campaign, GrowthCampaignSpend $spend): RedirectResponse
    {
        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'reference' => ['nullable', 'string', 'max:160'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        DB::transaction(function () use ($request, $campaign, $spend, $validated): void {
            $lockedSpend = GrowthCampaignSpend::query()
                ->where('campaign_id', $campaign->id)
                ->whereKey($spend->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = GrowthCampaignSpendReversal::query()
                ->where('idempotency_key', $validated['idempotency_key'])
                ->first();

            if ($existing) {
                abort_unless(
                    (int) $existing->campaign_spend_id === (int) $lockedSpend->id
                    && (int) $existing->amount_minor === (int) $validated['amount_minor']
                    && $existing->reason === $validated['reason']
                    && $existing->reference === ($validated['reference'] ?? null),
                    409,
                );

                return;
            }

            $reversedMinor = (int) $lockedSpend->reversals()->sum('amount_minor');
            $remainingMinor = (int) $lockedSpend->amount_minor - $reversedMinor;
            abort_if((int) $validated['amount_minor'] > $remainingMinor, 422, 'The reversal exceeds the remaining spend amount.');

            $reversal = $lockedSpend->reversals()->create([
                'amount_minor' => $validated['amount_minor'],
                'currency' => $lockedSpend->currency,
                'reason' => $validated['reason'],
                'reference' => $validated['reference'] ?? null,
                'idempotency_key' => $validated['idempotency_key'],
                'recorded_by' => $request->user()->id,
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'campaign.spend_reversed',
                'subject_type' => GrowthCampaignSpendReversal::class,
                'subject_id' => $reversal->id,
                'before' => [
                    'spend_id' => $lockedSpend->id,
                    'remaining_minor' => $remainingMinor,
                ],
                'after' => [
                    'spend_id' => $lockedSpend->id,
                    'amount_minor' => $reversal->amount_minor,
                    'currency' => $reversal->currency,
                    'remaining_minor' => $remainingMinor - $reversal->amount_minor,
                    'reference' => $reversal->reference,
                ],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'اصلاح هزینه کمپین ثبت شد.');
    }

    public function updateStatus(Request $request, GrowthCampaign $campaign): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['draft', 'active', 'paused', 'completed', 'archived'])],
        ]);

        DB::transaction(function () use ($request, $campaign, $validated): void {
            $locked = GrowthCampaign::query()->lockForUpdate()->findOrFail($campaign->id);
            $previous = $locked->status;
            $locked->update(['status' => $validated['status']]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'campaign.status_changed',
                'subject_type' => GrowthCampaign::class,
                'subject_id' => $locked->id,
                'before' => ['status' => $previous],
                'after' => ['status' => $locked->status],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'وضعیت کمپین به‌روزرسانی شد.');
    }
}

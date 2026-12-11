<?php

namespace App\Services\Growth;

use App\Models\Growth\GrowthCampaign;
use App\Models\Growth\GrowthConversion;
use App\Models\Growth\GrowthLead;
use App\Models\Growth\GrowthTrackingEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class GrowthDashboardMetrics
{
    /**
     * Build metrics exclusively from persisted Growth records.
     *
     * @return array<string, mixed>
     */
    public function forPeriod(
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?int $industryId = null,
        ?int $campaignId = null,
    ): array {
        $events = GrowthTrackingEvent::query()
            ->whereBetween('occurred_at', [$from, $to])
            ->when($industryId, fn (Builder $query) => $query->where('industry_id', $industryId))
            ->when($campaignId, fn (Builder $query) => $query->where('campaign_id', $campaignId));

        $leads = GrowthLead::query()
            ->whereBetween('created_at', [$from, $to])
            ->when($industryId, fn (Builder $query) => $query->where('industry_id', $industryId))
            ->when($campaignId, fn (Builder $query) => $query->where('campaign_id', $campaignId));

        $conversions = GrowthConversion::query()
            ->whereBetween('converted_at', [$from, $to])
            ->when($campaignId, fn (Builder $query) => $query->where('campaign_id', $campaignId))
            ->when($industryId, function (Builder $query) use ($industryId): void {
                $query->where(function (Builder $nested) use ($industryId): void {
                    $nested->whereHas('lead', fn (Builder $leadQuery) => $leadQuery->where('industry_id', $industryId))
                        ->orWhereHas('campaign', fn (Builder $campaignQuery) => $campaignQuery->where('industry_id', $industryId));
                });
            });

        $visitors = (clone $events)->where('event_name', 'page_view')->distinct('visitor_key')->count('visitor_key');
        $leadCount = (clone $leads)->count();
        $qualified = (clone $leads)->whereNotNull('qualified_at')->count();
        $demoRequests = (clone $conversions)->where('conversion_type', 'demo_request')->count();
        $trials = (clone $conversions)->where('conversion_type', 'trial_activation')->count();
        $paid = (clone $conversions)->where('conversion_type', 'paid')->count();
        $revenue = (clone $conversions)->where('conversion_type', 'paid')->sum('value_minor');

        $campaignPerformance = GrowthCampaign::query()
            ->withCount([
                'trackingEvents as visitors_count' => fn (Builder $query) => $query
                    ->where('event_name', 'page_view')
                    ->whereBetween('occurred_at', [$from, $to]),
                'leads as leads_count' => fn (Builder $query) => $query
                    ->whereBetween('created_at', [$from, $to]),
                'conversions as paid_conversions_count' => fn (Builder $query) => $query
                    ->where('conversion_type', 'paid')
                    ->whereBetween('converted_at', [$from, $to]),
            ])
            ->when($industryId, fn (Builder $query) => $query->where('industry_id', $industryId))
            ->when($campaignId, fn (Builder $query) => $query->whereKey($campaignId))
            ->orderByDesc('leads_count')
            ->limit(8)
            ->get(['id', 'name', 'channel', 'status']);

        return [
            'visitors' => $visitors,
            'leads' => $leadCount,
            'qualified_leads' => $qualified,
            'demo_requests' => $demoRequests,
            'trial_activations' => $trials,
            'paid_conversions' => $paid,
            'conversion_rate' => $visitors > 0 ? round(($leadCount / $visitors) * 100, 2) : null,
            // Actual campaign spend is not stored yet; budget is not spend.
            'customer_acquisition_cost' => null,
            'revenue_attribution_minor' => $paid > 0 ? (int) $revenue : null,
            'revenue_currency' => 'IRR',
            'campaign_performance' => $campaignPerformance,
            'data_window' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ];
    }

    /**
     * @return Collection<int, array{date: string, visitors: int, leads: int}>
     */
    public function dailyTrend(CarbonImmutable $from, CarbonImmutable $to, ?int $industryId = null, ?int $campaignId = null): Collection
    {
        $days = collect();
        for ($date = $from->startOfDay(); $date <= $to->startOfDay(); $date = $date->addDay()) {
            $days->put($date->toDateString(), ['date' => $date->toDateString(), 'visitors' => 0, 'leads' => 0]);
        }

        GrowthTrackingEvent::query()
            ->selectRaw('DATE(occurred_at) as day, COUNT(DISTINCT visitor_key) as total')
            ->where('event_name', 'page_view')
            ->whereBetween('occurred_at', [$from, $to])
            ->when($industryId, fn (Builder $query) => $query->where('industry_id', $industryId))
            ->when($campaignId, fn (Builder $query) => $query->where('campaign_id', $campaignId))
            ->groupByRaw('DATE(occurred_at)')
            ->get()
            ->each(function ($row) use ($days): void {
                if ($days->has($row->day)) {
                    $days->put($row->day, [...$days->get($row->day), 'visitors' => (int) $row->total]);
                }
            });

        GrowthLead::query()
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->whereBetween('created_at', [$from, $to])
            ->when($industryId, fn (Builder $query) => $query->where('industry_id', $industryId))
            ->when($campaignId, fn (Builder $query) => $query->where('campaign_id', $campaignId))
            ->groupByRaw('DATE(created_at)')
            ->get()
            ->each(function ($row) use ($days): void {
                if ($days->has($row->day)) {
                    $days->put($row->day, [...$days->get($row->day), 'leads' => (int) $row->total]);
                }
            });

        return $days->values();
    }
}

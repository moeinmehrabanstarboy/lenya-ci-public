<?php

namespace App\Services\Growth;

use App\Models\Growth\GrowthCampaign;
use App\Models\Growth\GrowthCampaignSpend;
use App\Models\Growth\GrowthCampaignSpendReversal;
use App\Models\Growth\GrowthConversion;
use App\Models\Growth\GrowthConversionReversal;
use App\Models\Growth\GrowthIndustry;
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
        $reversedByConversion = GrowthConversionReversal::query()
            ->where('created_at', '<=', $to)
            ->selectRaw('growth_conversion_id, SUM(amount_minor) as reversed_total')
            ->groupBy('growth_conversion_id');

        $netPaidConversions = (clone $conversions)
            ->where('conversion_type', 'paid')
            ->leftJoinSub(
                $reversedByConversion,
                'paid_conversion_reversals',
                fn ($join) => $join->on('paid_conversion_reversals.growth_conversion_id', '=', 'growth_conversions.id'),
            )
            ->whereRaw('growth_conversions.value_minor > COALESCE(paid_conversion_reversals.reversed_total, 0)');

        $paid = (clone $netPaidConversions)->count('growth_conversions.id');

        $grossRevenueByCurrency = (clone $conversions)
            ->where('conversion_type', 'paid')
            ->selectRaw('growth_conversions.currency, SUM(growth_conversions.value_minor) as total')
            ->groupBy('growth_conversions.currency')
            ->orderBy('growth_conversions.currency')
            ->get()
            ->mapWithKeys(fn ($row): array => [$row->currency => (int) $row->total])
            ->all();

        $periodPaidConversionIds = (clone $conversions)
            ->where('conversion_type', 'paid')
            ->select('growth_conversions.id');

        $reversedRevenueByCurrency = GrowthConversionReversal::query()
            ->where('created_at', '<=', $to)
            ->whereIn('growth_conversion_id', $periodPaidConversionIds)
            ->selectRaw('currency, SUM(amount_minor) as total')
            ->groupBy('currency')
            ->get()
            ->mapWithKeys(fn ($row): array => [$row->currency => (int) $row->total])
            ->all();

        $revenueByCurrency = [];
        foreach (array_unique([...array_keys($grossRevenueByCurrency), ...array_keys($reversedRevenueByCurrency)]) as $currency) {
            $netRevenue = ($grossRevenueByCurrency[$currency] ?? 0) - ($reversedRevenueByCurrency[$currency] ?? 0);

            if ($netRevenue > 0) {
                $revenueByCurrency[$currency] = $netRevenue;
            }
        }

        $grossSpendByCurrency = GrowthCampaignSpend::query()
            ->whereBetween('spent_at', [$from, $to])
            ->when($campaignId, fn (Builder $query) => $query->where('campaign_id', $campaignId))
            ->when($industryId, fn (Builder $query) => $query->whereHas('campaign', fn (Builder $campaignQuery) => $campaignQuery->where('industry_id', $industryId)))
            ->selectRaw('currency, SUM(amount_minor) as total')
            ->groupBy('currency')
            ->get()
            ->mapWithKeys(fn ($row): array => [$row->currency => (int) $row->total])
            ->all();

        $reversedSpendByCurrency = GrowthCampaignSpendReversal::query()
            ->whereBetween('created_at', [$from, $to])
            ->when($campaignId, fn (Builder $query) => $query->whereHas('spend', fn (Builder $spendQuery) => $spendQuery->where('campaign_id', $campaignId)))
            ->when($industryId, fn (Builder $query) => $query->whereHas('spend.campaign', fn (Builder $campaignQuery) => $campaignQuery->where('industry_id', $industryId)))
            ->selectRaw('currency, SUM(amount_minor) as total')
            ->groupBy('currency')
            ->get()
            ->mapWithKeys(fn ($row): array => [$row->currency => (int) $row->total])
            ->all();

        $spendByCurrency = [];
        foreach (array_unique([...array_keys($grossSpendByCurrency), ...array_keys($reversedSpendByCurrency)]) as $currency) {
            $spendByCurrency[$currency] = max(
                0,
                ($grossSpendByCurrency[$currency] ?? 0) - ($reversedSpendByCurrency[$currency] ?? 0),
            );
        }

        $paidCustomersByCurrency = (clone $netPaidConversions)
            ->whereNotNull('growth_conversions.lead_id')
            ->selectRaw('growth_conversions.currency, COUNT(DISTINCT growth_conversions.lead_id) as total')
            ->groupBy('growth_conversions.currency')
            ->get()
            ->mapWithKeys(fn ($row): array => [$row->currency => (int) $row->total])
            ->all();

        $customerAcquisitionCostByCurrency = [];
        foreach ($spendByCurrency as $currency => $amount) {
            $customers = $paidCustomersByCurrency[$currency] ?? 0;
            if ($customers > 0) {
                $customerAcquisitionCostByCurrency[$currency] = (int) round($amount / $customers);
            }
        }

        $singleCacCurrency = count($customerAcquisitionCostByCurrency) === 1;
        $customerAcquisitionCost = $singleCacCurrency ? reset($customerAcquisitionCostByCurrency) : null;

        $industryPerformance = GrowthIndustry::query()
            ->withCount(['leads' => fn (Builder $query) => $query
                ->whereBetween('created_at', [$from, $to])
                ->when($campaignId, fn (Builder $leadQuery) => $leadQuery->where('campaign_id', $campaignId))])
            ->when($industryId, fn (Builder $query) => $query->whereKey($industryId))
            ->orderByDesc('leads_count')
            ->limit(10)
            ->get(['id', 'name_fa'])
            ->map(fn (GrowthIndustry $industry): array => [
                'id' => $industry->id,
                'industry' => $industry->name_fa,
                'leads' => (int) $industry->leads_count,
            ])
            ->all();

        $channelPerformance = GrowthLead::query()
            ->join('growth_campaigns', 'growth_campaigns.id', '=', 'growth_leads.campaign_id')
            ->whereBetween('growth_leads.created_at', [$from, $to])
            ->when($campaignId, fn (Builder $query) => $query->where('growth_leads.campaign_id', $campaignId))
            ->when($industryId, fn (Builder $query) => $query->where('growth_leads.industry_id', $industryId))
            ->selectRaw('growth_campaigns.channel as channel, COUNT(growth_leads.id) as leads')
            ->groupBy('growth_campaigns.channel')
            ->orderByDesc('leads')
            ->limit(12)
            ->get()
            ->map(fn ($row): array => [
                'channel' => (string) $row->channel,
                'leads' => (int) $row->leads,
            ])
            ->all();

        $singleCurrency = count($revenueByCurrency) === 1;
        $revenueCurrency = $singleCurrency ? array_key_first($revenueByCurrency) : null;
        $revenue = $singleCurrency ? reset($revenueByCurrency) : null;

        $campaignPerformance = GrowthCampaign::query()
            ->withCount([
                'trackingEvents as page_views_count' => fn (Builder $query) => $query
                    ->where('event_name', 'page_view')
                    ->whereBetween('occurred_at', [$from, $to]),
                'leads as leads_count' => fn (Builder $query) => $query
                    ->whereBetween('created_at', [$from, $to]),
                'conversions as paid_conversions_count' => fn (Builder $query) => $query
                    ->where('conversion_type', 'paid')
                    ->whereBetween('converted_at', [$from, $to])
                    ->whereRaw('growth_conversions.value_minor > (SELECT COALESCE(SUM(growth_conversion_reversals.amount_minor), 0) FROM growth_conversion_reversals WHERE growth_conversion_reversals.growth_conversion_id = growth_conversions.id AND growth_conversion_reversals.created_at <= ?)', [$to]),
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
            // CAC uses recorded campaign spend divided by distinct paid lead customers.
            // LTV, retention and churn remain unavailable until customer lifecycle data exists.
            'customer_acquisition_cost' => $customerAcquisitionCost,
            'customer_acquisition_cost_by_currency' => $customerAcquisitionCostByCurrency,
            'lifetime_value' => null,
            'retention_rate' => null,
            'churn_rate' => null,
            'revenue_attribution_minor' => $revenue,
            'revenue_currency' => $revenueCurrency,
            'revenue_attribution_by_currency' => $revenueByCurrency,
            'industry_performance' => $industryPerformance,
            'campaign_performance' => $campaignPerformance,
            'channel_performance' => $channelPerformance,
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

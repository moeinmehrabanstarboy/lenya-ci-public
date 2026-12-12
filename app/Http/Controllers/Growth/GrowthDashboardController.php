<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthCampaign;
use App\Models\Growth\GrowthIndustry;
use App\Services\Growth\GrowthDashboardMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GrowthDashboardController extends Controller
{
    public function __invoke(Request $request, GrowthDashboardMetrics $metrics): Response
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'industry_id' => ['nullable', 'integer', 'exists:growth_industries,id'],
            'campaign_id' => ['nullable', 'integer', 'exists:growth_campaigns,id'],
        ]);

        $to = isset($validated['to'])
            ? CarbonImmutable::createFromFormat('Y-m-d', $validated['to'])->endOfDay()
            : CarbonImmutable::now()->endOfDay();
        $from = isset($validated['from'])
            ? CarbonImmutable::createFromFormat('Y-m-d', $validated['from'])->startOfDay()
            : $to->subDays(29)->startOfDay();

        if ($from->startOfDay()->diffInDays($to->startOfDay()) >= 366) {
            throw ValidationException::withMessages([
                'from' => 'بازه گزارش نمی‌تواند بیشتر از ۳۶۶ روز باشد.',
            ]);
        }

        $industryId = isset($validated['industry_id']) ? (int) $validated['industry_id'] : null;
        $campaignId = isset($validated['campaign_id']) ? (int) $validated['campaign_id'] : null;
        $currentMetrics = $metrics->forPeriod($from, $to, $industryId, $campaignId);
        $periodDays = $from->startOfDay()->diffInDays($to->startOfDay()) + 1;
        $previousTo = $from->subSecond();
        $previousFrom = $previousTo->subDays(max(0, $periodDays - 1))->startOfDay();
        $previousMetrics = $metrics->forPeriod($previousFrom, $previousTo, $industryId, $campaignId);

        return Inertia::render('admin/growth/dashboard', [
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'industry_id' => $validated['industry_id'] ?? null,
                'campaign_id' => $validated['campaign_id'] ?? null,
            ],
            'metrics' => $currentMetrics,
            'comparison' => [
                'period_from' => $previousFrom->toDateString(),
                'period_to' => $previousTo->toDateString(),
                'metrics' => [
                    'visitors' => $this->compareValue($currentMetrics['visitors'], $previousMetrics['visitors']),
                    'leads' => $this->compareValue($currentMetrics['leads'], $previousMetrics['leads']),
                    'qualified_leads' => $this->compareValue($currentMetrics['qualified_leads'], $previousMetrics['qualified_leads']),
                    'demo_requests' => $this->compareValue($currentMetrics['demo_requests'], $previousMetrics['demo_requests']),
                    'trial_activations' => $this->compareValue($currentMetrics['trial_activations'], $previousMetrics['trial_activations']),
                    'paid_conversions' => $this->compareValue($currentMetrics['paid_conversions'], $previousMetrics['paid_conversions']),
                    'conversion_rate' => $this->compareValue($currentMetrics['conversion_rate'], $previousMetrics['conversion_rate']),
                ],
                'revenue_by_currency' => $this->compareCurrencyMaps(
                    $currentMetrics['revenue_attribution_by_currency'],
                    $previousMetrics['revenue_attribution_by_currency'],
                ),
                'cac_by_currency' => $this->compareCurrencyMaps(
                    $currentMetrics['customer_acquisition_cost_by_currency'],
                    $previousMetrics['customer_acquisition_cost_by_currency'],
                ),
            ],
            'trend' => $metrics->dailyTrend($from, $to, $industryId, $campaignId),
            'industries' => GrowthIndustry::query()->orderBy('sort_order')->get(['id', 'name_fa']),
            'campaigns' => GrowthCampaign::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * @return array{current: int|float|null, previous: int|float|null, change_percent: float|null}
     */
    private function compareValue(int|float|null $current, int|float|null $previous): array
    {
        $change = $previous === null || $current === null
            ? null
            : ($previous == 0
                ? ($current == 0 ? 0.0 : null)
                : round((($current - $previous) / abs($previous)) * 100, 2));

        return [
            'current' => $current,
            'previous' => $previous,
            'change_percent' => $change,
        ];
    }

    /**
     * @param  array<string, int|float>  $current
     * @param  array<string, int|float>  $previous
     * @return array<string, array{current: int|float, previous: int|float, change_percent: float|null}>
     */
    private function compareCurrencyMaps(array $current, array $previous): array
    {
        $currencies = array_unique([...array_keys($current), ...array_keys($previous)]);
        $comparison = [];

        foreach ($currencies as $currency) {
            $comparison[$currency] = $this->compareValue(
                $current[$currency] ?? 0,
                $previous[$currency] ?? 0,
            );
        }

        return $comparison;
    }
}

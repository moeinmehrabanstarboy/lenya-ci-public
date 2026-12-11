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

        if ($from->diffInDays($to) > 366) {
            throw \\Illuminate\\Validation\\ValidationException::withMessages([
                'from' => 'بازه گزارش نمی‌تواند بیشتر از ۳۶۶ روز باشد.',
            ]);
        }

        return Inertia::render('admin/growth/dashboard', [
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'industry_id' => $validated['industry_id'] ?? null,
                'campaign_id' => $validated['campaign_id'] ?? null,
            ],
            'metrics' => $metrics->forPeriod(
                $from,
                $to,
                isset($validated['industry_id']) ? (int) $validated['industry_id'] : null,
                isset($validated['campaign_id']) ? (int) $validated['campaign_id'] : null,
            ),
            'trend' => $metrics->dailyTrend(
                $from,
                $to,
                isset($validated['industry_id']) ? (int) $validated['industry_id'] : null,
                isset($validated['campaign_id']) ? (int) $validated['campaign_id'] : null,
            ),
            'industries' => GrowthIndustry::query()->orderBy('sort_order')->get(['id', 'name_fa']),
            'campaigns' => GrowthCampaign::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}

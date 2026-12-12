<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthCampaign;
use App\Models\Growth\GrowthCampaignSpend;
use App\Models\Growth\GrowthCampaignSpendReversal;
use App\Models\Growth\GrowthConversion;
use App\Models\Growth\GrowthConversionReversal;
use App\Models\Growth\GrowthIndustry;
use App\Models\Growth\GrowthLead;
use App\Models\Growth\GrowthTrackingEvent;
use App\Models\User;
use App\Services\Growth\GrowthDashboardMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class GrowthDashboardMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_metrics_keep_currency_totals_separate_and_report_page_views(): void
    {
        $industry = GrowthIndustry::query()->create([
            'slug' => 'retail',
            'name' => 'Retail',
            'name_fa' => 'خرده‌فروشی',
            'status' => 'active',
        ]);
        $campaign = GrowthCampaign::query()->create([
            'industry_id' => $industry->id,
            'name' => 'کمپین آزمایشی',
            'slug' => 'metrics-campaign',
            'objective' => 'lead_generation',
            'channel' => 'social',
            'status' => 'active',
            'currency' => 'IRR',
        ]);
        $lead = GrowthLead::query()->create([
            'industry_id' => $industry->id,
            'campaign_id' => $campaign->id,
            'name' => 'سرنخ نمونه',
            'source' => 'landing_page',
            'stage' => 'new',
            'status' => 'open',
        ]);

        GrowthConversion::query()->create([
            'lead_id' => $lead->id,
            'campaign_id' => $campaign->id,
            'conversion_type' => 'paid',
            'value_minor' => 125000,
            'currency' => 'IRR',
            'converted_at' => now(),
        ]);
        GrowthConversion::query()->create([
            'lead_id' => $lead->id,
            'campaign_id' => $campaign->id,
            'conversion_type' => 'paid',
            'value_minor' => 25,
            'currency' => 'USD',
            'converted_at' => now(),
        ]);

        $usdConversion = GrowthConversion::query()
            ->where('lead_id', $lead->id)
            ->where('currency', 'USD')
            ->firstOrFail();

        GrowthConversionReversal::query()->create([
            'growth_conversion_id' => $usdConversion->id,
            'amount_minor' => 25,
            'currency' => 'USD',
            'reason' => 'برگشت کامل پرداخت آزمایشی',
            'idempotency_key' => (string) Str::uuid(),
            'recorded_by' => User::factory()->create()->id,
        ]);
        GrowthCampaignSpend::query()->create([
            'campaign_id' => $campaign->id,
            'amount_minor' => 250000,
            'currency' => 'IRR',
            'spent_at' => now(),
            'idempotency_key' => (string) Str::uuid(),
        ]);
        GrowthCampaignSpend::query()->create([
            'campaign_id' => $campaign->id,
            'amount_minor' => 50,
            'currency' => 'USD',
            'spent_at' => now(),
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $admin = User::factory()->create();
        $irrSpend = GrowthCampaignSpend::query()
            ->where('campaign_id', $campaign->id)
            ->where('currency', 'IRR')
            ->firstOrFail();

        GrowthCampaignSpendReversal::query()->create([
            'campaign_spend_id' => $irrSpend->id,
            'amount_minor' => 50000,
            'currency' => 'IRR',
            'reason' => 'اصلاح آزمایشی هزینه',
            'idempotency_key' => (string) Str::uuid(),
            'recorded_by' => $admin->id,
        ]);

        GrowthTrackingEvent::query()->create([
            'event_name' => 'page_view',
            'visitor_key' => hash('sha256', 'metrics-visitor'),
            'industry_id' => $industry->id,
            'campaign_id' => $campaign->id,
            'page_path' => '/solutions/retail',
            'occurred_at' => now(),
        ]);

        $metrics = app(GrowthDashboardMetrics::class)->forPeriod(
            CarbonImmutable::now()->subDay(),
            CarbonImmutable::now()->addDay(),
            $industry->id,
            $campaign->id,
        );

        $this->assertSame(['IRR' => 125000], $metrics['revenue_attribution_by_currency']);
        $this->assertSame(125000, $metrics['revenue_attribution_minor']);
        $this->assertSame('IRR', $metrics['revenue_currency']);
        $this->assertSame(1, $metrics['paid_conversions']);
        $this->assertSame(1, $metrics['campaign_performance']->first()->page_views_count);
        $this->assertSame(1, $metrics['industry_performance'][0]['leads']);
        $this->assertSame([['channel' => 'social', 'leads' => 1]], $metrics['channel_performance']);
        $this->assertSame(['IRR' => 200000], $metrics['customer_acquisition_cost_by_currency']);
        $this->assertSame(200000, $metrics['customer_acquisition_cost']);
        $this->assertNull($metrics['lifetime_value']);
        $this->assertNull($metrics['retention_rate']);
        $this->assertNull($metrics['churn_rate']);
    }
}

<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthCampaign;
use App\Models\Growth\GrowthIndustry;
use App\Models\Growth\GrowthLead;
use App\Models\Growth\GrowthTrackingEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrowthDashboardComparisonTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_compares_equal_periods_with_the_same_filters(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $industry = GrowthIndustry::query()->create([
            'slug' => 'comparison-retail',
            'name' => 'Retail',
            'name_fa' => 'خرده‌فروشی',
            'status' => 'active',
        ]);
        $campaign = GrowthCampaign::query()->create([
            'industry_id' => $industry->id,
            'name' => 'کمپین مقایسه',
            'slug' => 'comparison-campaign',
            'objective' => 'lead_generation',
            'channel' => 'social',
            'status' => 'active',
            'currency' => 'IRR',
        ]);

        $today = CarbonImmutable::now()->startOfDay();
        $from = $today->subDays(2);
        $to = $today->endOfDay();
        $previousFrom = $from->subDays(3);
        $previousTo = $from->subSecond();

        foreach ([$previousFrom->addHours(12), $previousFrom->addDays(1)->addHours(12)] as $date) {
            $lead = GrowthLead::query()->create([
                'industry_id' => $industry->id,
                'campaign_id' => $campaign->id,
                'name' => 'سرنخ دوره قبل',
                'source' => 'landing_page',
                'stage' => 'new',
                'status' => 'open',
            ]);
            $lead->forceFill(['created_at' => $date, 'updated_at' => $date])->save();

            GrowthTrackingEvent::query()->create([
                'event_name' => 'page_view',
                'visitor_key' => hash('sha256', 'previous-'.$date->toDateString()),
                'industry_id' => $industry->id,
                'campaign_id' => $campaign->id,
                'occurred_at' => $date,
            ]);
        }

        $currentLead = GrowthLead::query()->create([
            'industry_id' => $industry->id,
            'campaign_id' => $campaign->id,
            'name' => 'سرنخ دوره جاری',
            'source' => 'landing_page',
            'stage' => 'new',
            'status' => 'open',
        ]);
        $currentLead->forceFill(['created_at' => $today->addHours(10), 'updated_at' => $today->addHours(10)])->save();

        GrowthTrackingEvent::query()->create([
            'event_name' => 'page_view',
            'visitor_key' => hash('sha256', 'current-period-visitor'),
            'industry_id' => $industry->id,
            'campaign_id' => $campaign->id,
            'occurred_at' => $today->addHours(9),
        ]);

        $this->actingAs($admin)
            ->get('/admin/growth?from='.$from->toDateString().'&to='.$today->toDateString().'&industry_id='.$industry->id.'&campaign_id='.$campaign->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/growth/dashboard')
                ->where('metrics.leads', 1)
                ->where('comparison.period_from', $previousFrom->toDateString())
                ->where('comparison.period_to', $previousTo->toDateString())
                ->where('comparison.metrics.leads.current', 1)
                ->where('comparison.metrics.leads.previous', 2)
                ->where('comparison.metrics.leads.change_percent', -50)
                ->where('comparison.metrics.visitors.current', 1)
                ->where('comparison.metrics.visitors.previous', 2)
                ->where('metrics.channel_performance.0.channel', 'social'));
    }
}

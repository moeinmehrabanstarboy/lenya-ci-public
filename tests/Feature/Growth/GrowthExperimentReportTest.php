<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthExperiment;
use App\Models\Growth\GrowthExperimentAssignment;
use App\Models\Growth\GrowthTrackingEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrowthExperimentReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_counts_unique_converters_and_returns_wilson_interval_and_sample_guidance(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $experiment = GrowthExperiment::query()->create([
            'name' => 'آزمایش تبدیل',
            'slug' => 'conversion-confidence-test',
            'goal_event' => 'lead_submit',
            'status' => 'running',
            'traffic_allocation' => 10000,
        ]);

        $variantA = $experiment->variants()->create([
            'variant_key' => 'a',
            'name' => 'نسخه A',
            'content' => ['headline' => 'A'],
            'allocation_basis_points' => 5000,
        ]);
        $variantB = $experiment->variants()->create([
            'variant_key' => 'b',
            'name' => 'نسخه B',
            'content' => ['headline' => 'B'],
            'allocation_basis_points' => 5000,
        ]);

        $visitorA = str_repeat('a', 64);
        $visitorB = str_repeat('b', 64);
        $assignedAt = now()->subMinutes(10);

        GrowthExperimentAssignment::query()->create([
            'experiment_id' => $experiment->id,
            'variant_id' => $variantA->id,
            'visitor_key' => $visitorA,
            'assigned_at' => $assignedAt,
        ]);
        GrowthExperimentAssignment::query()->create([
            'experiment_id' => $experiment->id,
            'variant_id' => $variantB->id,
            'visitor_key' => $visitorB,
            'assigned_at' => $assignedAt,
        ]);

        GrowthTrackingEvent::query()->create([
            'event_name' => 'lead_submit',
            'visitor_key' => $visitorA,
            'occurred_at' => now()->subMinutes(2),
        ]);
        GrowthTrackingEvent::query()->create([
            'event_name' => 'lead_submit',
            'visitor_key' => $visitorA,
            'occurred_at' => now()->subMinute(),
        ]);
        GrowthTrackingEvent::query()->create([
            'event_name' => 'lead_submit',
            'visitor_key' => $visitorB,
            'occurred_at' => now()->subMinutes(20),
        ]);

        $this->actingAs($admin)
            ->getJson('/admin/growth/experiments/'.$experiment->id.'/report')
            ->assertOk()
            ->assertJsonPath('variants.0.assigned', 1)
            ->assertJsonPath('variants.0.conversions', 1)
            ->assertJsonPath('variants.0.conversion_rate', 100)
            ->assertJsonPath('variants.0.sample_size_status', 'insufficient')
            ->assertJsonPath('variants.0.minimum_sample_target', 100)
            ->assertJsonPath('variants.1.assigned', 1)
            ->assertJsonPath('variants.1.conversions', 0)
            ->assertJsonPath('variants.1.sample_size_status', 'insufficient')
            ->assertJsonStructure([
                'experiment',
                'goal_event',
                'variants' => [
                    ['confidence_interval_95' => ['lower', 'upper']],
                ],
                'note',
            ]);
    }
}

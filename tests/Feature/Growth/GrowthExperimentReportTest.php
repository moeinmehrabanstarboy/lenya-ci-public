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

    public function test_report_handles_zero_all_and_empty_conversion_samples_without_invalid_intervals(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $experiment = GrowthExperiment::query()->create([
            'name' => 'آزمون مرزهای بازه',
            'slug' => 'wilson-boundary-cases',
            'goal_event' => 'lead_submit',
            'status' => 'running',
            'traffic_allocation' => 10000,
        ]);

        $zero = $experiment->variants()->create([
            'variant_key' => 'zero',
            'name' => 'بدون تبدیل',
            'content' => ['headline' => 'Zero'],
            'allocation_basis_points' => 3334,
        ]);
        $all = $experiment->variants()->create([
            'variant_key' => 'all',
            'name' => 'همه تبدیل',
            'content' => ['headline' => 'All'],
            'allocation_basis_points' => 3333,
        ]);
        $empty = $experiment->variants()->create([
            'variant_key' => 'empty',
            'name' => 'بدون نمونه',
            'content' => ['headline' => 'Empty'],
            'allocation_basis_points' => 3333,
        ]);

        $assignedAt = now()->subMinutes(5);
        GrowthExperimentAssignment::query()->create([
            'experiment_id' => $experiment->id,
            'variant_id' => $zero->id,
            'visitor_key' => str_repeat('c', 64),
            'assigned_at' => $assignedAt,
        ]);
        GrowthExperimentAssignment::query()->create([
            'experiment_id' => $experiment->id,
            'variant_id' => $all->id,
            'visitor_key' => str_repeat('d', 64),
            'assigned_at' => $assignedAt,
        ]);
        GrowthTrackingEvent::query()->create([
            'event_name' => 'lead_submit',
            'visitor_key' => str_repeat('d', 64),
            'occurred_at' => now()->subMinute(),
        ]);

        $response = $this->actingAs($admin)
            ->getJson('/admin/growth/experiments/'.$experiment->id.'/report')
            ->assertOk();

        $variants = collect($response->json('variants'))->keyBy('variant');

        $this->assertSame(0, $variants['بدون تبدیل']['conversions']);
        $this->assertEquals(0.0, $variants['بدون تبدیل']['conversion_rate']);
        $this->assertEquals(0.0, $variants['بدون تبدیل']['confidence_interval_95']['lower']);
        $this->assertGreaterThan(0, $variants['بدون تبدیل']['confidence_interval_95']['upper']);

        $this->assertSame(1, $variants['همه تبدیل']['conversions']);
        $this->assertEquals(100.0, $variants['همه تبدیل']['conversion_rate']);
        $this->assertLessThan(100, $variants['همه تبدیل']['confidence_interval_95']['lower']);
        $this->assertEquals(100.0, $variants['همه تبدیل']['confidence_interval_95']['upper']);

        $this->assertSame(0, $variants['بدون نمونه']['assigned']);
        $this->assertNull($variants['بدون نمونه']['conversion_rate']);
        $this->assertNull($variants['بدون نمونه']['confidence_interval_95']);
        $this->assertSame('insufficient', $variants['بدون نمونه']['sample_size_status']);
    }
}

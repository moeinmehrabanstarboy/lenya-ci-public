<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthExperiment;
use App\Services\Growth\GrowthExperimentAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrowthExperimentAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_variant_assignment_is_stable_and_persisted_per_visitor(): void
    {
        config(['app.key' => 'growth-test-key']);

        $experiment = GrowthExperiment::query()->create([
            'name' => 'آزمایش تیتر',
            'slug' => 'headline-test',
            'goal_event' => 'lead_submit',
            'status' => 'running',
            'traffic_allocation' => 10000,
        ]);

        $experiment->variants()->create([
            'variant_key' => 'a',
            'name' => 'نسخه A',
            'content' => ['headline' => 'تیتر اول'],
            'allocation_basis_points' => 5000,
        ]);
        $experiment->variants()->create([
            'variant_key' => 'b',
            'name' => 'نسخه B',
            'content' => ['headline' => 'تیتر دوم'],
            'allocation_basis_points' => 5000,
        ]);

        $service = app(GrowthExperimentAssignmentService::class);
        $first = $service->assign('headline-test', str_repeat('b', 64));
        $second = $service->assign('headline-test', str_repeat('b', 64));

        $this->assertNotNull($first);
        $this->assertSame($first->id, $second?->id);
        $this->assertDatabaseCount('growth_experiment_assignments', 1);
    }
}

<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\Plan;
use App\Models\User;
use App\Services\PlatformAdmin\PlatformAdminCapacityMetrics;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PlatformAdminCapacityMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_capacity_metrics_report_multi_limited_and_unsubscribed_tenants_without_double_counting(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();

        $subscription = $tenant->subscription()->firstOrFail();
        $subscription->update([
            'plan_id' => $growth->getKey(),
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'ends_at' => null,
        ]);
        app(CurrentTenant::class)->set($tenant);

        $createWorkspace = app(CreateBusinessWorkspace::class);
        $firstWorkspace = $createWorkspace->execute(
            $owner,
            ['name' => 'Capacity branch one'],
            ['name' => 'Capacity organization one', 'business_type' => 'retail'],
        );
        $secondWorkspace = $createWorkspace->execute(
            $owner,
            ['name' => 'Capacity branch two'],
            ['name' => 'Capacity organization two', 'business_type' => 'retail'],
        );

        $metrics = app(PlatformAdminCapacityMetrics::class)->overview();
        $capacity = $metrics['workspace_capacity'];

        $this->assertSame(1, $capacity['tenants_with_business_workspaces']);
        $this->assertSame(1, $capacity['configured_tenants']);
        $this->assertSame(0, $capacity['unconfigured_tenants']);
        $this->assertSame(2, $capacity['total_business_workspaces']);
        $this->assertSame(2, $capacity['within_base_plan_capacity']);
        $this->assertSame(0, $capacity['over_quota_workspaces']);
        $this->assertSame(0, $capacity['tenants_over_quota']);
        $this->assertSame(2, $capacity['by_plan']['growth']['workspaces']);
        $this->assertSame(2, $capacity['by_plan']['growth']['within_capacity']);
        $this->assertSame(0, $capacity['by_plan']['growth']['over_quota']);

        // Model a legacy tenant whose existing workspaces exceed its current base plan.
        $subscription->update(['plan_id' => $businessPlan->getKey()]);
        $metrics = app(PlatformAdminCapacityMetrics::class)->overview();
        $capacity = $metrics['workspace_capacity'];

        $this->assertSame(1, $capacity['tenants_with_business_workspaces']);
        $this->assertSame(1, $capacity['configured_tenants']);
        $this->assertSame(2, $capacity['total_business_workspaces']);
        $this->assertSame(1, $capacity['within_base_plan_capacity']);
        $this->assertSame(1, $capacity['over_quota_workspaces']);
        $this->assertSame(1, $capacity['tenants_over_quota']);
        $this->assertSame(2, $capacity['by_plan']['business']['workspaces']);
        $this->assertSame(1, $capacity['by_plan']['business']['within_capacity']);
        $this->assertSame(1, $capacity['by_plan']['business']['over_quota']);

        // Expired subscriptions remain visible as unassigned capacity, rather than disappearing.
        $subscription->update([
            'status' => 'expired',
            'ends_at' => now()->subMinute(),
        ]);
        $metrics = app(PlatformAdminCapacityMetrics::class)->overview();
        $capacity = $metrics['workspace_capacity'];

        $this->assertSame(1, $capacity['tenants_with_business_workspaces']);
        $this->assertSame(1, $capacity['tenants_without_active_subscription']);
        $this->assertSame(0, $capacity['configured_tenants']);
        $this->assertSame(0, $capacity['unconfigured_tenants']);
        $this->assertSame(2, $capacity['total_business_workspaces']);
        $this->assertSame(0, $capacity['within_base_plan_capacity']);
        $this->assertSame(0, $capacity['over_quota_workspaces']);
        $this->assertSame((int) $firstWorkspace->getKey(), (int) DB::table('workspaces')
            ->where('tenant_id', $tenant->getKey())
            ->where('name', 'Capacity branch one')
            ->value('id'));
        $this->assertSame((int) $secondWorkspace->getKey(), (int) DB::table('workspaces')
            ->where('tenant_id', $tenant->getKey())
            ->where('name', 'Capacity branch two')
            ->value('id'));
    }

    public function test_platform_capacity_metrics_include_stored_and_reserved_tenant_storage(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growth->getKey(),
        ]);

        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $base = [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $owner->getKey(),
            'source_type' => 'ai_knowledge_source',
            'source_id' => null,
            'disk' => 'local',
            'created_at' => now(),
            'updated_at' => now(),
        ];

        DB::table('tenant_storage_files')->insert([
            ...$base,
            'path' => 'ai-knowledge/'.$tenant->getKey().'/'.$workspace->getKey().'/capacity-stored.txt.enc',
            'size_bytes' => 500000000,
            'status' => 'stored',
        ]);
        DB::table('tenant_storage_files')->insert([
            ...$base,
            'path' => 'ai-knowledge/'.$tenant->getKey().'/'.$workspace->getKey().'/capacity-reserved.txt.enc',
            'size_bytes' => 100000000,
            'status' => 'reserved',
            'reservation_expires_at' => now()->addMinutes(15),
        ]);

        $metrics = app(PlatformAdminCapacityMetrics::class)->overview();

        $this->assertSame(1, $metrics['subscriptions']['active']);
        $this->assertSame(1, $metrics['workspace_memberships']);
        $this->assertSame(600000000, $metrics['storage']['total_used_bytes']);
        $this->assertSame(600000000, $metrics['storage']['metered_used_bytes']);
        $this->assertSame(524288000, $metrics['storage']['configured_quota_bytes']);
        $this->assertSame(1, $metrics['storage']['over_quota_tenants']);
        $this->assertSame(1, $metrics['storage']['tenants_with_usage']);
        $this->assertGreaterThan(100, $metrics['storage']['percent_used']);
    }
}

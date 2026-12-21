<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\Plan;
use App\Models\User;
use App\Services\PlatformAdmin\PlatformAdminCapacityMetrics;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PlatformAdminCapacityMetricsTest extends TestCase
{
    use RefreshDatabase;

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

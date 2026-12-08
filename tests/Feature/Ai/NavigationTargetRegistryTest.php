<?php

namespace Tests\Feature\Ai;

use App\Ai\Knowledge\NavigationTargetRegistry;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NavigationTargetRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_registry_returns_only_registered_internal_targets_for_current_workspace(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'AI navigation tenant',
            'created_by' => $owner->getKey(),
        ]);

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        $workspace = Workspace::query()->create([
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'name' => 'AI navigation workspace',
            'slug' => 'ai-navigation-workspace',
            'personal_tenant_id' => null,
        ]);

        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentWorkspace::class)->set($workspace);

        $result = app(NavigationTargetRegistry::class)->forUser($owner);

        $this->assertSame($workspace->getKey(), $result['workspace_id']);
        $this->assertNotEmpty($result['targets']);

        $targetKeys = array_column($result['targets'], 'key');
        $this->assertContains('workspace.store', $targetKeys);
        $this->assertContains('workspace.operations', $targetKeys);
        $this->assertContains('workspace.restaurant', $targetKeys);
        $this->assertContains('workspace.manufacturing', $targetKeys);
        $this->assertContains('workspace.tax_invoices', $targetKeys);

        foreach ($result['targets'] as $target) {
            $this->assertTrue(str_starts_with($target['url'], '/'));
            $this->assertFalse(str_starts_with($target['url'], '//'));
            $this->assertSame('workspace', $target['scope']);
            $this->assertArrayNotHasKey('external_url', $target);
        }

        $this->assertNotContains('arbitrary.route', array_column($result['targets'], 'key'));
    }
}

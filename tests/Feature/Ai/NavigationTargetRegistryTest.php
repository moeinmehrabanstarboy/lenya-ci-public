<?php

namespace Tests\Feature\Ai;

use App\Ai\Knowledge\NavigationTargetRegistry;
use App\Ai\Knowledge\NavigationToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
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

        $trustedContext = [
            'conversation_scope' => 'workspace',
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'user' => $owner,
        ];
        $provider = app(NavigationToolProvider::class);
        $definitions = $provider->definitions($trustedContext);

        $this->assertCount(1, $definitions);
        $this->assertSame('navigation.open', $definitions[0]['key']);
        $this->assertFalse($definitions[0]['requires_approval']);
        $this->assertEqualsCanonicalizing(
            $targetKeys,
            $definitions[0]['parameters']['properties']['target_key']['enum'],
        );

        $preview = $provider->preview('navigation.open', [
            'target_key' => 'workspace.store',
        ], $trustedContext);
        $this->assertSame([
            'target' => [
                'id' => 'workspace.store',
                'label' => 'فروشگاه',
            ],
        ], $preview);

        $this->assertSame([], $provider->definitions([
            'conversation_scope' => 'private',
            'user' => $owner,
        ]));

        $this->expectException(AuthorizationException::class);
        $provider->preview('navigation.open', [
            'target_key' => 'arbitrary.route',
        ], $trustedContext);
    }
}

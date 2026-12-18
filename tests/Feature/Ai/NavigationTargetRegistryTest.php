<?php

namespace Tests\Feature\Ai;

use App\Ai\Core\Runtime\LocalModelRuntime;
use App\Ai\Core\Runtime\RuntimeChunk;
use App\Ai\Knowledge\NavigationTargetRegistry;
use App\Ai\Knowledge\NavigationToolProvider;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\FakeAiRuntime;
use Tests\TestCase;

class NavigationTargetRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_registry_returns_only_registered_internal_targets_for_current_workspace(): void
    {
        $owner = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($owner);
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
            'workspace_profile' => 'commercial.retail',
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
        $this->assertContains('workspace.loyalty', $targetKeys);
        $this->assertContains('workspace.store_orders', $targetKeys);
        $this->assertContains('workspace.store_customers', $targetKeys);
        $this->assertContains('workspace.store_suppliers', $targetKeys);
        $this->assertContains('workspace.store_reports', $targetKeys);
        $this->assertContains('workspace.store_purchase_payments', $targetKeys);
        $this->assertContains('workspace.operations_catalog', $targetKeys);
        $this->assertContains('workspace.operations_parties', $targetKeys);
        $this->assertContains('workspace.operations_cash_register', $targetKeys);
        $this->assertContains('workspace.operations_pos', $targetKeys);
        $this->assertContains('workspace.payroll_components', $targetKeys);
        $this->assertContains('workspace.payroll_time_entries', $targetKeys);
        $this->assertContains('workspace.payroll_corrections', $targetKeys);
        $this->assertContains('workspace.payroll_contract_revisions', $targetKeys);
        $this->assertContains('workspace.operations', $targetKeys);
        $this->assertNotContains('workspace.restaurant', $targetKeys);
        $this->assertNotContains('workspace.manufacturing', $targetKeys);
        $this->assertContains('workspace.tax_invoices', $targetKeys);
        $this->assertContains('workspace.financial_accounts', $targetKeys);
        $this->assertContains('workspace.financial_balances', $targetKeys);
        $this->assertContains('workspace.payroll', $targetKeys);
        $this->assertContains('workspace.payroll_reports', $targetKeys);
        $this->assertNotContains('workspace.manufacturing', $targetKeys);
        $this->assertNotContains('workspace.projects', $targetKeys);
        $this->assertContains('workspace.api_tokens', $targetKeys);
        $this->assertContains('workspace.webhooks', $targetKeys);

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

        $privateDefinitions = $provider->definitions([
            'conversation_scope' => 'private',
            'user' => $owner,
        ]);

        $this->assertCount(1, $privateDefinitions);
        $this->assertSame('navigation.open', $privateDefinitions[0]['key']);
        $this->assertContains(
            'personal.finance',
            $privateDefinitions[0]['parameters']['properties']['target_key']['enum'],
        );
        $privatePreview = $provider->preview('navigation.open', [
            'target_key' => 'personal.finance',
        ], [
            'conversation_scope' => 'private',
            'user' => $owner,
        ]);
        $this->assertSame([
            'target' => [
                'id' => 'personal.finance',
                'label' => 'مدیریت مالی شخصی',
            ],
        ], $privatePreview);

        $privateCatalog = app(NavigationTargetRegistry::class)->forPrivateUser($owner);
        $this->assertNull($privateCatalog['workspace_id']);
        $this->assertContains('personal.finance.accounts', array_column($privateCatalog['targets'], 'key'));
        $this->assertContains('personal.finance.transactions', array_column($privateCatalog['targets'], 'key'));
        $this->assertContains('personal.finance.recurring', array_column($privateCatalog['targets'], 'key'));
        $this->assertContains('personal.profile', array_column($privateCatalog['targets'], 'key'));
        $this->assertContains('personal.appearance', array_column($privateCatalog['targets'], 'key'));
        $this->assertContains('personal.security', array_column($privateCatalog['targets'], 'key'));

        $member = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $memberContext = array_merge($trustedContext, [
            'user_id' => $member->getKey(),
            'user' => $member,
        ]);
        $memberDefinitions = $provider->definitions($memberContext);
        $memberTargetKeys = $memberDefinitions[0]['parameters']['properties']['target_key']['enum'];

        $this->assertContains('workspace.store', $memberTargetKeys);
        $this->assertNotContains('workspace.financial_reports', $memberTargetKeys);
        $this->assertNotContains('workspace.ledger', $memberTargetKeys);

        try {
            $provider->preview('navigation.open', [
                'target_key' => 'workspace.financial_reports',
            ], $memberContext);
            $this->fail('A regular member must not open a financial page.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        $this->expectException(AuthorizationException::class);
        $provider->preview('navigation.open', [
            'target_key' => 'arbitrary.route',
        ], $trustedContext);
    }

    public function test_workspace_chat_emits_and_restores_a_registered_navigation_target(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'AI navigation chat tenant',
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
            'name' => 'AI navigation chat workspace',
            'slug' => 'ai-navigation-chat-workspace',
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

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Navigation tool integration',
        ]);

        $runtime = new FakeAiRuntime;
        $runtime->chunks = [
            RuntimeChunk::toolCall('navigation.open', [
                'target_key' => 'dashboard',
            ]),
        ];
        $this->app->instance(LocalModelRuntime::class, $runtime);

        // The request middleware restores verified tenancy from the session.
        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        $this->actingAs($owner)->withSession([
            'current_tenant_id' => $tenant->getKey(),
            'current_workspace_id' => $workspace->getKey(),
        ]);

        $clientRequestId = (string) Str::uuid();
        $response = $this->post(
            '/api/ai/v1/conversations/'.$conversation->getKey().'/messages',
            [
                'content' => 'صفحه فروشگاه را باز کن',
                'client_request_id' => $clientRequestId,
            ],
            ['Accept' => 'text/event-stream'],
        );

        $response->assertOk();
        $stream = $response->streamedContent();
        $this->assertStringContainsString('event: navigation.target_ready', $stream);
        $this->assertStringContainsString('"target_id":"dashboard"', $stream);
        $this->assertStringContainsString('event: message.completed', $stream);
        $this->assertStringNotContainsString('https://', $stream);

        $assistantMessage = $conversation->messages()
            ->where('role', 'assistant')
            ->firstOrFail();
        $this->assertSame(
            'dashboard',
            data_get($assistantMessage->metadata, 'navigation_target_id'),
        );

        $this->getJson('/api/ai/v1/conversations/'.$conversation->getKey())
            ->assertOk()
            ->assertJsonPath(
                'data.messages.items.1.metadata.navigation_target_id',
                'dashboard',
            );

        $this->assertSame(1, $runtime->calls);
        $this->assertNull(app(CurrentTenant::class)->get());
        $this->assertNull(app(CurrentWorkspace::class)->get());
    }

    public function test_branch_navigation_uses_only_a_branch_resolved_by_the_vertical_access_service(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->firstOrFail()->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری ناوبری هتل'],
            [
                'name' => 'سازمان ناوبری هتل',
                'business_type' => 'hotel',
            ],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه رزروهای مجاز',
            'city' => 'تهران',
            'is_main' => true,
        ]);

        $result = app(NavigationTargetRegistry::class)->forUser($owner);
        $targets = collect($result['targets'])->keyBy('key');

        $this->assertArrayHasKey('workspace.hospitality.reservations', $targets->all());
        $this->assertArrayHasKey('workspace.hospitality.housekeeping', $targets->all());
        $this->assertArrayHasKey('workspace.hospitality_reports', $targets->all());
        $this->assertArrayNotHasKey('workspace.restaurant.menu', $targets->all());

        $expectedUrl = route('workspaces.hospitality.reservations', [
            'workspace' => $workspace->getKey(),
            'branch' => $branch->getKey(),
        ], false);

        $this->assertSame(
            $expectedUrl,
            $targets->get('workspace.hospitality.reservations')['url'],
        );
    }
}

<?php

namespace Tests\Feature\Integrations;

use App\Models\Plan;
use App\Models\User;
use App\Http\Middleware\RequireApiScope;
use App\Services\Integrations\ApiTokenService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Services\UserPreferences\UserPreferenceService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class PublicApiTokenAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_validation_errors_follow_the_authenticated_token_owners_locale(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Localized API validation workspace'],
            ['name' => 'Localized API validation organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);
        app(UserPreferenceService::class)->update($owner, ['locale' => 'en']);

        $token = app(ApiTokenService::class)->create(
            $workspace->getKey(),
            $owner,
            'Localized validation token',
            ['parties:write'],
            null,
        );

        $response = $this->postJson(
            '/api/v1/workspaces/'.$workspace->getKey().'/parties',
            ['type' => 'customer'],
            ['Authorization' => 'Bearer '.$token['token']],
        )->assertUnprocessable();

        $message = $response->json('errors.name.0');
        $this->assertIsString($message);
        $this->assertStringContainsString('required', strtolower($message));
        $this->assertStringNotContainsString('الزامی', $message);
    }

    public function test_token_authenticates_only_its_workspace_and_enforces_scopes(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Public API workspace'],
            ['name' => 'Public API organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $partyId = app(SharedOperationsService::class)->storeParty(
            $workspace->getKey(),
            $owner,
            ['name' => 'API visible customer', 'type' => 'customer'],
        );

        $created = app(ApiTokenService::class)->create(
            $workspace->getKey(),
            $owner,
            'Read-only parties integration',
            ['parties:read'],
            null,
        );

        $parts = explode('.', $created['token'], 2);
        $this->assertCount(2, $parts);
        $this->assertSame(12, strlen($parts[0]));
        $this->assertSame(64, strlen($parts[1]));

        $stored = DB::table('api_tokens')->where('id', $created['record_id'])->first();
        $this->assertNotNull($stored);
        $this->assertNotSame($parts[1], $stored->token_hash);
        $this->assertTrue(Hash::check($parts[1], $stored->token_hash));
        $this->assertStringNotContainsString($created['token'], json_encode((array) $stored));

        $headers = ['Authorization' => 'Bearer '.$created['token']];
        $this->getJson('/api/v1/workspaces/'.$workspace->getKey().'/parties', $headers)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $partyId);

        $this->postJson(
            '/api/v1/workspaces/'.$workspace->getKey().'/parties',
            ['name' => 'Forbidden write', 'type' => 'customer'],
            $headers,
        )->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');

        $this->getJson('/api/v1/workspaces/'.($workspace->getKey() + 100000).'/parties', $headers)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'workspace_scope_mismatch');

        app(CurrentTenant::class)->set($tenant);
        app(ApiTokenService::class)->revoke(
            $workspace->getKey(),
            $created['record_id'],
            $owner,
        );

        $this->getJson('/api/v1/workspaces/'.$workspace->getKey().'/parties', $headers)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');

        $this->assertDatabaseMissing('api_tokens', [
            'id' => $created['record_id'],
            'revoked_at' => null,
        ]);
    }

    public function test_read_only_member_cannot_receive_a_stale_one_time_token_secret(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'API token visibility workspace'],
            ['name' => 'API token visibility organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);
        $admin = $this->createWorkspaceAdmin($tenant, $workspace);

        $url = route('workspaces.api-tokens.index', ['workspace' => $workspace->getKey()]);

        $this->actingAs($admin)
            ->withSession(['api_token_secret' => 'owner-only-one-time-secret'])
            ->get($url)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('workspaces/api-tokens/index')
                ->where('canManage', true)
                ->where('createdToken', 'owner-only-one-time-secret'));

        app(CurrentTenant::class)->set($tenant);
        app(ManageWorkspaceMembers::class)->update(
            $workspace,
            $tenant,
            $owner,
            $admin,
            'member',
            'active',
        );

        $this->withSession(['api_token_secret' => 'stale-secret-after-permission-change'])
            ->get($url)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('workspaces/api-tokens/index')
                ->where('canManage', false)
                ->where('createdToken', null));

        $this->assertFalse(session()->has('api_token_secret'));
    }

    public function test_branch_assigned_member_cannot_open_workspace_api_token_console(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای یکپارچه‌سازی محدود'],
            ['name' => 'سازمان یکپارچه‌سازی محدود', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه محدود',
            'status' => 'active',
        ]);

        $employee = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($employee);
        $tenant->users()->attach($employee->getKey(), ['role' => 'member']);
        $workspace->users()->attach($employee->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $employee->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);
        $url = route('workspaces.api-tokens.index', [
            'workspace' => $workspace->getKey(),
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get($url)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('workspaces/api-tokens/index'));

        $this->actingAs($employee)
            ->withSession([
                'current_tenant_id' => $tenant->getKey(),
                'current_workspace_id' => $workspace->getKey(),
            ])
            ->get($url)
            ->assertForbidden();
    }

    public function test_invalid_scope_cannot_be_used_to_mint_a_token(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Scope validation workspace'],
            ['name' => 'Scope validation organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        try {
            app(ApiTokenService::class)->create(
                $workspace->getKey(),
                $owner,
                'Invalid scope token',
                ['parties:read', 'system:admin'],
                null,
            );
            $this->fail('Unsupported API scopes must not be stored in a token.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('scopes', $exception->errors());
        }

        $this->assertDatabaseCount('api_tokens', 0);
    }

    public function test_expired_api_tokens_and_revoked_workspace_memberships_are_rejected(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'API token lifecycle workspace'],
            ['name' => 'API token lifecycle organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $expired = app(ApiTokenService::class)->create(
            $workspace->getKey(),
            $owner,
            'Expires immediately',
            ['parties:read'],
            now()->addDay()->toDateTimeString(),
        );
        DB::table('api_tokens')
            ->where('id', $expired['record_id'])
            ->update(['expires_at' => now()->subMinute()]);

        $this->getJson(
            '/api/v1/workspaces/'.$workspace->getKey().'/parties',
            ['Authorization' => 'Bearer '.$expired['token']],
        )->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');

        app(CurrentTenant::class)->set($tenant);
        $admin = $this->createWorkspaceAdmin($tenant, $workspace);
        $revokedMembership = app(ApiTokenService::class)->create(
            $workspace->getKey(),
            $admin,
            'Membership revocation',
            ['parties:read'],
            null,
        );
        app(CurrentTenant::class)->set($tenant);
        app(ManageWorkspaceMembers::class)->update(
            $workspace,
            $tenant,
            $owner,
            $admin,
            'admin',
            'inactive',
        );

        $this->getJson(
            '/api/v1/workspaces/'.$workspace->getKey().'/parties',
            ['Authorization' => 'Bearer '.$revokedMembership['token']],
        )->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_party_list_paginates_with_stable_metadata(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'API pagination workspace'],
            ['name' => 'API pagination organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $operations = app(SharedOperationsService::class);
        foreach (['Alpha API customer', 'Beta API customer', 'Gamma API customer'] as $name) {
            $operations->storeParty($workspace->getKey(), $owner, [
                'name' => $name,
                'type' => 'customer',
            ]);
        }

        $token = app(ApiTokenService::class)->create(
            $workspace->getKey(),
            $owner,
            'Paginated parties integration',
            ['parties:read'],
            null,
        );

        $response = $this->getJson(
            '/api/v1/workspaces/'.$workspace->getKey().'/parties?per_page=2&page=2',
            ['Authorization' => 'Bearer '.$token['token']],
        )->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3);

        $this->assertCount(1, $response->json('data'));
        $this->assertSame('Gamma API customer', $response->json('data.0.name'));
    }

    public function test_openapi_documents_rate_limit_responses_for_all_versioned_operations(): void
    {
        $spec = file_get_contents(base_path('docs/api/v1/openapi.yaml'));
        $this->assertIsString($spec);

        $pathsStart = strpos($spec, "paths:\n");
        $componentsStart = strpos($spec, "\ncomponents:\n", $pathsStart === false ? 0 : $pathsStart);
        $this->assertNotFalse($pathsStart);
        $this->assertNotFalse($componentsStart);

        $paths = substr($spec, $pathsStart, $componentsStart - $pathsStart);
        $lines = preg_split('/\r\n|\r|\n/', $paths);
        $operations = [];
        $currentId = null;
        $currentBlock = [];

        foreach ($lines as $line) {
            if (preg_match('/^  \//', $line) === 1 && $currentId !== null) {
                $operations[$currentId] = implode("\n", $currentBlock);
                $currentId = null;
                $currentBlock = [];
            }

            if (preg_match('/^      operationId: ([A-Za-z0-9_]+)$/', $line, $matches) === 1) {
                if ($currentId !== null) {
                    $operations[$currentId] = implode("\n", $currentBlock);
                }

                $currentId = $matches[1];
                $currentBlock = [$line];

                continue;
            }

            if ($currentId !== null) {
                $currentBlock[] = $line;
            }
        }

        if ($currentId !== null) {
            $operations[$currentId] = implode("\n", $currentBlock);
        }

        $this->assertCount(28, $operations);

        foreach ($operations as $operationId => $block) {
            $this->assertStringContainsString(
                "        '429':",
                $block,
                "OpenAPI operation {$operationId} must document HTTP 429.",
            );
            $this->assertStringContainsString(
                '#/components/responses/TooManyRequests',
                $block,
                "OpenAPI operation {$operationId} must use the shared TooManyRequests response.",
            );
        }

        $this->assertStringContainsString(
            '        Retry-After:',
            $spec,
            'The shared 429 response must document Retry-After.',
        );
    }

    public function test_products_write_scope_is_mapped_to_workspace_write_permission(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'API product write scope'],
            ['name' => 'API product write scope organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $token = app(ApiTokenService::class)->create(
            $workspace->getKey(),
            $owner,
            'Product writer',
            ['products:write'],
            null,
        );

        $response = $this->postJson(
            '/api/v1/workspaces/'.$workspace->getKey().'/products',
            [
                'name' => 'API created product',
                'type' => 'product',
                'unit' => 'piece',
                'track_inventory' => false,
            ],
            [
                'Authorization' => 'Bearer '.$token['token'],
                'Idempotency-Key' => 'api-product-create-scope-0001',
            ],
        )->assertCreated()
            ->assertJsonPath('data.sku', 'SKU-01')
            ->assertJsonPath('data.name', 'API created product');

        $this->assertDatabaseHas('operations_products', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sku' => 'SKU-01',
            'name' => 'API created product',
        ]);
        $this->assertNotEmpty($response->json('data.id'));
    }

    public function test_party_creation_replays_idempotent_responses_and_rejects_payload_conflicts(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'API idempotency workspace'],
            ['name' => 'API idempotency organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $token = app(ApiTokenService::class)->create(
            $workspace->getKey(),
            $owner,
            'Idempotent party creation',
            ['parties:write'],
            null,
        );

        $url = '/api/v1/workspaces/'.$workspace->getKey().'/parties';
        $headers = [
            'Authorization' => 'Bearer '.$token['token'],
            'Idempotency-Key' => 'party-create-api-idempotency-0001',
        ];
        $payload = [
            'name' => 'Idempotent API customer',
            'type' => 'customer',
            'email' => 'idempotent@example.test',
        ];

        $first = $this->postJson($url, $payload, $headers)
            ->assertCreated();
        $partyId = $first->json('data.id');
        $this->assertNotEmpty($partyId);

        $this->postJson($url, $payload, $headers)
            ->assertCreated()
            ->assertJsonPath('data.id', $partyId);

        $this->postJson($url, [
            ...$payload,
            'name' => 'Different API customer',
        ], $headers)->assertStatus(409)
            ->assertJsonPath('error.code', 'idempotency_conflict');

        $this->assertSame(
            1,
            DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $partyId)
                ->count(),
        );
        $this->assertDatabaseHas('api_idempotency_keys', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'api_token_id' => $token['record_id'],
            'idempotency_key' => 'party-create-api-idempotency-0001',
            'status' => 'completed',
        ]);
    }

    public function test_existing_api_token_uses_current_workspace_role_after_demotion(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'API role downgrade workspace'],
            ['name' => 'API role downgrade organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);
        $admin = $this->createWorkspaceAdmin($tenant, $workspace);

        $token = app(ApiTokenService::class)->create(
            $workspace->getKey(),
            $admin,
            'Role downgrade write token',
            ['parties:write'],
            null,
        );

        // Token scopes are a ceiling, not a durable grant. The API middleware
        // must resolve the member's current role on every request.
        app(CurrentTenant::class)->set($tenant);
        app(ManageWorkspaceMembers::class)->update(
            $workspace,
            $tenant,
            $owner,
            $admin,
            'member',
            'active',
        );

        $this->postJson(
            '/api/v1/workspaces/'.$workspace->getKey().'/parties',
            ['name' => 'Must not be created', 'type' => 'customer'],
            [
                'Authorization' => 'Bearer '.$token['token'],
                'Idempotency-Key' => 'api-role-demotion-must-deny-0001',
            ],
        )->assertForbidden()
            ->assertJsonPath('error.code', 'workspace_permission_denied');

        $this->assertDatabaseMissing('operations_parties', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'Must not be created',
        ]);
    }

    public function test_api_token_is_rejected_after_its_owner_account_is_disabled(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Disabled token owner workspace'],
            ['name' => 'Disabled token owner organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $token = app(ApiTokenService::class)->create(
            $workspace->getKey(),
            $owner,
            'Disabled account token',
            ['parties:read'],
            null,
        );

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->getJson(
            '/api/v1/workspaces/'.$workspace->getKey().'/parties',
            ['Authorization' => 'Bearer '.$token['token']],
        )->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_api_token_is_rejected_after_its_tenant_membership_is_suspended(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Suspended tenant token workspace'],
            ['name' => 'Suspended tenant token organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);
        $admin = $this->createWorkspaceAdmin($tenant, $workspace);

        $token = app(ApiTokenService::class)->create(
            $workspace->getKey(),
            $admin,
            'Suspended Tenant membership token',
            ['parties:read'],
            null,
        );

        app(\App\Services\Tenancy\ManageTenantMembers::class)->updateStatus($owner, $admin, 'inactive');

        $this->getJson(
            '/api/v1/workspaces/'.$workspace->getKey().'/parties',
            ['Authorization' => 'Bearer '.$token['token']],
        )->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');

        // The Workspace membership row remains as history and cannot restore
        // access while the parent Tenant membership is inactive.
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $admin->getKey(),
            'status' => 'active',
        ]);
    }



    public function test_api_scope_permission_assertion_rejects_a_mismatched_tenant_context(): void
    {
        $currentTenant = app(CurrentTenant::class);
        $tenantA = app(ProvisionPersonalTenant::class)->execute(User::factory()->create());
        $tenantB = app(ProvisionPersonalTenant::class)->execute(User::factory()->create());

        // The API token identifies Tenant A, but a stale ambient context points
        // at Tenant B. Permission resolution must not silently use that context.
        $currentTenant->set($tenantB);
        $request = request();
        $request->attributes->set('api_scopes', ['parties:write']);
        $request->attributes->set('api_workspace_role', 'manager');
        $request->attributes->set('api_workspace_id', 123);
        $request->attributes->set('api_tenant_id', (int) $tenantA->getKey());

        $response = app(RequireApiScope::class)->handle(
            $request,
            static fn () => response('unexpectedly authorized'),
            'parties:write',
        );

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(
            'workspace_permission_denied',
            json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR)['error']['code'],
        );
    }



    public function test_api_scope_guard_fails_closed_when_tenant_scope_is_missing(): void
    {
        $tenant = app(ProvisionPersonalTenant::class)->execute(User::factory()->create());
        app(CurrentTenant::class)->set($tenant);

        $request = request();
        $request->attributes->set('api_scopes', ['parties:read']);
        $request->attributes->set('api_workspace_role', 'manager');
        $request->attributes->set('api_workspace_id', 123);

        $response = app(RequireApiScope::class)->handle(
            $request,
            static fn () => response('unexpectedly authorized'),
            'parties:read',
        );

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(
            'workspace_permission_denied',
            json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR)['error']['code'],
        );
    }


    private function createWorkspaceAdmin($tenant, $workspace): User
    {
        $admin = User::factory()->create();
        $tenant->users()->attach($admin->getKey(), ['role' => 'member']);
        $workspace->users()->attach($admin->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'admin',
            'status' => 'active',
        ]);

        return $admin;
    }


}

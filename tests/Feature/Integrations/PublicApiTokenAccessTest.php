<?php

namespace Tests\Feature\Integrations;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use App\Services\Integrations\ApiTokenService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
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

        $url = route('workspaces.api-tokens.index', ['workspace' => $workspace->getKey()]);

        $this->actingAs($owner)
            ->withSession(['api_token_secret' => 'owner-only-one-time-secret'])
            ->get($url)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('workspaces/api-tokens/index')
                ->where('canManage', true)
                ->where('createdToken', 'owner-only-one-time-secret'));

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => 'member']);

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
        $revokedMembership = app(ApiTokenService::class)->create(
            $workspace->getKey(),
            $owner,
            'Membership revocation',
            ['parties:read'],
            null,
        );
        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'suspended']);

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

    public function test_idempotent_party_creation_rechecks_membership_after_token_authentication(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'API membership race workspace'],
            ['name' => 'API membership race organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $token = app(ApiTokenService::class)->create(
            (int) $workspace->getKey(),
            $owner,
            'Membership race token',
            ['parties:write'],
            null,
        );

        $membershipRevokedAfterTokenAuthentication = false;

        DB::listen(function (QueryExecuted $query) use (
            $tenant,
            $workspace,
            $owner,
            &$membershipRevokedAfterTokenAuthentication,
        ): void {
            $sql = strtolower($query->sql);

            if (
                $membershipRevokedAfterTokenAuthentication
                || ! str_contains($sql, 'select')
                || ! str_contains($sql, 'workspace_user')
            ) {
                return;
            }

            $membershipRevokedAfterTokenAuthentication = true;

            DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $owner->getKey())
                ->update([
                    'status' => 'inactive',
                    'updated_at' => now(),
                ]);
        });

        $this->postJson(
            '/api/v1/workspaces/'.$workspace->getKey().'/parties',
            [
                'name' => 'Must not be created after membership revocation',
                'type' => 'customer',
                'email' => 'revoked-membership@example.test',
            ],
            [
                'Authorization' => 'Bearer '.$token['token'],
                'Idempotency-Key' => 'party-create-membership-race-0001',
            ],
        )->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');

        $this->assertTrue($membershipRevokedAfterTokenAuthentication);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $owner->getKey(),
            'status' => 'inactive',
        ]);
        $this->assertDatabaseMissing('operations_parties', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'email' => 'revoked-membership@example.test',
        ]);
        $this->assertDatabaseMissing('api_idempotency_keys', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'api_token_id' => $token['record_id'],
            'idempotency_key' => 'party-create-membership-race-0001',
        ]);
    }

    public function test_party_status_mutation_rejects_token_revoked_after_initial_authentication(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'API token revocation race workspace'],
            ['name' => 'API token revocation race organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $partyId = app(SharedOperationsService::class)->storeParty(
            (int) $workspace->getKey(),
            $owner,
            ['name' => 'Must remain active', 'type' => 'customer'],
        );
        $token = app(ApiTokenService::class)->create(
            (int) $workspace->getKey(),
            $owner,
            'Revocation race token',
            ['parties:write'],
            null,
        );

        $revokedAfterInitialAuthentication = false;
        DB::listen(function (QueryExecuted $query) use (
            $token,
            &$revokedAfterInitialAuthentication,
        ): void {
            $sql = strtolower($query->sql);

            if (
                $revokedAfterInitialAuthentication
                || ! str_contains($sql, 'select')
                || ! str_contains($sql, 'api_tokens')
                || ! str_contains($sql, 'token_prefix')
            ) {
                return;
            }

            $revokedAfterInitialAuthentication = true;
            DB::table('api_tokens')
                ->where('id', $token['record_id'])
                ->update([
                    'revoked_at' => now(),
                    'updated_at' => now(),
                ]);
        });

        $this->patchJson(
            '/api/v1/workspaces/'.$workspace->getKey().'/parties/'.$partyId.'/status',
            ['status' => 'inactive'],
            ['Authorization' => 'Bearer '.$token['token']],
        )->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');

        $this->assertTrue($revokedAfterInitialAuthentication);
        $this->assertDatabaseHas('api_tokens', [
            'id' => $token['record_id'],
        ]);
        $this->assertNotNull(DB::table('api_tokens')
            ->where('id', $token['record_id'])
            ->value('revoked_at'));
        $this->assertDatabaseHas('operations_parties', [
            'id' => $partyId,
            'status' => 'active',
        ]);
    }

    public function test_direct_api_token_creation_rejects_a_suspended_tenant_owner(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Suspended API token owner'],
            ['name' => 'Suspended API token organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'suspended']);

        try {
            app(ApiTokenService::class)->create(
                (int) $workspace->getKey(),
                $owner,
                'Must not be created',
                ['parties:read'],
                null,
            );
            $this->fail('A suspended Tenant owner must not mint API tokens through the service.');
        } catch (AuthorizationException) {
            // Service-level authorization must use the current persisted Tenant state.
        }

        $this->assertDatabaseCount('api_tokens', 0);
    }


    public function test_api_tokens_reject_disabled_accounts_and_inactive_tenant_memberships(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Identity status API workspace'],
            ['name' => 'Identity status API organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $token = app(ApiTokenService::class)->create(
            $workspace->getKey(),
            $owner,
            'Identity status check',
            ['parties:read'],
            null,
        );
        $headers = ['Authorization' => 'Bearer '.$token['token']];
        $url = '/api/v1/workspaces/'.$workspace->getKey().'/parties';

        $owner->forceFill(['disabled_at' => now()])->save();

        $this->getJson($url, $headers)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');

        $owner->forceFill(['disabled_at' => null])->save();
        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $this->getJson($url, $headers)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }

}
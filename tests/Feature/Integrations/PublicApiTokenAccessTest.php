<?php

namespace Tests\Feature\Integrations;

use App\Models\Plan;
use App\Models\User;
use App\Services\Integrations\ApiTokenService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class PublicApiTokenAccessTest extends TestCase
{
    use RefreshDatabase;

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

}

<?php

namespace Tests\Feature\Integrations;

use App\Models\Plan;
use App\Models\User;
use App\Services\Integrations\ApiTokenService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PruneExpiredApiIdempotencyKeysTest extends TestCase
{
    use RefreshDatabase;

    public function test_idempotency_expiry_dry_run_preserves_records_before_normal_pruning(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'API idempotency retention preview'],
            ['name' => 'API idempotency retention organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        $token = app(ApiTokenService::class)->create(
            (int) $workspace->getKey(),
            $owner,
            'Retention preview token',
            ['parties:read'],
            null,
        );
        $now = now();

        $expiredId = DB::table('api_idempotency_keys')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'api_token_id' => $token['record_id'],
            'idempotency_key' => 'retention-expired-key-0001',
            'payload_hash' => hash('sha256', 'expired payload'),
            'status' => 'completed',
            'response_status' => 200,
            'response_body' => json_encode(['data' => ['ok' => true]], JSON_THROW_ON_ERROR),
            'expires_at' => $now->copy()->subMinute(),
            'created_at' => $now->copy()->subDay(),
            'updated_at' => $now->copy()->subDay(),
        ]);
        $activeId = DB::table('api_idempotency_keys')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'api_token_id' => $token['record_id'],
            'idempotency_key' => 'retention-active-key-0001',
            'payload_hash' => hash('sha256', 'active payload'),
            'status' => 'completed',
            'response_status' => 200,
            'response_body' => json_encode(['data' => ['ok' => true]], JSON_THROW_ON_ERROR),
            'expires_at' => $now->copy()->addDay(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->artisan('api:prune-expired-idempotency-keys --batch=1000 --dry-run')
            ->expectsOutput('Dry run: 1 expired API idempotency record(s) would be pruned; no records were changed.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('api_idempotency_keys', ['id' => $expiredId]);
        $this->assertDatabaseHas('api_idempotency_keys', ['id' => $activeId]);

        $this->artisan('api:prune-expired-idempotency-keys --batch=1000')
            ->expectsOutput('Pruned 1 expired API idempotency record(s).')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('api_idempotency_keys', ['id' => $expiredId]);
        $this->assertDatabaseHas('api_idempotency_keys', ['id' => $activeId]);
    }
}

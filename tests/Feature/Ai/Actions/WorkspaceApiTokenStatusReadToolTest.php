<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Ai\Actions\Providers\WorkspaceApiTokenStatusReadToolProvider;
use App\Models\Plan;
use App\Models\User;
use App\Services\Integrations\ApiTokenService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WorkspaceApiTokenStatusReadToolTest extends TestCase
{
    use RefreshDatabase;

    private CurrentWorkspace $workspaceContext;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        $this->workspaceContext = new CurrentWorkspace;
        app()->instance(CurrentWorkspace::class, $this->workspaceContext);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_registered_model_facing_tool_keys_are_unique(): void
    {
        $keys = array_column(app(ToolRegistry::class)->definitions(), 'key');

        $this->assertCount(count(array_unique($keys)), $keys);
        $this->assertSame(
            1,
            count(array_filter(
                $keys,
                static fn (string $key): bool => $key === 'projects.progress.report.details.read',
            )),
        );
    }

    public function test_api_token_status_read_returns_only_aggregate_lifecycle_counts(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $service = app(ApiTokenService::class);
        $workspaceId = (int) $workspace->getKey();

        $active = $service->create($workspaceId, $owner, 'Active token fixture', ['parties:read'], null);
        $expiring = $service->create(
            $workspaceId,
            $owner,
            'Expiring token fixture',
            ['products:read'],
            now()->addDays(10)->toDateTimeString(),
        );
        $expired = $service->create(
            $workspaceId,
            $owner,
            'Expired token fixture',
            ['sales:read'],
            now()->subDays(2)->toDateTimeString(),
        );
        $revoked = $service->create(
            $workspaceId,
            $owner,
            'Revoked token fixture',
            ['loyalty:read'],
            now()->addDays(60)->toDateTimeString(),
        );
        $service->revoke($workspaceId, (int) $revoked['record_id'], $owner);

        DB::table('api_tokens')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $active['record_id'])
            ->update(['last_used_at' => now()->subDays(3)]);

        $key = 'integrations.api_tokens.status.summary.read';
        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains($key, $keys);

        $result = app(ToolRegistry::class)->preview($key, [], $context);

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame(4, $result['total_tokens']);
        $this->assertSame(2, $result['active_tokens']);
        $this->assertSame(1, $result['revoked_tokens']);
        $this->assertSame(1, $result['expired_tokens']);
        $this->assertSame(1, $result['expiring_within_30_days']);
        $this->assertSame(1, $result['recently_used_tokens']);
        $this->assertSame(4, $result['created_within_30_days']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([$active, $expiring, $expired, $revoked] as $issued) {
            $this->assertStringNotContainsString($issued['token'], $encoded);
            $prefix = explode('.', $issued['token'], 2)[0];
            $this->assertStringNotContainsString($prefix, $encoded);
        }

        foreach ([
            'token_prefix',
            'token_hash',
            'scopes',
            'user_id',
            'tenant_id',
            'workspace_id',
            'last_used_at',
            'expires_at',
            'revoked_at',
            'creator',
            'record_id',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }
    }

    public function test_api_token_status_read_denies_users_without_tenant_membership(): void
    {
        [, , , $context] = $this->createBusinessContext();
        $outsider = User::factory()->create();

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview(
            'integrations.api_tokens.status.summary.read',
            [],
            [...$context, 'user' => $outsider],
        );
    }

    public function test_non_owner_and_admin_members_do_not_receive_api_token_status_tool(): void
    {
        [, $tenant, $workspace, $context] = $this->createBusinessContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'manager']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $keys = array_column(app(ToolRegistry::class)->availableTo([
            ...$context,
            'user' => $member,
        ]), 'key');

        $this->assertNotContains('integrations.api_tokens.status.summary.read', $keys);
    }

    public function test_api_token_status_reader_cannot_execute_write_operations(): void
    {
        [, , , $context] = $this->createBusinessContext();

        $this->expectException(AuthorizationException::class);
        app(WorkspaceApiTokenStatusReadToolProvider::class)->execute(
            'integrations.api_tokens.status.summary.read',
            [],
            $context,
        );
    }

    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای وضعیت توکن API'],
            ['name' => 'سازمان وضعیت توکن API', 'business_type' => 'retail'],
        );
        $this->workspaceContext->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
                'request_id' => (string) Str::uuid(),
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'conversation_scope' => 'workspace',
            ],
        ];
    }
}

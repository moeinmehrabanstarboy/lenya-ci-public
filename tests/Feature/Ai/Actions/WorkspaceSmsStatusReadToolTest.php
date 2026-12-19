<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Integrations\SmsService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WorkspaceSmsStatusReadToolTest extends TestCase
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

    public function test_sms_status_read_returns_only_aggregate_counts_for_the_last_30_days(): void
    {
        [$owner, $tenant, $workspace, $partyId, $context] = $this->createBusinessContext();

        $this->createMessage($tenant->getKey(), $workspace->getKey(), $partyId, $owner->getKey(), 'queued');
        $this->createMessage($tenant->getKey(), $workspace->getKey(), $partyId, $owner->getKey(), 'failed');
        $this->createMessage($tenant->getKey(), $workspace->getKey(), $partyId, $owner->getKey(), 'provider_unknown');
        $this->createMessage(
            $tenant->getKey(),
            $workspace->getKey(),
            $partyId,
            $owner->getKey(),
            'queued',
            now()->subDays(31),
        );

        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('integrations.sms.delivery.summary.read', $keys);

        $result = app(ToolRegistry::class)->preview(
            'integrations.sms.delivery.summary.read',
            [],
            $context,
        );

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame(30, $result['period_days']);
        $this->assertSame(3, $result['total_messages']);
        $counts = collect($result['by_status'])->keyBy('status');
        $this->assertSame(1, $counts->get('queued')['count']);
        $this->assertSame(1, $counts->get('failed')['count']);
        $this->assertSame(1, $counts->get('other')['count']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            '+989120000000',
            'محتوای محرمانه پیامک',
            'provider_unknown',
            'recipient_phone_encrypted',
            'body_encrypted',
            'last_error',
            'provider_status_code',
            'party_id',
            'tenant_id',
            'workspace_id',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }
    }

    public function test_sms_status_read_denies_users_without_tenant_membership(): void
    {
        [, , , , $context] = $this->createBusinessContext();
        $outsider = User::factory()->create();

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview(
            'integrations.sms.delivery.summary.read',
            [],
            [...$context, 'user' => $outsider],
        );
    }

    public function test_non_workspace_wide_member_does_not_receive_sms_status_tool(): void
    {
        [, $tenant, $workspace, , $context] = $this->createBusinessContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $keys = array_column(app(ToolRegistry::class)->availableTo([
            ...$context,
            'user' => $member,
        ]), 'key');

        $this->assertNotContains('integrations.sms.delivery.summary.read', $keys);
    }

    private function createMessage(int $tenantId, int $workspaceId, int $partyId, int $actorId, string $status, $createdAt = null): int
    {
        return (int) DB::table('sms_messages')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'party_id' => $partyId,
            'category' => 'transactional',
            'recipient_phone_encrypted' => Crypt::encryptString('+989120000000'),
            'body_encrypted' => Crypt::encryptString('محتوای محرمانه پیامک'),
            'status' => $status,
            'idempotency_key' => 'sms-status-'.Str::uuid(),
            'attempts' => 0,
            'created_by' => $actorId,
            'created_at' => $createdAt ?? now(),
            'updated_at' => $createdAt ?? now(),
        ]);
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
            ['name' => 'فضای گزارش پیامک'],
            ['name' => 'سازمان گزارش پیامک', 'business_type' => 'retail'],
        );
        $this->workspaceContext->set($workspace);
        $partyId = app(SharedOperationsService::class)->storeParty(
            $workspace->getKey(),
            $owner,
            [
                'name' => 'مخاطب محرمانه آزمون',
                'type' => 'customer',
                'phone' => '+989120000000',
            ],
        );

        return [
            $owner,
            $tenant,
            $workspace,
            $partyId,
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

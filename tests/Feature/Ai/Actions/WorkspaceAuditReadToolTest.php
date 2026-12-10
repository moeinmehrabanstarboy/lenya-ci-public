<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorkspaceAuditReadToolTest extends TestCase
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

    public function test_audit_read_tool_uses_the_existing_scoped_service_and_omits_raw_metadata(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();

        app(RecordAuditEvent::class)->execute(
            $tenant,
            $workspace,
            $owner,
            'workspace.member.added',
            (int) $owner->getKey(),
            ['role' => 'owner', 'status' => 'active'],
        );

        $result = app(ToolRegistry::class)->preview(
            'workspace.audit.read',
            [],
            $context,
        );

        $this->assertCount(1, $result['events']);
        $event = $result['events'][0];

        $this->assertSame('workspace.member.added', $event['event_key']);
        $this->assertSame($owner->name, $event['actor_name']);
        $this->assertSame([
            'id',
            'event_key',
            'subject_type',
            'subject_id',
            'actor_name',
            'occurred_at',
        ], array_keys($event));
        $this->assertArrayNotHasKey('metadata', $event);
    }

    public function test_members_view_custom_role_cannot_read_financial_audit_events(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessContext();
        $reader = User::factory()->create();

        $roleKey = 'audit-reader-'.$workspace->getKey();
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => $roleKey,
            'name' => 'Audit reader',
            'permissions' => json_encode(['members.view'], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => $roleKey,
            'status' => 'active',
        ]);

        app(RecordAuditEvent::class)->execute(
            $tenant,
            $workspace,
            $owner,
            'workspace.member.added',
            (int) $reader->getKey(),
            ['role' => $roleKey, 'status' => 'active'],
        );

        DB::table('audit_events')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'actor_user_id' => $owner->getKey(),
            'event_key' => 'financial.transaction.recorded',
            'subject_type' => 'ledger_entry',
            'subject_id' => 999,
            'metadata' => json_encode(['amount' => '999999.0000'], JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $context = [
            'user' => $reader,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'audit-reader-request',
        ];

        $events = app(ToolRegistry::class)->preview(
            'workspace.audit.read',
            [],
            $context,
        )['events'];

        $this->assertCount(1, $events);
        $this->assertSame('workspace.member.added', $events[0]['event_key']);
        $this->assertArrayNotHasKey('metadata', $events[0]);
    }

    public function test_non_member_cannot_call_workspace_audit_read_tool(): void
    {
        [, $tenant, $workspace] = $this->createBusinessContext();
        $outsider = User::factory()->create();
        $context = [
            'user' => $outsider,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'audit-outsider-request',
        ];

        $this->expectException(AuthorizationException::class);

        app(ToolRegistry::class)->preview(
            'workspace.audit.read',
            [],
            $context,
        );
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace, 3: array<string, mixed>} */
    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری Audit AI'],
            [
                'name' => 'سازمان Audit AI',
                'business_type' => 'retail',
            ],
        );
        $this->workspaceContext->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'request_id' => 'audit-owner-request',
            ],
        ];
    }
}

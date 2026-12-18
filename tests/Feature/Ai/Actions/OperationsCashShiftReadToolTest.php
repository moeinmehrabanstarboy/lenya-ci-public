<?php

namespace Tests\\Feature\\Ai\\Actions;

use App\\Ai\\Actions\\ActionsServiceProvider;
use App\\Ai\\Actions\\ToolRegistry;
use App\\Models\\Plan;
use App\\Models\\User;
use App\\Services\\Tenancy\\ProvisionPersonalTenant;
use App\\Services\\Workspaces\\CreateBusinessWorkspace;
use App\\Support\\Tenancy\\CurrentTenant;
use App\\Support\\Workspaces\\CurrentWorkspace;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

final class OperationsCashShiftReadToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_cash_shift_read_returns_bounded_operational_metadata_only(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری صندوق'],
            ['name' => 'سازمان صندوق', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $context = [
            'request_id' => 'cash-shift-read-test',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => 'workspace',
        ];

        $definition = collect(app(ToolRegistry::class)->definitions($context))
            ->firstWhere('key', 'operations.cash.shifts.read');

        $this->assertIsArray($definition);
        $this->assertSame(['finance.view'], $definition['permissions']);

        $result = app(ToolRegistry::class)->preview('operations.cash.shifts.read', [], $context);

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame(0, $result['total']);
        $this->assertFalse($result['truncated']);
        $this->assertSame([], $result['shifts']);
        $this->assertArrayNotHasKey('opening_balance', $result);
        $this->assertArrayNotHasKey('financial_account_id', $result);
        $this->assertArrayNotHasKey('created_by', $result);
    }
}

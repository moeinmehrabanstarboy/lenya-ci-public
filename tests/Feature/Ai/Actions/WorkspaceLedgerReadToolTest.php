<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WorkspaceLedgerReadToolTest extends TestCase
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

    public function test_bounded_ledger_read_filters_posted_entries_and_minimizes_internal_fields(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute($workspace, $owner, 'income', 'درآمد آزمایشی');
        $entry = app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '125.5000',
            'currency' => $account->currency,
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => $branch->getKey(),
            'description' => 'فروش آزمایشی دفترکل',
            'idempotency_key' => 'ai-ledger-read-entry-0001',
            'occurred_at' => now()->subDays(2)->toDateTimeString(),
        ]);

        $context = $this->trustedContext($owner, $tenant, $workspace);
        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('finance.ledger.entries.read', $keys);

        $result = app(ToolRegistry::class)->preview('finance.ledger.entries.read', [
            'from' => now()->subDays(3)->toDateString(),
            'to' => now()->toDateString(),
            'type' => 'income',
            'branch_id' => $branch->getKey(),
            'account_id' => $account->getKey(),
            'search' => 'فروش آزمایشی',
            'limit' => 10,
        ], $context);

        $this->assertSame(1, $result['total']);
        $this->assertSame(1, $result['returned']);
        $this->assertFalse($result['truncated']);
        $this->assertSame('income', $result['entries'][0]['type']);
        $this->assertSame('125.5000', $result['entries'][0]['amount']);
        $this->assertSame('فروش آزمایشی دفترکل', $result['entries'][0]['description']);
        $this->assertCount(2, $result['entries'][0]['lines']);
        $this->assertContains('صندوق اصلی', array_column($result['entries'][0]['lines'], 'financial_account'));
        $this->assertArrayNotHasKey('id', $result['entries'][0]);
        $this->assertArrayNotHasKey('tenant_id', $result['entries'][0]);
        $this->assertArrayNotHasKey('workspace_id', $result['entries'][0]);
        $this->assertArrayNotHasKey('created_by', $result['entries'][0]);
        $this->assertArrayNotHasKey('idempotency_key', $result['entries'][0]);
        $this->assertArrayNotHasKey('idempotency_hash', $result['entries'][0]);

        try {
            app(ToolRegistry::class)->preview('finance.ledger.entries.read', [
                'from' => now()->subDays(120)->toDateString(),
                'to' => now()->toDateString(),
            ], $context);
            $this->fail('Ledger reader must reject date ranges above 93 days.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $outsider = User::factory()->create();
        $outsiderContext = $this->trustedContext($outsider, $tenant, $workspace);
        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('finance.ledger.entries.read', [], $outsiderContext);
    }


    public function test_financial_ledger_tool_rejects_stale_disabled_account_context(): void
    {
        [$owner, $tenant, $workspace] = $this->createFinancialWorkspace();
        $staleOwner = User::query()->findOrFail($owner->getKey());
        $context = $this->trustedContext($staleOwner, $tenant, $workspace);

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('finance.ledger.entries.read', [], $context);
    }


    private function createFinancialWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای دفترکل هوشمند'],
            ['name' => 'سازمان دفترکل', 'business_type' => 'retail'],
        );
        $this->workspaceContext->set($workspace);
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دفترکل',
            'code' => 'LEDGER',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق اصلی',
            'type' => 'cash',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);

        return [$owner, $tenant, $workspace, $branch, $account];
    }

    private function trustedContext(User $user, $tenant, $workspace): array
    {
        return [
            'request_id' => (string) Str::uuid(),
            'user' => $user,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => 'workspace',
        ];
    }
}

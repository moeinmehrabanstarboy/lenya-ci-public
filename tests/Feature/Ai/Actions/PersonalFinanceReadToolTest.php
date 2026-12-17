<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\PersonalFinanceReadToolProvider;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PersonalFinanceReadToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_private_chat_reads_only_the_owner_personal_ledger_and_restores_tenant_context(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $currentTenant = app(CurrentTenant::class);

        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب شخصی آزمایشی',
            'type' => 'bank',
            'currency' => 'USD',
            'institution_name' => 'بانک آزمایشی',
            'reference_hint' => 'آخر حساب ۰۰۱',
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد آزمایشی',
        );
        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '125.0000',
            'currency' => 'USD',
            'financial_account_id' => $account->getKey(),
            'destination_account_id' => null,
            'category_id' => $category->getKey(),
            'cost_center_id' => null,
            'branch_id' => null,
            'description' => 'AI personal finance fixture',
            'idempotency_key' => 'ai-personal-finance-001',
            'occurred_at' => now()->toDateTimeString(),
        ]);

        $before = [
            'ledger_entries' => DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'ledger_lines' => DB::table('ledger_lines')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'audit_events' => DB::table('audit_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        ];

        // The user may be chatting privately while another Tenant is selected.
        // The provider must temporarily authorize against the personal Tenant
        // and restore the prior request context afterward.
        $currentTenant->set(null);
        $context = [
            'user' => $owner,
            'conversation_scope' => 'private',
        ];
        $provider = app(PersonalFinanceReadToolProvider::class);

        $definitions = $provider->definitions($context);
        $this->assertCount(1, $definitions);
        $this->assertSame('personal.finance.summary.read', $definitions[0]['key']);
        $this->assertSame('read', $definitions[0]['operation']);
        $this->assertFalse($definitions[0]['requires_approval']);

        $result = $provider->preview('personal.finance.summary.read', [], $context);

        $usd = collect($result['summary_by_currency'])->firstWhere('currency', 'USD');
        $this->assertNotNull($usd);
        $this->assertSame('125.0000', $usd['incomeTotal']);
        $this->assertSame('0.0000', $usd['expenseTotal']);
        $this->assertSame('125.0000', $usd['netTotal']);

        $categoryTotal = collect($result['category_totals_by_currency'])
            ->firstWhere('name', 'درآمد آزمایشی');
        $this->assertNotNull($categoryTotal);
        $this->assertSame('125.0000', $categoryTotal['total']);

        $this->assertSame('personal_finance', $result['module']);
        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame('disabled', $result['methodology']['cross_currency_conversion']);
        $this->assertTrue($result['methodology']['read_only']);
        $this->assertNull($currentTenant->id());

        $after = [
            'ledger_entries' => DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'ledger_lines' => DB::table('ledger_lines')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'audit_events' => DB::table('audit_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        ];

        $this->assertSame($before, $after);
    }

    public function test_personal_finance_tool_is_hidden_from_workspace_conversations_and_other_users(): void
    {
        $owner = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($owner);

        $provider = app(PersonalFinanceReadToolProvider::class);

        $this->assertSame([], $provider->definitions([
            'user' => $owner,
            'conversation_scope' => 'workspace',
        ]));

        $outsider = User::factory()->create();
        $this->assertSame([], $provider->definitions([
            'user' => $outsider,
            'conversation_scope' => 'private',
        ]));

        $this->expectException(AuthorizationException::class);
        $provider->preview('personal.finance.summary.read', [], [
            'user' => $outsider,
            'conversation_scope' => 'private',
        ]);
    }

    public function test_personal_finance_tool_rejects_business_tenant_context_inside_a_private_conversation(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        $this->assertSame([], app(PersonalFinanceReadToolProvider::class)->definitions([
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => 'private',
        ]));
    }
}

<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WorkspaceBankReconciliationSummaryReadTest extends TestCase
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

    public function test_bank_reconciliation_summary_returns_only_aggregate_counts_and_currency_totals(): void
    {
        [$owner, $tenant, $workspace, $account] = $this->createFinancialWorkspace();

        $csv = "date,amount,currency,description,reference\n"
            .today()->subDays(2)->toDateString().",-10.00,USD,عبارت محرمانه بانک,PRIVATE-REF-1\n"
            .today()->subDay()->toDateString().",15.00,USD,شرح محرمانه دوم,PRIVATE-REF-2\n";
        $file = UploadedFile::fake()->createWithContent('bank-summary.csv', $csv);
        $imported = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            $file,
            (int) $account->getKey(),
        );
        $this->assertSame(2, $imported['imported']);

        $context = $this->trustedContext($owner, $tenant, $workspace);
        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('finance.bank.reconciliation.summary.read', $keys);

        $result = app(ToolRegistry::class)->preview('finance.bank.reconciliation.summary.read', [
            'from' => today()->subDays(3)->toDateString(),
            'to' => today()->toDateString(),
            'account_id' => $account->getKey(),
        ], $context);

        $this->assertSame(2, $result['total_transactions']);
        $this->assertSame(2, collect($result['by_status'])->sum('count'));
        $this->assertSame(2, $result['by_currency'][0]['count']);
        $this->assertSame('USD', $result['by_currency'][0]['currency']);
        $this->assertSame('25.0000', $result['by_currency'][0]['absolute_amount']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'PRIVATE-REF-1',
            'PRIVATE-REF-2',
            'عبارت محرمانه بانک',
            'شرح محرمانه دوم',
            'account_id',
            'financial_account_id',
            'matched_ledger_entry_id',
            'matched_by',
            'tenant_id',
            'workspace_id',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $encoded);
        }

        $this->assertDatabaseCount('financial_bank_transactions', 2);
    }

    public function test_bank_reconciliation_summary_rejects_non_members(): void
    {
        [, $tenant, $workspace] = $this->createFinancialWorkspace();
        $outsider = User::factory()->create();
        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview(
            'finance.bank.reconciliation.summary.read',
            [],
            $this->trustedContext($outsider, $tenant, $workspace),
        );
    }

    public function test_bank_reconciliation_summary_rejects_ranges_over_93_days(): void
    {
        [$owner, $tenant, $workspace] = $this->createFinancialWorkspace();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(ToolRegistry::class)->preview(
            'finance.bank.reconciliation.summary.read',
            [
                'from' => today()->subDays(120)->toDateString(),
                'to' => today()->toDateString(),
            ],
            $this->trustedContext($owner, $tenant, $workspace),
        );
    }

    public function test_bank_reconciliation_summary_rejects_invalid_calendar_dates(): void
    {
        [$owner, , $workspace] = $this->createFinancialWorkspace();

        $this->expectException(\\Illuminate\\Validation\\ValidationException::class);
        app(FinancialDocumentService::class)->assistantBankReconciliationSummary(
            (int) $workspace->getKey(),
            $owner,
            [
                'from' => '2026-99-99',
                'to' => today()->toDateString(),
            ],
        );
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
            ['name' => 'فضای گزارش تطبیق بانکی'],
            ['name' => 'سازمان تطبیق بانکی', 'business_type' => 'retail'],
        );
        $this->workspaceContext->set($workspace);
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه بانکی',
            'code' => 'BANK-SUMMARY',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی آزمون',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);

        return [$owner, $tenant, $workspace, $account];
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

<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Models\WorkspaceRole;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ChequeSummaryReadToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_cheque_summary_exposes_only_aggregate_status_and_due_date_buckets(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();

        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('finance.cheques.summary.read', $keys);

        $result = app(ToolRegistry::class)->preview('finance.cheques.summary.read', [], $context);

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame(0, $result['total_records']);
        $this->assertSame(0, $result['sampled_records']);
        $this->assertFalse($result['truncated']);
        $this->assertSame([], $result['by_direction']);
        $this->assertSame([], $result['by_status']);
        $this->assertSame([
            'past_due_date' => 0,
            'due_within_7_days' => 0,
            'later' => 0,
        ], $result['due_buckets']);
        $this->assertArrayNotHasKey('cheques', $result);
        $this->assertArrayNotHasKey('accounts', $result);
        $this->assertArrayNotHasKey('books', $result);
    }

    public function test_sampled_amount_totals_are_currency_separated_and_require_finance_view(): void
    {
        [$owner, $tenant, $workspace, $ownerContext] = $this->createBusinessContext();
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خلاصه مبلغ چک',
            'code' => 'CHQ-AMT',
            'is_main' => false,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب چک خلاصه',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);

        $base = [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'cheque_book_id' => null,
            'financial_account_id' => $account->getKey(),
            'payable_id' => null,
            'receivable_id' => null,
            'direction' => 'incoming',
            'bank_name' => 'PRIVATE_BANK_NAME',
            'party_name' => 'PRIVATE_PARTY_NAME',
            'exchange_rate' => null,
            'issue_date' => null,
            'status' => 'registered',
            'reference' => 'PRIVATE_REFERENCE',
            'note' => 'PRIVATE_CHEQUE_NOTE',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        foreach ([
            ['cheque_number' => 'PRIVATE-CHEQUE-USD-1', 'amount' => '100.0000', 'currency' => 'USD', 'due_date' => now()->addDays(1)->toDateString(), 'idempotency_key' => 'cheque-summary-usd-0001'],
            ['cheque_number' => 'PRIVATE-CHEQUE-USD-2', 'amount' => '50.2500', 'currency' => 'USD', 'due_date' => now()->addDays(2)->toDateString(), 'idempotency_key' => 'cheque-summary-usd-0002'],
            ['cheque_number' => 'PRIVATE-CHEQUE-EUR-1', 'amount' => '75.5000', 'currency' => 'EUR', 'due_date' => now()->addDays(3)->toDateString(), 'idempotency_key' => 'cheque-summary-eur-0001'],
        ] as $row) {
            DB::table('financial_cheques')->insert([
                ...$base,
                ...$row,
                'payload_hash' => hash('sha256', $row['idempotency_key']),
            ]);
        }

        $ownerResult = app(ToolRegistry::class)->preview(
            'finance.cheques.summary.read',
            [],
            $ownerContext,
        );
        $this->assertSame(3, $ownerResult['sampled_records']);
        $this->assertFalse($ownerResult['truncated']);
        $this->assertSame([
            [
                'currency' => 'EUR',
                'sampled_count' => 1,
                'sampled_amount_total' => '75.5000',
            ],
            [
                'currency' => 'USD',
                'sampled_count' => 2,
                'sampled_amount_total' => '150.2500',
            ],
        ], $ownerResult['sampled_amount_totals_by_currency']);

        $ownerJson = json_encode($ownerResult, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach (['PRIVATE_BANK_NAME', 'PRIVATE_PARTY_NAME', 'PRIVATE_REFERENCE', 'PRIVATE_CHEQUE_NOTE', 'PRIVATE-CHEQUE-USD-1'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $ownerJson);
        }

        $reader = User::factory()->create();
        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        WorkspaceRole::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'cheque-status-reader',
            'name' => 'مشاهده‌گر وضعیت چک',
            'permissions' => ['cheques.view'],
            'created_by' => $owner->getKey(),
        ]);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'cheque-status-reader',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $reader->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $readerContext = [...$ownerContext, 'user' => $reader];
        $readerKeys = array_column(app(ToolRegistry::class)->availableTo($readerContext), 'key');
        $this->assertContains('finance.cheques.summary.read', $readerKeys);
        $readerResult = app(ToolRegistry::class)->preview(
            'finance.cheques.summary.read',
            [],
            $readerContext,
        );
        $this->assertSame(3, $readerResult['total_records']);
        $this->assertArrayNotHasKey('sampled_amount_totals_by_currency', $readerResult);
    }

    public function test_member_without_cheque_view_permission_cannot_read_cheque_summary(): void
    {
        [, $tenant, $workspace, $context] = $this->createBusinessContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $context['user'] = $member;

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('finance.cheques.summary.read', [], $context);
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
            ['name' => 'فضای کاری چک‌ها', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان چک‌ها', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
                'request_id' => 'cheque-summary-read-test',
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

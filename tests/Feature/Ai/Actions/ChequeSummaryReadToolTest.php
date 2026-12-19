<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Models\WorkspaceRole;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\ChequeManagementService;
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
            'permissions' => ['finance.view', 'cheques.view'],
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
        ], $readerResult['sampled_amount_totals_by_currency']);
    }

    public function test_cheque_aging_summary_reuses_branch_scoped_service_and_gates_all_amount_fields(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        [$owner, $tenant, $workspace, $ownerContext] = $this->createBusinessContext();
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه گزارش سررسید',
            'code' => 'CHQ-AGE',
            'is_main' => false,
        ]);
        $usdAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب دلاری گزارش چک',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);
        $eurAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب یورویی گزارش چک',
            'type' => 'bank',
            'currency' => 'EUR',
            'branch_id' => $branch->getKey(),
        ]);

        $base = [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'cheque_book_id' => null,
            'payable_id' => null,
            'receivable_id' => null,
            'direction' => 'incoming',
            'bank_name' => 'PRIVATE_AGING_BANK',
            'party_name' => 'PRIVATE_AGING_PARTY',
            'exchange_rate' => null,
            'issue_date' => null,
            'reference' => 'PRIVATE_AGING_REFERENCE',
            'note' => 'PRIVATE_AGING_NOTE',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        foreach ([
            ['cheque_number' => 'PRIVATE-AGING-USD-1', 'financial_account_id' => $usdAccount->getKey(), 'amount' => '100.0000', 'currency' => 'USD', 'due_date' => now()->addDays(3)->toDateString(), 'status' => 'registered', 'idempotency_key' => 'cheque-aging-usd-0001'],
            ['cheque_number' => 'PRIVATE-AGING-USD-2', 'financial_account_id' => $usdAccount->getKey(), 'amount' => '50.0000', 'currency' => 'USD', 'due_date' => now()->addDays(4)->toDateString(), 'status' => 'deposited', 'idempotency_key' => 'cheque-aging-usd-0002'],
            ['cheque_number' => 'PRIVATE-AGING-EUR-1', 'financial_account_id' => $eurAccount->getKey(), 'amount' => '75.5000', 'currency' => 'EUR', 'due_date' => now()->addDays(20)->toDateString(), 'status' => 'issued', 'idempotency_key' => 'cheque-aging-eur-0001'],
            ['cheque_number' => 'PRIVATE-AGING-CLEARED', 'financial_account_id' => $usdAccount->getKey(), 'amount' => '999.0000', 'currency' => 'USD', 'due_date' => now()->addDays(1)->toDateString(), 'status' => 'cleared', 'idempotency_key' => 'cheque-aging-cleared-0001'],
        ] as $row) {
            DB::table('financial_cheques')->insert([
                ...$base,
                ...$row,
                'payload_hash' => hash('sha256', $row['idempotency_key']),
            ]);
        }

        $keys = array_column(app(ToolRegistry::class)->availableTo($ownerContext), 'key');
        $this->assertContains('finance.cheques.aging.summary.read', $keys);
        $ownerResult = app(ToolRegistry::class)->preview(
            'finance.cheques.aging.summary.read',
            [],
            $ownerContext,
        );

        $this->assertSame($workspace->name, $ownerResult['workspace_name']);
        $this->assertTrue($ownerResult['financial_details_available']);
        $this->assertFalse($ownerResult['bucket_rows_truncated']);
        $this->assertCount(3, $ownerResult['buckets']);
        $this->assertSame(2, $ownerResult['weighted_maturities_total']);
        $usdWeighted = collect($ownerResult['weighted_maturities'])->firstWhere('currency', 'USD');
        $eurWeighted = collect($ownerResult['weighted_maturities'])->firstWhere('currency', 'EUR');
        $this->assertNotNull($usdWeighted);
        $this->assertNotNull($eurWeighted);
        $this->assertSame(2, $usdWeighted['count']);
        $this->assertSame('150.0000', $usdWeighted['amount_total']);
        $this->assertSame(3, $usdWeighted['weighted_day_offset']);
        $this->assertSame(1, $eurWeighted['count']);
        $this->assertSame('75.5000', $eurWeighted['amount_total']);
        $this->assertSame(20, $eurWeighted['weighted_day_offset']);

        $ownerJson = json_encode($ownerResult, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach (['PRIVATE_AGING_BANK', 'PRIVATE_AGING_PARTY', 'PRIVATE_AGING_REFERENCE', 'PRIVATE_AGING_NOTE', 'PRIVATE-AGING-USD-1'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $ownerJson);
        }

        $reader = User::factory()->create();
        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        WorkspaceRole::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'cheque-aging-reader',
            'name' => 'مشاهده‌گر سررسید چک',
            'permissions' => ['finance.view', 'cheques.view'],
            'created_by' => $owner->getKey(),
        ]);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'cheque-aging-reader',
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
        $readerResult = app(ToolRegistry::class)->preview(
            'finance.cheques.aging.summary.read',
            [],
            $readerContext,
        );

        $this->assertTrue($readerResult['financial_details_available']);
        $this->assertNotEmpty($readerResult['weighted_maturities']);
        $this->assertSame(['EUR', 'USD'], collect($readerResult['weighted_maturities'])->pluck('currency')->sort()->values()->all());
        foreach ($readerResult['buckets'] as $bucket) {
            $this->assertArrayHasKey('amount_total', $bucket);
        }
        $this->assertFalse($readerResult['bucket_rows_truncated']);
    }

    public function test_reminder_summary_is_branch_scoped_and_never_returns_reminder_or_inbox_content(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        [$owner, $tenant, $workspace, $ownerContext] = $this->createBusinessContext();
        $branchA = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز یادآوری',
            'code' => 'CHQ-RM-A',
            'is_main' => false,
        ]);
        $branchB = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خارج از دسترس یادآوری',
            'code' => 'CHQ-RM-B',
            'is_main' => false,
        ]);
        $accountA = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب یادآوری مجاز',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branchA->getKey(),
        ]);
        $accountB = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب یادآوری شعبه دیگر',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branchB->getKey(),
        ]);

        $base = [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'cheque_book_id' => null,
            'payable_id' => null,
            'receivable_id' => null,
            'direction' => 'incoming',
            'bank_name' => 'PRIVATE_REMINDER_BANK',
            'party_name' => 'PRIVATE_REMINDER_PARTY',
            'amount' => '20.0000',
            'currency' => 'USD',
            'exchange_rate' => null,
            'issue_date' => null,
            'status' => 'registered',
            'reference' => 'PRIVATE_REMINDER_REFERENCE',
            'note' => 'PRIVATE_CHEQUE_NOTE',
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
        $chequeIds = [];
        foreach ([
            ['branch_id' => $branchA->getKey(), 'financial_account_id' => $accountA->getKey(), 'cheque_number' => 'PRIVATE-REMINDER-A', 'idempotency_key' => 'cheque-reminder-branch-a'],
            ['branch_id' => $branchB->getKey(), 'financial_account_id' => $accountB->getKey(), 'cheque_number' => 'PRIVATE-REMINDER-B', 'idempotency_key' => 'cheque-reminder-branch-b'],
        ] as $row) {
            DB::table('financial_cheques')->insert([
                ...$base,
                ...$row,
                'due_date' => now()->addDays(5)->toDateString(),
                'payload_hash' => hash('sha256', $row['idempotency_key']),
            ]);
            $chequeIds[$row['branch_id']] = (int) DB::table('financial_cheques')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $row['idempotency_key'])
                ->value('id');
        }

        $chequeService = app(ChequeManagementService::class);
        $chequeService->createReminder(
            (int) $workspace->getKey(),
            $chequeIds[$branchA->getKey()],
            $owner,
            now()->addDay()->toDateString(),
            'PRIVATE_REMINDER_NOTE_A',
        );
        $chequeService->createReminder(
            (int) $workspace->getKey(),
            $chequeIds[$branchB->getKey()],
            $owner,
            now()->addDays(10)->toDateString(),
            'PRIVATE_REMINDER_NOTE_B',
        );

        $reader = User::factory()->create();
        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        WorkspaceRole::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'cheque-reminder-reader',
            'name' => 'مشاهده‌گر یادآوری شعبه',
            'permissions' => ['finance.view', 'cheques.view'],
            'created_by' => $owner->getKey(),
        ]);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'cheque-reminder-reader',
            'status' => 'active',
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branchA->getKey(),
            'user_id' => $reader->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $readerContext = [...$ownerContext, 'user' => $reader];
        $keys = array_column(app(ToolRegistry::class)->availableTo($readerContext), 'key');
        $this->assertContains('finance.cheques.reminders.summary.read', $keys);
        $result = app(ToolRegistry::class)->preview(
            'finance.cheques.reminders.summary.read',
            [],
            $readerContext,
        );

        $this->assertSame(1, $result['sampled_reminders']);
        $this->assertFalse($result['reminders_truncated']);
        $this->assertSame([['status' => 'pending', 'count' => 1]], $result['by_status']);
        $this->assertSame([
            'past_due' => 0,
            'today' => 0,
            'next_7_days' => 1,
            'later' => 0,
        ], $result['due_buckets']);
        $this->assertSame(0, $result['inbox_sampled']);
        $this->assertSame(0, $result['unread_inbox_sampled']);

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'PRIVATE_REMINDER_BANK',
            'PRIVATE_REMINDER_PARTY',
            'PRIVATE_REMINDER_REFERENCE',
            'PRIVATE_CHEQUE_NOTE',
            'PRIVATE_REMINDER_NOTE_A',
            'PRIVATE_REMINDER_NOTE_B',
            'PRIVATE-REMINDER-A',
            'PRIVATE-REMINDER-B',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $encoded);
        }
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

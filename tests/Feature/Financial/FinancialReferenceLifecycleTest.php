<?php

namespace Tests\Feature\Financial;

use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateCostCenter;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FinancialReferenceLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_deactivation_preserves_history_and_blocks_new_transactions(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد خدمات',
        );

        $original = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('income', $account, $category, $branch),
        );

        $this->actingAs($owner)
            ->patch(route('workspaces.financial-categories.status', [$workspace, $category]), [
                'is_active' => false,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        app(CurrentTenant::class)->set($tenant);

        $this->assertDatabaseHas('financial_categories', [
            'id' => $category->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'ledger_entry_id' => $original->id,
            'category_id' => $category->id,
        ]);

        try {
            app(RecordFinancialTransaction::class)->execute(
                $workspace,
                $owner,
                $this->transactionData('income', $account, $category, $branch),
            );

            $this->fail('An inactive category must not be used for new transactions.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('category_id', $exception->errors());
        }

        $this->assertDatabaseCount('ledger_entries', 1);

        $this->patch(route('workspaces.financial-categories.status', [$workspace, $category]), [
            'is_active' => true,
        ])->assertRedirect();

        app(CurrentTenant::class)->set($tenant);
        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            $this->transactionData('income', $account, $category, $branch),
        );

        $this->assertDatabaseCount('ledger_entries', 2);
    }

    public function test_cost_center_deactivation_preserves_history_and_blocks_new_usage(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createFinancialWorkspace();
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'expense',
            'هزینه جاری',
        );
        $center = app(CreateCostCenter::class)->execute(
            $workspace,
            $owner,
            'OPS-10',
            'عملیات',
            $branch->id,
        );

        $original = app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                ...$this->transactionData('expense', $account, $category, $branch),
                'cost_center_id' => $center->id,
            ],
        );

        $this->actingAs($owner)
            ->patch(route('workspaces.cost-centers.status', [$workspace, $center]), [
                'is_active' => false,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        app(CurrentTenant::class)->set($tenant);

        $this->assertDatabaseHas('cost_centers', [
            'id' => $center->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('ledger_lines', [
            'ledger_entry_id' => $original->id,
            'cost_center_id' => $center->id,
        ]);

        try {
            app(RecordFinancialTransaction::class)->execute(
                $workspace,
                $owner,
                [
                    ...$this->transactionData('expense', $account, $category, $branch),
                    'cost_center_id' => $center->id,
                ],
            );

            $this->fail('An inactive cost center must not be used in new transactions.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cost_center_id', $exception->errors());
        }

        $this->assertDatabaseCount('ledger_entries', 1);
    }

    /**
     * @return array{0: User, 1: \App\Models\Tenant, 2: Workspace, 3: \App\Models\Branch, 4: FinancialAccount}
     */
    private function createFinancialWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->id,
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای مرجع مالی'],
            [
                'name' => 'سازمان مرجع',
                'business_type' => 'retail',
                'currency' => 'USD',
            ],
        );

        $branch = app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'شعبه اصلی',
                'code' => 'REF',
                'is_main' => true,
            ],
        );

        $account = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'صندوق اصلی',
                'type' => 'cash',
                'currency' => 'USD',
                'branch_id' => $branch->id,
            ],
        );

        return [$owner, $tenant, $workspace, $branch, $account];
    }

    private function transactionData(
        string $type,
        FinancialAccount $account,
        FinancialCategory $category,
        \App\Models\Branch $branch,
    ): array {
        return [
            'type' => $type,
            'amount' => '35.0000',
            'currency' => $account->currency,
            'financial_account_id' => $account->id,
            'destination_account_id' => null,
            'category_id' => $category->id,
            'cost_center_id' => null,
            'branch_id' => $branch->id,
            'description' => 'آزمون چرخه عمر مرجع',
            'idempotency_key' => bin2hex(random_bytes(16)),
            'occurred_at' => now()->toDateTimeString(),
        ];
    }
}

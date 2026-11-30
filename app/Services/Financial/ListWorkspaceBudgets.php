<?php

namespace App\Services\Financial;

use App\Models\FinancialBudget;
use App\Models\Workspace;
use App\Models\User;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

class ListWorkspaceBudgets
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
    ) {
    }

    public function execute(Workspace $workspace, User $actor): array
    {
        $tenant = $this->currentTenant->require();
        $this->authorization->assertCanManage($workspace, $tenant, $actor);

        $actualAmount = DB::table('ledger_lines as lines')
            ->join('ledger_entries as entries', function ($join): void {
                $join->on('entries.tenant_id', '=', 'lines.tenant_id')
                    ->on('entries.workspace_id', '=', 'lines.workspace_id')
                    ->on('entries.id', '=', 'lines.ledger_entry_id');
            })
            ->join('financial_categories as categories', function ($join): void {
                $join->on('categories.tenant_id', '=', 'lines.tenant_id')
                    ->on('categories.workspace_id', '=', 'lines.workspace_id')
                    ->on('categories.id', '=', 'lines.category_id');
            })
            ->leftJoin('ledger_entries as original', function ($join): void {
                $join->on('original.tenant_id', '=', 'entries.tenant_id')
                    ->on('original.workspace_id', '=', 'entries.workspace_id')
                    ->on('original.id', '=', 'entries.reversal_of_id');
            })
            ->selectRaw("
                COALESCE(
                    SUM(
                        CASE
                            WHEN entries.type = 'expense' AND lines.side = 'debit' THEN lines.amount
                            WHEN entries.type = 'reversal'
                                AND original.type = 'expense'
                                AND lines.side = 'credit' THEN -lines.amount
                            ELSE 0
                        END
                    ),
                    0
                )
            ")
            ->whereColumn('lines.tenant_id', 'financial_budgets.tenant_id')
            ->whereColumn('lines.workspace_id', 'financial_budgets.workspace_id')
            ->whereColumn('lines.category_id', 'financial_budgets.category_id')
            ->whereColumn('entries.currency', 'financial_budgets.currency')
            ->whereColumn('entries.tenant_id', 'financial_budgets.tenant_id')
            ->whereColumn('entries.workspace_id', 'financial_budgets.workspace_id')
            ->where('categories.type', 'expense')
            ->whereIn('entries.type', ['expense', 'reversal'])
            ->whereRaw('DATE(entries.occurred_at) BETWEEN financial_budgets.starts_on AND financial_budgets.ends_on')
            ->whereRaw('(financial_budgets.branch_id IS NULL OR entries.branch_id = financial_budgets.branch_id)');

        return FinancialBudget::query()
            ->with(['category:id,name', 'branch:id,name'])
            ->where('workspace_id', $workspace->getKey())
            ->orderBy('starts_on')
            ->orderBy('name')
            ->addSelect(['actual_amount' => $actualAmount])
            ->get()
            ->map(fn (FinancialBudget $budget): array => [
                'id' => $budget->getKey(),
                'name' => $budget->name,
                'categoryName' => $budget->category->name,
                'branchName' => $budget->branch?->name,
                'targetAmount' => $budget->target_amount,
                'actualAmount' => (string) $budget->getAttribute('actual_amount'),
                'currency' => $budget->currency,
                'startsOn' => $budget->starts_on->toDateString(),
                'endsOn' => $budget->ends_on->toDateString(),
                'isActive' => $budget->is_active,
            ])
            ->values()
            ->all();
    }
}

<?php

namespace App\Services\Financial;

use App\Models\FinancialBudget;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\DecimalAmount;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ListWorkspaceBudgets
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
    ) {}

    public function execute(Workspace $workspace, User $actor): array
    {
        $tenant = $this->currentTenant->require();
        $this->authorization->assertCanView($workspace, $tenant, $actor);
        $branchScope = $this->authorization->branchScope($workspace, $tenant, $actor);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['timezone']);
        $timezone = $organization?->timezone ?: (string) config('app.timezone', 'UTC');

        $budgets = FinancialBudget::query()
            ->with(['category:id,name', 'branch:id,name'])
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
            ->orderBy('starts_on')
            ->orderBy('name')
            ->get();

        $actualAmounts = [];

        foreach ($budgets->chunk(50) as $budgetChunk) {
            $unionQuery = null;

            foreach ($budgetChunk as $budget) {
                $startsAtUtc = CarbonImmutable::parse(
                    $budget->starts_on->toDateString(),
                    $timezone,
                )->startOfDay()->utc()->toDateTimeString();

                $endsAtUtc = CarbonImmutable::parse(
                    $budget->ends_on->toDateString(),
                    $timezone,
                )->addDay()->startOfDay()->utc()->toDateTimeString();

                $actualQuery = DB::table('ledger_lines as lines')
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
                    ->selectRaw('? as budget_id', [(int) $budget->getKey()])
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
                        ) AS actual_amount
                    ")
                    ->where('lines.tenant_id', $tenant->getKey())
                    ->where('lines.workspace_id', $workspace->getKey())
                    ->where('lines.category_id', $budget->category_id)
                    ->where('entries.currency', $budget->currency)
                    ->where('entries.occurred_at', '>=', $startsAtUtc)
                    ->where('entries.occurred_at', '<', $endsAtUtc)
                    ->where('categories.type', 'expense')
                    ->whereIn('entries.type', ['expense', 'reversal']);

                if ($budget->branch_id !== null) {
                    $actualQuery->where('entries.branch_id', $budget->branch_id);
                }

                $unionQuery = $unionQuery === null
                    ? $actualQuery
                    : $unionQuery->unionAll($actualQuery);
            }

            if ($unionQuery !== null) {
                foreach ($unionQuery->get() as $row) {
                    $actualAmounts[(int) $row->budget_id] = (string) $row->actual_amount;
                }
            }
        }

        return $budgets
            ->map(fn (FinancialBudget $budget): array => [
                'id' => $budget->getKey(),
                'name' => $budget->name,
                'categoryName' => $budget->category->name,
                'branchName' => $budget->branch?->name,
                'targetAmount' => $budget->target_amount,
                'actualAmount' => DecimalAmount::format(
                    $actualAmounts[$budget->getKey()] ?? '0.0000',
                ),
                'currency' => $budget->currency,
                'startsOn' => $budget->starts_on->toDateString(),
                'endsOn' => $budget->ends_on->toDateString(),
                'isActive' => $budget->is_active,
            ])
            ->values()
            ->all();
    }
}

<?php

namespace App\Http\Controllers\PersonalFinance;

use App\Http\Controllers\Controller;
use App\Models\LedgerEntry;
use App\Services\Financial\BuildFinancialReport;
use App\Services\Financial\ListWorkspaceBudgets;
use App\Services\Financial\PersonalFinanceWorkspaceScope;
use App\Support\Calendar\PersianCalendar;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ShowPersonalFinanceDashboardController extends Controller
{
    public function __invoke(
        Request $request,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
        BuildFinancialReport $buildReport,
        ListWorkspaceBudgets $listBudgets,
        PersonalFinanceWorkspaceScope $workspaceScope,
        PersianCalendar $persianCalendar,
    ): Response {
        $tenant = $currentTenant->require();
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        $authorization->assertCanManage($workspace, $tenant, $request->user());
        $scope = $workspaceScope->resolve($tenant, $request->user());

        $timezone = $workspace->organization?->timezone ?: (string) config('app.timezone', 'UTC');
        $today = now($timezone);
        $currentMonth = $persianCalendar->monthBounds(
            CarbonImmutable::instance($today),
            $timezone,
        );
        $period = [
            'from' => $currentMonth['start']->toDateString(),
            'to' => $today->toDateString(),
        ];

        $report = $buildReport->execute($workspace, $request->user(), $period);

        $balances = DB::table('ledger_lines as lines')
            ->join('financial_accounts as accounts', function (JoinClause $join): void {
                $join->on('accounts.tenant_id', '=', 'lines.tenant_id')
                    ->on('accounts.workspace_id', '=', 'lines.workspace_id')
                    ->on('accounts.id', '=', 'lines.financial_account_id');
            })
            ->where('lines.tenant_id', $tenant->getKey())
            ->whereIn('lines.workspace_id', $scope['workspaceIds'])
            ->whereNotNull('lines.financial_account_id')
            ->selectRaw('COALESCE(accounts.shared_account_id, accounts.id) AS logical_account_id')
            ->selectRaw("SUM(CASE WHEN lines.side = 'debit' THEN lines.amount ELSE -lines.amount END) AS balance")
            ->groupByRaw('COALESCE(accounts.shared_account_id, accounts.id)')
            ->pluck('balance', 'logical_account_id');

        $accountRows = DB::table('financial_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->whereIn('workspace_id', $scope['workspaceIds'])
            ->orderBy('name')
            ->get([
                'id',
                'workspace_id',
                'shared_account_id',
                'name',
                'type',
                'currency',
                'is_active',
            ]);

        $accounts = $accountRows
            ->groupBy(static fn (object $account): int => (int) ($account->shared_account_id ?? $account->id))
            ->map(function ($group, int|string $logicalId) use ($balances, $scope, $workspace): array {
                $root = $group->first(
                    static fn (object $account): bool => (int) $account->id === (int) $logicalId,
                ) ?? $group->first();
                $sourceWorkspaces = $group
                    ->pluck('workspace_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->map(fn (int $id): string => $scope['nameById'][$id] ?? 'فضای کاری')
                    ->all();

                return [
                    'id' => (int) $logicalId,
                    'name' => (string) $root->name,
                    'type' => (string) $root->type,
                    'currency' => (string) $root->currency,
                    'isActive' => (bool) $root->is_active,
                    'balance' => (string) ($balances->get((int) $logicalId) ?? '0.0000'),
                    'isShared' => $group->count() > 1 || (int) $root->workspace_id !== (int) $workspace->getKey(),
                    'sourceWorkspaces' => $sourceWorkspaces,
                ];
            })
            ->sortBy('name')
            ->values();

        $recentTransactions = LedgerEntry::query()
            ->with([
                'workspace:id,name',
                'lines.financialAccount:id,name',
                'lines.category:id,name',
            ])
            ->whereIn('workspace_id', $scope['workspaceIds'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn (LedgerEntry $entry): array => [
                'id' => $entry->getKey(),
                'type' => $entry->type,
                'amount' => $entry->amount,
                'currency' => $entry->currency,
                'description' => $entry->description,
                'occurredAt' => $entry->occurred_at->toIso8601String(),
                'categoryName' => $entry->lines->firstWhere('category_id', '!=', null)?->category?->name,
                'accountName' => $entry->lines->firstWhere('financial_account_id', '!=', null)?->financialAccount?->name,
                'workspaceName' => $entry->workspace?->name,
            ])
            ->values();

        $budgets = collect($listBudgets->execute($workspace, $request->user()))
            ->where('isActive', true)
            ->take(4)
            ->values();

        return Inertia::render('verticals/personal-finance/index', [
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
            ],
            'includedWorkspaces' => $scope['workspaces'],
            'period' => $period,
            'summary' => $report['summary'],
            'accounts' => $accounts,
            'recentTransactions' => $recentTransactions,
            'budgets' => $budgets,
        ]);
    }
}

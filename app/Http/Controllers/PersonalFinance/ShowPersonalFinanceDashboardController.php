<?php

namespace App\Http\Controllers\PersonalFinance;

use App\Http\Controllers\Controller;
use App\Models\FinancialAccount;
use App\Models\LedgerEntry;
use App\Models\Workspace;
use App\Services\Financial\BuildFinancialReport;
use App\Services\Financial\ListWorkspaceBudgets;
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
        PersianCalendar $persianCalendar,
    ): Response {
        $tenant = $currentTenant->require();
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        $authorization->assertCanManage($workspace, $tenant, $request->user());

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
            ->where('lines.workspace_id', $workspace->getKey())
            ->whereNotNull('lines.financial_account_id')
            ->select('accounts.id')
            ->selectRaw("SUM(CASE WHEN lines.side = 'debit' THEN lines.amount ELSE -lines.amount END) AS balance")
            ->groupBy('accounts.id')
            ->pluck('balance', 'accounts.id');

        $accounts = FinancialAccount::query()
            ->where('workspace_id', $workspace->getKey())
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'currency', 'is_active'])
            ->map(fn (FinancialAccount $account): array => [
                'id' => $account->getKey(),
                'name' => $account->name,
                'type' => $account->type,
                'currency' => $account->currency,
                'isActive' => $account->is_active,
                'balance' => (string) ($balances->get($account->getKey()) ?? '0.0000'),
            ])
            ->values();

        $recentTransactions = LedgerEntry::query()
            ->with([
                'lines.financialAccount:id,name',
                'lines.category:id,name',
            ])
            ->where('workspace_id', $workspace->getKey())
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(6)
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
            'period' => $period,
            'summary' => $report['summary'],
            'accounts' => $accounts,
            'recentTransactions' => $recentTransactions,
            'budgets' => $budgets,
        ]);
    }
}

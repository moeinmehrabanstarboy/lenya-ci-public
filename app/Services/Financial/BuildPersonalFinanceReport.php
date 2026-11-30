<?php

namespace App\Services\Financial;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use LogicException;

class BuildPersonalFinanceReport
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
    ) {
    }

    public function execute(Workspace $workspace, User $actor, array $filters = []): array
    {
        $tenant = $this->currentTenant->require();
        $this->authorization->assertCanManage($workspace, $tenant, $actor);

        $monthExpression = match (DB::connection()->getDriverName()) {
            'mysql', 'mariadb' => "DATE_FORMAT(entries.occurred_at, '%Y-%m')",
            'sqlite' => "strftime('%Y-%m', entries.occurred_at)",
            default => throw new LogicException('Unsupported database driver for personal finance reports.'),
        };

        $query = DB::table('ledger_entries as entries')
            ->leftJoin('ledger_entries as original', function ($join): void {
                $join->on('original.tenant_id', '=', 'entries.tenant_id')
                    ->on('original.workspace_id', '=', 'entries.workspace_id')
                    ->on('original.id', '=', 'entries.reversal_of_id');
            })
            ->where('entries.tenant_id', $tenant->getKey())
            ->where('entries.workspace_id', $workspace->getKey())
            ->whereIn('entries.type', ['income', 'expense', 'reversal']);

        if (! empty($filters['from'])) {
            $query->whereDate('entries.occurred_at', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('entries.occurred_at', '<=', $filters['to']);
        }

        return [
            'monthly' => $query
                ->selectRaw($monthExpression.' AS period')
                ->addSelect('entries.currency')
                ->selectRaw("
                    SUM(
                        CASE
                            WHEN entries.type = 'income' THEN entries.amount
                            WHEN entries.type = 'reversal' AND original.type = 'income' THEN -entries.amount
                            ELSE 0
                        END
                    ) AS income_total
                ")
                ->selectRaw("
                    SUM(
                        CASE
                            WHEN entries.type = 'expense' THEN entries.amount
                            WHEN entries.type = 'reversal' AND original.type = 'expense' THEN -entries.amount
                            ELSE 0
                        END
                    ) AS expense_total
                ")
                ->selectRaw("
                    SUM(
                        CASE
                            WHEN entries.type = 'income' THEN entries.amount
                            WHEN entries.type = 'reversal' AND original.type = 'income' THEN -entries.amount
                            WHEN entries.type = 'expense' THEN -entries.amount
                            WHEN entries.type = 'reversal' AND original.type = 'expense' THEN entries.amount
                            ELSE 0
                        END
                    ) AS net_total
                ")
                ->groupBy('entries.currency')
                ->groupByRaw($monthExpression)
                ->orderBy('period')
                ->orderBy('entries.currency')
                ->get()
                ->map(fn ($row): array => [
                    'period' => $row->period,
                    'currency' => $row->currency,
                    'incomeTotal' => (string) $row->income_total,
                    'expenseTotal' => (string) $row->expense_total,
                    'netTotal' => (string) $row->net_total,
                ])
                ->values()
                ->all(),
        ];
    }
}

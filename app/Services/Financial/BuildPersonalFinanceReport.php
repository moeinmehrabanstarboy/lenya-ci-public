<?php

namespace App\Services\Financial;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Calendar\LocaleCalendar;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class BuildPersonalFinanceReport
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly PersonalFinanceWorkspaceScope $workspaceScope,
        private readonly LocaleCalendar $localeCalendar,
    ) {
    }

    public function execute(Workspace $workspace, User $actor, array $filters = []): array
    {
        $tenant = $this->currentTenant->require();
        $this->authorization->assertCanManage($workspace, $tenant, $actor);
        $workspaceIds = $workspace->isPersonal()
            ? $this->workspaceScope->resolve($tenant, $actor)['workspaceIds']
            : [(int) $workspace->getKey()];

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['timezone']);
        $timezone = $organization?->timezone ?: (string) config('app.timezone', 'UTC');

        $currentMonth = $this->localeCalendar->monthBounds(
            CarbonImmutable::now($timezone),
            $timezone,
            app()->getLocale(),
        );
        $fromLocal = CarbonImmutable::parse(
            $filters['from'] ?? $currentMonth['start']->toDateString(),
            $timezone,
        )->startOfDay();
        $toExclusiveLocal = CarbonImmutable::parse(
            $filters['to'] ?? now($timezone)->toDateString(),
            $timezone,
        )->addDay()->startOfDay();

        if ($fromLocal->greaterThanOrEqualTo($toExclusiveLocal)) {
            return ['monthly' => []];
        }

        $monthly = [];
        $monthQueries = [];

        $flushMonthQueries = static function () use (&$monthQueries, &$monthly): void {
            if ($monthQueries === []) {
                return;
            }

            $unionQuery = array_shift($monthQueries);

            foreach ($monthQueries as $query) {
                $unionQuery->unionAll($query);
            }

            foreach ($unionQuery->get() as $row) {
                $monthly[] = [
                    'period' => $row->period,
                    'currency' => $row->currency,
                    'incomeTotal' => (string) $row->income_total,
                    'expenseTotal' => (string) $row->expense_total,
                    'netTotal' => (string) $row->net_total,
                ];
            }

            $monthQueries = [];
        };

        for ($cursor = $fromLocal; $cursor->lessThan($toExclusiveLocal);) {
            $monthBounds = $this->localeCalendar->monthBounds($cursor, $timezone, app()->getLocale());
            $monthStart = $monthBounds['start'];
            $monthEnd = $monthBounds['end'];
            $periodStart = $monthStart->greaterThan($fromLocal)
                ? $monthStart
                : $fromLocal;
            $periodEnd = $monthEnd->lessThan($toExclusiveLocal)
                ? $monthEnd
                : $toExclusiveLocal;

            $periodStartUtc = $periodStart->utc()->toDateTimeString();
            $periodEndUtc = $periodEnd->utc()->toDateTimeString();
            $period = $monthBounds['period'];

            $monthQueries[] = DB::table('ledger_entries as entries')
                ->leftJoin('ledger_entries as original', function ($join): void {
                    $join->on('original.tenant_id', '=', 'entries.tenant_id')
                        ->on('original.workspace_id', '=', 'entries.workspace_id')
                        ->on('original.id', '=', 'entries.reversal_of_id');
                })
                ->where('entries.tenant_id', $tenant->getKey())
                ->whereIn('entries.workspace_id', $workspaceIds)
                ->whereIn('entries.type', ['income', 'expense', 'reversal'])
                ->where('entries.occurred_at', '>=', $periodStartUtc)
                ->where('entries.occurred_at', '<', $periodEndUtc)
                ->selectRaw('? AS period', [$period])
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
                ->groupBy('entries.currency');

            if (count($monthQueries) === 50) {
                $flushMonthQueries();
            }

            $cursor = $monthEnd;
        }

        $flushMonthQueries();

        usort($monthly, static fn (array $left, array $right): int =>
            [$left['period'], $left['currency']] <=> [$right['period'], $right['currency']]
        );

        return ['monthly' => $monthly];
    }
}

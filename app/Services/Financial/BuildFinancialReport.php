<?php

namespace App\Services\Financial;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class BuildFinancialReport
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly PersonalFinanceWorkspaceScope $workspaceScope,
    ) {}

    public function execute(Workspace $workspace, User $actor, array $filters = []): array
    {
        $tenant = $this->currentTenant->require();
        $this->authorization->assertCanView($workspace, $tenant, $actor, 'reports.view');
        $workspaceIds = $workspace->isPersonal()
            ? $this->workspaceScope->resolve($tenant, $actor)['workspaceIds']
            : [(int) $workspace->getKey()];
        $branchScope = $workspace->isPersonal()
            ? null
            : $this->authorization->branchScope($workspace, $tenant, $actor);

        if (isset($filters['branch_id'])
            && $branchScope !== null
            && ! in_array((int) $filters['branch_id'], $branchScope, true)) {
            throw new AuthorizationException('You are not authorized to view financial information for this branch.');
        }

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['timezone']);
        $timezone = $organization?->timezone ?: (string) config('app.timezone', 'UTC');
        $fromUtc = ! empty($filters['from'])
            ? CarbonImmutable::parse($filters['from'], $timezone)->startOfDay()->utc()->toDateTimeString()
            : null;
        $toExclusiveUtc = ! empty($filters['to'])
            ? CarbonImmutable::parse($filters['to'], $timezone)->addDay()->startOfDay()->utc()->toDateTimeString()
            : null;

        $applyFilters = static function ($query) use ($filters, $fromUtc, $toExclusiveUtc, $branchScope): void {
            if ($branchScope !== null) {
                if ($branchScope === []) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('entries.branch_id', $branchScope);
                }
            }

            if ($fromUtc !== null) {
                $query->where('entries.occurred_at', '>=', $fromUtc);
            }

            if ($toExclusiveUtc !== null) {
                $query->where('entries.occurred_at', '<', $toExclusiveUtc);
            }

            if (! empty($filters['branch_id'])) {
                $query->where('entries.branch_id', (int) $filters['branch_id']);
            }
        };

        $summaryQuery = DB::table('ledger_entries as entries')
            ->leftJoin('ledger_entries as original', function ($join): void {
                $join->on('original.tenant_id', '=', 'entries.tenant_id')
                    ->on('original.workspace_id', '=', 'entries.workspace_id')
                    ->on('original.id', '=', 'entries.reversal_of_id');
            })
            ->where('entries.tenant_id', $tenant->getKey())
            ->whereIn('entries.workspace_id', $workspaceIds);

        $applyFilters($summaryQuery);

        // Fold raw DECIMAL strings in PHP instead of relying on driver-specific
        // aggregate coercion (notably SQLite's numeric SUM behavior).
        $summaryRows = $summaryQuery
            ->select([
                'entries.currency',
                'entries.type',
                'entries.amount',
                'original.type as original_type',
            ])
            ->orderBy('entries.currency')
            ->orderBy('entries.id')
            ->get();

        $summaryByCurrency = [];
        foreach ($summaryRows as $row) {
            $currency = (string) $row->currency;
            $summaryByCurrency[$currency] ??= [
                'currency' => $currency,
                'incomeTotal' => '0.0000',
                'expenseTotal' => '0.0000',
                'netTotal' => '0.0000',
            ];

            $amount = (string) $row->amount;
            if ($row->type === 'income' || ($row->type === 'reversal' && $row->original_type === 'income')) {
                $summaryByCurrency[$currency]['incomeTotal'] = $row->type === 'income'
                    ? Decimal::add($summaryByCurrency[$currency]['incomeTotal'], $amount)
                    : Decimal::subtractSigned($summaryByCurrency[$currency]['incomeTotal'], $amount);
            } elseif ($row->type === 'expense' || ($row->type === 'reversal' && $row->original_type === 'expense')) {
                $summaryByCurrency[$currency]['expenseTotal'] = $row->type === 'expense'
                    ? Decimal::add($summaryByCurrency[$currency]['expenseTotal'], $amount)
                    : Decimal::subtractSigned($summaryByCurrency[$currency]['expenseTotal'], $amount);
            }
        }

        foreach ($summaryByCurrency as $currency => $row) {
            $summaryByCurrency[$currency]['netTotal'] = Decimal::subtractSigned(
                $row['incomeTotal'],
                $row['expenseTotal'],
            );
        }

        ksort($summaryByCurrency);
        $summary = array_values($summaryByCurrency);

        // Advanced double-entry journals are stored as ledger_entries.type=journal,
        // not as legacy income/expense transactions. Aggregate their P&L lines
        // using each account's normal side; reversals naturally reduce the
        // balance because their ledger lines are posted on the opposite side.
        $journalAccountQuery = DB::table('ledger_lines as lines')
            ->join('ledger_entries as entries', function ($join): void {
                $join->on('entries.tenant_id', '=', 'lines.tenant_id')
                    ->on('entries.workspace_id', '=', 'lines.workspace_id')
                    ->on('entries.id', '=', 'lines.ledger_entry_id');
            })
            ->join('financial_chart_accounts as accounts', function ($join): void {
                $join->on('accounts.tenant_id', '=', 'lines.tenant_id')
                    ->on('accounts.workspace_id', '=', 'lines.workspace_id')
                    ->on('accounts.id', '=', 'lines.chart_account_id');
            })
            ->leftJoin('ledger_entries as original', function ($join): void {
                $join->on('original.tenant_id', '=', 'entries.tenant_id')
                    ->on('original.workspace_id', '=', 'entries.workspace_id')
                    ->on('original.id', '=', 'entries.reversal_of_id');
            })
            ->leftJoin('financial_legacy_ledger_fx_snapshots as entry_fx', function ($join): void {
                $join->on('entry_fx.tenant_id', '=', 'entries.tenant_id')
                    ->on('entry_fx.workspace_id', '=', 'entries.workspace_id')
                    ->on('entry_fx.ledger_entry_id', '=', 'entries.id');
            })
            ->leftJoin('financial_legacy_ledger_fx_snapshots as original_fx', function ($join): void {
                $join->on('original_fx.tenant_id', '=', 'original.tenant_id')
                    ->on('original_fx.workspace_id', '=', 'original.workspace_id')
                    ->on('original_fx.ledger_entry_id', '=', 'original.id');
            })
            ->where('entries.tenant_id', $tenant->getKey())
            ->whereIn('entries.workspace_id', $workspaceIds)
            ->whereIn('accounts.account_type', ['income', 'expense'])
            ->where(function ($query): void {
                $query->where('entries.type', 'journal')
                    ->orWhere(function ($reversal): void {
                        $reversal->where('entries.type', 'reversal')
                            ->where('original.type', 'journal');
                    });
            });

        $applyFilters($journalAccountQuery);

        $journalAccounts = $journalAccountQuery
            ->select([
                'accounts.id',
                'accounts.code',
                'accounts.name',
                'accounts.account_type as type',
                'accounts.normal_side',
                'entries.currency',
            ])
            ->selectRaw("
                SUM(
                    CASE
                        WHEN accounts.normal_side = 'credit' AND lines.side = 'credit' THEN lines.amount
                        WHEN accounts.normal_side = 'credit' AND lines.side = 'debit' THEN -lines.amount
                        WHEN accounts.normal_side = 'debit' AND lines.side = 'debit' THEN lines.amount
                        WHEN accounts.normal_side = 'debit' AND lines.side = 'credit' THEN -lines.amount
                        ELSE 0
                    END
                ) AS total
            ")
            ->groupBy(
                'accounts.id',
                'accounts.code',
                'accounts.name',
                'accounts.account_type',
                'accounts.normal_side',
                'entries.currency',
            )
            ->orderBy('accounts.account_type')
            ->orderBy('accounts.code')
            ->orderBy('entries.currency')
            ->get()
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'type' => (string) $row->type,
                'currency' => (string) $row->currency,
                'total' => Decimal::add('0.0000', (string) $row->total),
            ])
            ->values()
            ->all();

        // Consolidate legacy financial transactions only when an immutable
        // base-currency snapshot exists. Pre-migration base-currency entries
        // can be safely valued at face amount; foreign entries without a
        // historical rate are excluded and counted instead of revalued today.
        $baseCurrencyExpression = "UPPER(COALESCE(NULLIF(entries.base_currency, ''), entry_fx.base_currency, NULLIF(original.base_currency, ''), original_fx.base_currency, organizations.currency))";
        $baseAmountExpression = "CASE
            WHEN entries.base_amount IS NOT NULL THEN entries.base_amount
            WHEN entry_fx.base_amount IS NOT NULL THEN entry_fx.base_amount
            WHEN entries.type = 'reversal' AND original.base_amount IS NOT NULL THEN original.base_amount
            WHEN entries.type = 'reversal' AND original_fx.base_amount IS NOT NULL THEN original_fx.base_amount
            WHEN entries.currency = {$baseCurrencyExpression} THEN entries.amount
            ELSE 0
        END";

        $baseSummaryQuery = DB::table('ledger_entries as entries')
            ->join('organizations as organizations', function ($join): void {
                $join->on('organizations.tenant_id', '=', 'entries.tenant_id')
                    ->on('organizations.workspace_id', '=', 'entries.workspace_id');
            })
            ->leftJoin('ledger_entries as original', function ($join): void {
                $join->on('original.tenant_id', '=', 'entries.tenant_id')
                    ->on('original.workspace_id', '=', 'entries.workspace_id')
                    ->on('original.id', '=', 'entries.reversal_of_id');
            })
            ->leftJoin('financial_legacy_ledger_fx_snapshots as entry_fx', function ($join): void {
                $join->on('entry_fx.tenant_id', '=', 'entries.tenant_id')
                    ->on('entry_fx.workspace_id', '=', 'entries.workspace_id')
                    ->on('entry_fx.ledger_entry_id', '=', 'entries.id');
            })
            ->leftJoin('financial_legacy_ledger_fx_snapshots as original_fx', function ($join): void {
                $join->on('original_fx.tenant_id', '=', 'original.tenant_id')
                    ->on('original_fx.workspace_id', '=', 'original.workspace_id')
                    ->on('original_fx.ledger_entry_id', '=', 'original.id');
            })
            ->where('entries.tenant_id', $tenant->getKey())
            ->whereIn('entries.workspace_id', $workspaceIds)
            ->where(function ($query): void {
                $query->whereIn('entries.type', ['income', 'expense', 'journal'])
                    ->orWhere(function ($reversal): void {
                        $reversal->where('entries.type', 'reversal')
                            ->whereIn('original.type', ['income', 'expense', 'journal']);
                    });
            });

        $applyFilters($baseSummaryQuery);

        $baseSummaryRows = $baseSummaryQuery
            ->selectRaw("{$baseCurrencyExpression} AS base_currency")
            ->selectRaw("
                SUM(
                    CASE
                        WHEN entries.type = 'income' THEN ({$baseAmountExpression})
                        WHEN entries.type = 'reversal' AND original.type = 'income' THEN -({$baseAmountExpression})
                        ELSE 0
                    END
                ) AS income_total
            ")
            ->selectRaw("
                SUM(
                    CASE
                        WHEN entries.type = 'expense' THEN ({$baseAmountExpression})
                        WHEN entries.type = 'reversal' AND original.type = 'expense' THEN -({$baseAmountExpression})
                        ELSE 0
                    END
                ) AS expense_total
            ")
            ->selectRaw("
                SUM(
                    CASE
                        WHEN entries.currency <> {$baseCurrencyExpression}
                            AND entries.base_amount IS NULL
                            AND entry_fx.id IS NULL
                            AND (
                                entries.type <> 'reversal'
                                OR (original.base_amount IS NULL AND original_fx.id IS NULL)
                            ) THEN 1
                        ELSE 0
                    END
                ) AS missing_conversion_count
            ")
            ->selectRaw("
                SUM(
                    CASE
                        WHEN entries.base_currency IS NULL
                            AND entry_fx.id IS NULL
                            AND UPPER(entries.currency) = UPPER(organizations.currency) THEN 1
                        ELSE 0
                    END
                ) AS assumed_base_currency_count
            ")
            ->groupByRaw($baseCurrencyExpression)
            ->orderByRaw($baseCurrencyExpression)
            ->get();

        $baseSummaryByCurrency = [];
        foreach ($baseSummaryRows as $row) {
            $baseCurrency = strtoupper((string) $row->base_currency);
            if ($baseCurrency === '') {
                continue;
            }

            $baseSummaryByCurrency[$baseCurrency] = [
                'baseCurrency' => $baseCurrency,
                'incomeTotal' => Decimal::add('0.0000', (string) $row->income_total),
                'expenseTotal' => Decimal::add('0.0000', (string) $row->expense_total),
                'netTotal' => '0.0000',
                'missingConversionCount' => (int) ($row->missing_conversion_count ?? 0),
                'assumedBaseCurrencyCount' => (int) ($row->assumed_base_currency_count ?? 0),
            ];
        }

        // Advanced journal entries are restricted to the Workspace base
        // currency at posting. Their income/expense account balances already
        // use that currency and can be added without another conversion.
        foreach ($journalAccounts as $row) {
            $currency = strtoupper($row['currency']);
            $baseSummaryByCurrency[$currency] ??= [
                'baseCurrency' => $currency,
                'incomeTotal' => '0.0000',
                'expenseTotal' => '0.0000',
                'netTotal' => '0.0000',
                'missingConversionCount' => 0,
                'assumedBaseCurrencyCount' => 0,
            ];

            if ($row['type'] === 'income') {
                $baseSummaryByCurrency[$currency]['incomeTotal'] = Decimal::add(
                    $baseSummaryByCurrency[$currency]['incomeTotal'],
                    $row['total'],
                );
            } else {
                $baseSummaryByCurrency[$currency]['expenseTotal'] = Decimal::add(
                    $baseSummaryByCurrency[$currency]['expenseTotal'],
                    $row['total'],
                );
            }
        }

        foreach ($baseSummaryByCurrency as $currency => $row) {
            $baseSummaryByCurrency[$currency]['netTotal'] = Decimal::subtractSigned(
                $row['incomeTotal'],
                $row['expenseTotal'],
            );
        }

        ksort($baseSummaryByCurrency);
        $baseSummaries = array_values($baseSummaryByCurrency);

        // Keep the legacy transaction summary intact, then add only journal
        // and journal-reversal balances. This avoids counting legacy
        // income/expense entries twice while bringing advanced P&L postings in.
        $summaryByCurrency = [];
        foreach ($summary as $row) {
            $summaryByCurrency[$row['currency']] = $row;
        }

        foreach ($journalAccounts as $row) {
            $currency = $row['currency'];
            $summaryByCurrency[$currency] ??= [
                'currency' => $currency,
                'incomeTotal' => '0.0000',
                'expenseTotal' => '0.0000',
                'netTotal' => '0.0000',
            ];

            if ($row['type'] === 'income') {
                $summaryByCurrency[$currency]['incomeTotal'] = Decimal::add(
                    $summaryByCurrency[$currency]['incomeTotal'],
                    $row['total'],
                );
            } else {
                $summaryByCurrency[$currency]['expenseTotal'] = Decimal::add(
                    $summaryByCurrency[$currency]['expenseTotal'],
                    $row['total'],
                );
            }
        }

        foreach ($summaryByCurrency as $currency => $row) {
            $summaryByCurrency[$currency]['netTotal'] = Decimal::subtractSigned(
                $row['incomeTotal'],
                $row['expenseTotal'],
            );
        }

        ksort($summaryByCurrency);
        $summary = array_values($summaryByCurrency);

        $categoryQuery = DB::table('ledger_lines as lines')
            ->join('ledger_entries as entries', function ($join): void {
                $join->on('entries.tenant_id', '=', 'lines.tenant_id')
                    ->on('entries.workspace_id', '=', 'lines.workspace_id')
                    ->on('entries.id', '=', 'lines.ledger_entry_id');
            })
            ->leftJoin('financial_chart_accounts as chart_accounts', function ($join): void {
                $join->on('chart_accounts.tenant_id', '=', 'lines.tenant_id')
                    ->on('chart_accounts.workspace_id', '=', 'lines.workspace_id')
                    ->on('chart_accounts.id', '=', 'lines.chart_account_id');
            })
            ->join('financial_categories as categories', function ($join): void {
                $join->on('categories.tenant_id', '=', 'lines.tenant_id')
                    ->on('categories.workspace_id', '=', 'lines.workspace_id')
                    ->whereRaw('categories.id = COALESCE(lines.category_id, chart_accounts.financial_category_id)');
            })
            ->leftJoin('ledger_entries as original', function ($join): void {
                $join->on('original.tenant_id', '=', 'entries.tenant_id')
                    ->on('original.workspace_id', '=', 'entries.workspace_id')
                    ->on('original.id', '=', 'entries.reversal_of_id');
            })
            ->where('entries.tenant_id', $tenant->getKey())
            ->whereIn('entries.workspace_id', $workspaceIds)
            ->whereIn('entries.type', ['income', 'expense', 'journal', 'reversal']);

        $applyFilters($categoryQuery);

        $categories = $categoryQuery
            ->select([
                'categories.id',
                'categories.name',
                'categories.type',
                'entries.currency',
            ])
            ->selectRaw("
                SUM(
                    CASE
                        WHEN entries.type = 'income'
                            AND categories.type = 'income'
                            AND lines.side = 'credit' THEN lines.amount
                        WHEN entries.type = 'expense'
                            AND categories.type = 'expense'
                            AND lines.side = 'debit' THEN lines.amount
                        WHEN entries.type = 'reversal'
                            AND original.type = 'income'
                            AND categories.type = 'income'
                            AND lines.side = 'debit' THEN -lines.amount
                        WHEN entries.type = 'reversal'
                            AND original.type = 'expense'
                            AND categories.type = 'expense'
                            AND lines.side = 'credit' THEN -lines.amount
                        WHEN (
                            entries.type = 'journal'
                            OR (entries.type = 'reversal' AND original.type = 'journal')
                        )
                            AND categories.type = 'income'
                            AND lines.side = 'credit' THEN lines.amount
                        WHEN (
                            entries.type = 'journal'
                            OR (entries.type = 'reversal' AND original.type = 'journal')
                        )
                            AND categories.type = 'income'
                            AND lines.side = 'debit' THEN -lines.amount
                        WHEN (
                            entries.type = 'journal'
                            OR (entries.type = 'reversal' AND original.type = 'journal')
                        )
                            AND categories.type = 'expense'
                            AND lines.side = 'debit' THEN lines.amount
                        WHEN (
                            entries.type = 'journal'
                            OR (entries.type = 'reversal' AND original.type = 'journal')
                        )
                            AND categories.type = 'expense'
                            AND lines.side = 'credit' THEN -lines.amount
                        ELSE 0
                    END
                ) AS total
            ")
            ->groupBy('categories.id', 'categories.name', 'categories.type', 'entries.currency')
            ->orderBy('categories.type')
            ->orderBy('categories.name')
            ->get()
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'type' => $row->type,
                'currency' => $row->currency,
                'total' => Decimal::add('0.0000', (string) $row->total),
            ])
            ->values()
            ->all();

        return [
            'summary' => $summary,
            'baseSummaries' => $baseSummaries,
            'categories' => $categories,
            'chartAccounts' => $journalAccounts,
        ];
    }
}

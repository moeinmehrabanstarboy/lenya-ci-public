<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Contracts\AiToolProvider;
use App\Models\FinancialAccount;
use App\Models\FinancialBudget;
use App\Models\FinancialCategory;
use App\Models\LedgerEntry;
use App\Models\LedgerLine;
use App\Models\PersonalSavingGoal;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\ListPersonalSavingGoals;
use App\Services\Financial\ListWorkspaceBudgets;
use App\Services\Financial\UpdatePersonalFinancialBudget;
use App\Services\Financial\UpdatePersonalSavingGoal;
use App\Services\Financial\PersonalFinanceRecurringService;
use App\Support\Calendar\PersianCalendar;
use App\Support\Financial\DecimalAmount;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PersonalFinancePageReadToolProvider implements AiToolProvider
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly ListWorkspaceBudgets $budgets,
        private readonly ListPersonalSavingGoals $goals,
        private readonly PersonalFinanceRecurringService $recurring,
        private readonly PersianCalendar $persianCalendar,
    ) {}

    /**
     * @param  array<string, mixed>  $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext): array
    {
        try {
            $this->withPersonalWorkspace($trustedContext, static fn (): bool => true);
        } catch (AuthorizationException|ModelNotFoundException) {
            return [];
        }

        $definitions = [];
        foreach ([
            ['personal.finance.accounts.read', 'Read the authenticated owner’s personal financial account directory. Return names, types, currencies, active state, posted ledger balance and an opaque expected_revision concurrency token per account; keep every balance associated with its currency and never combine currencies. The selector and revision are model-only and must never be shown. Do not expose institution names or reference hints.'],
            ['personal.finance.transactions.read', 'Read a bounded list of the authenticated owner’s posted personal ledger transactions. Return amount, currency, type, date, description and the display name of the linked personal account. Never expose account IDs, bank details or reference hints, and never edit or reverse a ledger entry through this read tool.'],
            ['personal.finance.budgets.read', 'Read the authenticated owner’s personal budgets and actuals, keeping currencies separate. Also returns active expense-category selectors and available currencies for a separately previewed budget creation; category selectors are model-only.'],
            ['personal.finance.goals.read', 'Read the authenticated owner’s personal savings goals and progress. Also returns eligible unused personal-account selectors for a separately previewed savings-goal creation; account selectors are model-only.'],
            ['personal.finance.recurring.read', 'Read the authenticated owner’s personal recurring reminders, due dates and reminder states. Also returns model-only selectors for active personal accounts, matching categories, recurring rules and revision numbers; never show selector IDs. These tools support only income/expense reminders, manual pause/resume and explicit review/skip. No automatic payment or ledger posting is available.'],
            ['personal.finance.calendar.read', 'Read a bounded month of the authenticated owner’s personal-finance calendar events, including posted transactions, savings-goal target dates and budget boundaries.'],
        ] as [$key, $description]) {
            $definitions[] = [
                'key' => $key,
                'description' => $description.' Available only in a private conversation and only for the owner’s own personal workspace. Read-only, bounded and owner-scoped.',
                'operation' => 'read',
                'requires_approval' => false,
                'parameters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
            ];
        }

        return $definitions;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($arguments !== []) {
            throw ValidationException::withMessages([
                'arguments' => 'این ابزار فقط خروجی محدود و بدون فیلتر سفارشی ارائه می‌کند.',
            ]);
        }

        return $this->withPersonalWorkspace(
            $trustedContext,
            function (Tenant $tenant, Workspace $workspace, User $actor) use ($toolKey): array {
                return match ($toolKey) {
                    'personal.finance.accounts.read' => [
                        'module' => 'personal_finance',
                        'resource' => 'accounts',
                        'items' => $this->personalAccountsRead($tenant, $workspace),
                    ],
                    'personal.finance.transactions.read' => [
                        'module' => 'personal_finance',
                        'resource' => 'transactions',
                        'items' => $this->personalTransactionsRead($tenant, $workspace),
                        'limit' => 30,
                    ],
                    'personal.finance.budgets.read' => [
                        'module' => 'personal_finance',
                        'resource' => 'budgets',
                        'items' => $this->budgetItemsRead($tenant, $workspace, $actor),
                        'available_categories' => $this->personalBudgetCategoriesRead($tenant, $workspace),
                        'currencies' => $this->personalBudgetCurrenciesRead($tenant, $workspace),
                    ],
                    'personal.finance.goals.read' => [
                        'module' => 'personal_finance',
                        'resource' => 'saving_goals',
                        'items' => $this->goalItemsRead($tenant, $workspace, $actor),
                        'available_accounts' => $this->personalGoalAccountsRead($tenant, $workspace),
                    ],
                    'personal.finance.recurring.read' => $this->recurringRead($actor),
                    'personal.finance.calendar.read' => $this->calendarRead($tenant, $workspace),
                    default => throw new AuthorizationException('The requested personal-finance read tool is unavailable.'),
                };
            },
        );
    }

    /** @return list<array<string, mixed>> */
    private function budgetItemsRead(Tenant $tenant, Workspace $workspace, User $actor): array
    {
        $items = array_slice($this->budgets->execute($workspace, $actor), 0, 100);
        $records = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereIn('id', array_column($items, 'id'))
            ->get()
            ->keyBy('id');

        return array_map(function (array $item) use ($records): array {
            $budget = $records->get((int) $item['id']);
            if (! $budget instanceof FinancialBudget) {
                throw (new ModelNotFoundException)->setModel(FinancialBudget::class, [(int) $item['id']]);
            }

            return [
                ...$item,
                'selector_id' => (int) $budget->getKey(),
                'expected_revision' => UpdatePersonalFinancialBudget::revisionFingerprint($budget),
            ];
        }, $items);
    }

    /** @return list<array<string, mixed>> */
    private function goalItemsRead(Tenant $tenant, Workspace $workspace, User $actor): array
    {
        $items = array_slice($this->goals->execute($workspace, $actor), 0, 100);
        $records = PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('id', array_column($items, 'id'))
            ->get()
            ->keyBy('id');

        return array_map(function (array $item) use ($records): array {
            $goal = $records->get((int) $item['id']);
            if (! $goal instanceof PersonalSavingGoal) {
                throw (new ModelNotFoundException)->setModel(PersonalSavingGoal::class, [(int) $item['id']]);
            }

            return [
                ...$item,
                'selector_id' => (int) $goal->getKey(),
                'expected_revision' => UpdatePersonalSavingGoal::revisionFingerprint($goal),
            ];
        }, $items);
    }

    /** @return list<array<string, mixed>> */
    private function personalTransactionsRead(Tenant $tenant, Workspace $workspace): array
    {
        $entries = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get(['id', 'type', 'amount', 'currency', 'description', 'occurred_at']);

        $accountNames = DB::table('ledger_lines as lines')
            ->join('financial_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'lines.financial_account_id')
                    ->on('accounts.tenant_id', '=', 'lines.tenant_id')
                    ->on('accounts.workspace_id', '=', 'lines.workspace_id');
            })
            ->where('lines.tenant_id', $tenant->getKey())
            ->where('lines.workspace_id', $workspace->getKey())
            ->whereIn('lines.ledger_entry_id', $entries->modelKeys())
            ->whereNotNull('lines.financial_account_id')
            ->orderBy('lines.line_number')
            ->get(['lines.ledger_entry_id', 'accounts.name'])
            ->groupBy('ledger_entry_id')
            ->map(static fn ($rows): string => (string) ($rows->first()->name ?? ''));

        return $entries->map(fn (LedgerEntry $entry): array => [
            'type' => (string) $entry->type,
            'amount' => (string) $entry->amount,
            'currency' => (string) $entry->currency,
            'description' => mb_substr((string) ($entry->description ?? ''), 0, 180, 'UTF-8'),
            'account_name' => mb_substr((string) ($accountNames->get($entry->getKey()) ?? ''), 0, 120, 'UTF-8'),
            'occurred_at' => $entry->occurred_at?->toIso8601String(),
        ])->all();
    }

    /** @return list<array<string, mixed>> */
    private function personalBudgetCategoriesRead(Tenant $tenant, Workspace $workspace): array
    {
        return FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'expense')
            ->where('is_active', true)
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name'])
            ->map(static fn (FinancialCategory $category): array => [
                'selector_id' => (int) $category->getKey(),
                'name' => mb_substr((string) $category->name, 0, 120, 'UTF-8'),
            ])
            ->all();
    }

    /** @return list<string> */
    private function personalBudgetCurrenciesRead(Tenant $tenant, Workspace $workspace): array
    {
        return FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->distinct()
            ->orderBy('currency')
            ->limit(20)
            ->pluck('currency')
            ->map(static fn (mixed $currency): string => (string) $currency)
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function personalGoalAccountsRead(Tenant $tenant, Workspace $workspace): array
    {
        $assignedAccountIds = PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->pluck('financial_account_id');

        return FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->whereNotIn('id', $assignedAccountIds)
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'currency', 'type'])
            ->map(static fn (FinancialAccount $account): array => [
                'selector_id' => (int) $account->getKey(),
                'name' => mb_substr((string) $account->name, 0, 120, 'UTF-8'),
                'currency' => (string) $account->currency,
                'type' => (string) $account->type,
            ])
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function personalAccountsRead(Tenant $tenant, Workspace $workspace): array
    {
        $balances = LedgerLine::query()
            ->select('financial_account_id')
            ->selectRaw("SUM(CASE WHEN side = 'debit' THEN amount ELSE -amount END) AS balance")
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNotNull('financial_account_id')
            ->groupBy('financial_account_id')
            ->pluck('balance', 'financial_account_id');

        return FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'type', 'currency', 'is_active', 'institution_name', 'reference_hint', 'updated_at'])
            ->map(static fn (FinancialAccount $account): array => [
                'selector_id' => (int) $account->getKey(),
                'expected_revision' => $account->revisionFingerprint(),
                'name' => (string) $account->name,
                'type' => (string) $account->type,
                'currency' => (string) $account->currency,
                'is_active' => (bool) $account->is_active,
                'has_transactions' => $balances->has($account->getKey()),
                'balance' => DecimalAmount::format($balances->get($account->getKey())),
            ])
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function recurringRead(User $actor): array
    {
        $data = $this->recurring->pageData($actor);
        $rules = collect($data['rules'] ?? [])->take(100)->all();
        $occurrences = collect($data['occurrences'] ?? [])->take(100)->all();

        return [
            'module' => 'personal_finance',
            'resource' => 'recurring_reminders',
            'automatic_posting_enabled' => false,
            'default_timezone' => (string) ($data['timezoneDefault'] ?? config('app.timezone', 'UTC')),
            'cadences' => array_values(array_intersect(
                ['weekly', 'biweekly', 'monthly', 'yearly'],
                $data['cadences'] ?? [],
            )),
            'available_accounts' => collect($data['financialAccounts'] ?? [])->take(100)->map(
                static fn ($account): array => [
                    'selector_id' => (int) $account->id,
                    'name' => mb_substr((string) $account->name, 0, 120, 'UTF-8'),
                    'currency' => (string) $account->currency,
                    'type' => (string) $account->type,
                ],
            )->values()->all(),
            'available_categories' => collect($data['categories'] ?? [])
                ->filter(static fn ($category): bool => in_array((string) $category->type, ['income', 'expense'], true))
                ->take(100)
                ->map(static fn ($category): array => [
                    'selector_id' => (int) $category->id,
                    'name' => mb_substr((string) $category->name, 0, 120, 'UTF-8'),
                    'type' => (string) $category->type,
                ])
                ->values()
                ->all(),
            'rules' => array_map(static fn (array $rule): array => [
                'selector_id' => (int) ($rule['id'] ?? 0),
                'title' => (string) ($rule['title'] ?? ''),
                'type' => (string) ($rule['type'] ?? ''),
                'amount' => (string) ($rule['amount'] ?? ''),
                'currency' => (string) ($rule['currency'] ?? ''),
                'cadence' => (string) ($rule['cadence'] ?? ''),
                'startDate' => $rule['startDate'] ?? null,
                'nextDueDate' => $rule['nextDueDate'] ?? null,
                'endDate' => $rule['endDate'] ?? null,
                'status' => (string) ($rule['status'] ?? ''),
                'revision' => (int) ($rule['revision'] ?? 0),
            ], $rules),
            'occurrences' => array_map(static fn (array $item): array => [
                'rule_selector_id' => (int) ($item['ruleId'] ?? 0),
                'title' => (string) ($item['title'] ?? ''),
                'type' => (string) ($item['type'] ?? ''),
                'amount' => (string) ($item['amount'] ?? ''),
                'currency' => (string) ($item['currency'] ?? ''),
                'dueDate' => $item['dueDate'] ?? null,
                'status' => (string) ($item['status'] ?? ''),
            ], $occurrences),
        ];
    }

    /** @return array<string, mixed> */
    private function calendarRead(Tenant $tenant, Workspace $workspace): array
    {
        $timezone = $workspace->organization?->timezone ?: (string) config('app.timezone', 'UTC');
        $bounds = $this->persianCalendar->monthBounds(
            CarbonImmutable::now($timezone),
            $timezone,
        );
        $start = $bounds['start'];
        $end = $bounds['end'];
        $startUtc = $start->utc()->toDateTimeString();
        $endUtc = $end->utc()->toDateTimeString();
        $monthEnd = $end->subDay();

        $transactions = LedgerEntry::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('occurred_at', '>=', $startUtc)
            ->where('occurred_at', '<', $endUtc)
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->limit(100)
            ->get(['type', 'amount', 'currency', 'description', 'occurred_at'])
            ->map(fn (LedgerEntry $entry): array => [
                'date' => $entry->occurred_at->setTimezone($timezone)->toDateString(),
                'kind' => 'transaction',
                'type' => (string) $entry->type,
                'title' => mb_substr((string) ($entry->description ?: 'تراکنش مالی'), 0, 180, 'UTF-8'),
                'amount' => (string) $entry->amount,
                'currency' => (string) $entry->currency,
            ])->all();

        $goals = PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->whereNotNull('target_date')
            ->whereBetween('target_date', [$start->toDateString(), $monthEnd->toDateString()])
            ->with('account:id,currency')
            ->orderBy('target_date')
            ->limit(100)
            ->get(['name', 'target_amount', 'target_date', 'financial_account_id'])
            ->map(fn (PersonalSavingGoal $goal): array => [
                'date' => $goal->target_date->toDateString(),
                'kind' => 'goal',
                'type' => 'goal',
                'title' => mb_substr('مهلت هدف: '.$goal->name, 0, 180, 'UTF-8'),
                'amount' => (string) $goal->target_amount,
                'currency' => $goal->account?->currency,
            ])->all();

        $budgets = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->whereDate('starts_on', '<=', $monthEnd->toDateString())
            ->whereDate('ends_on', '>=', $start->toDateString())
            ->orderBy('starts_on')
            ->limit(100)
            ->get(['name', 'target_amount', 'currency', 'starts_on', 'ends_on'])
            ->flatMap(function (FinancialBudget $budget) use ($start, $monthEnd): array {
                $events = [];
                if ($budget->starts_on->betweenIncluded($start, $monthEnd)) {
                    $events[] = [
                        'date' => $budget->starts_on->toDateString(),
                        'kind' => 'budget',
                        'type' => 'budget_start',
                        'title' => mb_substr('شروع بودجه: '.$budget->name, 0, 180, 'UTF-8'),
                        'amount' => (string) $budget->target_amount,
                        'currency' => (string) $budget->currency,
                    ];
                }
                if ($budget->ends_on->betweenIncluded($start, $monthEnd)) {
                    $events[] = [
                        'date' => $budget->ends_on->toDateString(),
                        'kind' => 'budget',
                        'type' => 'budget_end',
                        'title' => mb_substr('پایان بودجه: '.$budget->name, 0, 180, 'UTF-8'),
                        'amount' => (string) $budget->target_amount,
                        'currency' => (string) $budget->currency,
                    ];
                }

                return $events;
            })->all();

        $events = collect($transactions)->concat($goals)->concat($budgets)
            ->sortBy(fn (array $event): string => $event['date'].'|'.$event['kind'].'|'.$event['title'])
            ->take(300)
            ->values()
            ->all();

        return [
            'module' => 'personal_finance',
            'resource' => 'calendar',
            'month' => $bounds['period'],
            'timezone' => $timezone,
            'events' => $events,
            'truncated' => count($transactions) === 100 || count($goals) === 100 || count($budgets) === 100,
            'read_only' => true,
        ];
    }

    /** @param array<string, mixed> $trustedContext */
    private function withPersonalWorkspace(array $trustedContext, callable $callback): mixed
    {
        if (($trustedContext['conversation_scope'] ?? null) !== 'private'
            || ($trustedContext['tenant'] ?? null) !== null
            || ($trustedContext['workspace'] ?? null) !== null
            || ($trustedContext['tenant_id'] ?? null) !== null
            || ($trustedContext['workspace_id'] ?? null) !== null
            || ($trustedContext['conversation_tenant_id'] ?? null) !== null
            || ($trustedContext['conversation_workspace_id'] ?? null) !== null) {
            throw new AuthorizationException('Personal finance is available only in a private conversation.');
        }

        $actor = $trustedContext['user'] ?? null;
        if (! $actor instanceof User) {
            throw new AuthorizationException('An authenticated user is required for personal finance.');
        }

        $tenant = $actor->personalTenant()->first();
        if (! $tenant instanceof Tenant || (int) $tenant->personal_owner_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The user personal Tenant is unavailable.');
        }

        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('personal_tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->whereNull('archived_at')
            ->first();

        if (! $workspace instanceof Workspace || ! $workspace->isPersonal()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException('The user personal workspace is unavailable.');
        }

        $previousTenant = $this->currentTenant->get();
        try {
            $this->currentTenant->set($tenant);
            $this->authorization->assertCanManage($workspace, $tenant, $actor);

            return $callback($tenant, $workspace, $actor);
        } finally {
            $this->currentTenant->set($previousTenant);
        }
    }
}

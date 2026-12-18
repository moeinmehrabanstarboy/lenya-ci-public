<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Contracts\AiToolProvider;
use App\Models\FinancialAccount;
use App\Models\FinancialBudget;
use App\Models\LedgerEntry;
use App\Models\PersonalSavingGoal;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\ListPersonalSavingGoals;
use App\Services\Financial\ListWorkspaceBudgets;
use App\Services\Financial\PersonalFinanceRecurringService;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

final class PersonalFinancePageReadToolProvider implements AiToolProvider
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly ListWorkspaceBudgets $budgets,
        private readonly ListPersonalSavingGoals $goals,
        private readonly PersonalFinanceRecurringService $recurring,
    ) {}

    /** @param array<string, mixed> $trustedContext
     *  @return list<array<string, mixed>>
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
            ['personal.finance.accounts.read', 'Read the authenticated owner’s personal financial account directory. Return names, types, currencies and active state only; do not expose balances, institution names or reference hints.'],
            ['personal.finance.transactions.read', 'Read a bounded list of the authenticated owner’s posted personal ledger transactions. Return amount, currency, type, date and description only. Never edit or reverse a ledger entry through this read tool.'],
            ['personal.finance.budgets.read', 'Read the authenticated owner’s personal budgets and actuals, keeping currencies separate.'],
            ['personal.finance.goals.read', 'Read the authenticated owner’s personal savings goals and progress.'],
            ['personal.finance.recurring.read', 'Read the authenticated owner’s personal recurring reminders. These are reminder-only and do not trigger automatic payments or ledger postings.'],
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

    /** @param array<string, mixed> $arguments
     *  @param array<string, mixed> $trustedContext
     *  @return array<string, mixed>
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
                        'items' => FinancialAccount::query()
                            ->where('tenant_id', $tenant->getKey())
                            ->where('workspace_id', $workspace->getKey())
                            ->orderBy('name')
                            ->limit(100)
                            ->get(['name', 'type', 'currency', 'is_active'])
                            ->map(fn (FinancialAccount $account): array => [
                                'name' => (string) $account->name,
                                'type' => (string) $account->type,
                                'currency' => (string) $account->currency,
                                'is_active' => (bool) $account->is_active,
                            ])->all(),
                    ],
                    'personal.finance.transactions.read' => [
                        'module' => 'personal_finance',
                        'resource' => 'transactions',
                        'items' => LedgerEntry::query()
                            ->where('tenant_id', $tenant->getKey())
                            ->where('workspace_id', $workspace->getKey())
                            ->orderByDesc('occurred_at')
                            ->orderByDesc('id')
                            ->limit(30)
                            ->get(['type', 'amount', 'currency', 'description', 'occurred_at'])
                            ->map(fn (LedgerEntry $entry): array => [
                                'type' => (string) $entry->type,
                                'amount' => (string) $entry->amount,
                                'currency' => (string) $entry->currency,
                                'description' => mb_substr((string) ($entry->description ?? ''), 0, 180, 'UTF-8'),
                                'occurred_at' => $entry->occurred_at?->toIso8601String(),
                            ])->all(),
                        'limit' => 30,
                    ],
                    'personal.finance.budgets.read' => [
                        'module' => 'personal_finance',
                        'resource' => 'budgets',
                        'items' => array_slice($this->budgets->execute($workspace, $actor), 0, 100),
                    ],
                    'personal.finance.goals.read' => [
                        'module' => 'personal_finance',
                        'resource' => 'saving_goals',
                        'items' => array_slice($this->goals->execute($workspace, $actor), 0, 100),
                    ],
                    'personal.finance.recurring.read' => $this->recurringRead($actor),
                    default => throw new AuthorizationException('The requested personal-finance read tool is unavailable.'),
                };
            },
        );
    }

    /** @return array<string, mixed> */
    private function recurringRead(User $actor): array
    {
        $data = $this->recurring->pageData($actor);
        $rules = array_slice(is_array($data['rules'] ?? null) ? $data['rules'] : [], 0, 100);
        $occurrences = array_slice(is_array($data['occurrences'] ?? null) ? $data['occurrences'] : [], 0, 100);

        return [
            'module' => 'personal_finance',
            'resource' => 'recurring_reminders',
            'automatic_posting_enabled' => false,
            'rules' => array_map(static fn (array $rule): array => array_intersect_key($rule, array_flip([
                'title', 'type', 'amount', 'currency', 'cadence', 'startDate',
                'nextDueDate', 'endDate', 'status', 'revision',
            ])), $rules),
            'occurrences' => array_map(static fn (array $item): array => array_intersect_key($item, array_flip([
                'title', 'type', 'amount', 'currency', 'dueDate', 'status',
            ])), $occurrences),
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

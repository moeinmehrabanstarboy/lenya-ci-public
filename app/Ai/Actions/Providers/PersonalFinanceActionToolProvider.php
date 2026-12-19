<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Ai\Core\Gateway\ConversationAccess;
use App\Models\FinancialAccount;
use App\Models\FinancialBudget;
use App\Models\FinancialCategory;
use App\Models\PersonalSavingGoal;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreatePersonalSavingGoal;
use App\Services\Financial\PersonalFinanceRecurringService;
use App\Services\Financial\SetFinancialAccountStatus;
use App\Services\Financial\SetFinancialBudgetStatus;
use App\Services\Financial\SetPersonalSavingGoalStatus;
use App\Services\Financial\UpdateFinancialAccount;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PersonalFinanceActionToolProvider implements ExecutableAiToolProvider
{
    private const ACCOUNT_CREATE = 'personal.finance.account.create';

    private const ACCOUNT_UPDATE = 'personal.finance.account.update';

    private const ACCOUNT_STATUS_UPDATE = 'personal.finance.account.status.update';

    private const BUDGET_CREATE = 'personal.finance.budget.create';

    private const GOAL_CREATE = 'personal.finance.goal.create';

    private const BUDGET_STATUS_UPDATE = 'personal.finance.budget.status.update';

    private const GOAL_STATUS_UPDATE = 'personal.finance.goal.status.update';

    private const RECURRING_CREATE = 'personal.finance.recurring.create';

    private const RECURRING_STATUS_UPDATE = 'personal.finance.recurring.status.update';

    private const RECURRING_OCCURRENCE_REVIEW = 'personal.finance.recurring.occurrence.review';
    private const RECURRING_UPDATE = 'personal.finance.recurring.update';

    public function __construct(
        private readonly ConversationAccess $conversations,
        private readonly CreateFinancialAccount $createAccount,
        private readonly UpdateFinancialAccount $updateAccount,
        private readonly SetFinancialAccountStatus $setAccountStatus,
        private readonly CreateFinancialBudget $createBudget,
        private readonly CreatePersonalSavingGoal $createGoal,
        private readonly SetFinancialBudgetStatus $setBudgetStatus,
        private readonly SetPersonalSavingGoalStatus $setGoalStatus,
        private readonly PersonalFinanceRecurringService $recurring,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        $definitions = $this->catalogDefinitions();

        if ($trustedContext === []) {
            return $definitions;
        }

        try {
            [$actor, $tenant, $workspace] = $this->privateConversationScope($trustedContext);

            return $this->withActiveScope(
                $tenant,
                $workspace,
                fn (): array => $this->authorizedDefinitions($actor, $tenant, $workspace, $definitions),
            );
        } catch (AuthorizationException|ModelNotFoundException) {
            return [];
        }
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->privateActionScope($trustedContext);

        return match ($toolKey) {
            self::ACCOUNT_CREATE => $this->previewAccountCreate($workspace, $arguments),
            self::ACCOUNT_UPDATE => $this->previewAccountUpdate($tenant, $workspace, $arguments),
            self::ACCOUNT_STATUS_UPDATE => $this->previewAccountStatus($tenant, $workspace, $arguments),
            self::BUDGET_CREATE => $this->previewBudgetCreate($tenant, $workspace, $arguments),
            self::GOAL_CREATE => $this->previewGoalCreate($tenant, $workspace, $arguments),
            self::BUDGET_STATUS_UPDATE => $this->previewBudgetStatus($tenant, $workspace, $arguments),
            self::GOAL_STATUS_UPDATE => $this->previewGoalStatus($tenant, $workspace, $arguments),
            self::RECURRING_CREATE => $this->previewRecurringCreate($tenant, $workspace, $arguments),
            self::RECURRING_STATUS_UPDATE => $this->previewRecurringStatus($actor, $arguments),
            self::RECURRING_OCCURRENCE_REVIEW => $this->previewRecurringOccurrence($actor, $arguments),
            self::RECURRING_UPDATE => $this->previewRecurringUpdate($actor, $arguments),
            default => throw new AuthorizationException('The requested personal finance action is unavailable.'),
        };
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->privateActionScope($trustedContext);

        return match ($toolKey) {
            self::ACCOUNT_CREATE => $this->executeAccountCreate($actor, $workspace, $arguments),
            self::ACCOUNT_UPDATE => $this->executeAccountUpdate($actor, $tenant, $workspace, $arguments),
            self::ACCOUNT_STATUS_UPDATE => $this->executeAccountStatus($actor, $tenant, $workspace, $arguments),
            self::BUDGET_CREATE => $this->executeBudgetCreate($actor, $tenant, $workspace, $arguments),
            self::GOAL_CREATE => $this->executeGoalCreate($actor, $tenant, $workspace, $arguments),
            self::BUDGET_STATUS_UPDATE => $this->executeBudgetStatus($actor, $tenant, $workspace, $arguments),
            self::GOAL_STATUS_UPDATE => $this->executeGoalStatus($actor, $tenant, $workspace, $arguments),
            self::RECURRING_CREATE => $this->executeRecurringCreate($actor, $arguments, $trustedContext),
            self::RECURRING_STATUS_UPDATE => $this->executeRecurringStatus($actor, $arguments, $trustedContext),
            self::RECURRING_OCCURRENCE_REVIEW => $this->executeRecurringOccurrence($actor, $arguments, $trustedContext),
            self::RECURRING_UPDATE => $this->executeRecurringUpdate($actor, $arguments, $trustedContext),
            default => throw new AuthorizationException('The requested personal finance action is unavailable.'),
        };
    }

    /** @return list<array<string, mixed>> */
    private function catalogDefinitions(): array
    {
        $common = [
            'version' => '1.0.0',
            'operation' => 'write',
            'permissions' => ['finance.manage'],
            'allowed_roles' => ['owner'],
            'scope' => 'workspace',
            'sensitivity' => 'personal_finance_write',
            'risk' => 'medium',
            'requires_approval' => true,
            'private_owner_only' => true,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 5,
            'idempotency' => 'required',
            'preview_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['operation', 'workspace_name', 'subject_name', 'summary'],
                'properties' => [
                    'operation' => ['type' => 'string', 'maxLength' => 100],
                    'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                    'subject_name' => ['type' => 'string', 'maxLength' => 180],
                    'summary' => ['type' => 'string', 'maxLength' => 400],
                ],
            ],
        ];

        return [
            [
                ...$common,
                'key' => self::ACCOUNT_CREATE,
                'title' => 'ایجاد حساب مالی شخصی',
                'description' => 'Create a personal financial account in the authenticated owner’s private Personal Finance workspace. Only a display name, account type and ISO currency are accepted; no bank institution, account number, credentials or reference hint is collected. The operation creates an account/chart mapping but no transaction or balance movement. Requires a fresh owner preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'type', 'currency'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['cash', 'bank', 'wallet', 'other']],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}
                'title' => 'ایجاد بودجه شخصی',
                'description' => 'Create one personal budget in the authenticated owner’s private Personal Finance workspace. Requires finance.manage and the active Personal Finance entitlement. The action creates a planning record only; it does not post a ledger transaction, move money, reserve funds, pay a bill or alter an account balance. The exact budget details require a separate preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'category_id', 'target_amount', 'currency', 'starts_on', 'ends_on'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'category_name', 'target_amount', 'currency', 'starts_on', 'ends_on'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'category_name' => ['type' => 'string', 'maxLength' => 120],
                        'target_amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::GOAL_CREATE,
                'title' => 'ایجاد هدف پس‌انداز شخصی',
                'description' => 'Create a personal savings-goal planning record for one unused, active, workspace-wide personal financial account. The goal records a target amount and optional target date only; it does not transfer money, create deposits, post ledger entries or change an account balance. Requires finance.manage, Personal Finance entitlement and explicit preview approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'financial_account_id', 'target_amount'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'financial_account_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$'],
                        'target_date' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'account_name', 'target_amount', 'currency'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'account_name' => ['type' => 'string', 'maxLength' => 120],
                        'target_amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'target_date' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::BUDGET_STATUS_UPDATE,
                'title' => 'تغییر وضعیت بودجه شخصی',
                'description' => 'Activate or deactivate one budget in the authenticated owner’s private Personal Finance workspace. The exact current active state is required to reject stale requests. This changes planning metadata only; it does not create transactions, post ledger entries or move money. Requires an owner-only preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['budget_selector_id', 'expected_is_active', 'is_active'],
                    'properties' => [
                        'budget_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_is_active' => ['type' => 'boolean'],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'is_active'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::GOAL_STATUS_UPDATE,
                'title' => 'تغییر وضعیت هدف پس‌انداز شخصی',
                'description' => 'Activate or deactivate one savings goal in the authenticated owner’s private Personal Finance workspace. The service locks the goal and checks its expected current state before changing it. This changes planning metadata only; it does not move funds, create deposits, post ledger entries or alter account balances. Requires an owner-only preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['goal_selector_id', 'expected_is_active', 'is_active'],
                    'properties' => [
                        'goal_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_is_active' => ['type' => 'boolean'],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'is_active'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_CREATE,
                'title' => 'ایجاد یادآور مالی تکرارشونده',
                'description' => 'Create an income or expense reminder in the authenticated owner’s private Personal Finance workspace. Only reminder metadata is stored: this never pays, transfers, reserves money or posts ledger entries. Transfers and automatic posting are not available. Requires exact account/category selectors from personal.finance.recurring.read and explicit owner approval of the preview.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['title', 'type', 'amount', 'currency', 'cadence', 'start_date', 'timezone', 'financial_account_id', 'category_id'],
                    'properties' => [
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'start_date' => ['type' => 'string', 'format' => 'date'],
                        'end_date' => ['type' => 'string', 'format' => 'date'],
                        'timezone' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64],
                        'financial_account_id' => ['type' => 'integer', 'minimum' => 1],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'description' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'type', 'amount', 'currency', 'cadence', 'next_due_date', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_STATUS_UPDATE,
                'title' => 'توقف یا فعال‌سازی یادآور مالی',
                'description' => 'Pause an active or resume a paused reminder belonging to the authenticated owner. Cancellation is deliberately unavailable to AI. The operation changes reminder status only and never creates a transaction or moves money. Use the exact rule selector and revision from the owner’s private recurring-read tool, then require explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'expected_revision', 'status'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'status' => ['type' => 'string', 'enum' => ['paused', 'active']],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['paused', 'active']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_OCCURRENCE_REVIEW,
                'title' => 'بازبینی موعد یادآور مالی',
                'description' => 'Mark the currently due reminder occurrence as reviewed or skipped only after the owner explicitly reports that choice. It advances the reminder schedule but never pays, transfers, reserves money or creates ledger entries. Use the exact rule selector and next due date from the private recurring-read tool and require explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'due_date', 'action'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'due_date' => ['type' => 'string', 'format' => 'date'],
                        'action' => ['type' => 'string', 'enum' => ['reviewed', 'skipped']],
                        'note' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'due_date', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['reviewed', 'skipped']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'due_date' => ['type' => 'string', 'format' => 'date'],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_UPDATE,
                'title' => 'ویرایش یادآور مالی',
                'description' => 'Update the title, amount, cadence or description of an active/paused income or expense reminder owned by the authenticated user. Requires the exact rule selector and revision from personal.finance.recurring.read. The server preserves the current account, category, currency, start/end dates and timezone. Only reminder metadata changes; no ledger posting, payment, transfer, reservation or money movement occurs. Requires explicit owner approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'expected_revision', 'title', 'amount', 'cadence'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'description' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'amount', 'currency', 'cadence', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['updated']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
        ];
    }

    /** @param list<array<string, mixed>> $definitions
     * @return list<array<string, mixed>>
     */
    private function authorizedDefinitions(
        User $actor,
        Tenant $tenant,
        Workspace $workspace,
        array $definitions,
    ): array {
        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        return $definitions;
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateConversationScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $conversationId = filter_var($trustedContext['conversation_id'] ?? null, FILTER_VALIDATE_INT);

        if (($trustedContext['conversation_scope'] ?? null) !== 'private'
            || ($trustedContext['tenant'] ?? null) !== null
            || ($trustedContext['workspace'] ?? null) !== null
            || ($trustedContext['tenant_id'] ?? null) !== null
            || ($trustedContext['workspace_id'] ?? null) !== null
            || ($trustedContext['conversation_tenant_id'] ?? null) !== null
            || ($trustedContext['conversation_workspace_id'] ?? null) !== null
            || ! $actor instanceof User
            || ! is_int($conversationId)
            || $conversationId < 1) {
            throw new AuthorizationException('Personal finance writes are available only in the authenticated owner’s private conversation.');
        }

        $conversation = $this->conversations->findFor($actor, $conversationId);
        if ($conversation->scope !== 'private' || (int) $conversation->user_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The private conversation does not belong to this user.');
        }

        return $this->personalOwnerScope($actor);
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace} */
    private function personalOwnerScope(User $actor): array
    {
        $tenant = $actor->personalTenant()->first();

        if (! $tenant instanceof Tenant || (int) $tenant->personal_owner_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The authenticated user does not own a Personal Finance Tenant.');
        }

        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('personal_tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->whereNull('archived_at')
            ->first();

        if (! $workspace instanceof Workspace
            || ! $workspace->isPersonal()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || ! $tenant->users()->whereKey($actor->getKey())->wherePivot('role', 'owner')->exists()
            || ! $workspace->users()
                ->whereKey($actor->getKey())
                ->wherePivot('tenant_id', $tenant->getKey())
                ->wherePivot('role', 'owner')
                ->wherePivot('status', 'active')
                ->exists()) {
            throw new AuthorizationException('The authenticated user does not have an active owner membership in the Personal Finance workspace.');
        }

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateActionScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || ($trustedContext['personal_finance_private_action'] ?? false) !== true
            || ! $workspace->isPersonal()
            || (int) $tenant->personal_owner_id !== (int) $actor->getKey()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            throw new AuthorizationException('A trusted active private Personal Finance owner scope is required.');
        }

        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewBudgetCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $name = $this->requiredName($arguments['name'] ?? null, 'name');
        $amount = $this->validatedAmount($arguments['target_amount'] ?? null);
        $currency = $this->validatedCurrency($arguments['currency'] ?? null);
        $startsOn = $this->strictDate($arguments['starts_on'] ?? null, 'starts_on');
        $endsOn = $this->strictDate($arguments['ends_on'] ?? null, 'ends_on');

        if ($startsOn > $endsOn) {
            throw ValidationException::withMessages([
                'ends_on' => 'تاریخ پایان بودجه باید برابر یا بعد از تاریخ شروع باشد.',
            ]);
        }

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'expense')
            ->where('is_active', true)
            ->whereKey((int) ($arguments['category_id'] ?? 0))
            ->first();

        if (! $category) {
            throw ValidationException::withMessages([
                'category_id' => 'دسته‌بندی هزینه فعال و متعلق به فضای شخصی انتخاب کنید.',
            ]);
        }

        $overlap = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('category_id', $category->getKey())
            ->where('currency', $currency)
            ->where('is_active', true)
            ->whereNull('branch_id')
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn)
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'starts_on' => 'برای این دسته‌بندی و واحد پول در این بازه بودجه فعال دیگری وجود دارد.',
            ]);
        }

        return [
            'operation' => self::BUDGET_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $name,
            'summary' => mb_substr(
                'بودجه «'.$name.'» برای دسته «'.$category->name.'» با سقف '.$amount.' '.$currency.' از '.$startsOn.' تا '.$endsOn.' ایجاد می‌شود. این فقط یک برنامه بودجه است و هیچ تراکنش یا انتقال وجهی انجام نمی‌دهد.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewGoalCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $name = $this->requiredName($arguments['name'] ?? null, 'name');
        $amount = $this->validatedAmount($arguments['target_amount'] ?? null);
        $targetDate = ($arguments['target_date'] ?? null) === null
            ? null
            : $this->strictDate($arguments['target_date'], 'target_date');

        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->whereKey((int) ($arguments['financial_account_id'] ?? 0))
            ->first();

        if (! $account) {
            throw ValidationException::withMessages([
                'financial_account_id' => 'حساب شخصی فعال و بدون محدودیت شعبه انتخاب کنید.',
            ]);
        }

        if (PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->exists()) {
            throw ValidationException::withMessages([
                'financial_account_id' => 'این حساب قبلاً به یک هدف پس‌انداز اختصاص داده شده است.',
            ]);
        }

        $dateLabel = $targetDate === null ? 'بدون تاریخ هدف' : 'تا '.$targetDate;

        return [
            'operation' => self::GOAL_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $name,
            'summary' => mb_substr(
                'هدف پس‌انداز «'.$name.'» با مبلغ هدف '.$amount.' '.$account->currency.' برای حساب «'.$account->name.'» '.$dateLabel.' ایجاد می‌شود. این عملیات هیچ پولی جابه‌جا یا ثبت نمی‌کند.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeBudgetCreate(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budget = $this->createBudget->execute($workspace, $actor, $arguments);
        $category = $budget->category()->first();

        return [
            'status' => 'created',
            'name' => mb_substr((string) $budget->name, 0, 120, 'UTF-8'),
            'category_name' => mb_substr((string) ($category?->name ?? ''), 0, 120, 'UTF-8'),
            'target_amount' => (string) $budget->target_amount,
            'currency' => (string) $budget->currency,
            'starts_on' => $budget->starts_on->toDateString(),
            'ends_on' => $budget->ends_on->toDateString(),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeGoalCreate(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goal = $this->createGoal->execute($workspace, $actor, $arguments);
        $account = $goal->account()->first();

        $result = [
            'status' => 'created',
            'name' => mb_substr((string) $goal->name, 0, 120, 'UTF-8'),
            'account_name' => mb_substr((string) ($account?->name ?? ''), 0, 120, 'UTF-8'),
            'target_amount' => (string) $goal->target_amount,
            'currency' => (string) ($account?->currency ?? ''),
        ];

        if ($goal->target_date !== null) {
            $result['target_date'] = $goal->target_date->toDateString();
        }

        return $result;
    }


    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewBudgetStatus(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budgetId = $arguments['budget_selector_id'] ?? null;
        $expectedIsActive = $arguments['expected_is_active'] ?? null;
        $isActive = $arguments['is_active'] ?? null;

        if (! is_int($budgetId) || $budgetId < 1
            || ! is_bool($expectedIsActive) || ! is_bool($isActive)
            || $expectedIsActive === $isActive) {
            throw ValidationException::withMessages([
                'budget' => 'بودجه و وضعیت فعلی/مقصد معتبر و متفاوت لازم است.',
            ]);
        }

        $budget = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey($budgetId)
            ->first();

        if (! $budget) {
            throw ValidationException::withMessages([
                'budget_selector_id' => 'بودجه متعلق به فضای مالی شخصی پیدا نشد.',
            ]);
        }

        if ((bool) $budget->is_active !== $expectedIsActive) {
            throw ValidationException::withMessages([
                'expected_is_active' => 'وضعیت بودجه تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        $target = $isActive ? 'فعال' : 'غیرفعال';

        return [
            'operation' => self::BUDGET_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $budget->name, 0, 180, 'UTF-8'),
            'summary' => 'وضعیت بودجه «'.$budget->name.'» به '.$target.' تغییر می‌کند. این تغییر فقط در برنامه بودجه است و هیچ تراکنش یا جابه‌جایی وجهی انجام نمی‌دهد.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewGoalStatus(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goalId = $arguments['goal_selector_id'] ?? null;
        $expectedIsActive = $arguments['expected_is_active'] ?? null;
        $isActive = $arguments['is_active'] ?? null;

        if (! is_int($goalId) || $goalId < 1
            || ! is_bool($expectedIsActive) || ! is_bool($isActive)
            || $expectedIsActive === $isActive) {
            throw ValidationException::withMessages([
                'goal' => 'هدف پس‌انداز و وضعیت فعلی/مقصد معتبر و متفاوت لازم است.',
            ]);
        }

        $goal = PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($goalId)
            ->first();

        if (! $goal) {
            throw ValidationException::withMessages([
                'goal_selector_id' => 'هدف پس‌انداز متعلق به فضای مالی شخصی پیدا نشد.',
            ]);
        }

        if ((bool) $goal->is_active !== $expectedIsActive) {
            throw ValidationException::withMessages([
                'expected_is_active' => 'وضعیت هدف پس‌انداز تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        $target = $isActive ? 'فعال' : 'غیرفعال';

        return [
            'operation' => self::GOAL_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $goal->name, 0, 180, 'UTF-8'),
            'summary' => 'وضعیت هدف پس‌انداز «'.$goal->name.'» به '.$target.' تغییر می‌کند. هیچ پولی جابه‌جا نمی‌شود و مانده حساب تغییر نمی‌کند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeBudgetStatus(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budget = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey((int) $arguments['budget_selector_id'])
            ->firstOrFail();

        $updated = $this->setBudgetStatus->execute(
            $workspace,
            $budget,
            $actor,
            (bool) $arguments['is_active'],
            (bool) $arguments['expected_is_active'],
        );

        return [
            'status' => $updated->is_active ? 'active' : 'inactive',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'is_active' => (bool) $updated->is_active,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeGoalStatus(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goal = PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $arguments['goal_selector_id'])
            ->firstOrFail();

        $updated = $this->setGoalStatus->execute(
            $workspace,
            $goal,
            $actor,
            (bool) $arguments['is_active'],
            (bool) $arguments['expected_is_active'],
        );

        return [
            'status' => $updated->is_active ? 'active' : 'inactive',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'is_active' => (bool) $updated->is_active,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewAccountCreate(Workspace $workspace, array $arguments): array
    {
        $name = $this->requiredName($arguments['name'] ?? null, 'name');
        $type = $arguments['type'] ?? null;
        $currency = $this->validatedCurrency($arguments['currency'] ?? null);

        if (! is_string($type) || ! in_array($type, FinancialAccount::TYPES, true)) {
            throw ValidationException::withMessages([
                'type' => 'نوع حساب شخصی معتبر نیست.',
            ]);
        }

        return [
            'operation' => self::ACCOUNT_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $name,
            'summary' => 'حساب شخصی «'.$name.'» از نوع '.$type.' با ارز '.$currency.' ایجاد می‌شود. هیچ تراکنش یا جابه‌جایی وجهی انجام نمی‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewAccountUpdate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $accountId = $arguments['account_selector_id'] ?? null;
        $expectedRevision = $arguments['expected_revision'] ?? null;
        $name = $this->requiredName($arguments['name'] ?? null, 'name');

        if (! is_int($accountId) || $accountId < 1
            || ! is_string($expectedRevision) || preg_match('/^[a-f0-9]{64}$/D', $expectedRevision) !== 1) {
            throw ValidationException::withMessages([
                'account' => 'حساب و نسخه مورد انتظار معتبر لازم است.',
            ]);
        }

        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey($accountId)
            ->first();

        if (! $account) {
            throw ValidationException::withMessages([
                'account_selector_id' => 'حساب متعلق به فضای مالی شخصی پیدا نشد.',
            ]);
        }

        if (! hash_equals($account->revisionFingerprint(), $expectedRevision)) {
            throw ValidationException::withMessages([
                'expected_revision' => 'حساب پس از آخرین خواندن تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        return [
            'operation' => self::ACCOUNT_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $account->name, 0, 180, 'UTF-8'),
            'summary' => 'نام نمایشی حساب «'.$account->name.'» به «'.$name.'» تغییر می‌کند. نوع، ارز و جزئیات بانکی حساب حفظ می‌شوند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewAccountStatus(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $accountId = $arguments['account_selector_id'] ?? null;
        $expectedRevision = $arguments['expected_revision'] ?? null;
        $isActive = $arguments['is_active'] ?? null;

        if (! is_int($accountId) || $accountId < 1
            || ! is_string($expectedRevision) || preg_match('/^[a-f0-9]{64}$/D', $expectedRevision) !== 1
            || ! is_bool($isActive)) {
            throw ValidationException::withMessages([
                'account' => 'حساب، نسخه و وضعیت مقصد معتبر لازم است.',
            ]);
        }

        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey($accountId)
            ->first();

        if (! $account) {
            throw ValidationException::withMessages([
                'account_selector_id' => 'حساب متعلق به فضای مالی شخصی پیدا نشد.',
            ]);
        }

        if (! hash_equals($account->revisionFingerprint(), $expectedRevision)) {
            throw ValidationException::withMessages([
                'expected_revision' => 'حساب پس از آخرین خواندن تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        if ((bool) $account->is_active === $isActive) {
            throw ValidationException::withMessages([
                'is_active' => 'وضعیت مقصد با وضعیت فعلی حساب یکسان است.',
            ]);
        }

        $target = $isActive ? 'فعال' : 'غیرفعال';

        return [
            'operation' => self::ACCOUNT_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $account->name, 0, 180, 'UTF-8'),
            'summary' => 'حساب شخصی «'.$account->name.'» به وضعیت '.$target.' تغییر می‌کند. مانده و سوابق تراکنش ثابت می‌مانند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeAccountCreate(User $actor, Workspace $workspace, array $arguments): array
    {
        $account = $this->createAccount->execute($workspace, $actor, [
            'name' => (string) $arguments['name'],
            'type' => (string) $arguments['type'],
            'currency' => (string) $arguments['currency'],
        ]);

        return [
            'status' => 'created',
            'name' => mb_substr((string) $account->name, 0, 120, 'UTF-8'),
            'type' => (string) $account->type,
            'currency' => (string) $account->currency,
            'is_active' => (bool) $account->is_active,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeAccountUpdate(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey((int) $arguments['account_selector_id'])
            ->firstOrFail();

        $updated = $this->updateAccount->execute(
            $workspace,
            $account,
            $actor,
            [
                'name' => (string) $arguments['name'],
                'type' => (string) $account->type,
                'currency' => (string) $account->currency,
                'branch_id' => null,
                'institution_name' => $account->institution_name,
                'reference_hint' => $account->reference_hint,
            ],
            (string) $arguments['expected_revision'],
        );

        return [
            'status' => 'updated',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'type' => (string) $updated->type,
            'currency' => (string) $updated->currency,
            'is_active' => (bool) $updated->is_active,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeAccountStatus(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey((int) $arguments['account_selector_id'])
            ->firstOrFail();

        $updated = $this->setAccountStatus->execute(
            $workspace,
            $account,
            $actor,
            (bool) $arguments['is_active'],
            (string) $arguments['expected_revision'],
        );

        return [
            'status' => $updated->is_active ? 'active' : 'inactive',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'is_active' => (bool) $updated->is_active,
        ];
    }

    private function previewRecurringCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $type = $arguments['type'] ?? null;
        if (! in_array($type, ['income', 'expense'], true)) {
            throw ValidationException::withMessages(['type' => 'یادآور هوشمند فقط برای درآمد یا هزینه در دسترس است.']);
        }

        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $currency = $this->validatedCurrency($arguments['currency'] ?? null);
        $cadence = $arguments['cadence'] ?? null;
        if (! in_array($cadence, ['weekly', 'biweekly', 'monthly', 'yearly'], true)) {
            throw ValidationException::withMessages(['cadence' => 'تناوب یادآور معتبر نیست.']);
        }

        $startDate = $this->strictDate($arguments['start_date'] ?? null, 'start_date');
        $endDate = ($arguments['end_date'] ?? null) === null || ($arguments['end_date'] ?? '') === ''
            ? null
            : $this->strictDate($arguments['end_date'], 'end_date');
        if ($endDate !== null && $endDate < $startDate) {
            throw ValidationException::withMessages(['end_date' => 'تاریخ پایان نمی‌تواند پیش از تاریخ شروع باشد.']);
        }

        $timezone = $arguments['timezone'] ?? null;
        if (! is_string($timezone) || ! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw ValidationException::withMessages(['timezone' => 'منطقه زمانی یادآور معتبر نیست.']);
        }

        $accountId = $arguments['financial_account_id'] ?? null;
        $categoryId = $arguments['category_id'] ?? null;
        if (! is_int($accountId) || $accountId < 1 || ! is_int($categoryId) || $categoryId < 1) {
            throw ValidationException::withMessages(['financial_account_id' => 'یک حساب و دسته‌بندی معتبر انتخاب کنید.']);
        }

        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->whereKey($accountId)
            ->first();
        if (! $account || (string) $account->currency !== $currency) {
            throw ValidationException::withMessages(['financial_account_id' => 'حساب فعال شخصی با واحد پول انتخاب‌شده پیدا نشد.']);
        }

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->where('type', $type)
            ->whereKey($categoryId)
            ->first();
        if (! $category) {
            throw ValidationException::withMessages(['category_id' => 'دسته‌بندی فعال و هم‌نوع با یادآور پیدا نشد.']);
        }

        $description = $arguments['description'] ?? '';
        if (! is_string($description) || mb_strlen(trim($description), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['description' => 'توضیح باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $cadenceLabel = match ($cadence) {
            'weekly' => 'هفتگی',
            'biweekly' => 'هر دو هفته',
            'monthly' => 'ماهانه',
            'yearly' => 'سالانه',
        };
        $endLabel = $endDate === null ? 'بدون تاریخ پایان' : 'تا '.$endDate;

        return [
            'operation' => self::RECURRING_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $title,
            'summary' => mb_substr(
                'یادآور '.$type.' «'.$title.'» با مبلغ '.$amount.' '.$currency.' به‌صورت '.$cadenceLabel.' از '.$startDate.' '.$endLabel.' برای حساب «'.$account->name.'» و دسته «'.$category->name.'» ثبت می‌شود. این فقط یادآور است و هیچ پرداخت یا تراکنشی انجام نمی‌دهد.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringStatus(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $revision = $arguments['expected_revision'] ?? null;
        $status = $arguments['status'] ?? null;
        if (! is_int($ruleId) || $ruleId < 1 || ! is_int($revision) || $revision < 1
            || ! in_array($status, ['paused', 'active'], true)) {
            throw ValidationException::withMessages(['rule' => 'یادآور، نسخه و وضعیت معتبر لازم است.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        $current = $rule['status'] ?? null;
        if ((int) ($rule['revision'] ?? 0) !== $revision) {
            throw ValidationException::withMessages(['expected_revision' => 'یادآور تغییر کرده است؛ فهرست را دوباره بخوانید.']);
        }
        $allowed = match ($current) {
            'active' => ['paused'],
            'paused' => ['active'],
            default => [],
        };
        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => 'تغییر وضعیت انتخاب‌شده مجاز نیست.']);
        }

        $title = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');

        return [
            'operation' => self::RECURRING_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) ($snapshot['rule']['workspace_name'] ?? 'فضای مالی شخصی'), 0, 180, 'UTF-8'),
            'subject_name' => $title,
            'summary' => $status === 'paused'
                ? 'یادآور «'.$title.'» متوقف می‌شود؛ هیچ پرداخت یا ثبت تراکنشی انجام نخواهد شد.'
                : 'یادآور «'.$title.'» دوباره فعال می‌شود؛ اجرای آن همچنان فقط یادآوری است و پرداخت خودکار ندارد.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringOccurrence(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $action = $arguments['action'] ?? null;
        $dueDate = $this->strictDate($arguments['due_date'] ?? null, 'due_date');
        if (! is_int($ruleId) || $ruleId < 1 || ! in_array($action, ['reviewed', 'skipped'], true)) {
            throw ValidationException::withMessages(['rule' => 'یادآور و عملیات بازبینی معتبر لازم است.']);
        }

        $note = $arguments['note'] ?? '';
        if (! is_string($note) || mb_strlen(trim($note), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['note' => 'یادداشت باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        if (($rule['status'] ?? null) !== 'active' || ($snapshot['nextOccurrence'] ?? null) !== $dueDate) {
            throw ValidationException::withMessages(['due_date' => 'این تاریخ، موعد بعدی فعال یادآور نیست؛ فهرست را دوباره بررسی کنید.']);
        }
        $title = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');
        $label = $action === 'reviewed' ? 'بازبینی‌شده' : 'ردشده/انجام‌نشده';

        return [
            'operation' => self::RECURRING_OCCURRENCE_REVIEW,
            'workspace_name' => 'فضای مالی شخصی',
            'subject_name' => $title,
            'summary' => 'موعد '.$dueDate.' از یادآور «'.$title.'» به‌عنوان '.$label.' ثبت می‌شود. این کار هیچ پرداخت یا تراکنشی ایجاد نمی‌کند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringCreate(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = $this->recurring->create($actor, [
            ...$arguments,
            'idempotency_key' => $this->recurringIdempotencyKey(self::RECURRING_CREATE, $trustedContext),
        ]);
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];

        return [
            'status' => 'created',
            'title' => mb_substr((string) $rule['title'], 0, 120, 'UTF-8'),
            'type' => (string) $rule['type'],
            'amount' => (string) $rule['amount'],
            'currency' => (string) $rule['currency'],
            'cadence' => (string) $rule['cadence'],
            'next_due_date' => (string) $snapshot['nextOccurrence'],
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringStatus(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = (int) $arguments['rule_selector_id'];
        $this->recurring->updateStatus(
            $actor,
            $ruleId,
            (int) $arguments['expected_revision'],
            (string) $arguments['status'],
            $this->recurringIdempotencyKey(self::RECURRING_STATUS_UPDATE, $trustedContext),
        );
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];
        $result = [
            'status' => (string) $rule['status'],
            'title' => mb_substr((string) $rule['title'], 0, 120, 'UTF-8'),
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($snapshot['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $snapshot['nextOccurrence'];
        }

        return $result;
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringOccurrence(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = (int) $arguments['rule_selector_id'];
        $dueDate = (string) $arguments['due_date'];
        $action = (string) $arguments['action'];
        $this->recurring->reviewOccurrence(
            $actor,
            $ruleId,
            $dueDate,
            $action,
            $this->recurringIdempotencyKey(self::RECURRING_OCCURRENCE_REVIEW, $trustedContext),
            isset($arguments['note']) ? (string) $arguments['note'] : null,
        );
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $result = [
            'status' => $action,
            'title' => mb_substr((string) $snapshot['rule']['title'], 0, 120, 'UTF-8'),
            'due_date' => $dueDate,
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($snapshot['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $snapshot['nextOccurrence'];
        }

        return $result;
    }

    /** @param array<string, mixed> $trustedContext */

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringUpdate(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $revision = $arguments['expected_revision'] ?? null;
        if (! is_int($ruleId) || $ruleId < 1 || ! is_int($revision) || $revision < 1) {
            throw ValidationException::withMessages(['rule' => 'یادآور و نسخه معتبر لازم است.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        if ((int) ($rule['revision'] ?? 0) !== $revision) {
            throw ValidationException::withMessages(['expected_revision' => 'یادآور تغییر کرده است؛ فهرست را دوباره بخوانید.']);
        }
        if (! in_array($rule['type'] ?? null, ['income', 'expense'], true)
            || ! in_array($rule['status'] ?? null, ['active', 'paused'], true)) {
            throw ValidationException::withMessages(['rule' => 'فقط یادآور فعال یا متوقف‌شده درآمد/هزینه قابل ویرایش است.']);
        }

        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $cadence = $arguments['cadence'] ?? null;
        if (! in_array($cadence, ['weekly', 'biweekly', 'monthly', 'yearly'], true)) {
            throw ValidationException::withMessages(['cadence' => 'تناوب یادآور معتبر نیست.']);
        }

        $description = $arguments['description'] ?? ($rule['description'] ?? '');
        if (! is_string($description) || mb_strlen(trim($description), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['description' => 'توضیح باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $oldTitle = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');
        $currency = (string) ($rule['currency'] ?? '');
        $oldAmount = (string) ($rule['amount'] ?? '');
        return [
            'operation' => self::RECURRING_UPDATE,
            'workspace_name' => 'فضای مالی شخصی',
            'subject_name' => $title,
            'summary' => mb_substr(
                'یادآور «'.$oldTitle.'» به «'.$title.'» تغییر می‌کند؛ مبلغ '.$oldAmount.' '.$currency.' به '.$amount.' '.$currency.' و تناوب به '.$cadence.' تغییر خواهد کرد. حساب، دسته‌بندی، تاریخ‌ها و منطقه زمانی فعلی حفظ می‌شوند. هیچ پرداخت یا تراکنشی انجام نمی‌شود.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringUpdate(User $actor, array $arguments, array $trustedContext): array
    {
        // Re-read and validate immediately before the revision-checked domain write.
        $this->previewRecurringUpdate($actor, $arguments);
        $ruleId = (int) $arguments['rule_selector_id'];
        $expectedRevision = (int) $arguments['expected_revision'];
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];

        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $cadence = (string) $arguments['cadence'];
        $description = trim((string) ($arguments['description'] ?? ($rule['description'] ?? '')));

        $this->recurring->update($actor, $ruleId, $expectedRevision, [
            'idempotency_key' => $this->recurringIdempotencyKey(self::RECURRING_UPDATE, $trustedContext),
            'title' => $title,
            'type' => (string) $rule['type'],
            'amount' => $amount,
            'currency' => (string) $rule['currency'],
            'cadence' => $cadence,
            'start_date' => (string) $rule['startDate'],
            'end_date' => $rule['endDate'] ?? null,
            'timezone' => (string) $rule['timezone'],
            'financial_account_id' => $rule['financialAccountId'] === null ? null : (int) $rule['financialAccountId'],
            'destination_account_id' => null,
            'category_id' => $rule['categoryId'] === null ? null : (int) $rule['categoryId'],
            'description' => $description,
        ]);

        $updated = $this->recurring->preview($actor, $ruleId);
        $updatedRule = $updated['rule'];

        $result = [
            'status' => 'updated',
            'title' => mb_substr((string) $updatedRule['title'], 0, 120, 'UTF-8'),
            'amount' => (string) $updatedRule['amount'],
            'currency' => (string) $updatedRule['currency'],
            'cadence' => (string) $updatedRule['cadence'],
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($updated['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $updated['nextOccurrence'];
        }

        return $result;
    }

    private function recurringIdempotencyKey(string $toolKey, array $trustedContext): string
    {
        $actionId = $trustedContext['action_public_id'] ?? null;
        if (! is_string($actionId) || trim($actionId) === '' || strlen($actionId) > 128) {
            throw new AuthorizationException('A trusted action identifier is required for recurring reminder idempotency.');
        }

        return hash('sha256', 'lenya-ai-recurring:'.$toolKey.':'.$actionId);
    }

    private function requiredName(mixed $value, string $attribute): string
    {
        if (! is_string($value) || trim($value) === '' || mb_strlen(trim($value), 'UTF-8') > 120) {
            throw ValidationException::withMessages([
                $attribute => 'عنوان باید بین ۱ تا ۱۲۰ نویسه باشد.',
            ]);
        }

        return trim($value);
    }

    private function validatedAmount(mixed $value): string
    {
        if (! is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', trim($value)) !== 1
            || ! preg_match('/[1-9]/', trim($value))) {
            throw ValidationException::withMessages([
                'target_amount' => 'مبلغ هدف باید بزرگ‌تر از صفر و حداکثر با چهار رقم اعشار باشد.',
            ]);
        }

        return trim($value);
    }

    private function validatedCurrency(mixed $value): string
    {
        if (! is_string($value) || preg_match('/^[A-Z]{3}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                'currency' => 'واحد پول بودجه معتبر نیست.',
            ]);
        }

        return $value;
    }

    private function strictDate(mixed $value, string $attribute): string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                $attribute => 'تاریخ باید در قالب YYYY-MM-DD باشد.',
            ]);
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            $date = null;
        }

        if (! $date || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([
                $attribute => 'تاریخ معتبر نیست.',
            ]);
        }

        return $value;
    }

    /** @template T
     * @param callable(): T $callback
     * @return T
     */
    private function withActiveScope(Tenant $tenant, Workspace $workspace, callable $callback): mixed
    {
        $previousTenant = $this->currentTenant->get();
        $previousWorkspace = $this->currentWorkspace->get();

        try {
            $this->currentTenant->set($tenant);
            $this->currentWorkspace->set($workspace);

            return $callback();
        } finally {
            $this->currentWorkspace->set($previousWorkspace);
            $this->currentTenant->set($previousTenant);
        }
    }
}
],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'type', 'currency', 'is_active'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['cash', 'bank', 'wallet', 'other']],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}
                'title' => 'ایجاد بودجه شخصی',
                'description' => 'Create one personal budget in the authenticated owner’s private Personal Finance workspace. Requires finance.manage and the active Personal Finance entitlement. The action creates a planning record only; it does not post a ledger transaction, move money, reserve funds, pay a bill or alter an account balance. The exact budget details require a separate preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'category_id', 'target_amount', 'currency', 'starts_on', 'ends_on'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'category_name', 'target_amount', 'currency', 'starts_on', 'ends_on'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'category_name' => ['type' => 'string', 'maxLength' => 120],
                        'target_amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::GOAL_CREATE,
                'title' => 'ایجاد هدف پس‌انداز شخصی',
                'description' => 'Create a personal savings-goal planning record for one unused, active, workspace-wide personal financial account. The goal records a target amount and optional target date only; it does not transfer money, create deposits, post ledger entries or change an account balance. Requires finance.manage, Personal Finance entitlement and explicit preview approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'financial_account_id', 'target_amount'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'financial_account_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$'],
                        'target_date' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'account_name', 'target_amount', 'currency'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'account_name' => ['type' => 'string', 'maxLength' => 120],
                        'target_amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'target_date' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::BUDGET_STATUS_UPDATE,
                'title' => 'تغییر وضعیت بودجه شخصی',
                'description' => 'Activate or deactivate one budget in the authenticated owner’s private Personal Finance workspace. The exact current active state is required to reject stale requests. This changes planning metadata only; it does not create transactions, post ledger entries or move money. Requires an owner-only preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['budget_selector_id', 'expected_is_active', 'is_active'],
                    'properties' => [
                        'budget_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_is_active' => ['type' => 'boolean'],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'is_active'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::GOAL_STATUS_UPDATE,
                'title' => 'تغییر وضعیت هدف پس‌انداز شخصی',
                'description' => 'Activate or deactivate one savings goal in the authenticated owner’s private Personal Finance workspace. The service locks the goal and checks its expected current state before changing it. This changes planning metadata only; it does not move funds, create deposits, post ledger entries or alter account balances. Requires an owner-only preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['goal_selector_id', 'expected_is_active', 'is_active'],
                    'properties' => [
                        'goal_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_is_active' => ['type' => 'boolean'],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'is_active'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_CREATE,
                'title' => 'ایجاد یادآور مالی تکرارشونده',
                'description' => 'Create an income or expense reminder in the authenticated owner’s private Personal Finance workspace. Only reminder metadata is stored: this never pays, transfers, reserves money or posts ledger entries. Transfers and automatic posting are not available. Requires exact account/category selectors from personal.finance.recurring.read and explicit owner approval of the preview.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['title', 'type', 'amount', 'currency', 'cadence', 'start_date', 'timezone', 'financial_account_id', 'category_id'],
                    'properties' => [
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'start_date' => ['type' => 'string', 'format' => 'date'],
                        'end_date' => ['type' => 'string', 'format' => 'date'],
                        'timezone' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64],
                        'financial_account_id' => ['type' => 'integer', 'minimum' => 1],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'description' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'type', 'amount', 'currency', 'cadence', 'next_due_date', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_STATUS_UPDATE,
                'title' => 'توقف یا فعال‌سازی یادآور مالی',
                'description' => 'Pause an active or resume a paused reminder belonging to the authenticated owner. Cancellation is deliberately unavailable to AI. The operation changes reminder status only and never creates a transaction or moves money. Use the exact rule selector and revision from the owner’s private recurring-read tool, then require explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'expected_revision', 'status'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'status' => ['type' => 'string', 'enum' => ['paused', 'active']],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['paused', 'active']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_OCCURRENCE_REVIEW,
                'title' => 'بازبینی موعد یادآور مالی',
                'description' => 'Mark the currently due reminder occurrence as reviewed or skipped only after the owner explicitly reports that choice. It advances the reminder schedule but never pays, transfers, reserves money or creates ledger entries. Use the exact rule selector and next due date from the private recurring-read tool and require explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'due_date', 'action'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'due_date' => ['type' => 'string', 'format' => 'date'],
                        'action' => ['type' => 'string', 'enum' => ['reviewed', 'skipped']],
                        'note' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'due_date', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['reviewed', 'skipped']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'due_date' => ['type' => 'string', 'format' => 'date'],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_UPDATE,
                'title' => 'ویرایش یادآور مالی',
                'description' => 'Update the title, amount, cadence or description of an active/paused income or expense reminder owned by the authenticated user. Requires the exact rule selector and revision from personal.finance.recurring.read. The server preserves the current account, category, currency, start/end dates and timezone. Only reminder metadata changes; no ledger posting, payment, transfer, reservation or money movement occurs. Requires explicit owner approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'expected_revision', 'title', 'amount', 'cadence'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'description' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'amount', 'currency', 'cadence', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['updated']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
        ];
    }

    /** @param list<array<string, mixed>> $definitions
     * @return list<array<string, mixed>>
     */
    private function authorizedDefinitions(
        User $actor,
        Tenant $tenant,
        Workspace $workspace,
        array $definitions,
    ): array {
        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        return $definitions;
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateConversationScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $conversationId = filter_var($trustedContext['conversation_id'] ?? null, FILTER_VALIDATE_INT);

        if (($trustedContext['conversation_scope'] ?? null) !== 'private'
            || ($trustedContext['tenant'] ?? null) !== null
            || ($trustedContext['workspace'] ?? null) !== null
            || ($trustedContext['tenant_id'] ?? null) !== null
            || ($trustedContext['workspace_id'] ?? null) !== null
            || ($trustedContext['conversation_tenant_id'] ?? null) !== null
            || ($trustedContext['conversation_workspace_id'] ?? null) !== null
            || ! $actor instanceof User
            || ! is_int($conversationId)
            || $conversationId < 1) {
            throw new AuthorizationException('Personal finance writes are available only in the authenticated owner’s private conversation.');
        }

        $conversation = $this->conversations->findFor($actor, $conversationId);
        if ($conversation->scope !== 'private' || (int) $conversation->user_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The private conversation does not belong to this user.');
        }

        return $this->personalOwnerScope($actor);
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace} */
    private function personalOwnerScope(User $actor): array
    {
        $tenant = $actor->personalTenant()->first();

        if (! $tenant instanceof Tenant || (int) $tenant->personal_owner_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The authenticated user does not own a Personal Finance Tenant.');
        }

        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('personal_tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->whereNull('archived_at')
            ->first();

        if (! $workspace instanceof Workspace
            || ! $workspace->isPersonal()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || ! $tenant->users()->whereKey($actor->getKey())->wherePivot('role', 'owner')->exists()
            || ! $workspace->users()
                ->whereKey($actor->getKey())
                ->wherePivot('tenant_id', $tenant->getKey())
                ->wherePivot('role', 'owner')
                ->wherePivot('status', 'active')
                ->exists()) {
            throw new AuthorizationException('The authenticated user does not have an active owner membership in the Personal Finance workspace.');
        }

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateActionScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || ($trustedContext['personal_finance_private_action'] ?? false) !== true
            || ! $workspace->isPersonal()
            || (int) $tenant->personal_owner_id !== (int) $actor->getKey()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            throw new AuthorizationException('A trusted active private Personal Finance owner scope is required.');
        }

        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewBudgetCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $name = $this->requiredName($arguments['name'] ?? null, 'name');
        $amount = $this->validatedAmount($arguments['target_amount'] ?? null);
        $currency = $this->validatedCurrency($arguments['currency'] ?? null);
        $startsOn = $this->strictDate($arguments['starts_on'] ?? null, 'starts_on');
        $endsOn = $this->strictDate($arguments['ends_on'] ?? null, 'ends_on');

        if ($startsOn > $endsOn) {
            throw ValidationException::withMessages([
                'ends_on' => 'تاریخ پایان بودجه باید برابر یا بعد از تاریخ شروع باشد.',
            ]);
        }

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'expense')
            ->where('is_active', true)
            ->whereKey((int) ($arguments['category_id'] ?? 0))
            ->first();

        if (! $category) {
            throw ValidationException::withMessages([
                'category_id' => 'دسته‌بندی هزینه فعال و متعلق به فضای شخصی انتخاب کنید.',
            ]);
        }

        $overlap = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('category_id', $category->getKey())
            ->where('currency', $currency)
            ->where('is_active', true)
            ->whereNull('branch_id')
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn)
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'starts_on' => 'برای این دسته‌بندی و واحد پول در این بازه بودجه فعال دیگری وجود دارد.',
            ]);
        }

        return [
            'operation' => self::BUDGET_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $name,
            'summary' => mb_substr(
                'بودجه «'.$name.'» برای دسته «'.$category->name.'» با سقف '.$amount.' '.$currency.' از '.$startsOn.' تا '.$endsOn.' ایجاد می‌شود. این فقط یک برنامه بودجه است و هیچ تراکنش یا انتقال وجهی انجام نمی‌دهد.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewGoalCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $name = $this->requiredName($arguments['name'] ?? null, 'name');
        $amount = $this->validatedAmount($arguments['target_amount'] ?? null);
        $targetDate = ($arguments['target_date'] ?? null) === null
            ? null
            : $this->strictDate($arguments['target_date'], 'target_date');

        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->whereKey((int) ($arguments['financial_account_id'] ?? 0))
            ->first();

        if (! $account) {
            throw ValidationException::withMessages([
                'financial_account_id' => 'حساب شخصی فعال و بدون محدودیت شعبه انتخاب کنید.',
            ]);
        }

        if (PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->exists()) {
            throw ValidationException::withMessages([
                'financial_account_id' => 'این حساب قبلاً به یک هدف پس‌انداز اختصاص داده شده است.',
            ]);
        }

        $dateLabel = $targetDate === null ? 'بدون تاریخ هدف' : 'تا '.$targetDate;

        return [
            'operation' => self::GOAL_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $name,
            'summary' => mb_substr(
                'هدف پس‌انداز «'.$name.'» با مبلغ هدف '.$amount.' '.$account->currency.' برای حساب «'.$account->name.'» '.$dateLabel.' ایجاد می‌شود. این عملیات هیچ پولی جابه‌جا یا ثبت نمی‌کند.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeBudgetCreate(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budget = $this->createBudget->execute($workspace, $actor, $arguments);
        $category = $budget->category()->first();

        return [
            'status' => 'created',
            'name' => mb_substr((string) $budget->name, 0, 120, 'UTF-8'),
            'category_name' => mb_substr((string) ($category?->name ?? ''), 0, 120, 'UTF-8'),
            'target_amount' => (string) $budget->target_amount,
            'currency' => (string) $budget->currency,
            'starts_on' => $budget->starts_on->toDateString(),
            'ends_on' => $budget->ends_on->toDateString(),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeGoalCreate(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goal = $this->createGoal->execute($workspace, $actor, $arguments);
        $account = $goal->account()->first();

        $result = [
            'status' => 'created',
            'name' => mb_substr((string) $goal->name, 0, 120, 'UTF-8'),
            'account_name' => mb_substr((string) ($account?->name ?? ''), 0, 120, 'UTF-8'),
            'target_amount' => (string) $goal->target_amount,
            'currency' => (string) ($account?->currency ?? ''),
        ];

        if ($goal->target_date !== null) {
            $result['target_date'] = $goal->target_date->toDateString();
        }

        return $result;
    }


    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewBudgetStatus(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budgetId = $arguments['budget_selector_id'] ?? null;
        $expectedIsActive = $arguments['expected_is_active'] ?? null;
        $isActive = $arguments['is_active'] ?? null;

        if (! is_int($budgetId) || $budgetId < 1
            || ! is_bool($expectedIsActive) || ! is_bool($isActive)
            || $expectedIsActive === $isActive) {
            throw ValidationException::withMessages([
                'budget' => 'بودجه و وضعیت فعلی/مقصد معتبر و متفاوت لازم است.',
            ]);
        }

        $budget = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey($budgetId)
            ->first();

        if (! $budget) {
            throw ValidationException::withMessages([
                'budget_selector_id' => 'بودجه متعلق به فضای مالی شخصی پیدا نشد.',
            ]);
        }

        if ((bool) $budget->is_active !== $expectedIsActive) {
            throw ValidationException::withMessages([
                'expected_is_active' => 'وضعیت بودجه تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        $target = $isActive ? 'فعال' : 'غیرفعال';

        return [
            'operation' => self::BUDGET_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $budget->name, 0, 180, 'UTF-8'),
            'summary' => 'وضعیت بودجه «'.$budget->name.'» به '.$target.' تغییر می‌کند. این تغییر فقط در برنامه بودجه است و هیچ تراکنش یا جابه‌جایی وجهی انجام نمی‌دهد.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewGoalStatus(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goalId = $arguments['goal_selector_id'] ?? null;
        $expectedIsActive = $arguments['expected_is_active'] ?? null;
        $isActive = $arguments['is_active'] ?? null;

        if (! is_int($goalId) || $goalId < 1
            || ! is_bool($expectedIsActive) || ! is_bool($isActive)
            || $expectedIsActive === $isActive) {
            throw ValidationException::withMessages([
                'goal' => 'هدف پس‌انداز و وضعیت فعلی/مقصد معتبر و متفاوت لازم است.',
            ]);
        }

        $goal = PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($goalId)
            ->first();

        if (! $goal) {
            throw ValidationException::withMessages([
                'goal_selector_id' => 'هدف پس‌انداز متعلق به فضای مالی شخصی پیدا نشد.',
            ]);
        }

        if ((bool) $goal->is_active !== $expectedIsActive) {
            throw ValidationException::withMessages([
                'expected_is_active' => 'وضعیت هدف پس‌انداز تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        $target = $isActive ? 'فعال' : 'غیرفعال';

        return [
            'operation' => self::GOAL_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $goal->name, 0, 180, 'UTF-8'),
            'summary' => 'وضعیت هدف پس‌انداز «'.$goal->name.'» به '.$target.' تغییر می‌کند. هیچ پولی جابه‌جا نمی‌شود و مانده حساب تغییر نمی‌کند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeBudgetStatus(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budget = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey((int) $arguments['budget_selector_id'])
            ->firstOrFail();

        $updated = $this->setBudgetStatus->execute(
            $workspace,
            $budget,
            $actor,
            (bool) $arguments['is_active'],
            (bool) $arguments['expected_is_active'],
        );

        return [
            'status' => $updated->is_active ? 'active' : 'inactive',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'is_active' => (bool) $updated->is_active,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeGoalStatus(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goal = PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $arguments['goal_selector_id'])
            ->firstOrFail();

        $updated = $this->setGoalStatus->execute(
            $workspace,
            $goal,
            $actor,
            (bool) $arguments['is_active'],
            (bool) $arguments['expected_is_active'],
        );

        return [
            'status' => $updated->is_active ? 'active' : 'inactive',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'is_active' => (bool) $updated->is_active,
        ];
    }

    private function previewRecurringCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $type = $arguments['type'] ?? null;
        if (! in_array($type, ['income', 'expense'], true)) {
            throw ValidationException::withMessages(['type' => 'یادآور هوشمند فقط برای درآمد یا هزینه در دسترس است.']);
        }

        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $currency = $this->validatedCurrency($arguments['currency'] ?? null);
        $cadence = $arguments['cadence'] ?? null;
        if (! in_array($cadence, ['weekly', 'biweekly', 'monthly', 'yearly'], true)) {
            throw ValidationException::withMessages(['cadence' => 'تناوب یادآور معتبر نیست.']);
        }

        $startDate = $this->strictDate($arguments['start_date'] ?? null, 'start_date');
        $endDate = ($arguments['end_date'] ?? null) === null || ($arguments['end_date'] ?? '') === ''
            ? null
            : $this->strictDate($arguments['end_date'], 'end_date');
        if ($endDate !== null && $endDate < $startDate) {
            throw ValidationException::withMessages(['end_date' => 'تاریخ پایان نمی‌تواند پیش از تاریخ شروع باشد.']);
        }

        $timezone = $arguments['timezone'] ?? null;
        if (! is_string($timezone) || ! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw ValidationException::withMessages(['timezone' => 'منطقه زمانی یادآور معتبر نیست.']);
        }

        $accountId = $arguments['financial_account_id'] ?? null;
        $categoryId = $arguments['category_id'] ?? null;
        if (! is_int($accountId) || $accountId < 1 || ! is_int($categoryId) || $categoryId < 1) {
            throw ValidationException::withMessages(['financial_account_id' => 'یک حساب و دسته‌بندی معتبر انتخاب کنید.']);
        }

        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->whereKey($accountId)
            ->first();
        if (! $account || (string) $account->currency !== $currency) {
            throw ValidationException::withMessages(['financial_account_id' => 'حساب فعال شخصی با واحد پول انتخاب‌شده پیدا نشد.']);
        }

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->where('type', $type)
            ->whereKey($categoryId)
            ->first();
        if (! $category) {
            throw ValidationException::withMessages(['category_id' => 'دسته‌بندی فعال و هم‌نوع با یادآور پیدا نشد.']);
        }

        $description = $arguments['description'] ?? '';
        if (! is_string($description) || mb_strlen(trim($description), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['description' => 'توضیح باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $cadenceLabel = match ($cadence) {
            'weekly' => 'هفتگی',
            'biweekly' => 'هر دو هفته',
            'monthly' => 'ماهانه',
            'yearly' => 'سالانه',
        };
        $endLabel = $endDate === null ? 'بدون تاریخ پایان' : 'تا '.$endDate;

        return [
            'operation' => self::RECURRING_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $title,
            'summary' => mb_substr(
                'یادآور '.$type.' «'.$title.'» با مبلغ '.$amount.' '.$currency.' به‌صورت '.$cadenceLabel.' از '.$startDate.' '.$endLabel.' برای حساب «'.$account->name.'» و دسته «'.$category->name.'» ثبت می‌شود. این فقط یادآور است و هیچ پرداخت یا تراکنشی انجام نمی‌دهد.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringStatus(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $revision = $arguments['expected_revision'] ?? null;
        $status = $arguments['status'] ?? null;
        if (! is_int($ruleId) || $ruleId < 1 || ! is_int($revision) || $revision < 1
            || ! in_array($status, ['paused', 'active'], true)) {
            throw ValidationException::withMessages(['rule' => 'یادآور، نسخه و وضعیت معتبر لازم است.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        $current = $rule['status'] ?? null;
        if ((int) ($rule['revision'] ?? 0) !== $revision) {
            throw ValidationException::withMessages(['expected_revision' => 'یادآور تغییر کرده است؛ فهرست را دوباره بخوانید.']);
        }
        $allowed = match ($current) {
            'active' => ['paused'],
            'paused' => ['active'],
            default => [],
        };
        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => 'تغییر وضعیت انتخاب‌شده مجاز نیست.']);
        }

        $title = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');

        return [
            'operation' => self::RECURRING_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) ($snapshot['rule']['workspace_name'] ?? 'فضای مالی شخصی'), 0, 180, 'UTF-8'),
            'subject_name' => $title,
            'summary' => $status === 'paused'
                ? 'یادآور «'.$title.'» متوقف می‌شود؛ هیچ پرداخت یا ثبت تراکنشی انجام نخواهد شد.'
                : 'یادآور «'.$title.'» دوباره فعال می‌شود؛ اجرای آن همچنان فقط یادآوری است و پرداخت خودکار ندارد.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringOccurrence(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $action = $arguments['action'] ?? null;
        $dueDate = $this->strictDate($arguments['due_date'] ?? null, 'due_date');
        if (! is_int($ruleId) || $ruleId < 1 || ! in_array($action, ['reviewed', 'skipped'], true)) {
            throw ValidationException::withMessages(['rule' => 'یادآور و عملیات بازبینی معتبر لازم است.']);
        }

        $note = $arguments['note'] ?? '';
        if (! is_string($note) || mb_strlen(trim($note), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['note' => 'یادداشت باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        if (($rule['status'] ?? null) !== 'active' || ($snapshot['nextOccurrence'] ?? null) !== $dueDate) {
            throw ValidationException::withMessages(['due_date' => 'این تاریخ، موعد بعدی فعال یادآور نیست؛ فهرست را دوباره بررسی کنید.']);
        }
        $title = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');
        $label = $action === 'reviewed' ? 'بازبینی‌شده' : 'ردشده/انجام‌نشده';

        return [
            'operation' => self::RECURRING_OCCURRENCE_REVIEW,
            'workspace_name' => 'فضای مالی شخصی',
            'subject_name' => $title,
            'summary' => 'موعد '.$dueDate.' از یادآور «'.$title.'» به‌عنوان '.$label.' ثبت می‌شود. این کار هیچ پرداخت یا تراکنشی ایجاد نمی‌کند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringCreate(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = $this->recurring->create($actor, [
            ...$arguments,
            'idempotency_key' => $this->recurringIdempotencyKey(self::RECURRING_CREATE, $trustedContext),
        ]);
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];

        return [
            'status' => 'created',
            'title' => mb_substr((string) $rule['title'], 0, 120, 'UTF-8'),
            'type' => (string) $rule['type'],
            'amount' => (string) $rule['amount'],
            'currency' => (string) $rule['currency'],
            'cadence' => (string) $rule['cadence'],
            'next_due_date' => (string) $snapshot['nextOccurrence'],
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringStatus(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = (int) $arguments['rule_selector_id'];
        $this->recurring->updateStatus(
            $actor,
            $ruleId,
            (int) $arguments['expected_revision'],
            (string) $arguments['status'],
            $this->recurringIdempotencyKey(self::RECURRING_STATUS_UPDATE, $trustedContext),
        );
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];
        $result = [
            'status' => (string) $rule['status'],
            'title' => mb_substr((string) $rule['title'], 0, 120, 'UTF-8'),
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($snapshot['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $snapshot['nextOccurrence'];
        }

        return $result;
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringOccurrence(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = (int) $arguments['rule_selector_id'];
        $dueDate = (string) $arguments['due_date'];
        $action = (string) $arguments['action'];
        $this->recurring->reviewOccurrence(
            $actor,
            $ruleId,
            $dueDate,
            $action,
            $this->recurringIdempotencyKey(self::RECURRING_OCCURRENCE_REVIEW, $trustedContext),
            isset($arguments['note']) ? (string) $arguments['note'] : null,
        );
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $result = [
            'status' => $action,
            'title' => mb_substr((string) $snapshot['rule']['title'], 0, 120, 'UTF-8'),
            'due_date' => $dueDate,
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($snapshot['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $snapshot['nextOccurrence'];
        }

        return $result;
    }

    /** @param array<string, mixed> $trustedContext */

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringUpdate(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $revision = $arguments['expected_revision'] ?? null;
        if (! is_int($ruleId) || $ruleId < 1 || ! is_int($revision) || $revision < 1) {
            throw ValidationException::withMessages(['rule' => 'یادآور و نسخه معتبر لازم است.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        if ((int) ($rule['revision'] ?? 0) !== $revision) {
            throw ValidationException::withMessages(['expected_revision' => 'یادآور تغییر کرده است؛ فهرست را دوباره بخوانید.']);
        }
        if (! in_array($rule['type'] ?? null, ['income', 'expense'], true)
            || ! in_array($rule['status'] ?? null, ['active', 'paused'], true)) {
            throw ValidationException::withMessages(['rule' => 'فقط یادآور فعال یا متوقف‌شده درآمد/هزینه قابل ویرایش است.']);
        }

        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $cadence = $arguments['cadence'] ?? null;
        if (! in_array($cadence, ['weekly', 'biweekly', 'monthly', 'yearly'], true)) {
            throw ValidationException::withMessages(['cadence' => 'تناوب یادآور معتبر نیست.']);
        }

        $description = $arguments['description'] ?? ($rule['description'] ?? '');
        if (! is_string($description) || mb_strlen(trim($description), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['description' => 'توضیح باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $oldTitle = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');
        $currency = (string) ($rule['currency'] ?? '');
        $oldAmount = (string) ($rule['amount'] ?? '');
        return [
            'operation' => self::RECURRING_UPDATE,
            'workspace_name' => 'فضای مالی شخصی',
            'subject_name' => $title,
            'summary' => mb_substr(
                'یادآور «'.$oldTitle.'» به «'.$title.'» تغییر می‌کند؛ مبلغ '.$oldAmount.' '.$currency.' به '.$amount.' '.$currency.' و تناوب به '.$cadence.' تغییر خواهد کرد. حساب، دسته‌بندی، تاریخ‌ها و منطقه زمانی فعلی حفظ می‌شوند. هیچ پرداخت یا تراکنشی انجام نمی‌شود.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringUpdate(User $actor, array $arguments, array $trustedContext): array
    {
        // Re-read and validate immediately before the revision-checked domain write.
        $this->previewRecurringUpdate($actor, $arguments);
        $ruleId = (int) $arguments['rule_selector_id'];
        $expectedRevision = (int) $arguments['expected_revision'];
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];

        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $cadence = (string) $arguments['cadence'];
        $description = trim((string) ($arguments['description'] ?? ($rule['description'] ?? '')));

        $this->recurring->update($actor, $ruleId, $expectedRevision, [
            'idempotency_key' => $this->recurringIdempotencyKey(self::RECURRING_UPDATE, $trustedContext),
            'title' => $title,
            'type' => (string) $rule['type'],
            'amount' => $amount,
            'currency' => (string) $rule['currency'],
            'cadence' => $cadence,
            'start_date' => (string) $rule['startDate'],
            'end_date' => $rule['endDate'] ?? null,
            'timezone' => (string) $rule['timezone'],
            'financial_account_id' => $rule['financialAccountId'] === null ? null : (int) $rule['financialAccountId'],
            'destination_account_id' => null,
            'category_id' => $rule['categoryId'] === null ? null : (int) $rule['categoryId'],
            'description' => $description,
        ]);

        $updated = $this->recurring->preview($actor, $ruleId);
        $updatedRule = $updated['rule'];

        $result = [
            'status' => 'updated',
            'title' => mb_substr((string) $updatedRule['title'], 0, 120, 'UTF-8'),
            'amount' => (string) $updatedRule['amount'],
            'currency' => (string) $updatedRule['currency'],
            'cadence' => (string) $updatedRule['cadence'],
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($updated['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $updated['nextOccurrence'];
        }

        return $result;
    }

    private function recurringIdempotencyKey(string $toolKey, array $trustedContext): string
    {
        $actionId = $trustedContext['action_public_id'] ?? null;
        if (! is_string($actionId) || trim($actionId) === '' || strlen($actionId) > 128) {
            throw new AuthorizationException('A trusted action identifier is required for recurring reminder idempotency.');
        }

        return hash('sha256', 'lenya-ai-recurring:'.$toolKey.':'.$actionId);
    }

    private function requiredName(mixed $value, string $attribute): string
    {
        if (! is_string($value) || trim($value) === '' || mb_strlen(trim($value), 'UTF-8') > 120) {
            throw ValidationException::withMessages([
                $attribute => 'عنوان باید بین ۱ تا ۱۲۰ نویسه باشد.',
            ]);
        }

        return trim($value);
    }

    private function validatedAmount(mixed $value): string
    {
        if (! is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', trim($value)) !== 1
            || ! preg_match('/[1-9]/', trim($value))) {
            throw ValidationException::withMessages([
                'target_amount' => 'مبلغ هدف باید بزرگ‌تر از صفر و حداکثر با چهار رقم اعشار باشد.',
            ]);
        }

        return trim($value);
    }

    private function validatedCurrency(mixed $value): string
    {
        if (! is_string($value) || preg_match('/^[A-Z]{3}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                'currency' => 'واحد پول بودجه معتبر نیست.',
            ]);
        }

        return $value;
    }

    private function strictDate(mixed $value, string $attribute): string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                $attribute => 'تاریخ باید در قالب YYYY-MM-DD باشد.',
            ]);
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            $date = null;
        }

        if (! $date || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([
                $attribute => 'تاریخ معتبر نیست.',
            ]);
        }

        return $value;
    }

    /** @template T
     * @param callable(): T $callback
     * @return T
     */
    private function withActiveScope(Tenant $tenant, Workspace $workspace, callable $callback): mixed
    {
        $previousTenant = $this->currentTenant->get();
        $previousWorkspace = $this->currentWorkspace->get();

        try {
            $this->currentTenant->set($tenant);
            $this->currentWorkspace->set($workspace);

            return $callback();
        } finally {
            $this->currentWorkspace->set($previousWorkspace);
            $this->currentTenant->set($previousTenant);
        }
    }
}
],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::ACCOUNT_UPDATE,
                'title' => 'تغییر نام حساب مالی شخصی',
                'description' => 'Change only the display name of one personal financial account belonging to the authenticated owner. The exact selector and opaque revision from personal.finance.accounts.read are required. Account type, currency, institution/reference metadata and branch scope are preserved. The action never changes transactions, balances or bank credentials and requires a fresh preview plus explicit owner approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['account_selector_id', 'expected_revision', 'name'],
                    'properties' => [
                        'account_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}
                'title' => 'ایجاد بودجه شخصی',
                'description' => 'Create one personal budget in the authenticated owner’s private Personal Finance workspace. Requires finance.manage and the active Personal Finance entitlement. The action creates a planning record only; it does not post a ledger transaction, move money, reserve funds, pay a bill or alter an account balance. The exact budget details require a separate preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'category_id', 'target_amount', 'currency', 'starts_on', 'ends_on'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'category_name', 'target_amount', 'currency', 'starts_on', 'ends_on'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'category_name' => ['type' => 'string', 'maxLength' => 120],
                        'target_amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::GOAL_CREATE,
                'title' => 'ایجاد هدف پس‌انداز شخصی',
                'description' => 'Create a personal savings-goal planning record for one unused, active, workspace-wide personal financial account. The goal records a target amount and optional target date only; it does not transfer money, create deposits, post ledger entries or change an account balance. Requires finance.manage, Personal Finance entitlement and explicit preview approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'financial_account_id', 'target_amount'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'financial_account_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$'],
                        'target_date' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'account_name', 'target_amount', 'currency'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'account_name' => ['type' => 'string', 'maxLength' => 120],
                        'target_amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'target_date' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::BUDGET_STATUS_UPDATE,
                'title' => 'تغییر وضعیت بودجه شخصی',
                'description' => 'Activate or deactivate one budget in the authenticated owner’s private Personal Finance workspace. The exact current active state is required to reject stale requests. This changes planning metadata only; it does not create transactions, post ledger entries or move money. Requires an owner-only preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['budget_selector_id', 'expected_is_active', 'is_active'],
                    'properties' => [
                        'budget_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_is_active' => ['type' => 'boolean'],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'is_active'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::GOAL_STATUS_UPDATE,
                'title' => 'تغییر وضعیت هدف پس‌انداز شخصی',
                'description' => 'Activate or deactivate one savings goal in the authenticated owner’s private Personal Finance workspace. The service locks the goal and checks its expected current state before changing it. This changes planning metadata only; it does not move funds, create deposits, post ledger entries or alter account balances. Requires an owner-only preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['goal_selector_id', 'expected_is_active', 'is_active'],
                    'properties' => [
                        'goal_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_is_active' => ['type' => 'boolean'],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'is_active'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_CREATE,
                'title' => 'ایجاد یادآور مالی تکرارشونده',
                'description' => 'Create an income or expense reminder in the authenticated owner’s private Personal Finance workspace. Only reminder metadata is stored: this never pays, transfers, reserves money or posts ledger entries. Transfers and automatic posting are not available. Requires exact account/category selectors from personal.finance.recurring.read and explicit owner approval of the preview.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['title', 'type', 'amount', 'currency', 'cadence', 'start_date', 'timezone', 'financial_account_id', 'category_id'],
                    'properties' => [
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'start_date' => ['type' => 'string', 'format' => 'date'],
                        'end_date' => ['type' => 'string', 'format' => 'date'],
                        'timezone' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64],
                        'financial_account_id' => ['type' => 'integer', 'minimum' => 1],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'description' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'type', 'amount', 'currency', 'cadence', 'next_due_date', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_STATUS_UPDATE,
                'title' => 'توقف یا فعال‌سازی یادآور مالی',
                'description' => 'Pause an active or resume a paused reminder belonging to the authenticated owner. Cancellation is deliberately unavailable to AI. The operation changes reminder status only and never creates a transaction or moves money. Use the exact rule selector and revision from the owner’s private recurring-read tool, then require explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'expected_revision', 'status'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'status' => ['type' => 'string', 'enum' => ['paused', 'active']],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['paused', 'active']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_OCCURRENCE_REVIEW,
                'title' => 'بازبینی موعد یادآور مالی',
                'description' => 'Mark the currently due reminder occurrence as reviewed or skipped only after the owner explicitly reports that choice. It advances the reminder schedule but never pays, transfers, reserves money or creates ledger entries. Use the exact rule selector and next due date from the private recurring-read tool and require explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'due_date', 'action'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'due_date' => ['type' => 'string', 'format' => 'date'],
                        'action' => ['type' => 'string', 'enum' => ['reviewed', 'skipped']],
                        'note' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'due_date', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['reviewed', 'skipped']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'due_date' => ['type' => 'string', 'format' => 'date'],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_UPDATE,
                'title' => 'ویرایش یادآور مالی',
                'description' => 'Update the title, amount, cadence or description of an active/paused income or expense reminder owned by the authenticated user. Requires the exact rule selector and revision from personal.finance.recurring.read. The server preserves the current account, category, currency, start/end dates and timezone. Only reminder metadata changes; no ledger posting, payment, transfer, reservation or money movement occurs. Requires explicit owner approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'expected_revision', 'title', 'amount', 'cadence'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'description' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'amount', 'currency', 'cadence', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['updated']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
        ];
    }

    /** @param list<array<string, mixed>> $definitions
     * @return list<array<string, mixed>>
     */
    private function authorizedDefinitions(
        User $actor,
        Tenant $tenant,
        Workspace $workspace,
        array $definitions,
    ): array {
        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        return $definitions;
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateConversationScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $conversationId = filter_var($trustedContext['conversation_id'] ?? null, FILTER_VALIDATE_INT);

        if (($trustedContext['conversation_scope'] ?? null) !== 'private'
            || ($trustedContext['tenant'] ?? null) !== null
            || ($trustedContext['workspace'] ?? null) !== null
            || ($trustedContext['tenant_id'] ?? null) !== null
            || ($trustedContext['workspace_id'] ?? null) !== null
            || ($trustedContext['conversation_tenant_id'] ?? null) !== null
            || ($trustedContext['conversation_workspace_id'] ?? null) !== null
            || ! $actor instanceof User
            || ! is_int($conversationId)
            || $conversationId < 1) {
            throw new AuthorizationException('Personal finance writes are available only in the authenticated owner’s private conversation.');
        }

        $conversation = $this->conversations->findFor($actor, $conversationId);
        if ($conversation->scope !== 'private' || (int) $conversation->user_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The private conversation does not belong to this user.');
        }

        return $this->personalOwnerScope($actor);
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace} */
    private function personalOwnerScope(User $actor): array
    {
        $tenant = $actor->personalTenant()->first();

        if (! $tenant instanceof Tenant || (int) $tenant->personal_owner_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The authenticated user does not own a Personal Finance Tenant.');
        }

        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('personal_tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->whereNull('archived_at')
            ->first();

        if (! $workspace instanceof Workspace
            || ! $workspace->isPersonal()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || ! $tenant->users()->whereKey($actor->getKey())->wherePivot('role', 'owner')->exists()
            || ! $workspace->users()
                ->whereKey($actor->getKey())
                ->wherePivot('tenant_id', $tenant->getKey())
                ->wherePivot('role', 'owner')
                ->wherePivot('status', 'active')
                ->exists()) {
            throw new AuthorizationException('The authenticated user does not have an active owner membership in the Personal Finance workspace.');
        }

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateActionScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || ($trustedContext['personal_finance_private_action'] ?? false) !== true
            || ! $workspace->isPersonal()
            || (int) $tenant->personal_owner_id !== (int) $actor->getKey()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            throw new AuthorizationException('A trusted active private Personal Finance owner scope is required.');
        }

        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewBudgetCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $name = $this->requiredName($arguments['name'] ?? null, 'name');
        $amount = $this->validatedAmount($arguments['target_amount'] ?? null);
        $currency = $this->validatedCurrency($arguments['currency'] ?? null);
        $startsOn = $this->strictDate($arguments['starts_on'] ?? null, 'starts_on');
        $endsOn = $this->strictDate($arguments['ends_on'] ?? null, 'ends_on');

        if ($startsOn > $endsOn) {
            throw ValidationException::withMessages([
                'ends_on' => 'تاریخ پایان بودجه باید برابر یا بعد از تاریخ شروع باشد.',
            ]);
        }

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'expense')
            ->where('is_active', true)
            ->whereKey((int) ($arguments['category_id'] ?? 0))
            ->first();

        if (! $category) {
            throw ValidationException::withMessages([
                'category_id' => 'دسته‌بندی هزینه فعال و متعلق به فضای شخصی انتخاب کنید.',
            ]);
        }

        $overlap = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('category_id', $category->getKey())
            ->where('currency', $currency)
            ->where('is_active', true)
            ->whereNull('branch_id')
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn)
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'starts_on' => 'برای این دسته‌بندی و واحد پول در این بازه بودجه فعال دیگری وجود دارد.',
            ]);
        }

        return [
            'operation' => self::BUDGET_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $name,
            'summary' => mb_substr(
                'بودجه «'.$name.'» برای دسته «'.$category->name.'» با سقف '.$amount.' '.$currency.' از '.$startsOn.' تا '.$endsOn.' ایجاد می‌شود. این فقط یک برنامه بودجه است و هیچ تراکنش یا انتقال وجهی انجام نمی‌دهد.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewGoalCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $name = $this->requiredName($arguments['name'] ?? null, 'name');
        $amount = $this->validatedAmount($arguments['target_amount'] ?? null);
        $targetDate = ($arguments['target_date'] ?? null) === null
            ? null
            : $this->strictDate($arguments['target_date'], 'target_date');

        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->whereKey((int) ($arguments['financial_account_id'] ?? 0))
            ->first();

        if (! $account) {
            throw ValidationException::withMessages([
                'financial_account_id' => 'حساب شخصی فعال و بدون محدودیت شعبه انتخاب کنید.',
            ]);
        }

        if (PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->exists()) {
            throw ValidationException::withMessages([
                'financial_account_id' => 'این حساب قبلاً به یک هدف پس‌انداز اختصاص داده شده است.',
            ]);
        }

        $dateLabel = $targetDate === null ? 'بدون تاریخ هدف' : 'تا '.$targetDate;

        return [
            'operation' => self::GOAL_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $name,
            'summary' => mb_substr(
                'هدف پس‌انداز «'.$name.'» با مبلغ هدف '.$amount.' '.$account->currency.' برای حساب «'.$account->name.'» '.$dateLabel.' ایجاد می‌شود. این عملیات هیچ پولی جابه‌جا یا ثبت نمی‌کند.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeBudgetCreate(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budget = $this->createBudget->execute($workspace, $actor, $arguments);
        $category = $budget->category()->first();

        return [
            'status' => 'created',
            'name' => mb_substr((string) $budget->name, 0, 120, 'UTF-8'),
            'category_name' => mb_substr((string) ($category?->name ?? ''), 0, 120, 'UTF-8'),
            'target_amount' => (string) $budget->target_amount,
            'currency' => (string) $budget->currency,
            'starts_on' => $budget->starts_on->toDateString(),
            'ends_on' => $budget->ends_on->toDateString(),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeGoalCreate(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goal = $this->createGoal->execute($workspace, $actor, $arguments);
        $account = $goal->account()->first();

        $result = [
            'status' => 'created',
            'name' => mb_substr((string) $goal->name, 0, 120, 'UTF-8'),
            'account_name' => mb_substr((string) ($account?->name ?? ''), 0, 120, 'UTF-8'),
            'target_amount' => (string) $goal->target_amount,
            'currency' => (string) ($account?->currency ?? ''),
        ];

        if ($goal->target_date !== null) {
            $result['target_date'] = $goal->target_date->toDateString();
        }

        return $result;
    }


    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewBudgetStatus(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budgetId = $arguments['budget_selector_id'] ?? null;
        $expectedIsActive = $arguments['expected_is_active'] ?? null;
        $isActive = $arguments['is_active'] ?? null;

        if (! is_int($budgetId) || $budgetId < 1
            || ! is_bool($expectedIsActive) || ! is_bool($isActive)
            || $expectedIsActive === $isActive) {
            throw ValidationException::withMessages([
                'budget' => 'بودجه و وضعیت فعلی/مقصد معتبر و متفاوت لازم است.',
            ]);
        }

        $budget = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey($budgetId)
            ->first();

        if (! $budget) {
            throw ValidationException::withMessages([
                'budget_selector_id' => 'بودجه متعلق به فضای مالی شخصی پیدا نشد.',
            ]);
        }

        if ((bool) $budget->is_active !== $expectedIsActive) {
            throw ValidationException::withMessages([
                'expected_is_active' => 'وضعیت بودجه تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        $target = $isActive ? 'فعال' : 'غیرفعال';

        return [
            'operation' => self::BUDGET_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $budget->name, 0, 180, 'UTF-8'),
            'summary' => 'وضعیت بودجه «'.$budget->name.'» به '.$target.' تغییر می‌کند. این تغییر فقط در برنامه بودجه است و هیچ تراکنش یا جابه‌جایی وجهی انجام نمی‌دهد.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewGoalStatus(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goalId = $arguments['goal_selector_id'] ?? null;
        $expectedIsActive = $arguments['expected_is_active'] ?? null;
        $isActive = $arguments['is_active'] ?? null;

        if (! is_int($goalId) || $goalId < 1
            || ! is_bool($expectedIsActive) || ! is_bool($isActive)
            || $expectedIsActive === $isActive) {
            throw ValidationException::withMessages([
                'goal' => 'هدف پس‌انداز و وضعیت فعلی/مقصد معتبر و متفاوت لازم است.',
            ]);
        }

        $goal = PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($goalId)
            ->first();

        if (! $goal) {
            throw ValidationException::withMessages([
                'goal_selector_id' => 'هدف پس‌انداز متعلق به فضای مالی شخصی پیدا نشد.',
            ]);
        }

        if ((bool) $goal->is_active !== $expectedIsActive) {
            throw ValidationException::withMessages([
                'expected_is_active' => 'وضعیت هدف پس‌انداز تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        $target = $isActive ? 'فعال' : 'غیرفعال';

        return [
            'operation' => self::GOAL_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $goal->name, 0, 180, 'UTF-8'),
            'summary' => 'وضعیت هدف پس‌انداز «'.$goal->name.'» به '.$target.' تغییر می‌کند. هیچ پولی جابه‌جا نمی‌شود و مانده حساب تغییر نمی‌کند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeBudgetStatus(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budget = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey((int) $arguments['budget_selector_id'])
            ->firstOrFail();

        $updated = $this->setBudgetStatus->execute(
            $workspace,
            $budget,
            $actor,
            (bool) $arguments['is_active'],
            (bool) $arguments['expected_is_active'],
        );

        return [
            'status' => $updated->is_active ? 'active' : 'inactive',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'is_active' => (bool) $updated->is_active,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeGoalStatus(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goal = PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $arguments['goal_selector_id'])
            ->firstOrFail();

        $updated = $this->setGoalStatus->execute(
            $workspace,
            $goal,
            $actor,
            (bool) $arguments['is_active'],
            (bool) $arguments['expected_is_active'],
        );

        return [
            'status' => $updated->is_active ? 'active' : 'inactive',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'is_active' => (bool) $updated->is_active,
        ];
    }

    private function previewRecurringCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $type = $arguments['type'] ?? null;
        if (! in_array($type, ['income', 'expense'], true)) {
            throw ValidationException::withMessages(['type' => 'یادآور هوشمند فقط برای درآمد یا هزینه در دسترس است.']);
        }

        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $currency = $this->validatedCurrency($arguments['currency'] ?? null);
        $cadence = $arguments['cadence'] ?? null;
        if (! in_array($cadence, ['weekly', 'biweekly', 'monthly', 'yearly'], true)) {
            throw ValidationException::withMessages(['cadence' => 'تناوب یادآور معتبر نیست.']);
        }

        $startDate = $this->strictDate($arguments['start_date'] ?? null, 'start_date');
        $endDate = ($arguments['end_date'] ?? null) === null || ($arguments['end_date'] ?? '') === ''
            ? null
            : $this->strictDate($arguments['end_date'], 'end_date');
        if ($endDate !== null && $endDate < $startDate) {
            throw ValidationException::withMessages(['end_date' => 'تاریخ پایان نمی‌تواند پیش از تاریخ شروع باشد.']);
        }

        $timezone = $arguments['timezone'] ?? null;
        if (! is_string($timezone) || ! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw ValidationException::withMessages(['timezone' => 'منطقه زمانی یادآور معتبر نیست.']);
        }

        $accountId = $arguments['financial_account_id'] ?? null;
        $categoryId = $arguments['category_id'] ?? null;
        if (! is_int($accountId) || $accountId < 1 || ! is_int($categoryId) || $categoryId < 1) {
            throw ValidationException::withMessages(['financial_account_id' => 'یک حساب و دسته‌بندی معتبر انتخاب کنید.']);
        }

        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->whereKey($accountId)
            ->first();
        if (! $account || (string) $account->currency !== $currency) {
            throw ValidationException::withMessages(['financial_account_id' => 'حساب فعال شخصی با واحد پول انتخاب‌شده پیدا نشد.']);
        }

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->where('type', $type)
            ->whereKey($categoryId)
            ->first();
        if (! $category) {
            throw ValidationException::withMessages(['category_id' => 'دسته‌بندی فعال و هم‌نوع با یادآور پیدا نشد.']);
        }

        $description = $arguments['description'] ?? '';
        if (! is_string($description) || mb_strlen(trim($description), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['description' => 'توضیح باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $cadenceLabel = match ($cadence) {
            'weekly' => 'هفتگی',
            'biweekly' => 'هر دو هفته',
            'monthly' => 'ماهانه',
            'yearly' => 'سالانه',
        };
        $endLabel = $endDate === null ? 'بدون تاریخ پایان' : 'تا '.$endDate;

        return [
            'operation' => self::RECURRING_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $title,
            'summary' => mb_substr(
                'یادآور '.$type.' «'.$title.'» با مبلغ '.$amount.' '.$currency.' به‌صورت '.$cadenceLabel.' از '.$startDate.' '.$endLabel.' برای حساب «'.$account->name.'» و دسته «'.$category->name.'» ثبت می‌شود. این فقط یادآور است و هیچ پرداخت یا تراکنشی انجام نمی‌دهد.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringStatus(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $revision = $arguments['expected_revision'] ?? null;
        $status = $arguments['status'] ?? null;
        if (! is_int($ruleId) || $ruleId < 1 || ! is_int($revision) || $revision < 1
            || ! in_array($status, ['paused', 'active'], true)) {
            throw ValidationException::withMessages(['rule' => 'یادآور، نسخه و وضعیت معتبر لازم است.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        $current = $rule['status'] ?? null;
        if ((int) ($rule['revision'] ?? 0) !== $revision) {
            throw ValidationException::withMessages(['expected_revision' => 'یادآور تغییر کرده است؛ فهرست را دوباره بخوانید.']);
        }
        $allowed = match ($current) {
            'active' => ['paused'],
            'paused' => ['active'],
            default => [],
        };
        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => 'تغییر وضعیت انتخاب‌شده مجاز نیست.']);
        }

        $title = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');

        return [
            'operation' => self::RECURRING_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) ($snapshot['rule']['workspace_name'] ?? 'فضای مالی شخصی'), 0, 180, 'UTF-8'),
            'subject_name' => $title,
            'summary' => $status === 'paused'
                ? 'یادآور «'.$title.'» متوقف می‌شود؛ هیچ پرداخت یا ثبت تراکنشی انجام نخواهد شد.'
                : 'یادآور «'.$title.'» دوباره فعال می‌شود؛ اجرای آن همچنان فقط یادآوری است و پرداخت خودکار ندارد.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringOccurrence(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $action = $arguments['action'] ?? null;
        $dueDate = $this->strictDate($arguments['due_date'] ?? null, 'due_date');
        if (! is_int($ruleId) || $ruleId < 1 || ! in_array($action, ['reviewed', 'skipped'], true)) {
            throw ValidationException::withMessages(['rule' => 'یادآور و عملیات بازبینی معتبر لازم است.']);
        }

        $note = $arguments['note'] ?? '';
        if (! is_string($note) || mb_strlen(trim($note), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['note' => 'یادداشت باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        if (($rule['status'] ?? null) !== 'active' || ($snapshot['nextOccurrence'] ?? null) !== $dueDate) {
            throw ValidationException::withMessages(['due_date' => 'این تاریخ، موعد بعدی فعال یادآور نیست؛ فهرست را دوباره بررسی کنید.']);
        }
        $title = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');
        $label = $action === 'reviewed' ? 'بازبینی‌شده' : 'ردشده/انجام‌نشده';

        return [
            'operation' => self::RECURRING_OCCURRENCE_REVIEW,
            'workspace_name' => 'فضای مالی شخصی',
            'subject_name' => $title,
            'summary' => 'موعد '.$dueDate.' از یادآور «'.$title.'» به‌عنوان '.$label.' ثبت می‌شود. این کار هیچ پرداخت یا تراکنشی ایجاد نمی‌کند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringCreate(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = $this->recurring->create($actor, [
            ...$arguments,
            'idempotency_key' => $this->recurringIdempotencyKey(self::RECURRING_CREATE, $trustedContext),
        ]);
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];

        return [
            'status' => 'created',
            'title' => mb_substr((string) $rule['title'], 0, 120, 'UTF-8'),
            'type' => (string) $rule['type'],
            'amount' => (string) $rule['amount'],
            'currency' => (string) $rule['currency'],
            'cadence' => (string) $rule['cadence'],
            'next_due_date' => (string) $snapshot['nextOccurrence'],
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringStatus(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = (int) $arguments['rule_selector_id'];
        $this->recurring->updateStatus(
            $actor,
            $ruleId,
            (int) $arguments['expected_revision'],
            (string) $arguments['status'],
            $this->recurringIdempotencyKey(self::RECURRING_STATUS_UPDATE, $trustedContext),
        );
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];
        $result = [
            'status' => (string) $rule['status'],
            'title' => mb_substr((string) $rule['title'], 0, 120, 'UTF-8'),
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($snapshot['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $snapshot['nextOccurrence'];
        }

        return $result;
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringOccurrence(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = (int) $arguments['rule_selector_id'];
        $dueDate = (string) $arguments['due_date'];
        $action = (string) $arguments['action'];
        $this->recurring->reviewOccurrence(
            $actor,
            $ruleId,
            $dueDate,
            $action,
            $this->recurringIdempotencyKey(self::RECURRING_OCCURRENCE_REVIEW, $trustedContext),
            isset($arguments['note']) ? (string) $arguments['note'] : null,
        );
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $result = [
            'status' => $action,
            'title' => mb_substr((string) $snapshot['rule']['title'], 0, 120, 'UTF-8'),
            'due_date' => $dueDate,
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($snapshot['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $snapshot['nextOccurrence'];
        }

        return $result;
    }

    /** @param array<string, mixed> $trustedContext */

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringUpdate(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $revision = $arguments['expected_revision'] ?? null;
        if (! is_int($ruleId) || $ruleId < 1 || ! is_int($revision) || $revision < 1) {
            throw ValidationException::withMessages(['rule' => 'یادآور و نسخه معتبر لازم است.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        if ((int) ($rule['revision'] ?? 0) !== $revision) {
            throw ValidationException::withMessages(['expected_revision' => 'یادآور تغییر کرده است؛ فهرست را دوباره بخوانید.']);
        }
        if (! in_array($rule['type'] ?? null, ['income', 'expense'], true)
            || ! in_array($rule['status'] ?? null, ['active', 'paused'], true)) {
            throw ValidationException::withMessages(['rule' => 'فقط یادآور فعال یا متوقف‌شده درآمد/هزینه قابل ویرایش است.']);
        }

        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $cadence = $arguments['cadence'] ?? null;
        if (! in_array($cadence, ['weekly', 'biweekly', 'monthly', 'yearly'], true)) {
            throw ValidationException::withMessages(['cadence' => 'تناوب یادآور معتبر نیست.']);
        }

        $description = $arguments['description'] ?? ($rule['description'] ?? '');
        if (! is_string($description) || mb_strlen(trim($description), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['description' => 'توضیح باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $oldTitle = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');
        $currency = (string) ($rule['currency'] ?? '');
        $oldAmount = (string) ($rule['amount'] ?? '');
        return [
            'operation' => self::RECURRING_UPDATE,
            'workspace_name' => 'فضای مالی شخصی',
            'subject_name' => $title,
            'summary' => mb_substr(
                'یادآور «'.$oldTitle.'» به «'.$title.'» تغییر می‌کند؛ مبلغ '.$oldAmount.' '.$currency.' به '.$amount.' '.$currency.' و تناوب به '.$cadence.' تغییر خواهد کرد. حساب، دسته‌بندی، تاریخ‌ها و منطقه زمانی فعلی حفظ می‌شوند. هیچ پرداخت یا تراکنشی انجام نمی‌شود.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringUpdate(User $actor, array $arguments, array $trustedContext): array
    {
        // Re-read and validate immediately before the revision-checked domain write.
        $this->previewRecurringUpdate($actor, $arguments);
        $ruleId = (int) $arguments['rule_selector_id'];
        $expectedRevision = (int) $arguments['expected_revision'];
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];

        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $cadence = (string) $arguments['cadence'];
        $description = trim((string) ($arguments['description'] ?? ($rule['description'] ?? '')));

        $this->recurring->update($actor, $ruleId, $expectedRevision, [
            'idempotency_key' => $this->recurringIdempotencyKey(self::RECURRING_UPDATE, $trustedContext),
            'title' => $title,
            'type' => (string) $rule['type'],
            'amount' => $amount,
            'currency' => (string) $rule['currency'],
            'cadence' => $cadence,
            'start_date' => (string) $rule['startDate'],
            'end_date' => $rule['endDate'] ?? null,
            'timezone' => (string) $rule['timezone'],
            'financial_account_id' => $rule['financialAccountId'] === null ? null : (int) $rule['financialAccountId'],
            'destination_account_id' => null,
            'category_id' => $rule['categoryId'] === null ? null : (int) $rule['categoryId'],
            'description' => $description,
        ]);

        $updated = $this->recurring->preview($actor, $ruleId);
        $updatedRule = $updated['rule'];

        $result = [
            'status' => 'updated',
            'title' => mb_substr((string) $updatedRule['title'], 0, 120, 'UTF-8'),
            'amount' => (string) $updatedRule['amount'],
            'currency' => (string) $updatedRule['currency'],
            'cadence' => (string) $updatedRule['cadence'],
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($updated['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $updated['nextOccurrence'];
        }

        return $result;
    }

    private function recurringIdempotencyKey(string $toolKey, array $trustedContext): string
    {
        $actionId = $trustedContext['action_public_id'] ?? null;
        if (! is_string($actionId) || trim($actionId) === '' || strlen($actionId) > 128) {
            throw new AuthorizationException('A trusted action identifier is required for recurring reminder idempotency.');
        }

        return hash('sha256', 'lenya-ai-recurring:'.$toolKey.':'.$actionId);
    }

    private function requiredName(mixed $value, string $attribute): string
    {
        if (! is_string($value) || trim($value) === '' || mb_strlen(trim($value), 'UTF-8') > 120) {
            throw ValidationException::withMessages([
                $attribute => 'عنوان باید بین ۱ تا ۱۲۰ نویسه باشد.',
            ]);
        }

        return trim($value);
    }

    private function validatedAmount(mixed $value): string
    {
        if (! is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', trim($value)) !== 1
            || ! preg_match('/[1-9]/', trim($value))) {
            throw ValidationException::withMessages([
                'target_amount' => 'مبلغ هدف باید بزرگ‌تر از صفر و حداکثر با چهار رقم اعشار باشد.',
            ]);
        }

        return trim($value);
    }

    private function validatedCurrency(mixed $value): string
    {
        if (! is_string($value) || preg_match('/^[A-Z]{3}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                'currency' => 'واحد پول بودجه معتبر نیست.',
            ]);
        }

        return $value;
    }

    private function strictDate(mixed $value, string $attribute): string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                $attribute => 'تاریخ باید در قالب YYYY-MM-DD باشد.',
            ]);
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            $date = null;
        }

        if (! $date || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([
                $attribute => 'تاریخ معتبر نیست.',
            ]);
        }

        return $value;
    }

    /** @template T
     * @param callable(): T $callback
     * @return T
     */
    private function withActiveScope(Tenant $tenant, Workspace $workspace, callable $callback): mixed
    {
        $previousTenant = $this->currentTenant->get();
        $previousWorkspace = $this->currentWorkspace->get();

        try {
            $this->currentTenant->set($tenant);
            $this->currentWorkspace->set($workspace);

            return $callback();
        } finally {
            $this->currentWorkspace->set($previousWorkspace);
            $this->currentTenant->set($previousTenant);
        }
    }
}
],
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'type', 'currency', 'is_active'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['updated']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['cash', 'bank', 'wallet', 'other']],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}
                'title' => 'ایجاد بودجه شخصی',
                'description' => 'Create one personal budget in the authenticated owner’s private Personal Finance workspace. Requires finance.manage and the active Personal Finance entitlement. The action creates a planning record only; it does not post a ledger transaction, move money, reserve funds, pay a bill or alter an account balance. The exact budget details require a separate preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'category_id', 'target_amount', 'currency', 'starts_on', 'ends_on'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'category_name', 'target_amount', 'currency', 'starts_on', 'ends_on'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'category_name' => ['type' => 'string', 'maxLength' => 120],
                        'target_amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::GOAL_CREATE,
                'title' => 'ایجاد هدف پس‌انداز شخصی',
                'description' => 'Create a personal savings-goal planning record for one unused, active, workspace-wide personal financial account. The goal records a target amount and optional target date only; it does not transfer money, create deposits, post ledger entries or change an account balance. Requires finance.manage, Personal Finance entitlement and explicit preview approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'financial_account_id', 'target_amount'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'financial_account_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$'],
                        'target_date' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'account_name', 'target_amount', 'currency'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'account_name' => ['type' => 'string', 'maxLength' => 120],
                        'target_amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'target_date' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::BUDGET_STATUS_UPDATE,
                'title' => 'تغییر وضعیت بودجه شخصی',
                'description' => 'Activate or deactivate one budget in the authenticated owner’s private Personal Finance workspace. The exact current active state is required to reject stale requests. This changes planning metadata only; it does not create transactions, post ledger entries or move money. Requires an owner-only preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['budget_selector_id', 'expected_is_active', 'is_active'],
                    'properties' => [
                        'budget_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_is_active' => ['type' => 'boolean'],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'is_active'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::GOAL_STATUS_UPDATE,
                'title' => 'تغییر وضعیت هدف پس‌انداز شخصی',
                'description' => 'Activate or deactivate one savings goal in the authenticated owner’s private Personal Finance workspace. The service locks the goal and checks its expected current state before changing it. This changes planning metadata only; it does not move funds, create deposits, post ledger entries or alter account balances. Requires an owner-only preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['goal_selector_id', 'expected_is_active', 'is_active'],
                    'properties' => [
                        'goal_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_is_active' => ['type' => 'boolean'],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'is_active'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_CREATE,
                'title' => 'ایجاد یادآور مالی تکرارشونده',
                'description' => 'Create an income or expense reminder in the authenticated owner’s private Personal Finance workspace. Only reminder metadata is stored: this never pays, transfers, reserves money or posts ledger entries. Transfers and automatic posting are not available. Requires exact account/category selectors from personal.finance.recurring.read and explicit owner approval of the preview.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['title', 'type', 'amount', 'currency', 'cadence', 'start_date', 'timezone', 'financial_account_id', 'category_id'],
                    'properties' => [
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'start_date' => ['type' => 'string', 'format' => 'date'],
                        'end_date' => ['type' => 'string', 'format' => 'date'],
                        'timezone' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64],
                        'financial_account_id' => ['type' => 'integer', 'minimum' => 1],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'description' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'type', 'amount', 'currency', 'cadence', 'next_due_date', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_STATUS_UPDATE,
                'title' => 'توقف یا فعال‌سازی یادآور مالی',
                'description' => 'Pause an active or resume a paused reminder belonging to the authenticated owner. Cancellation is deliberately unavailable to AI. The operation changes reminder status only and never creates a transaction or moves money. Use the exact rule selector and revision from the owner’s private recurring-read tool, then require explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'expected_revision', 'status'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'status' => ['type' => 'string', 'enum' => ['paused', 'active']],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['paused', 'active']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_OCCURRENCE_REVIEW,
                'title' => 'بازبینی موعد یادآور مالی',
                'description' => 'Mark the currently due reminder occurrence as reviewed or skipped only after the owner explicitly reports that choice. It advances the reminder schedule but never pays, transfers, reserves money or creates ledger entries. Use the exact rule selector and next due date from the private recurring-read tool and require explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'due_date', 'action'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'due_date' => ['type' => 'string', 'format' => 'date'],
                        'action' => ['type' => 'string', 'enum' => ['reviewed', 'skipped']],
                        'note' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'due_date', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['reviewed', 'skipped']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'due_date' => ['type' => 'string', 'format' => 'date'],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_UPDATE,
                'title' => 'ویرایش یادآور مالی',
                'description' => 'Update the title, amount, cadence or description of an active/paused income or expense reminder owned by the authenticated user. Requires the exact rule selector and revision from personal.finance.recurring.read. The server preserves the current account, category, currency, start/end dates and timezone. Only reminder metadata changes; no ledger posting, payment, transfer, reservation or money movement occurs. Requires explicit owner approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'expected_revision', 'title', 'amount', 'cadence'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'description' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'amount', 'currency', 'cadence', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['updated']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
        ];
    }

    /** @param list<array<string, mixed>> $definitions
     * @return list<array<string, mixed>>
     */
    private function authorizedDefinitions(
        User $actor,
        Tenant $tenant,
        Workspace $workspace,
        array $definitions,
    ): array {
        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        return $definitions;
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateConversationScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $conversationId = filter_var($trustedContext['conversation_id'] ?? null, FILTER_VALIDATE_INT);

        if (($trustedContext['conversation_scope'] ?? null) !== 'private'
            || ($trustedContext['tenant'] ?? null) !== null
            || ($trustedContext['workspace'] ?? null) !== null
            || ($trustedContext['tenant_id'] ?? null) !== null
            || ($trustedContext['workspace_id'] ?? null) !== null
            || ($trustedContext['conversation_tenant_id'] ?? null) !== null
            || ($trustedContext['conversation_workspace_id'] ?? null) !== null
            || ! $actor instanceof User
            || ! is_int($conversationId)
            || $conversationId < 1) {
            throw new AuthorizationException('Personal finance writes are available only in the authenticated owner’s private conversation.');
        }

        $conversation = $this->conversations->findFor($actor, $conversationId);
        if ($conversation->scope !== 'private' || (int) $conversation->user_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The private conversation does not belong to this user.');
        }

        return $this->personalOwnerScope($actor);
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace} */
    private function personalOwnerScope(User $actor): array
    {
        $tenant = $actor->personalTenant()->first();

        if (! $tenant instanceof Tenant || (int) $tenant->personal_owner_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The authenticated user does not own a Personal Finance Tenant.');
        }

        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('personal_tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->whereNull('archived_at')
            ->first();

        if (! $workspace instanceof Workspace
            || ! $workspace->isPersonal()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || ! $tenant->users()->whereKey($actor->getKey())->wherePivot('role', 'owner')->exists()
            || ! $workspace->users()
                ->whereKey($actor->getKey())
                ->wherePivot('tenant_id', $tenant->getKey())
                ->wherePivot('role', 'owner')
                ->wherePivot('status', 'active')
                ->exists()) {
            throw new AuthorizationException('The authenticated user does not have an active owner membership in the Personal Finance workspace.');
        }

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateActionScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || ($trustedContext['personal_finance_private_action'] ?? false) !== true
            || ! $workspace->isPersonal()
            || (int) $tenant->personal_owner_id !== (int) $actor->getKey()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            throw new AuthorizationException('A trusted active private Personal Finance owner scope is required.');
        }

        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewBudgetCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $name = $this->requiredName($arguments['name'] ?? null, 'name');
        $amount = $this->validatedAmount($arguments['target_amount'] ?? null);
        $currency = $this->validatedCurrency($arguments['currency'] ?? null);
        $startsOn = $this->strictDate($arguments['starts_on'] ?? null, 'starts_on');
        $endsOn = $this->strictDate($arguments['ends_on'] ?? null, 'ends_on');

        if ($startsOn > $endsOn) {
            throw ValidationException::withMessages([
                'ends_on' => 'تاریخ پایان بودجه باید برابر یا بعد از تاریخ شروع باشد.',
            ]);
        }

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'expense')
            ->where('is_active', true)
            ->whereKey((int) ($arguments['category_id'] ?? 0))
            ->first();

        if (! $category) {
            throw ValidationException::withMessages([
                'category_id' => 'دسته‌بندی هزینه فعال و متعلق به فضای شخصی انتخاب کنید.',
            ]);
        }

        $overlap = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('category_id', $category->getKey())
            ->where('currency', $currency)
            ->where('is_active', true)
            ->whereNull('branch_id')
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn)
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'starts_on' => 'برای این دسته‌بندی و واحد پول در این بازه بودجه فعال دیگری وجود دارد.',
            ]);
        }

        return [
            'operation' => self::BUDGET_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $name,
            'summary' => mb_substr(
                'بودجه «'.$name.'» برای دسته «'.$category->name.'» با سقف '.$amount.' '.$currency.' از '.$startsOn.' تا '.$endsOn.' ایجاد می‌شود. این فقط یک برنامه بودجه است و هیچ تراکنش یا انتقال وجهی انجام نمی‌دهد.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewGoalCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $name = $this->requiredName($arguments['name'] ?? null, 'name');
        $amount = $this->validatedAmount($arguments['target_amount'] ?? null);
        $targetDate = ($arguments['target_date'] ?? null) === null
            ? null
            : $this->strictDate($arguments['target_date'], 'target_date');

        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->whereKey((int) ($arguments['financial_account_id'] ?? 0))
            ->first();

        if (! $account) {
            throw ValidationException::withMessages([
                'financial_account_id' => 'حساب شخصی فعال و بدون محدودیت شعبه انتخاب کنید.',
            ]);
        }

        if (PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->exists()) {
            throw ValidationException::withMessages([
                'financial_account_id' => 'این حساب قبلاً به یک هدف پس‌انداز اختصاص داده شده است.',
            ]);
        }

        $dateLabel = $targetDate === null ? 'بدون تاریخ هدف' : 'تا '.$targetDate;

        return [
            'operation' => self::GOAL_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $name,
            'summary' => mb_substr(
                'هدف پس‌انداز «'.$name.'» با مبلغ هدف '.$amount.' '.$account->currency.' برای حساب «'.$account->name.'» '.$dateLabel.' ایجاد می‌شود. این عملیات هیچ پولی جابه‌جا یا ثبت نمی‌کند.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeBudgetCreate(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budget = $this->createBudget->execute($workspace, $actor, $arguments);
        $category = $budget->category()->first();

        return [
            'status' => 'created',
            'name' => mb_substr((string) $budget->name, 0, 120, 'UTF-8'),
            'category_name' => mb_substr((string) ($category?->name ?? ''), 0, 120, 'UTF-8'),
            'target_amount' => (string) $budget->target_amount,
            'currency' => (string) $budget->currency,
            'starts_on' => $budget->starts_on->toDateString(),
            'ends_on' => $budget->ends_on->toDateString(),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeGoalCreate(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goal = $this->createGoal->execute($workspace, $actor, $arguments);
        $account = $goal->account()->first();

        $result = [
            'status' => 'created',
            'name' => mb_substr((string) $goal->name, 0, 120, 'UTF-8'),
            'account_name' => mb_substr((string) ($account?->name ?? ''), 0, 120, 'UTF-8'),
            'target_amount' => (string) $goal->target_amount,
            'currency' => (string) ($account?->currency ?? ''),
        ];

        if ($goal->target_date !== null) {
            $result['target_date'] = $goal->target_date->toDateString();
        }

        return $result;
    }


    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewBudgetStatus(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budgetId = $arguments['budget_selector_id'] ?? null;
        $expectedIsActive = $arguments['expected_is_active'] ?? null;
        $isActive = $arguments['is_active'] ?? null;

        if (! is_int($budgetId) || $budgetId < 1
            || ! is_bool($expectedIsActive) || ! is_bool($isActive)
            || $expectedIsActive === $isActive) {
            throw ValidationException::withMessages([
                'budget' => 'بودجه و وضعیت فعلی/مقصد معتبر و متفاوت لازم است.',
            ]);
        }

        $budget = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey($budgetId)
            ->first();

        if (! $budget) {
            throw ValidationException::withMessages([
                'budget_selector_id' => 'بودجه متعلق به فضای مالی شخصی پیدا نشد.',
            ]);
        }

        if ((bool) $budget->is_active !== $expectedIsActive) {
            throw ValidationException::withMessages([
                'expected_is_active' => 'وضعیت بودجه تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        $target = $isActive ? 'فعال' : 'غیرفعال';

        return [
            'operation' => self::BUDGET_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $budget->name, 0, 180, 'UTF-8'),
            'summary' => 'وضعیت بودجه «'.$budget->name.'» به '.$target.' تغییر می‌کند. این تغییر فقط در برنامه بودجه است و هیچ تراکنش یا جابه‌جایی وجهی انجام نمی‌دهد.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewGoalStatus(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goalId = $arguments['goal_selector_id'] ?? null;
        $expectedIsActive = $arguments['expected_is_active'] ?? null;
        $isActive = $arguments['is_active'] ?? null;

        if (! is_int($goalId) || $goalId < 1
            || ! is_bool($expectedIsActive) || ! is_bool($isActive)
            || $expectedIsActive === $isActive) {
            throw ValidationException::withMessages([
                'goal' => 'هدف پس‌انداز و وضعیت فعلی/مقصد معتبر و متفاوت لازم است.',
            ]);
        }

        $goal = PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($goalId)
            ->first();

        if (! $goal) {
            throw ValidationException::withMessages([
                'goal_selector_id' => 'هدف پس‌انداز متعلق به فضای مالی شخصی پیدا نشد.',
            ]);
        }

        if ((bool) $goal->is_active !== $expectedIsActive) {
            throw ValidationException::withMessages([
                'expected_is_active' => 'وضعیت هدف پس‌انداز تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        $target = $isActive ? 'فعال' : 'غیرفعال';

        return [
            'operation' => self::GOAL_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $goal->name, 0, 180, 'UTF-8'),
            'summary' => 'وضعیت هدف پس‌انداز «'.$goal->name.'» به '.$target.' تغییر می‌کند. هیچ پولی جابه‌جا نمی‌شود و مانده حساب تغییر نمی‌کند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeBudgetStatus(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budget = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey((int) $arguments['budget_selector_id'])
            ->firstOrFail();

        $updated = $this->setBudgetStatus->execute(
            $workspace,
            $budget,
            $actor,
            (bool) $arguments['is_active'],
            (bool) $arguments['expected_is_active'],
        );

        return [
            'status' => $updated->is_active ? 'active' : 'inactive',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'is_active' => (bool) $updated->is_active,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeGoalStatus(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goal = PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $arguments['goal_selector_id'])
            ->firstOrFail();

        $updated = $this->setGoalStatus->execute(
            $workspace,
            $goal,
            $actor,
            (bool) $arguments['is_active'],
            (bool) $arguments['expected_is_active'],
        );

        return [
            'status' => $updated->is_active ? 'active' : 'inactive',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'is_active' => (bool) $updated->is_active,
        ];
    }

    private function previewRecurringCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $type = $arguments['type'] ?? null;
        if (! in_array($type, ['income', 'expense'], true)) {
            throw ValidationException::withMessages(['type' => 'یادآور هوشمند فقط برای درآمد یا هزینه در دسترس است.']);
        }

        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $currency = $this->validatedCurrency($arguments['currency'] ?? null);
        $cadence = $arguments['cadence'] ?? null;
        if (! in_array($cadence, ['weekly', 'biweekly', 'monthly', 'yearly'], true)) {
            throw ValidationException::withMessages(['cadence' => 'تناوب یادآور معتبر نیست.']);
        }

        $startDate = $this->strictDate($arguments['start_date'] ?? null, 'start_date');
        $endDate = ($arguments['end_date'] ?? null) === null || ($arguments['end_date'] ?? '') === ''
            ? null
            : $this->strictDate($arguments['end_date'], 'end_date');
        if ($endDate !== null && $endDate < $startDate) {
            throw ValidationException::withMessages(['end_date' => 'تاریخ پایان نمی‌تواند پیش از تاریخ شروع باشد.']);
        }

        $timezone = $arguments['timezone'] ?? null;
        if (! is_string($timezone) || ! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw ValidationException::withMessages(['timezone' => 'منطقه زمانی یادآور معتبر نیست.']);
        }

        $accountId = $arguments['financial_account_id'] ?? null;
        $categoryId = $arguments['category_id'] ?? null;
        if (! is_int($accountId) || $accountId < 1 || ! is_int($categoryId) || $categoryId < 1) {
            throw ValidationException::withMessages(['financial_account_id' => 'یک حساب و دسته‌بندی معتبر انتخاب کنید.']);
        }

        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->whereKey($accountId)
            ->first();
        if (! $account || (string) $account->currency !== $currency) {
            throw ValidationException::withMessages(['financial_account_id' => 'حساب فعال شخصی با واحد پول انتخاب‌شده پیدا نشد.']);
        }

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->where('type', $type)
            ->whereKey($categoryId)
            ->first();
        if (! $category) {
            throw ValidationException::withMessages(['category_id' => 'دسته‌بندی فعال و هم‌نوع با یادآور پیدا نشد.']);
        }

        $description = $arguments['description'] ?? '';
        if (! is_string($description) || mb_strlen(trim($description), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['description' => 'توضیح باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $cadenceLabel = match ($cadence) {
            'weekly' => 'هفتگی',
            'biweekly' => 'هر دو هفته',
            'monthly' => 'ماهانه',
            'yearly' => 'سالانه',
        };
        $endLabel = $endDate === null ? 'بدون تاریخ پایان' : 'تا '.$endDate;

        return [
            'operation' => self::RECURRING_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $title,
            'summary' => mb_substr(
                'یادآور '.$type.' «'.$title.'» با مبلغ '.$amount.' '.$currency.' به‌صورت '.$cadenceLabel.' از '.$startDate.' '.$endLabel.' برای حساب «'.$account->name.'» و دسته «'.$category->name.'» ثبت می‌شود. این فقط یادآور است و هیچ پرداخت یا تراکنشی انجام نمی‌دهد.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringStatus(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $revision = $arguments['expected_revision'] ?? null;
        $status = $arguments['status'] ?? null;
        if (! is_int($ruleId) || $ruleId < 1 || ! is_int($revision) || $revision < 1
            || ! in_array($status, ['paused', 'active'], true)) {
            throw ValidationException::withMessages(['rule' => 'یادآور، نسخه و وضعیت معتبر لازم است.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        $current = $rule['status'] ?? null;
        if ((int) ($rule['revision'] ?? 0) !== $revision) {
            throw ValidationException::withMessages(['expected_revision' => 'یادآور تغییر کرده است؛ فهرست را دوباره بخوانید.']);
        }
        $allowed = match ($current) {
            'active' => ['paused'],
            'paused' => ['active'],
            default => [],
        };
        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => 'تغییر وضعیت انتخاب‌شده مجاز نیست.']);
        }

        $title = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');

        return [
            'operation' => self::RECURRING_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) ($snapshot['rule']['workspace_name'] ?? 'فضای مالی شخصی'), 0, 180, 'UTF-8'),
            'subject_name' => $title,
            'summary' => $status === 'paused'
                ? 'یادآور «'.$title.'» متوقف می‌شود؛ هیچ پرداخت یا ثبت تراکنشی انجام نخواهد شد.'
                : 'یادآور «'.$title.'» دوباره فعال می‌شود؛ اجرای آن همچنان فقط یادآوری است و پرداخت خودکار ندارد.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringOccurrence(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $action = $arguments['action'] ?? null;
        $dueDate = $this->strictDate($arguments['due_date'] ?? null, 'due_date');
        if (! is_int($ruleId) || $ruleId < 1 || ! in_array($action, ['reviewed', 'skipped'], true)) {
            throw ValidationException::withMessages(['rule' => 'یادآور و عملیات بازبینی معتبر لازم است.']);
        }

        $note = $arguments['note'] ?? '';
        if (! is_string($note) || mb_strlen(trim($note), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['note' => 'یادداشت باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        if (($rule['status'] ?? null) !== 'active' || ($snapshot['nextOccurrence'] ?? null) !== $dueDate) {
            throw ValidationException::withMessages(['due_date' => 'این تاریخ، موعد بعدی فعال یادآور نیست؛ فهرست را دوباره بررسی کنید.']);
        }
        $title = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');
        $label = $action === 'reviewed' ? 'بازبینی‌شده' : 'ردشده/انجام‌نشده';

        return [
            'operation' => self::RECURRING_OCCURRENCE_REVIEW,
            'workspace_name' => 'فضای مالی شخصی',
            'subject_name' => $title,
            'summary' => 'موعد '.$dueDate.' از یادآور «'.$title.'» به‌عنوان '.$label.' ثبت می‌شود. این کار هیچ پرداخت یا تراکنشی ایجاد نمی‌کند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringCreate(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = $this->recurring->create($actor, [
            ...$arguments,
            'idempotency_key' => $this->recurringIdempotencyKey(self::RECURRING_CREATE, $trustedContext),
        ]);
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];

        return [
            'status' => 'created',
            'title' => mb_substr((string) $rule['title'], 0, 120, 'UTF-8'),
            'type' => (string) $rule['type'],
            'amount' => (string) $rule['amount'],
            'currency' => (string) $rule['currency'],
            'cadence' => (string) $rule['cadence'],
            'next_due_date' => (string) $snapshot['nextOccurrence'],
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringStatus(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = (int) $arguments['rule_selector_id'];
        $this->recurring->updateStatus(
            $actor,
            $ruleId,
            (int) $arguments['expected_revision'],
            (string) $arguments['status'],
            $this->recurringIdempotencyKey(self::RECURRING_STATUS_UPDATE, $trustedContext),
        );
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];
        $result = [
            'status' => (string) $rule['status'],
            'title' => mb_substr((string) $rule['title'], 0, 120, 'UTF-8'),
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($snapshot['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $snapshot['nextOccurrence'];
        }

        return $result;
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringOccurrence(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = (int) $arguments['rule_selector_id'];
        $dueDate = (string) $arguments['due_date'];
        $action = (string) $arguments['action'];
        $this->recurring->reviewOccurrence(
            $actor,
            $ruleId,
            $dueDate,
            $action,
            $this->recurringIdempotencyKey(self::RECURRING_OCCURRENCE_REVIEW, $trustedContext),
            isset($arguments['note']) ? (string) $arguments['note'] : null,
        );
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $result = [
            'status' => $action,
            'title' => mb_substr((string) $snapshot['rule']['title'], 0, 120, 'UTF-8'),
            'due_date' => $dueDate,
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($snapshot['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $snapshot['nextOccurrence'];
        }

        return $result;
    }

    /** @param array<string, mixed> $trustedContext */

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringUpdate(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $revision = $arguments['expected_revision'] ?? null;
        if (! is_int($ruleId) || $ruleId < 1 || ! is_int($revision) || $revision < 1) {
            throw ValidationException::withMessages(['rule' => 'یادآور و نسخه معتبر لازم است.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        if ((int) ($rule['revision'] ?? 0) !== $revision) {
            throw ValidationException::withMessages(['expected_revision' => 'یادآور تغییر کرده است؛ فهرست را دوباره بخوانید.']);
        }
        if (! in_array($rule['type'] ?? null, ['income', 'expense'], true)
            || ! in_array($rule['status'] ?? null, ['active', 'paused'], true)) {
            throw ValidationException::withMessages(['rule' => 'فقط یادآور فعال یا متوقف‌شده درآمد/هزینه قابل ویرایش است.']);
        }

        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $cadence = $arguments['cadence'] ?? null;
        if (! in_array($cadence, ['weekly', 'biweekly', 'monthly', 'yearly'], true)) {
            throw ValidationException::withMessages(['cadence' => 'تناوب یادآور معتبر نیست.']);
        }

        $description = $arguments['description'] ?? ($rule['description'] ?? '');
        if (! is_string($description) || mb_strlen(trim($description), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['description' => 'توضیح باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $oldTitle = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');
        $currency = (string) ($rule['currency'] ?? '');
        $oldAmount = (string) ($rule['amount'] ?? '');
        return [
            'operation' => self::RECURRING_UPDATE,
            'workspace_name' => 'فضای مالی شخصی',
            'subject_name' => $title,
            'summary' => mb_substr(
                'یادآور «'.$oldTitle.'» به «'.$title.'» تغییر می‌کند؛ مبلغ '.$oldAmount.' '.$currency.' به '.$amount.' '.$currency.' و تناوب به '.$cadence.' تغییر خواهد کرد. حساب، دسته‌بندی، تاریخ‌ها و منطقه زمانی فعلی حفظ می‌شوند. هیچ پرداخت یا تراکنشی انجام نمی‌شود.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringUpdate(User $actor, array $arguments, array $trustedContext): array
    {
        // Re-read and validate immediately before the revision-checked domain write.
        $this->previewRecurringUpdate($actor, $arguments);
        $ruleId = (int) $arguments['rule_selector_id'];
        $expectedRevision = (int) $arguments['expected_revision'];
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];

        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $cadence = (string) $arguments['cadence'];
        $description = trim((string) ($arguments['description'] ?? ($rule['description'] ?? '')));

        $this->recurring->update($actor, $ruleId, $expectedRevision, [
            'idempotency_key' => $this->recurringIdempotencyKey(self::RECURRING_UPDATE, $trustedContext),
            'title' => $title,
            'type' => (string) $rule['type'],
            'amount' => $amount,
            'currency' => (string) $rule['currency'],
            'cadence' => $cadence,
            'start_date' => (string) $rule['startDate'],
            'end_date' => $rule['endDate'] ?? null,
            'timezone' => (string) $rule['timezone'],
            'financial_account_id' => $rule['financialAccountId'] === null ? null : (int) $rule['financialAccountId'],
            'destination_account_id' => null,
            'category_id' => $rule['categoryId'] === null ? null : (int) $rule['categoryId'],
            'description' => $description,
        ]);

        $updated = $this->recurring->preview($actor, $ruleId);
        $updatedRule = $updated['rule'];

        $result = [
            'status' => 'updated',
            'title' => mb_substr((string) $updatedRule['title'], 0, 120, 'UTF-8'),
            'amount' => (string) $updatedRule['amount'],
            'currency' => (string) $updatedRule['currency'],
            'cadence' => (string) $updatedRule['cadence'],
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($updated['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $updated['nextOccurrence'];
        }

        return $result;
    }

    private function recurringIdempotencyKey(string $toolKey, array $trustedContext): string
    {
        $actionId = $trustedContext['action_public_id'] ?? null;
        if (! is_string($actionId) || trim($actionId) === '' || strlen($actionId) > 128) {
            throw new AuthorizationException('A trusted action identifier is required for recurring reminder idempotency.');
        }

        return hash('sha256', 'lenya-ai-recurring:'.$toolKey.':'.$actionId);
    }

    private function requiredName(mixed $value, string $attribute): string
    {
        if (! is_string($value) || trim($value) === '' || mb_strlen(trim($value), 'UTF-8') > 120) {
            throw ValidationException::withMessages([
                $attribute => 'عنوان باید بین ۱ تا ۱۲۰ نویسه باشد.',
            ]);
        }

        return trim($value);
    }

    private function validatedAmount(mixed $value): string
    {
        if (! is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', trim($value)) !== 1
            || ! preg_match('/[1-9]/', trim($value))) {
            throw ValidationException::withMessages([
                'target_amount' => 'مبلغ هدف باید بزرگ‌تر از صفر و حداکثر با چهار رقم اعشار باشد.',
            ]);
        }

        return trim($value);
    }

    private function validatedCurrency(mixed $value): string
    {
        if (! is_string($value) || preg_match('/^[A-Z]{3}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                'currency' => 'واحد پول بودجه معتبر نیست.',
            ]);
        }

        return $value;
    }

    private function strictDate(mixed $value, string $attribute): string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                $attribute => 'تاریخ باید در قالب YYYY-MM-DD باشد.',
            ]);
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            $date = null;
        }

        if (! $date || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([
                $attribute => 'تاریخ معتبر نیست.',
            ]);
        }

        return $value;
    }

    /** @template T
     * @param callable(): T $callback
     * @return T
     */
    private function withActiveScope(Tenant $tenant, Workspace $workspace, callable $callback): mixed
    {
        $previousTenant = $this->currentTenant->get();
        $previousWorkspace = $this->currentWorkspace->get();

        try {
            $this->currentTenant->set($tenant);
            $this->currentWorkspace->set($workspace);

            return $callback();
        } finally {
            $this->currentWorkspace->set($previousWorkspace);
            $this->currentTenant->set($previousTenant);
        }
    }
}
],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::ACCOUNT_STATUS_UPDATE,
                'title' => 'فعال‌سازی یا غیرفعال‌سازی حساب شخصی',
                'description' => 'Activate or deactivate one personal financial account owned by the authenticated user. Requires the exact current revision from personal.finance.accounts.read and a fresh preview. This changes account availability only; it does not edit or reverse historical transactions, alter balances, move funds or reveal bank metadata. The owner must explicitly approve the transition.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['account_selector_id', 'expected_revision', 'is_active'],
                    'properties' => [
                        'account_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}
                'title' => 'ایجاد بودجه شخصی',
                'description' => 'Create one personal budget in the authenticated owner’s private Personal Finance workspace. Requires finance.manage and the active Personal Finance entitlement. The action creates a planning record only; it does not post a ledger transaction, move money, reserve funds, pay a bill or alter an account balance. The exact budget details require a separate preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'category_id', 'target_amount', 'currency', 'starts_on', 'ends_on'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'category_name', 'target_amount', 'currency', 'starts_on', 'ends_on'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'category_name' => ['type' => 'string', 'maxLength' => 120],
                        'target_amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::GOAL_CREATE,
                'title' => 'ایجاد هدف پس‌انداز شخصی',
                'description' => 'Create a personal savings-goal planning record for one unused, active, workspace-wide personal financial account. The goal records a target amount and optional target date only; it does not transfer money, create deposits, post ledger entries or change an account balance. Requires finance.manage, Personal Finance entitlement and explicit preview approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'financial_account_id', 'target_amount'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'financial_account_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$'],
                        'target_date' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'account_name', 'target_amount', 'currency'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'account_name' => ['type' => 'string', 'maxLength' => 120],
                        'target_amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'target_date' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::BUDGET_STATUS_UPDATE,
                'title' => 'تغییر وضعیت بودجه شخصی',
                'description' => 'Activate or deactivate one budget in the authenticated owner’s private Personal Finance workspace. The exact current active state is required to reject stale requests. This changes planning metadata only; it does not create transactions, post ledger entries or move money. Requires an owner-only preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['budget_selector_id', 'expected_is_active', 'is_active'],
                    'properties' => [
                        'budget_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_is_active' => ['type' => 'boolean'],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'is_active'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::GOAL_STATUS_UPDATE,
                'title' => 'تغییر وضعیت هدف پس‌انداز شخصی',
                'description' => 'Activate or deactivate one savings goal in the authenticated owner’s private Personal Finance workspace. The service locks the goal and checks its expected current state before changing it. This changes planning metadata only; it does not move funds, create deposits, post ledger entries or alter account balances. Requires an owner-only preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['goal_selector_id', 'expected_is_active', 'is_active'],
                    'properties' => [
                        'goal_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_is_active' => ['type' => 'boolean'],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'is_active'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_CREATE,
                'title' => 'ایجاد یادآور مالی تکرارشونده',
                'description' => 'Create an income or expense reminder in the authenticated owner’s private Personal Finance workspace. Only reminder metadata is stored: this never pays, transfers, reserves money or posts ledger entries. Transfers and automatic posting are not available. Requires exact account/category selectors from personal.finance.recurring.read and explicit owner approval of the preview.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['title', 'type', 'amount', 'currency', 'cadence', 'start_date', 'timezone', 'financial_account_id', 'category_id'],
                    'properties' => [
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'start_date' => ['type' => 'string', 'format' => 'date'],
                        'end_date' => ['type' => 'string', 'format' => 'date'],
                        'timezone' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64],
                        'financial_account_id' => ['type' => 'integer', 'minimum' => 1],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'description' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'type', 'amount', 'currency', 'cadence', 'next_due_date', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_STATUS_UPDATE,
                'title' => 'توقف یا فعال‌سازی یادآور مالی',
                'description' => 'Pause an active or resume a paused reminder belonging to the authenticated owner. Cancellation is deliberately unavailable to AI. The operation changes reminder status only and never creates a transaction or moves money. Use the exact rule selector and revision from the owner’s private recurring-read tool, then require explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'expected_revision', 'status'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'status' => ['type' => 'string', 'enum' => ['paused', 'active']],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['paused', 'active']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_OCCURRENCE_REVIEW,
                'title' => 'بازبینی موعد یادآور مالی',
                'description' => 'Mark the currently due reminder occurrence as reviewed or skipped only after the owner explicitly reports that choice. It advances the reminder schedule but never pays, transfers, reserves money or creates ledger entries. Use the exact rule selector and next due date from the private recurring-read tool and require explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'due_date', 'action'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'due_date' => ['type' => 'string', 'format' => 'date'],
                        'action' => ['type' => 'string', 'enum' => ['reviewed', 'skipped']],
                        'note' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'due_date', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['reviewed', 'skipped']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'due_date' => ['type' => 'string', 'format' => 'date'],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_UPDATE,
                'title' => 'ویرایش یادآور مالی',
                'description' => 'Update the title, amount, cadence or description of an active/paused income or expense reminder owned by the authenticated user. Requires the exact rule selector and revision from personal.finance.recurring.read. The server preserves the current account, category, currency, start/end dates and timezone. Only reminder metadata changes; no ledger posting, payment, transfer, reservation or money movement occurs. Requires explicit owner approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'expected_revision', 'title', 'amount', 'cadence'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'description' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'amount', 'currency', 'cadence', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['updated']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
        ];
    }

    /** @param list<array<string, mixed>> $definitions
     * @return list<array<string, mixed>>
     */
    private function authorizedDefinitions(
        User $actor,
        Tenant $tenant,
        Workspace $workspace,
        array $definitions,
    ): array {
        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        return $definitions;
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateConversationScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $conversationId = filter_var($trustedContext['conversation_id'] ?? null, FILTER_VALIDATE_INT);

        if (($trustedContext['conversation_scope'] ?? null) !== 'private'
            || ($trustedContext['tenant'] ?? null) !== null
            || ($trustedContext['workspace'] ?? null) !== null
            || ($trustedContext['tenant_id'] ?? null) !== null
            || ($trustedContext['workspace_id'] ?? null) !== null
            || ($trustedContext['conversation_tenant_id'] ?? null) !== null
            || ($trustedContext['conversation_workspace_id'] ?? null) !== null
            || ! $actor instanceof User
            || ! is_int($conversationId)
            || $conversationId < 1) {
            throw new AuthorizationException('Personal finance writes are available only in the authenticated owner’s private conversation.');
        }

        $conversation = $this->conversations->findFor($actor, $conversationId);
        if ($conversation->scope !== 'private' || (int) $conversation->user_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The private conversation does not belong to this user.');
        }

        return $this->personalOwnerScope($actor);
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace} */
    private function personalOwnerScope(User $actor): array
    {
        $tenant = $actor->personalTenant()->first();

        if (! $tenant instanceof Tenant || (int) $tenant->personal_owner_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The authenticated user does not own a Personal Finance Tenant.');
        }

        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('personal_tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->whereNull('archived_at')
            ->first();

        if (! $workspace instanceof Workspace
            || ! $workspace->isPersonal()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || ! $tenant->users()->whereKey($actor->getKey())->wherePivot('role', 'owner')->exists()
            || ! $workspace->users()
                ->whereKey($actor->getKey())
                ->wherePivot('tenant_id', $tenant->getKey())
                ->wherePivot('role', 'owner')
                ->wherePivot('status', 'active')
                ->exists()) {
            throw new AuthorizationException('The authenticated user does not have an active owner membership in the Personal Finance workspace.');
        }

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateActionScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || ($trustedContext['personal_finance_private_action'] ?? false) !== true
            || ! $workspace->isPersonal()
            || (int) $tenant->personal_owner_id !== (int) $actor->getKey()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            throw new AuthorizationException('A trusted active private Personal Finance owner scope is required.');
        }

        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewBudgetCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $name = $this->requiredName($arguments['name'] ?? null, 'name');
        $amount = $this->validatedAmount($arguments['target_amount'] ?? null);
        $currency = $this->validatedCurrency($arguments['currency'] ?? null);
        $startsOn = $this->strictDate($arguments['starts_on'] ?? null, 'starts_on');
        $endsOn = $this->strictDate($arguments['ends_on'] ?? null, 'ends_on');

        if ($startsOn > $endsOn) {
            throw ValidationException::withMessages([
                'ends_on' => 'تاریخ پایان بودجه باید برابر یا بعد از تاریخ شروع باشد.',
            ]);
        }

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'expense')
            ->where('is_active', true)
            ->whereKey((int) ($arguments['category_id'] ?? 0))
            ->first();

        if (! $category) {
            throw ValidationException::withMessages([
                'category_id' => 'دسته‌بندی هزینه فعال و متعلق به فضای شخصی انتخاب کنید.',
            ]);
        }

        $overlap = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('category_id', $category->getKey())
            ->where('currency', $currency)
            ->where('is_active', true)
            ->whereNull('branch_id')
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn)
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'starts_on' => 'برای این دسته‌بندی و واحد پول در این بازه بودجه فعال دیگری وجود دارد.',
            ]);
        }

        return [
            'operation' => self::BUDGET_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $name,
            'summary' => mb_substr(
                'بودجه «'.$name.'» برای دسته «'.$category->name.'» با سقف '.$amount.' '.$currency.' از '.$startsOn.' تا '.$endsOn.' ایجاد می‌شود. این فقط یک برنامه بودجه است و هیچ تراکنش یا انتقال وجهی انجام نمی‌دهد.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewGoalCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $name = $this->requiredName($arguments['name'] ?? null, 'name');
        $amount = $this->validatedAmount($arguments['target_amount'] ?? null);
        $targetDate = ($arguments['target_date'] ?? null) === null
            ? null
            : $this->strictDate($arguments['target_date'], 'target_date');

        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->whereKey((int) ($arguments['financial_account_id'] ?? 0))
            ->first();

        if (! $account) {
            throw ValidationException::withMessages([
                'financial_account_id' => 'حساب شخصی فعال و بدون محدودیت شعبه انتخاب کنید.',
            ]);
        }

        if (PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->exists()) {
            throw ValidationException::withMessages([
                'financial_account_id' => 'این حساب قبلاً به یک هدف پس‌انداز اختصاص داده شده است.',
            ]);
        }

        $dateLabel = $targetDate === null ? 'بدون تاریخ هدف' : 'تا '.$targetDate;

        return [
            'operation' => self::GOAL_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $name,
            'summary' => mb_substr(
                'هدف پس‌انداز «'.$name.'» با مبلغ هدف '.$amount.' '.$account->currency.' برای حساب «'.$account->name.'» '.$dateLabel.' ایجاد می‌شود. این عملیات هیچ پولی جابه‌جا یا ثبت نمی‌کند.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeBudgetCreate(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budget = $this->createBudget->execute($workspace, $actor, $arguments);
        $category = $budget->category()->first();

        return [
            'status' => 'created',
            'name' => mb_substr((string) $budget->name, 0, 120, 'UTF-8'),
            'category_name' => mb_substr((string) ($category?->name ?? ''), 0, 120, 'UTF-8'),
            'target_amount' => (string) $budget->target_amount,
            'currency' => (string) $budget->currency,
            'starts_on' => $budget->starts_on->toDateString(),
            'ends_on' => $budget->ends_on->toDateString(),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeGoalCreate(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goal = $this->createGoal->execute($workspace, $actor, $arguments);
        $account = $goal->account()->first();

        $result = [
            'status' => 'created',
            'name' => mb_substr((string) $goal->name, 0, 120, 'UTF-8'),
            'account_name' => mb_substr((string) ($account?->name ?? ''), 0, 120, 'UTF-8'),
            'target_amount' => (string) $goal->target_amount,
            'currency' => (string) ($account?->currency ?? ''),
        ];

        if ($goal->target_date !== null) {
            $result['target_date'] = $goal->target_date->toDateString();
        }

        return $result;
    }


    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewBudgetStatus(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budgetId = $arguments['budget_selector_id'] ?? null;
        $expectedIsActive = $arguments['expected_is_active'] ?? null;
        $isActive = $arguments['is_active'] ?? null;

        if (! is_int($budgetId) || $budgetId < 1
            || ! is_bool($expectedIsActive) || ! is_bool($isActive)
            || $expectedIsActive === $isActive) {
            throw ValidationException::withMessages([
                'budget' => 'بودجه و وضعیت فعلی/مقصد معتبر و متفاوت لازم است.',
            ]);
        }

        $budget = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey($budgetId)
            ->first();

        if (! $budget) {
            throw ValidationException::withMessages([
                'budget_selector_id' => 'بودجه متعلق به فضای مالی شخصی پیدا نشد.',
            ]);
        }

        if ((bool) $budget->is_active !== $expectedIsActive) {
            throw ValidationException::withMessages([
                'expected_is_active' => 'وضعیت بودجه تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        $target = $isActive ? 'فعال' : 'غیرفعال';

        return [
            'operation' => self::BUDGET_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $budget->name, 0, 180, 'UTF-8'),
            'summary' => 'وضعیت بودجه «'.$budget->name.'» به '.$target.' تغییر می‌کند. این تغییر فقط در برنامه بودجه است و هیچ تراکنش یا جابه‌جایی وجهی انجام نمی‌دهد.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewGoalStatus(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goalId = $arguments['goal_selector_id'] ?? null;
        $expectedIsActive = $arguments['expected_is_active'] ?? null;
        $isActive = $arguments['is_active'] ?? null;

        if (! is_int($goalId) || $goalId < 1
            || ! is_bool($expectedIsActive) || ! is_bool($isActive)
            || $expectedIsActive === $isActive) {
            throw ValidationException::withMessages([
                'goal' => 'هدف پس‌انداز و وضعیت فعلی/مقصد معتبر و متفاوت لازم است.',
            ]);
        }

        $goal = PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($goalId)
            ->first();

        if (! $goal) {
            throw ValidationException::withMessages([
                'goal_selector_id' => 'هدف پس‌انداز متعلق به فضای مالی شخصی پیدا نشد.',
            ]);
        }

        if ((bool) $goal->is_active !== $expectedIsActive) {
            throw ValidationException::withMessages([
                'expected_is_active' => 'وضعیت هدف پس‌انداز تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        $target = $isActive ? 'فعال' : 'غیرفعال';

        return [
            'operation' => self::GOAL_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $goal->name, 0, 180, 'UTF-8'),
            'summary' => 'وضعیت هدف پس‌انداز «'.$goal->name.'» به '.$target.' تغییر می‌کند. هیچ پولی جابه‌جا نمی‌شود و مانده حساب تغییر نمی‌کند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeBudgetStatus(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budget = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey((int) $arguments['budget_selector_id'])
            ->firstOrFail();

        $updated = $this->setBudgetStatus->execute(
            $workspace,
            $budget,
            $actor,
            (bool) $arguments['is_active'],
            (bool) $arguments['expected_is_active'],
        );

        return [
            'status' => $updated->is_active ? 'active' : 'inactive',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'is_active' => (bool) $updated->is_active,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeGoalStatus(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goal = PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $arguments['goal_selector_id'])
            ->firstOrFail();

        $updated = $this->setGoalStatus->execute(
            $workspace,
            $goal,
            $actor,
            (bool) $arguments['is_active'],
            (bool) $arguments['expected_is_active'],
        );

        return [
            'status' => $updated->is_active ? 'active' : 'inactive',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'is_active' => (bool) $updated->is_active,
        ];
    }

    private function previewRecurringCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $type = $arguments['type'] ?? null;
        if (! in_array($type, ['income', 'expense'], true)) {
            throw ValidationException::withMessages(['type' => 'یادآور هوشمند فقط برای درآمد یا هزینه در دسترس است.']);
        }

        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $currency = $this->validatedCurrency($arguments['currency'] ?? null);
        $cadence = $arguments['cadence'] ?? null;
        if (! in_array($cadence, ['weekly', 'biweekly', 'monthly', 'yearly'], true)) {
            throw ValidationException::withMessages(['cadence' => 'تناوب یادآور معتبر نیست.']);
        }

        $startDate = $this->strictDate($arguments['start_date'] ?? null, 'start_date');
        $endDate = ($arguments['end_date'] ?? null) === null || ($arguments['end_date'] ?? '') === ''
            ? null
            : $this->strictDate($arguments['end_date'], 'end_date');
        if ($endDate !== null && $endDate < $startDate) {
            throw ValidationException::withMessages(['end_date' => 'تاریخ پایان نمی‌تواند پیش از تاریخ شروع باشد.']);
        }

        $timezone = $arguments['timezone'] ?? null;
        if (! is_string($timezone) || ! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw ValidationException::withMessages(['timezone' => 'منطقه زمانی یادآور معتبر نیست.']);
        }

        $accountId = $arguments['financial_account_id'] ?? null;
        $categoryId = $arguments['category_id'] ?? null;
        if (! is_int($accountId) || $accountId < 1 || ! is_int($categoryId) || $categoryId < 1) {
            throw ValidationException::withMessages(['financial_account_id' => 'یک حساب و دسته‌بندی معتبر انتخاب کنید.']);
        }

        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->whereKey($accountId)
            ->first();
        if (! $account || (string) $account->currency !== $currency) {
            throw ValidationException::withMessages(['financial_account_id' => 'حساب فعال شخصی با واحد پول انتخاب‌شده پیدا نشد.']);
        }

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->where('type', $type)
            ->whereKey($categoryId)
            ->first();
        if (! $category) {
            throw ValidationException::withMessages(['category_id' => 'دسته‌بندی فعال و هم‌نوع با یادآور پیدا نشد.']);
        }

        $description = $arguments['description'] ?? '';
        if (! is_string($description) || mb_strlen(trim($description), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['description' => 'توضیح باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $cadenceLabel = match ($cadence) {
            'weekly' => 'هفتگی',
            'biweekly' => 'هر دو هفته',
            'monthly' => 'ماهانه',
            'yearly' => 'سالانه',
        };
        $endLabel = $endDate === null ? 'بدون تاریخ پایان' : 'تا '.$endDate;

        return [
            'operation' => self::RECURRING_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $title,
            'summary' => mb_substr(
                'یادآور '.$type.' «'.$title.'» با مبلغ '.$amount.' '.$currency.' به‌صورت '.$cadenceLabel.' از '.$startDate.' '.$endLabel.' برای حساب «'.$account->name.'» و دسته «'.$category->name.'» ثبت می‌شود. این فقط یادآور است و هیچ پرداخت یا تراکنشی انجام نمی‌دهد.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringStatus(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $revision = $arguments['expected_revision'] ?? null;
        $status = $arguments['status'] ?? null;
        if (! is_int($ruleId) || $ruleId < 1 || ! is_int($revision) || $revision < 1
            || ! in_array($status, ['paused', 'active'], true)) {
            throw ValidationException::withMessages(['rule' => 'یادآور، نسخه و وضعیت معتبر لازم است.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        $current = $rule['status'] ?? null;
        if ((int) ($rule['revision'] ?? 0) !== $revision) {
            throw ValidationException::withMessages(['expected_revision' => 'یادآور تغییر کرده است؛ فهرست را دوباره بخوانید.']);
        }
        $allowed = match ($current) {
            'active' => ['paused'],
            'paused' => ['active'],
            default => [],
        };
        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => 'تغییر وضعیت انتخاب‌شده مجاز نیست.']);
        }

        $title = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');

        return [
            'operation' => self::RECURRING_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) ($snapshot['rule']['workspace_name'] ?? 'فضای مالی شخصی'), 0, 180, 'UTF-8'),
            'subject_name' => $title,
            'summary' => $status === 'paused'
                ? 'یادآور «'.$title.'» متوقف می‌شود؛ هیچ پرداخت یا ثبت تراکنشی انجام نخواهد شد.'
                : 'یادآور «'.$title.'» دوباره فعال می‌شود؛ اجرای آن همچنان فقط یادآوری است و پرداخت خودکار ندارد.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringOccurrence(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $action = $arguments['action'] ?? null;
        $dueDate = $this->strictDate($arguments['due_date'] ?? null, 'due_date');
        if (! is_int($ruleId) || $ruleId < 1 || ! in_array($action, ['reviewed', 'skipped'], true)) {
            throw ValidationException::withMessages(['rule' => 'یادآور و عملیات بازبینی معتبر لازم است.']);
        }

        $note = $arguments['note'] ?? '';
        if (! is_string($note) || mb_strlen(trim($note), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['note' => 'یادداشت باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        if (($rule['status'] ?? null) !== 'active' || ($snapshot['nextOccurrence'] ?? null) !== $dueDate) {
            throw ValidationException::withMessages(['due_date' => 'این تاریخ، موعد بعدی فعال یادآور نیست؛ فهرست را دوباره بررسی کنید.']);
        }
        $title = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');
        $label = $action === 'reviewed' ? 'بازبینی‌شده' : 'ردشده/انجام‌نشده';

        return [
            'operation' => self::RECURRING_OCCURRENCE_REVIEW,
            'workspace_name' => 'فضای مالی شخصی',
            'subject_name' => $title,
            'summary' => 'موعد '.$dueDate.' از یادآور «'.$title.'» به‌عنوان '.$label.' ثبت می‌شود. این کار هیچ پرداخت یا تراکنشی ایجاد نمی‌کند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringCreate(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = $this->recurring->create($actor, [
            ...$arguments,
            'idempotency_key' => $this->recurringIdempotencyKey(self::RECURRING_CREATE, $trustedContext),
        ]);
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];

        return [
            'status' => 'created',
            'title' => mb_substr((string) $rule['title'], 0, 120, 'UTF-8'),
            'type' => (string) $rule['type'],
            'amount' => (string) $rule['amount'],
            'currency' => (string) $rule['currency'],
            'cadence' => (string) $rule['cadence'],
            'next_due_date' => (string) $snapshot['nextOccurrence'],
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringStatus(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = (int) $arguments['rule_selector_id'];
        $this->recurring->updateStatus(
            $actor,
            $ruleId,
            (int) $arguments['expected_revision'],
            (string) $arguments['status'],
            $this->recurringIdempotencyKey(self::RECURRING_STATUS_UPDATE, $trustedContext),
        );
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];
        $result = [
            'status' => (string) $rule['status'],
            'title' => mb_substr((string) $rule['title'], 0, 120, 'UTF-8'),
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($snapshot['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $snapshot['nextOccurrence'];
        }

        return $result;
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringOccurrence(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = (int) $arguments['rule_selector_id'];
        $dueDate = (string) $arguments['due_date'];
        $action = (string) $arguments['action'];
        $this->recurring->reviewOccurrence(
            $actor,
            $ruleId,
            $dueDate,
            $action,
            $this->recurringIdempotencyKey(self::RECURRING_OCCURRENCE_REVIEW, $trustedContext),
            isset($arguments['note']) ? (string) $arguments['note'] : null,
        );
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $result = [
            'status' => $action,
            'title' => mb_substr((string) $snapshot['rule']['title'], 0, 120, 'UTF-8'),
            'due_date' => $dueDate,
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($snapshot['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $snapshot['nextOccurrence'];
        }

        return $result;
    }

    /** @param array<string, mixed> $trustedContext */

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringUpdate(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $revision = $arguments['expected_revision'] ?? null;
        if (! is_int($ruleId) || $ruleId < 1 || ! is_int($revision) || $revision < 1) {
            throw ValidationException::withMessages(['rule' => 'یادآور و نسخه معتبر لازم است.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        if ((int) ($rule['revision'] ?? 0) !== $revision) {
            throw ValidationException::withMessages(['expected_revision' => 'یادآور تغییر کرده است؛ فهرست را دوباره بخوانید.']);
        }
        if (! in_array($rule['type'] ?? null, ['income', 'expense'], true)
            || ! in_array($rule['status'] ?? null, ['active', 'paused'], true)) {
            throw ValidationException::withMessages(['rule' => 'فقط یادآور فعال یا متوقف‌شده درآمد/هزینه قابل ویرایش است.']);
        }

        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $cadence = $arguments['cadence'] ?? null;
        if (! in_array($cadence, ['weekly', 'biweekly', 'monthly', 'yearly'], true)) {
            throw ValidationException::withMessages(['cadence' => 'تناوب یادآور معتبر نیست.']);
        }

        $description = $arguments['description'] ?? ($rule['description'] ?? '');
        if (! is_string($description) || mb_strlen(trim($description), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['description' => 'توضیح باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $oldTitle = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');
        $currency = (string) ($rule['currency'] ?? '');
        $oldAmount = (string) ($rule['amount'] ?? '');
        return [
            'operation' => self::RECURRING_UPDATE,
            'workspace_name' => 'فضای مالی شخصی',
            'subject_name' => $title,
            'summary' => mb_substr(
                'یادآور «'.$oldTitle.'» به «'.$title.'» تغییر می‌کند؛ مبلغ '.$oldAmount.' '.$currency.' به '.$amount.' '.$currency.' و تناوب به '.$cadence.' تغییر خواهد کرد. حساب، دسته‌بندی، تاریخ‌ها و منطقه زمانی فعلی حفظ می‌شوند. هیچ پرداخت یا تراکنشی انجام نمی‌شود.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringUpdate(User $actor, array $arguments, array $trustedContext): array
    {
        // Re-read and validate immediately before the revision-checked domain write.
        $this->previewRecurringUpdate($actor, $arguments);
        $ruleId = (int) $arguments['rule_selector_id'];
        $expectedRevision = (int) $arguments['expected_revision'];
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];

        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $cadence = (string) $arguments['cadence'];
        $description = trim((string) ($arguments['description'] ?? ($rule['description'] ?? '')));

        $this->recurring->update($actor, $ruleId, $expectedRevision, [
            'idempotency_key' => $this->recurringIdempotencyKey(self::RECURRING_UPDATE, $trustedContext),
            'title' => $title,
            'type' => (string) $rule['type'],
            'amount' => $amount,
            'currency' => (string) $rule['currency'],
            'cadence' => $cadence,
            'start_date' => (string) $rule['startDate'],
            'end_date' => $rule['endDate'] ?? null,
            'timezone' => (string) $rule['timezone'],
            'financial_account_id' => $rule['financialAccountId'] === null ? null : (int) $rule['financialAccountId'],
            'destination_account_id' => null,
            'category_id' => $rule['categoryId'] === null ? null : (int) $rule['categoryId'],
            'description' => $description,
        ]);

        $updated = $this->recurring->preview($actor, $ruleId);
        $updatedRule = $updated['rule'];

        $result = [
            'status' => 'updated',
            'title' => mb_substr((string) $updatedRule['title'], 0, 120, 'UTF-8'),
            'amount' => (string) $updatedRule['amount'],
            'currency' => (string) $updatedRule['currency'],
            'cadence' => (string) $updatedRule['cadence'],
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($updated['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $updated['nextOccurrence'];
        }

        return $result;
    }

    private function recurringIdempotencyKey(string $toolKey, array $trustedContext): string
    {
        $actionId = $trustedContext['action_public_id'] ?? null;
        if (! is_string($actionId) || trim($actionId) === '' || strlen($actionId) > 128) {
            throw new AuthorizationException('A trusted action identifier is required for recurring reminder idempotency.');
        }

        return hash('sha256', 'lenya-ai-recurring:'.$toolKey.':'.$actionId);
    }

    private function requiredName(mixed $value, string $attribute): string
    {
        if (! is_string($value) || trim($value) === '' || mb_strlen(trim($value), 'UTF-8') > 120) {
            throw ValidationException::withMessages([
                $attribute => 'عنوان باید بین ۱ تا ۱۲۰ نویسه باشد.',
            ]);
        }

        return trim($value);
    }

    private function validatedAmount(mixed $value): string
    {
        if (! is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', trim($value)) !== 1
            || ! preg_match('/[1-9]/', trim($value))) {
            throw ValidationException::withMessages([
                'target_amount' => 'مبلغ هدف باید بزرگ‌تر از صفر و حداکثر با چهار رقم اعشار باشد.',
            ]);
        }

        return trim($value);
    }

    private function validatedCurrency(mixed $value): string
    {
        if (! is_string($value) || preg_match('/^[A-Z]{3}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                'currency' => 'واحد پول بودجه معتبر نیست.',
            ]);
        }

        return $value;
    }

    private function strictDate(mixed $value, string $attribute): string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                $attribute => 'تاریخ باید در قالب YYYY-MM-DD باشد.',
            ]);
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            $date = null;
        }

        if (! $date || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([
                $attribute => 'تاریخ معتبر نیست.',
            ]);
        }

        return $value;
    }

    /** @template T
     * @param callable(): T $callback
     * @return T
     */
    private function withActiveScope(Tenant $tenant, Workspace $workspace, callable $callback): mixed
    {
        $previousTenant = $this->currentTenant->get();
        $previousWorkspace = $this->currentWorkspace->get();

        try {
            $this->currentTenant->set($tenant);
            $this->currentWorkspace->set($workspace);

            return $callback();
        } finally {
            $this->currentWorkspace->set($previousWorkspace);
            $this->currentTenant->set($previousTenant);
        }
    }
}
],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'is_active'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::BUDGET_CREATE,
                'title' => 'ایجاد بودجه شخصی',
                'description' => 'Create one personal budget in the authenticated owner’s private Personal Finance workspace. Requires finance.manage and the active Personal Finance entitlement. The action creates a planning record only; it does not post a ledger transaction, move money, reserve funds, pay a bill or alter an account balance. The exact budget details require a separate preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'category_id', 'target_amount', 'currency', 'starts_on', 'ends_on'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'category_name', 'target_amount', 'currency', 'starts_on', 'ends_on'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'category_name' => ['type' => 'string', 'maxLength' => 120],
                        'target_amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::GOAL_CREATE,
                'title' => 'ایجاد هدف پس‌انداز شخصی',
                'description' => 'Create a personal savings-goal planning record for one unused, active, workspace-wide personal financial account. The goal records a target amount and optional target date only; it does not transfer money, create deposits, post ledger entries or change an account balance. Requires finance.manage, Personal Finance entitlement and explicit preview approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'financial_account_id', 'target_amount'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'financial_account_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$'],
                        'target_date' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'account_name', 'target_amount', 'currency'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'account_name' => ['type' => 'string', 'maxLength' => 120],
                        'target_amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'target_date' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::BUDGET_STATUS_UPDATE,
                'title' => 'تغییر وضعیت بودجه شخصی',
                'description' => 'Activate or deactivate one budget in the authenticated owner’s private Personal Finance workspace. The exact current active state is required to reject stale requests. This changes planning metadata only; it does not create transactions, post ledger entries or move money. Requires an owner-only preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['budget_selector_id', 'expected_is_active', 'is_active'],
                    'properties' => [
                        'budget_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_is_active' => ['type' => 'boolean'],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'is_active'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::GOAL_STATUS_UPDATE,
                'title' => 'تغییر وضعیت هدف پس‌انداز شخصی',
                'description' => 'Activate or deactivate one savings goal in the authenticated owner’s private Personal Finance workspace. The service locks the goal and checks its expected current state before changing it. This changes planning metadata only; it does not move funds, create deposits, post ledger entries or alter account balances. Requires an owner-only preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['goal_selector_id', 'expected_is_active', 'is_active'],
                    'properties' => [
                        'goal_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_is_active' => ['type' => 'boolean'],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'name', 'is_active'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_CREATE,
                'title' => 'ایجاد یادآور مالی تکرارشونده',
                'description' => 'Create an income or expense reminder in the authenticated owner’s private Personal Finance workspace. Only reminder metadata is stored: this never pays, transfers, reserves money or posts ledger entries. Transfers and automatic posting are not available. Requires exact account/category selectors from personal.finance.recurring.read and explicit owner approval of the preview.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['title', 'type', 'amount', 'currency', 'cadence', 'start_date', 'timezone', 'financial_account_id', 'category_id'],
                    'properties' => [
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'start_date' => ['type' => 'string', 'format' => 'date'],
                        'end_date' => ['type' => 'string', 'format' => 'date'],
                        'timezone' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64],
                        'financial_account_id' => ['type' => 'integer', 'minimum' => 1],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'description' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'type', 'amount', 'currency', 'cadence', 'next_due_date', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['created']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_STATUS_UPDATE,
                'title' => 'توقف یا فعال‌سازی یادآور مالی',
                'description' => 'Pause an active or resume a paused reminder belonging to the authenticated owner. Cancellation is deliberately unavailable to AI. The operation changes reminder status only and never creates a transaction or moves money. Use the exact rule selector and revision from the owner’s private recurring-read tool, then require explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'expected_revision', 'status'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'status' => ['type' => 'string', 'enum' => ['paused', 'active']],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['paused', 'active']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_OCCURRENCE_REVIEW,
                'title' => 'بازبینی موعد یادآور مالی',
                'description' => 'Mark the currently due reminder occurrence as reviewed or skipped only after the owner explicitly reports that choice. It advances the reminder schedule but never pays, transfers, reserves money or creates ledger entries. Use the exact rule selector and next due date from the private recurring-read tool and require explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'due_date', 'action'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'due_date' => ['type' => 'string', 'format' => 'date'],
                        'action' => ['type' => 'string', 'enum' => ['reviewed', 'skipped']],
                        'note' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'due_date', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['reviewed', 'skipped']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'due_date' => ['type' => 'string', 'format' => 'date'],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::RECURRING_UPDATE,
                'title' => 'ویرایش یادآور مالی',
                'description' => 'Update the title, amount, cadence or description of an active/paused income or expense reminder owned by the authenticated user. Requires the exact rule selector and revision from personal.finance.recurring.read. The server preserves the current account, category, currency, start/end dates and timezone. Only reminder metadata changes; no ledger posting, payment, transfer, reservation or money movement occurs. Requires explicit owner approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['rule_selector_id', 'expected_revision', 'title', 'amount', 'cadence'],
                    'properties' => [
                        'rule_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'amount' => ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'description' => ['type' => 'string', 'maxLength' => 255],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'title', 'amount', 'currency', 'cadence', 'automatic_payment_enabled', 'ledger_entry_created'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['updated']],
                        'title' => ['type' => 'string', 'maxLength' => 120],
                        'amount' => ['type' => 'string', 'maxLength' => 24],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'cadence' => ['type' => 'string', 'enum' => ['weekly', 'biweekly', 'monthly', 'yearly']],
                        'next_due_date' => ['type' => 'string', 'format' => 'date'],
                        'automatic_payment_enabled' => ['type' => 'boolean'],
                        'ledger_entry_created' => ['type' => 'boolean'],
                    ],
                ],
            ],
        ];
    }

    /** @param list<array<string, mixed>> $definitions
     * @return list<array<string, mixed>>
     */
    private function authorizedDefinitions(
        User $actor,
        Tenant $tenant,
        Workspace $workspace,
        array $definitions,
    ): array {
        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        return $definitions;
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateConversationScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $conversationId = filter_var($trustedContext['conversation_id'] ?? null, FILTER_VALIDATE_INT);

        if (($trustedContext['conversation_scope'] ?? null) !== 'private'
            || ($trustedContext['tenant'] ?? null) !== null
            || ($trustedContext['workspace'] ?? null) !== null
            || ($trustedContext['tenant_id'] ?? null) !== null
            || ($trustedContext['workspace_id'] ?? null) !== null
            || ($trustedContext['conversation_tenant_id'] ?? null) !== null
            || ($trustedContext['conversation_workspace_id'] ?? null) !== null
            || ! $actor instanceof User
            || ! is_int($conversationId)
            || $conversationId < 1) {
            throw new AuthorizationException('Personal finance writes are available only in the authenticated owner’s private conversation.');
        }

        $conversation = $this->conversations->findFor($actor, $conversationId);
        if ($conversation->scope !== 'private' || (int) $conversation->user_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The private conversation does not belong to this user.');
        }

        return $this->personalOwnerScope($actor);
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace} */
    private function personalOwnerScope(User $actor): array
    {
        $tenant = $actor->personalTenant()->first();

        if (! $tenant instanceof Tenant || (int) $tenant->personal_owner_id !== (int) $actor->getKey()) {
            throw new AuthorizationException('The authenticated user does not own a Personal Finance Tenant.');
        }

        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('personal_tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->whereNull('archived_at')
            ->first();

        if (! $workspace instanceof Workspace
            || ! $workspace->isPersonal()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || ! $tenant->users()->whereKey($actor->getKey())->wherePivot('role', 'owner')->exists()
            || ! $workspace->users()
                ->whereKey($actor->getKey())
                ->wherePivot('tenant_id', $tenant->getKey())
                ->wherePivot('role', 'owner')
                ->wherePivot('status', 'active')
                ->exists()) {
            throw new AuthorizationException('The authenticated user does not have an active owner membership in the Personal Finance workspace.');
        }

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function privateActionScope(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || ($trustedContext['personal_finance_private_action'] ?? false) !== true
            || ! $workspace->isPersonal()
            || (int) $tenant->personal_owner_id !== (int) $actor->getKey()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            throw new AuthorizationException('A trusted active private Personal Finance owner scope is required.');
        }

        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewBudgetCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $name = $this->requiredName($arguments['name'] ?? null, 'name');
        $amount = $this->validatedAmount($arguments['target_amount'] ?? null);
        $currency = $this->validatedCurrency($arguments['currency'] ?? null);
        $startsOn = $this->strictDate($arguments['starts_on'] ?? null, 'starts_on');
        $endsOn = $this->strictDate($arguments['ends_on'] ?? null, 'ends_on');

        if ($startsOn > $endsOn) {
            throw ValidationException::withMessages([
                'ends_on' => 'تاریخ پایان بودجه باید برابر یا بعد از تاریخ شروع باشد.',
            ]);
        }

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'expense')
            ->where('is_active', true)
            ->whereKey((int) ($arguments['category_id'] ?? 0))
            ->first();

        if (! $category) {
            throw ValidationException::withMessages([
                'category_id' => 'دسته‌بندی هزینه فعال و متعلق به فضای شخصی انتخاب کنید.',
            ]);
        }

        $overlap = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('category_id', $category->getKey())
            ->where('currency', $currency)
            ->where('is_active', true)
            ->whereNull('branch_id')
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn)
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'starts_on' => 'برای این دسته‌بندی و واحد پول در این بازه بودجه فعال دیگری وجود دارد.',
            ]);
        }

        return [
            'operation' => self::BUDGET_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $name,
            'summary' => mb_substr(
                'بودجه «'.$name.'» برای دسته «'.$category->name.'» با سقف '.$amount.' '.$currency.' از '.$startsOn.' تا '.$endsOn.' ایجاد می‌شود. این فقط یک برنامه بودجه است و هیچ تراکنش یا انتقال وجهی انجام نمی‌دهد.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewGoalCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $name = $this->requiredName($arguments['name'] ?? null, 'name');
        $amount = $this->validatedAmount($arguments['target_amount'] ?? null);
        $targetDate = ($arguments['target_date'] ?? null) === null
            ? null
            : $this->strictDate($arguments['target_date'], 'target_date');

        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->whereKey((int) ($arguments['financial_account_id'] ?? 0))
            ->first();

        if (! $account) {
            throw ValidationException::withMessages([
                'financial_account_id' => 'حساب شخصی فعال و بدون محدودیت شعبه انتخاب کنید.',
            ]);
        }

        if (PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $account->getKey())
            ->exists()) {
            throw ValidationException::withMessages([
                'financial_account_id' => 'این حساب قبلاً به یک هدف پس‌انداز اختصاص داده شده است.',
            ]);
        }

        $dateLabel = $targetDate === null ? 'بدون تاریخ هدف' : 'تا '.$targetDate;

        return [
            'operation' => self::GOAL_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $name,
            'summary' => mb_substr(
                'هدف پس‌انداز «'.$name.'» با مبلغ هدف '.$amount.' '.$account->currency.' برای حساب «'.$account->name.'» '.$dateLabel.' ایجاد می‌شود. این عملیات هیچ پولی جابه‌جا یا ثبت نمی‌کند.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeBudgetCreate(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budget = $this->createBudget->execute($workspace, $actor, $arguments);
        $category = $budget->category()->first();

        return [
            'status' => 'created',
            'name' => mb_substr((string) $budget->name, 0, 120, 'UTF-8'),
            'category_name' => mb_substr((string) ($category?->name ?? ''), 0, 120, 'UTF-8'),
            'target_amount' => (string) $budget->target_amount,
            'currency' => (string) $budget->currency,
            'starts_on' => $budget->starts_on->toDateString(),
            'ends_on' => $budget->ends_on->toDateString(),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeGoalCreate(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goal = $this->createGoal->execute($workspace, $actor, $arguments);
        $account = $goal->account()->first();

        $result = [
            'status' => 'created',
            'name' => mb_substr((string) $goal->name, 0, 120, 'UTF-8'),
            'account_name' => mb_substr((string) ($account?->name ?? ''), 0, 120, 'UTF-8'),
            'target_amount' => (string) $goal->target_amount,
            'currency' => (string) ($account?->currency ?? ''),
        ];

        if ($goal->target_date !== null) {
            $result['target_date'] = $goal->target_date->toDateString();
        }

        return $result;
    }


    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewBudgetStatus(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budgetId = $arguments['budget_selector_id'] ?? null;
        $expectedIsActive = $arguments['expected_is_active'] ?? null;
        $isActive = $arguments['is_active'] ?? null;

        if (! is_int($budgetId) || $budgetId < 1
            || ! is_bool($expectedIsActive) || ! is_bool($isActive)
            || $expectedIsActive === $isActive) {
            throw ValidationException::withMessages([
                'budget' => 'بودجه و وضعیت فعلی/مقصد معتبر و متفاوت لازم است.',
            ]);
        }

        $budget = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey($budgetId)
            ->first();

        if (! $budget) {
            throw ValidationException::withMessages([
                'budget_selector_id' => 'بودجه متعلق به فضای مالی شخصی پیدا نشد.',
            ]);
        }

        if ((bool) $budget->is_active !== $expectedIsActive) {
            throw ValidationException::withMessages([
                'expected_is_active' => 'وضعیت بودجه تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        $target = $isActive ? 'فعال' : 'غیرفعال';

        return [
            'operation' => self::BUDGET_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $budget->name, 0, 180, 'UTF-8'),
            'summary' => 'وضعیت بودجه «'.$budget->name.'» به '.$target.' تغییر می‌کند. این تغییر فقط در برنامه بودجه است و هیچ تراکنش یا جابه‌جایی وجهی انجام نمی‌دهد.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewGoalStatus(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goalId = $arguments['goal_selector_id'] ?? null;
        $expectedIsActive = $arguments['expected_is_active'] ?? null;
        $isActive = $arguments['is_active'] ?? null;

        if (! is_int($goalId) || $goalId < 1
            || ! is_bool($expectedIsActive) || ! is_bool($isActive)
            || $expectedIsActive === $isActive) {
            throw ValidationException::withMessages([
                'goal' => 'هدف پس‌انداز و وضعیت فعلی/مقصد معتبر و متفاوت لازم است.',
            ]);
        }

        $goal = PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($goalId)
            ->first();

        if (! $goal) {
            throw ValidationException::withMessages([
                'goal_selector_id' => 'هدف پس‌انداز متعلق به فضای مالی شخصی پیدا نشد.',
            ]);
        }

        if ((bool) $goal->is_active !== $expectedIsActive) {
            throw ValidationException::withMessages([
                'expected_is_active' => 'وضعیت هدف پس‌انداز تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        $target = $isActive ? 'فعال' : 'غیرفعال';

        return [
            'operation' => self::GOAL_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $goal->name, 0, 180, 'UTF-8'),
            'summary' => 'وضعیت هدف پس‌انداز «'.$goal->name.'» به '.$target.' تغییر می‌کند. هیچ پولی جابه‌جا نمی‌شود و مانده حساب تغییر نمی‌کند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeBudgetStatus(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budget = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey((int) $arguments['budget_selector_id'])
            ->firstOrFail();

        $updated = $this->setBudgetStatus->execute(
            $workspace,
            $budget,
            $actor,
            (bool) $arguments['is_active'],
            (bool) $arguments['expected_is_active'],
        );

        return [
            'status' => $updated->is_active ? 'active' : 'inactive',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'is_active' => (bool) $updated->is_active,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeGoalStatus(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goal = PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $arguments['goal_selector_id'])
            ->firstOrFail();

        $updated = $this->setGoalStatus->execute(
            $workspace,
            $goal,
            $actor,
            (bool) $arguments['is_active'],
            (bool) $arguments['expected_is_active'],
        );

        return [
            'status' => $updated->is_active ? 'active' : 'inactive',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'is_active' => (bool) $updated->is_active,
        ];
    }

    private function previewRecurringCreate(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $type = $arguments['type'] ?? null;
        if (! in_array($type, ['income', 'expense'], true)) {
            throw ValidationException::withMessages(['type' => 'یادآور هوشمند فقط برای درآمد یا هزینه در دسترس است.']);
        }

        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $currency = $this->validatedCurrency($arguments['currency'] ?? null);
        $cadence = $arguments['cadence'] ?? null;
        if (! in_array($cadence, ['weekly', 'biweekly', 'monthly', 'yearly'], true)) {
            throw ValidationException::withMessages(['cadence' => 'تناوب یادآور معتبر نیست.']);
        }

        $startDate = $this->strictDate($arguments['start_date'] ?? null, 'start_date');
        $endDate = ($arguments['end_date'] ?? null) === null || ($arguments['end_date'] ?? '') === ''
            ? null
            : $this->strictDate($arguments['end_date'], 'end_date');
        if ($endDate !== null && $endDate < $startDate) {
            throw ValidationException::withMessages(['end_date' => 'تاریخ پایان نمی‌تواند پیش از تاریخ شروع باشد.']);
        }

        $timezone = $arguments['timezone'] ?? null;
        if (! is_string($timezone) || ! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw ValidationException::withMessages(['timezone' => 'منطقه زمانی یادآور معتبر نیست.']);
        }

        $accountId = $arguments['financial_account_id'] ?? null;
        $categoryId = $arguments['category_id'] ?? null;
        if (! is_int($accountId) || $accountId < 1 || ! is_int($categoryId) || $categoryId < 1) {
            throw ValidationException::withMessages(['financial_account_id' => 'یک حساب و دسته‌بندی معتبر انتخاب کنید.']);
        }

        $account = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->where('is_active', true)
            ->whereKey($accountId)
            ->first();
        if (! $account || (string) $account->currency !== $currency) {
            throw ValidationException::withMessages(['financial_account_id' => 'حساب فعال شخصی با واحد پول انتخاب‌شده پیدا نشد.']);
        }

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->where('type', $type)
            ->whereKey($categoryId)
            ->first();
        if (! $category) {
            throw ValidationException::withMessages(['category_id' => 'دسته‌بندی فعال و هم‌نوع با یادآور پیدا نشد.']);
        }

        $description = $arguments['description'] ?? '';
        if (! is_string($description) || mb_strlen(trim($description), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['description' => 'توضیح باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $cadenceLabel = match ($cadence) {
            'weekly' => 'هفتگی',
            'biweekly' => 'هر دو هفته',
            'monthly' => 'ماهانه',
            'yearly' => 'سالانه',
        };
        $endLabel = $endDate === null ? 'بدون تاریخ پایان' : 'تا '.$endDate;

        return [
            'operation' => self::RECURRING_CREATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => $title,
            'summary' => mb_substr(
                'یادآور '.$type.' «'.$title.'» با مبلغ '.$amount.' '.$currency.' به‌صورت '.$cadenceLabel.' از '.$startDate.' '.$endLabel.' برای حساب «'.$account->name.'» و دسته «'.$category->name.'» ثبت می‌شود. این فقط یادآور است و هیچ پرداخت یا تراکنشی انجام نمی‌دهد.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringStatus(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $revision = $arguments['expected_revision'] ?? null;
        $status = $arguments['status'] ?? null;
        if (! is_int($ruleId) || $ruleId < 1 || ! is_int($revision) || $revision < 1
            || ! in_array($status, ['paused', 'active'], true)) {
            throw ValidationException::withMessages(['rule' => 'یادآور، نسخه و وضعیت معتبر لازم است.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        $current = $rule['status'] ?? null;
        if ((int) ($rule['revision'] ?? 0) !== $revision) {
            throw ValidationException::withMessages(['expected_revision' => 'یادآور تغییر کرده است؛ فهرست را دوباره بخوانید.']);
        }
        $allowed = match ($current) {
            'active' => ['paused'],
            'paused' => ['active'],
            default => [],
        };
        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => 'تغییر وضعیت انتخاب‌شده مجاز نیست.']);
        }

        $title = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');

        return [
            'operation' => self::RECURRING_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) ($snapshot['rule']['workspace_name'] ?? 'فضای مالی شخصی'), 0, 180, 'UTF-8'),
            'subject_name' => $title,
            'summary' => $status === 'paused'
                ? 'یادآور «'.$title.'» متوقف می‌شود؛ هیچ پرداخت یا ثبت تراکنشی انجام نخواهد شد.'
                : 'یادآور «'.$title.'» دوباره فعال می‌شود؛ اجرای آن همچنان فقط یادآوری است و پرداخت خودکار ندارد.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringOccurrence(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $action = $arguments['action'] ?? null;
        $dueDate = $this->strictDate($arguments['due_date'] ?? null, 'due_date');
        if (! is_int($ruleId) || $ruleId < 1 || ! in_array($action, ['reviewed', 'skipped'], true)) {
            throw ValidationException::withMessages(['rule' => 'یادآور و عملیات بازبینی معتبر لازم است.']);
        }

        $note = $arguments['note'] ?? '';
        if (! is_string($note) || mb_strlen(trim($note), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['note' => 'یادداشت باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        if (($rule['status'] ?? null) !== 'active' || ($snapshot['nextOccurrence'] ?? null) !== $dueDate) {
            throw ValidationException::withMessages(['due_date' => 'این تاریخ، موعد بعدی فعال یادآور نیست؛ فهرست را دوباره بررسی کنید.']);
        }
        $title = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');
        $label = $action === 'reviewed' ? 'بازبینی‌شده' : 'ردشده/انجام‌نشده';

        return [
            'operation' => self::RECURRING_OCCURRENCE_REVIEW,
            'workspace_name' => 'فضای مالی شخصی',
            'subject_name' => $title,
            'summary' => 'موعد '.$dueDate.' از یادآور «'.$title.'» به‌عنوان '.$label.' ثبت می‌شود. این کار هیچ پرداخت یا تراکنشی ایجاد نمی‌کند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringCreate(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = $this->recurring->create($actor, [
            ...$arguments,
            'idempotency_key' => $this->recurringIdempotencyKey(self::RECURRING_CREATE, $trustedContext),
        ]);
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];

        return [
            'status' => 'created',
            'title' => mb_substr((string) $rule['title'], 0, 120, 'UTF-8'),
            'type' => (string) $rule['type'],
            'amount' => (string) $rule['amount'],
            'currency' => (string) $rule['currency'],
            'cadence' => (string) $rule['cadence'],
            'next_due_date' => (string) $snapshot['nextOccurrence'],
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringStatus(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = (int) $arguments['rule_selector_id'];
        $this->recurring->updateStatus(
            $actor,
            $ruleId,
            (int) $arguments['expected_revision'],
            (string) $arguments['status'],
            $this->recurringIdempotencyKey(self::RECURRING_STATUS_UPDATE, $trustedContext),
        );
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];
        $result = [
            'status' => (string) $rule['status'],
            'title' => mb_substr((string) $rule['title'], 0, 120, 'UTF-8'),
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($snapshot['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $snapshot['nextOccurrence'];
        }

        return $result;
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringOccurrence(User $actor, array $arguments, array $trustedContext): array
    {
        $ruleId = (int) $arguments['rule_selector_id'];
        $dueDate = (string) $arguments['due_date'];
        $action = (string) $arguments['action'];
        $this->recurring->reviewOccurrence(
            $actor,
            $ruleId,
            $dueDate,
            $action,
            $this->recurringIdempotencyKey(self::RECURRING_OCCURRENCE_REVIEW, $trustedContext),
            isset($arguments['note']) ? (string) $arguments['note'] : null,
        );
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $result = [
            'status' => $action,
            'title' => mb_substr((string) $snapshot['rule']['title'], 0, 120, 'UTF-8'),
            'due_date' => $dueDate,
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($snapshot['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $snapshot['nextOccurrence'];
        }

        return $result;
    }

    /** @param array<string, mixed> $trustedContext */

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRecurringUpdate(User $actor, array $arguments): array
    {
        $ruleId = $arguments['rule_selector_id'] ?? null;
        $revision = $arguments['expected_revision'] ?? null;
        if (! is_int($ruleId) || $ruleId < 1 || ! is_int($revision) || $revision < 1) {
            throw ValidationException::withMessages(['rule' => 'یادآور و نسخه معتبر لازم است.']);
        }

        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'] ?? [];
        if ((int) ($rule['revision'] ?? 0) !== $revision) {
            throw ValidationException::withMessages(['expected_revision' => 'یادآور تغییر کرده است؛ فهرست را دوباره بخوانید.']);
        }
        if (! in_array($rule['type'] ?? null, ['income', 'expense'], true)
            || ! in_array($rule['status'] ?? null, ['active', 'paused'], true)) {
            throw ValidationException::withMessages(['rule' => 'فقط یادآور فعال یا متوقف‌شده درآمد/هزینه قابل ویرایش است.']);
        }

        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $cadence = $arguments['cadence'] ?? null;
        if (! in_array($cadence, ['weekly', 'biweekly', 'monthly', 'yearly'], true)) {
            throw ValidationException::withMessages(['cadence' => 'تناوب یادآور معتبر نیست.']);
        }

        $description = $arguments['description'] ?? ($rule['description'] ?? '');
        if (! is_string($description) || mb_strlen(trim($description), 'UTF-8') > 255) {
            throw ValidationException::withMessages(['description' => 'توضیح باید حداکثر ۲۵۵ نویسه باشد.']);
        }

        $oldTitle = mb_substr((string) ($rule['title'] ?? ''), 0, 120, 'UTF-8');
        $currency = (string) ($rule['currency'] ?? '');
        $oldAmount = (string) ($rule['amount'] ?? '');
        return [
            'operation' => self::RECURRING_UPDATE,
            'workspace_name' => 'فضای مالی شخصی',
            'subject_name' => $title,
            'summary' => mb_substr(
                'یادآور «'.$oldTitle.'» به «'.$title.'» تغییر می‌کند؛ مبلغ '.$oldAmount.' '.$currency.' به '.$amount.' '.$currency.' و تناوب به '.$cadence.' تغییر خواهد کرد. حساب، دسته‌بندی، تاریخ‌ها و منطقه زمانی فعلی حفظ می‌شوند. هیچ پرداخت یا تراکنشی انجام نمی‌شود.',
                0,
                400,
                'UTF-8',
            ),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function executeRecurringUpdate(User $actor, array $arguments, array $trustedContext): array
    {
        // Re-read and validate immediately before the revision-checked domain write.
        $this->previewRecurringUpdate($actor, $arguments);
        $ruleId = (int) $arguments['rule_selector_id'];
        $expectedRevision = (int) $arguments['expected_revision'];
        $snapshot = $this->recurring->preview($actor, $ruleId);
        $rule = $snapshot['rule'];

        $title = $this->requiredName($arguments['title'] ?? null, 'title');
        $amount = $this->validatedAmount($arguments['amount'] ?? null);
        $cadence = (string) $arguments['cadence'];
        $description = trim((string) ($arguments['description'] ?? ($rule['description'] ?? '')));

        $this->recurring->update($actor, $ruleId, $expectedRevision, [
            'idempotency_key' => $this->recurringIdempotencyKey(self::RECURRING_UPDATE, $trustedContext),
            'title' => $title,
            'type' => (string) $rule['type'],
            'amount' => $amount,
            'currency' => (string) $rule['currency'],
            'cadence' => $cadence,
            'start_date' => (string) $rule['startDate'],
            'end_date' => $rule['endDate'] ?? null,
            'timezone' => (string) $rule['timezone'],
            'financial_account_id' => $rule['financialAccountId'] === null ? null : (int) $rule['financialAccountId'],
            'destination_account_id' => null,
            'category_id' => $rule['categoryId'] === null ? null : (int) $rule['categoryId'],
            'description' => $description,
        ]);

        $updated = $this->recurring->preview($actor, $ruleId);
        $updatedRule = $updated['rule'];

        $result = [
            'status' => 'updated',
            'title' => mb_substr((string) $updatedRule['title'], 0, 120, 'UTF-8'),
            'amount' => (string) $updatedRule['amount'],
            'currency' => (string) $updatedRule['currency'],
            'cadence' => (string) $updatedRule['cadence'],
            'automatic_payment_enabled' => false,
            'ledger_entry_created' => false,
        ];
        if (is_string($updated['nextOccurrence'] ?? null)) {
            $result['next_due_date'] = $updated['nextOccurrence'];
        }

        return $result;
    }

    private function recurringIdempotencyKey(string $toolKey, array $trustedContext): string
    {
        $actionId = $trustedContext['action_public_id'] ?? null;
        if (! is_string($actionId) || trim($actionId) === '' || strlen($actionId) > 128) {
            throw new AuthorizationException('A trusted action identifier is required for recurring reminder idempotency.');
        }

        return hash('sha256', 'lenya-ai-recurring:'.$toolKey.':'.$actionId);
    }

    private function requiredName(mixed $value, string $attribute): string
    {
        if (! is_string($value) || trim($value) === '' || mb_strlen(trim($value), 'UTF-8') > 120) {
            throw ValidationException::withMessages([
                $attribute => 'عنوان باید بین ۱ تا ۱۲۰ نویسه باشد.',
            ]);
        }

        return trim($value);
    }

    private function validatedAmount(mixed $value): string
    {
        if (! is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', trim($value)) !== 1
            || ! preg_match('/[1-9]/', trim($value))) {
            throw ValidationException::withMessages([
                'target_amount' => 'مبلغ هدف باید بزرگ‌تر از صفر و حداکثر با چهار رقم اعشار باشد.',
            ]);
        }

        return trim($value);
    }

    private function validatedCurrency(mixed $value): string
    {
        if (! is_string($value) || preg_match('/^[A-Z]{3}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                'currency' => 'واحد پول بودجه معتبر نیست.',
            ]);
        }

        return $value;
    }

    private function strictDate(mixed $value, string $attribute): string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                $attribute => 'تاریخ باید در قالب YYYY-MM-DD باشد.',
            ]);
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            $date = null;
        }

        if (! $date || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([
                $attribute => 'تاریخ معتبر نیست.',
            ]);
        }

        return $value;
    }

    /** @template T
     * @param callable(): T $callback
     * @return T
     */
    private function withActiveScope(Tenant $tenant, Workspace $workspace, callable $callback): mixed
    {
        $previousTenant = $this->currentTenant->get();
        $previousWorkspace = $this->currentWorkspace->get();

        try {
            $this->currentTenant->set($tenant);
            $this->currentWorkspace->set($workspace);

            return $callback();
        } finally {
            $this->currentWorkspace->set($previousWorkspace);
            $this->currentTenant->set($previousTenant);
        }
    }
}

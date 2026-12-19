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
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreatePersonalSavingGoal;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PersonalFinanceActionToolProvider implements ExecutableAiToolProvider
{
    private const BUDGET_CREATE = 'personal.finance.budget.create';

    private const GOAL_CREATE = 'personal.finance.goal.create';

    public function __construct(
        private readonly ConversationAccess $conversations,
        private readonly CreateFinancialBudget $createBudget,
        private readonly CreatePersonalSavingGoal $createGoal,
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
            self::BUDGET_CREATE => $this->previewBudgetCreate($tenant, $workspace, $arguments),
            self::GOAL_CREATE => $this->previewGoalCreate($tenant, $workspace, $arguments),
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
            self::BUDGET_CREATE => $this->executeBudgetCreate($actor, $tenant, $workspace, $arguments),
            self::GOAL_CREATE => $this->executeGoalCreate($actor, $tenant, $workspace, $arguments),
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

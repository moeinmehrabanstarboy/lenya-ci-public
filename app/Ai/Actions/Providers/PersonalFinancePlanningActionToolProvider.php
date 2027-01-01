<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Ai\Core\Gateway\ConversationAccess;
use App\Models\FinancialBudget;
use App\Models\PersonalSavingGoal;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\UpdatePersonalFinancialBudget;
use App\Services\Financial\UpdatePersonalSavingGoal;
use App\Support\Financial\DecimalAmount;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

final class PersonalFinancePlanningActionToolProvider implements ExecutableAiToolProvider
{
    private const BUDGET_UPDATE = 'personal.finance.budget.update';

    private const GOAL_UPDATE = 'personal.finance.goal.update';

    public function __construct(
        private readonly ConversationAccess $conversations,
        private readonly UpdatePersonalFinancialBudget $updateBudget,
        private readonly UpdatePersonalSavingGoal $updateGoal,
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
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        [, $tenant, $workspace] = $this->privateActionScope($trustedContext);

        return match ($toolKey) {
            self::BUDGET_UPDATE => $this->previewBudget($tenant, $workspace, $arguments),
            self::GOAL_UPDATE => $this->previewGoal($tenant, $workspace, $arguments),
            default => throw new AuthorizationException('The requested personal finance planning action is unavailable.'),
        };
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->privateActionScope($trustedContext);

        return match ($toolKey) {
            self::BUDGET_UPDATE => $this->executeBudget($actor, $tenant, $workspace, $arguments),
            self::GOAL_UPDATE => $this->executeGoal($actor, $tenant, $workspace, $arguments),
            default => throw new AuthorizationException('The requested personal finance planning action is unavailable.'),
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

        $revision = ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'];
        $name = ['type' => 'string', 'minLength' => 1, 'maxLength' => 120];
        $amount = ['type' => 'string', 'pattern' => '^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$'];
        $output = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['status', 'name', 'target_amount'],
            'properties' => [
                'status' => ['type' => 'string', 'enum' => ['updated']],
                'name' => ['type' => 'string', 'maxLength' => 120],
                'target_amount' => ['type' => 'string', 'maxLength' => 21],
            ],
        ];

        return [
            [
                ...$common,
                'key' => self::BUDGET_UPDATE,
                'title' => 'ویرایش بودجه شخصی',
                'description' => 'Update only the display name and target amount of one budget in the authenticated owner’s private Personal Finance workspace. Use the exact budget selector and expected_revision returned by personal.finance.budgets.read. Category, currency, dates, branch and active state are preserved. Requires a fresh preview and explicit owner approval; no ledger, transaction or account balance changes occur.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['budget_selector_id', 'expected_revision', 'name', 'target_amount'],
                    'properties' => [
                        'budget_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => $revision,
                        'name' => $name,
                        'target_amount' => $amount,
                    ],
                ],
                'output_schema' => $output,
            ],
            [
                ...$common,
                'key' => self::GOAL_UPDATE,
                'title' => 'ویرایش هدف پس‌انداز شخصی',
                'description' => 'Update only the display name and target amount of one savings goal in the authenticated owner’s private Personal Finance workspace. Use the exact goal selector and expected_revision returned by personal.finance.goals.read. The linked account, target date and active state are preserved. Requires a fresh preview and explicit owner approval; no deposit, transaction, ledger or account balance changes occur.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['goal_selector_id', 'expected_revision', 'name', 'target_amount'],
                    'properties' => [
                        'goal_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => $revision,
                        'name' => $name,
                        'target_amount' => $amount,
                    ],
                ],
                'output_schema' => $output,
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
            throw new AuthorizationException('Personal finance planning actions are available only in the authenticated owner’s private conversation.');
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
    private function previewBudget(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budget = $this->findBudget($tenant, $workspace, $arguments['budget_selector_id'] ?? null);
        $revision = $this->validatedRevision($arguments['expected_revision'] ?? null);
        $name = $this->validatedName($arguments['name'] ?? null);
        $amount = $this->validatedAmount($arguments['target_amount'] ?? null);

        $this->assertBudgetRevision($budget, $revision);
        $this->assertChanged((string) $budget->name, (string) $budget->target_amount, $name, $amount);

        return [
            'operation' => self::BUDGET_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $budget->name, 0, 180, 'UTF-8'),
            'summary' => 'نام بودجه از «'.$budget->name.'» به «'.$name.'» و سقف آن از '.$budget->target_amount.' به '.$amount.' تغییر می‌کند؛ دسته‌بندی، ارز، بازه زمانی و وضعیت حفظ می‌شوند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewGoal(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goal = $this->findGoal($tenant, $workspace, $arguments['goal_selector_id'] ?? null);
        $revision = $this->validatedRevision($arguments['expected_revision'] ?? null);
        $name = $this->validatedName($arguments['name'] ?? null);
        $amount = $this->validatedAmount($arguments['target_amount'] ?? null);

        $this->assertGoalRevision($goal, $revision);
        $this->assertChanged((string) $goal->name, (string) $goal->target_amount, $name, $amount);

        return [
            'operation' => self::GOAL_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $goal->name, 0, 180, 'UTF-8'),
            'summary' => 'نام هدف از «'.$goal->name.'» به «'.$name.'» و مبلغ هدف از '.$goal->target_amount.' به '.$amount.' تغییر می‌کند؛ حساب متصل و تاریخ هدف حفظ می‌شوند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeBudget(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $budget = $this->findBudget($tenant, $workspace, $arguments['budget_selector_id'] ?? null);
        $updated = $this->updateBudget->execute(
            $workspace,
            $budget,
            $actor,
            $this->validatedRevision($arguments['expected_revision'] ?? null),
            $this->validatedName($arguments['name'] ?? null),
            $this->validatedAmount($arguments['target_amount'] ?? null),
        );

        return [
            'status' => 'updated',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'target_amount' => (string) $updated->target_amount,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeGoal(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $goal = $this->findGoal($tenant, $workspace, $arguments['goal_selector_id'] ?? null);
        $updated = $this->updateGoal->execute(
            $workspace,
            $goal,
            $actor,
            $this->validatedRevision($arguments['expected_revision'] ?? null),
            $this->validatedName($arguments['name'] ?? null),
            $this->validatedAmount($arguments['target_amount'] ?? null),
        );

        return [
            'status' => 'updated',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'target_amount' => (string) $updated->target_amount,
        ];
    }

    private function findBudget(Tenant $tenant, Workspace $workspace, mixed $selector): FinancialBudget
    {
        if (! is_int($selector) || $selector < 1) {
            throw ValidationException::withMessages([
                'budget_selector_id' => 'انتخاب بودجه شخصی معتبر نیست.',
            ]);
        }

        return FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey($selector)
            ->firstOrFail();
    }

    private function findGoal(Tenant $tenant, Workspace $workspace, mixed $selector): PersonalSavingGoal
    {
        if (! is_int($selector) || $selector < 1) {
            throw ValidationException::withMessages([
                'goal_selector_id' => 'انتخاب هدف پس‌انداز شخصی معتبر نیست.',
            ]);
        }

        return PersonalSavingGoal::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($selector)
            ->firstOrFail();
    }

    private function validatedName(mixed $value): string
    {
        if (! is_string($value)) {
            throw ValidationException::withMessages(['name' => 'نام برنامه مالی معتبر نیست.']);
        }

        $name = trim($value);
        if ($name === '' || mb_strlen($name, 'UTF-8') > 120) {
            throw ValidationException::withMessages(['name' => 'نام برنامه مالی باید بین ۱ تا ۱۲۰ نویسه باشد.']);
        }

        return $name;
    }

    private function validatedAmount(mixed $value): string
    {
        if ((! is_string($value) && ! is_int($value))
            || preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/D', (string) $value) !== 1
            || ! preg_match('/[1-9]/', (string) $value)) {
            throw ValidationException::withMessages([
                'target_amount' => 'مبلغ هدف باید بیشتر از صفر و حداکثر با چهار رقم اعشار باشد.',
            ]);
        }

        return DecimalAmount::format((string) $value);
    }

    private function validatedRevision(mixed $value): string
    {
        if (! is_string($value) || preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            throw ValidationException::withMessages([
                'expected_revision' => 'نسخه برنامه مالی معتبر نیست؛ فهرست را دوباره بخوانید.',
            ]);
        }

        return $value;
    }

    private function assertBudgetRevision(FinancialBudget $budget, string $revision): void
    {
        if (! hash_equals(UpdatePersonalFinancialBudget::revisionFingerprint($budget), $revision)) {
            throw ValidationException::withMessages([
                'expected_revision' => 'بودجه پس از آخرین خواندن تغییر کرده است؛ فهرست را تازه‌سازی و پیش‌نمایش جدید بسازید.',
            ]);
        }
    }

    private function assertGoalRevision(PersonalSavingGoal $goal, string $revision): void
    {
        if (! hash_equals(UpdatePersonalSavingGoal::revisionFingerprint($goal), $revision)) {
            throw ValidationException::withMessages([
                'expected_revision' => 'هدف پس‌انداز پس از آخرین خواندن تغییر کرده است؛ فهرست را تازه‌سازی و پیش‌نمایش جدید بسازید.',
            ]);
        }
    }

    private function assertChanged(string $currentName, string $currentAmount, string $name, string $amount): void
    {
        if ($currentName === $name && DecimalAmount::format($currentAmount) === $amount) {
            throw ValidationException::withMessages([
                'target_amount' => 'هیچ تغییری در نام یا مبلغ برنامه مالی درخواست نشده است.',
            ]);
        }
    }

    /** @template T
     * @param  callable(): T  $callback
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

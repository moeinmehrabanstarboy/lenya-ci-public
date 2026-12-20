<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Ai\Core\Gateway\ConversationAccess;
use App\Models\FinancialAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\SetFinancialAccountStatus;
use App\Services\Financial\UpdateFinancialAccount;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

final class PersonalFinanceAccountActionToolProvider implements ExecutableAiToolProvider
{
    private const ACCOUNT_CREATE = 'personal.finance.account.create';

    private const ACCOUNT_UPDATE = 'personal.finance.account.update';

    private const ACCOUNT_STATUS_UPDATE = 'personal.finance.account.status.update';

    public function __construct(
        private readonly ConversationAccess $conversations,
        private readonly CreateFinancialAccount $createAccount,
        private readonly UpdateFinancialAccount $updateAccount,
        private readonly SetFinancialAccountStatus $setAccountStatus,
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
            self::ACCOUNT_CREATE => $this->previewCreate($workspace, $arguments),
            self::ACCOUNT_UPDATE => $this->previewRename($tenant, $workspace, $arguments),
            self::ACCOUNT_STATUS_UPDATE => $this->previewStatus($tenant, $workspace, $arguments),
            default => throw new AuthorizationException('The requested personal account action is unavailable.'),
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
            self::ACCOUNT_CREATE => $this->executeCreate($actor, $workspace, $arguments),
            self::ACCOUNT_UPDATE => $this->executeRename($actor, $tenant, $workspace, $arguments),
            self::ACCOUNT_STATUS_UPDATE => $this->executeStatus($actor, $tenant, $workspace, $arguments),
            default => throw new AuthorizationException('The requested personal account action is unavailable.'),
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
                'description' => 'Create a personal financial account in the authenticated owner’s private Personal Finance workspace. Only a display name, account type and ISO currency are accepted; no bank institution, account number, credentials or reference hint is collected. This creates account metadata and a chart mapping only: no transaction, ledger entry, balance change or money movement occurs. Requires a fresh owner preview and explicit approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'type', 'currency'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['cash', 'bank', 'wallet', 'other']],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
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
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                ...$common,
                'key' => self::ACCOUNT_UPDATE,
                'title' => 'تغییر نام حساب مالی شخصی',
                'description' => 'Change only the display name of one personal financial account belonging to the authenticated owner. The exact selector and opaque revision from personal.finance.accounts.read are required. Account type, currency, institution/reference metadata and branch scope are preserved. No transaction, balance or bank credential is changed. Requires a fresh preview and explicit owner approval.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['account_selector_id', 'expected_revision', 'name'],
                    'properties' => [
                        'account_selector_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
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
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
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
                        'expected_revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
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
            throw new AuthorizationException('Personal account actions are available only in the authenticated owner’s private conversation.');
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
    private function previewCreate(Workspace $workspace, array $arguments): array
    {
        $name = $this->validatedName($arguments['name'] ?? null);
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
            'summary' => 'حساب شخصی «'.$name.'» از نوع '.$type.' با ارز '.$currency.' ایجاد می‌شود. هیچ تراکنش، تغییر مانده یا جابه‌جایی وجهی انجام نمی‌شود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewRename(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $account = $this->findPersonalAccount($tenant, $workspace, $arguments['account_selector_id'] ?? null);
        $revision = $this->validatedRevision($arguments['expected_revision'] ?? null);
        $name = $this->validatedName($arguments['name'] ?? null);

        $this->assertRevision($account, $revision);

        return [
            'operation' => self::ACCOUNT_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $account->name, 0, 180, 'UTF-8'),
            'summary' => 'نام نمایشی حساب «'.$account->name.'» به «'.$name.'» تغییر می‌کند؛ نوع، ارز و جزئیات بانکی حفظ می‌شوند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function previewStatus(Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $account = $this->findPersonalAccount($tenant, $workspace, $arguments['account_selector_id'] ?? null);
        $revision = $this->validatedRevision($arguments['expected_revision'] ?? null);
        $isActive = $arguments['is_active'] ?? null;

        if (! is_bool($isActive)) {
            throw ValidationException::withMessages([
                'is_active' => 'وضعیت مقصد حساب معتبر نیست.',
            ]);
        }

        $this->assertRevision($account, $revision);

        if ((bool) $account->is_active === $isActive) {
            throw ValidationException::withMessages([
                'is_active' => 'وضعیت مقصد با وضعیت فعلی حساب یکسان است.',
            ]);
        }

        return [
            'operation' => self::ACCOUNT_STATUS_UPDATE,
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'subject_name' => mb_substr((string) $account->name, 0, 180, 'UTF-8'),
            'summary' => 'وضعیت حساب شخصی «'.$account->name.'» به '.($isActive ? 'فعال' : 'غیرفعال').' تغییر می‌کند. سوابق تراکنش و مانده حساب تغییر نمی‌کنند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function executeCreate(User $actor, Workspace $workspace, array $arguments): array
    {
        $account = $this->createAccount->execute($workspace, $actor, [
            'name' => $this->validatedName($arguments['name'] ?? null),
            'type' => (string) ($arguments['type'] ?? ''),
            'currency' => $this->validatedCurrency($arguments['currency'] ?? null),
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
    private function executeRename(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $account = $this->findPersonalAccount($tenant, $workspace, $arguments['account_selector_id'] ?? null);
        $revision = $this->validatedRevision($arguments['expected_revision'] ?? null);

        $updated = $this->updateAccount->execute(
            $workspace,
            $account,
            $actor,
            [
                'name' => $this->validatedName($arguments['name'] ?? null),
                'type' => (string) $account->type,
                'currency' => (string) $account->currency,
                'branch_id' => null,
                'institution_name' => $account->institution_name,
                'reference_hint' => $account->reference_hint,
            ],
            $revision,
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
    private function executeStatus(User $actor, Tenant $tenant, Workspace $workspace, array $arguments): array
    {
        $account = $this->findPersonalAccount($tenant, $workspace, $arguments['account_selector_id'] ?? null);
        $revision = $this->validatedRevision($arguments['expected_revision'] ?? null);
        $isActive = $arguments['is_active'] ?? null;

        if (! is_bool($isActive)) {
            throw ValidationException::withMessages([
                'is_active' => 'وضعیت مقصد حساب معتبر نیست.',
            ]);
        }

        $updated = $this->setAccountStatus->execute(
            $workspace,
            $account,
            $actor,
            $isActive,
            $revision,
        );

        return [
            'status' => $updated->is_active ? 'active' : 'inactive',
            'name' => mb_substr((string) $updated->name, 0, 120, 'UTF-8'),
            'is_active' => (bool) $updated->is_active,
        ];
    }

    private function findPersonalAccount(Tenant $tenant, Workspace $workspace, mixed $selector): FinancialAccount
    {
        if (! is_int($selector) || $selector < 1) {
            throw ValidationException::withMessages([
                'account_selector_id' => 'انتخاب حساب شخصی معتبر نیست.',
            ]);
        }

        return FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereNull('branch_id')
            ->whereKey($selector)
            ->firstOrFail();
    }

    private function validatedName(mixed $value): string
    {
        if (! is_string($value)) {
            throw ValidationException::withMessages([
                'name' => 'نام حساب شخصی معتبر نیست.',
            ]);
        }

        $name = trim($value);
        if ($name === '' || mb_strlen($name) > 120) {
            throw ValidationException::withMessages([
                'name' => 'نام حساب شخصی باید بین ۱ تا ۱۲۰ نویسه باشد.',
            ]);
        }

        return $name;
    }

    private function validatedCurrency(mixed $value): string
    {
        if (! is_string($value) || preg_match('/^[A-Z]{3}$/D', $value) !== 1) {
            throw ValidationException::withMessages([
                'currency' => 'کد ارز معتبر نیست.',
            ]);
        }

        return $value;
    }

    private function validatedRevision(mixed $value): string
    {
        if (! is_string($value) || preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            throw ValidationException::withMessages([
                'expected_revision' => 'نسخه حساب معتبر نیست؛ فهرست را دوباره بخوانید.',
            ]);
        }

        return $value;
    }

    private function assertRevision(FinancialAccount $account, string $revision): void
    {
        if (! hash_equals($account->revisionFingerprint(), $revision)) {
            throw ValidationException::withMessages([
                'expected_revision' => 'حساب پس از آخرین خواندن تغییر کرده است؛ فهرست را دوباره بخوانید و پیش‌نمایش تازه بسازید.',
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

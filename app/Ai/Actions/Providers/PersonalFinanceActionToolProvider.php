<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\FinancialAccount;
use App\Models\FinancialBudget;
use App\Models\FinancialCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreatePersonalSavingGoal;
use App\Services\Financial\RecordFinancialTransaction;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

final class PersonalFinanceActionToolProvider implements ExecutableAiToolProvider
{
    private const TITLES = [
        'personal.finance.transaction.create' => 'ثبت تراکنش مالی شخصی',
        'personal.finance.account.create' => 'ایجاد حساب مالی شخصی',
        'personal.finance.budget.create' => 'ایجاد بودجه شخصی',
        'personal.finance.saving_goal.create' => 'ایجاد هدف پس‌انداز شخصی',
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordFinancialTransaction $recordTransaction,
        private readonly CreateFinancialAccount $createAccount,
        private readonly CreateFinancialBudget $createBudget,
        private readonly CreatePersonalSavingGoal $createSavingGoal,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        try {
            $available = $this->withPersonalWorkspace(
                $trustedContext,
                static fn (Tenant $tenant, Workspace $workspace, User $actor): bool => true,
            );
        } catch (AuthorizationException|ModelNotFoundException) {
            return [];
        }

        if (! $available) {
            return [];
        }

        $base = [
            'version' => '1.0.0',
            'risk' => 'medium',
            'operation' => 'write',
            'permissions' => ['personal_finance.manage'],
            'scope' => 'personal',
            'sensitivity' => 'personal_finance',
            'requires_approval' => true,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 5,
            'idempotency' => 'required',
            'preview_schema' => $this->previewSchema(),
            'output_schema' => $this->outputSchema(),
        ];

        return [
            [
                ...$base,
                'key' => 'personal.finance.transaction.create',
                'title' => self::TITLES['personal.finance.transaction.create'],
                'description' => 'Record an income, expense or transfer in the authenticated owner’s personal ledger. This is a bookkeeping entry, not an external payment. Only the owner’s private personal workspace is available.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['type', 'amount', 'currency', 'occurred_at'],
                    'properties' => [
                        'type' => ['type' => 'string', 'enum' => LedgerEntry::POSTABLE_TYPES],
                        'amount' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'financial_account_id' => ['type' => 'integer', 'minimum' => 1],
                        'destination_account_id' => ['type' => 'integer', 'minimum' => 1],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'description' => ['type' => 'string', 'maxLength' => 255],
                        'occurred_at' => ['type' => 'string', 'format' => 'date-time'],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'personal.finance.account.create',
                'title' => self::TITLES['personal.finance.account.create'],
                'description' => 'Create an account in the authenticated owner’s personal finance workspace. Only the owner’s private personal workspace is available.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'type', 'currency'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => FinancialAccount::TYPES],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'institution_name' => ['type' => 'string', 'maxLength' => 120],
                        'reference_hint' => ['type' => 'string', 'maxLength' => 32],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'personal.finance.budget.create',
                'title' => self::TITLES['personal.finance.budget.create'],
                'description' => 'Create a personal spending budget. This does not move money or post a ledger transaction.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'category_id', 'target_amount', 'currency', 'starts_on', 'ends_on'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_amount' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                        'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
            ],
            [
                ...$base,
                'key' => 'personal.finance.saving_goal.create',
                'title' => self::TITLES['personal.finance.saving_goal.create'],
                'description' => 'Create a personal savings goal linked to one of the owner’s eligible personal accounts. This does not transfer money.',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'financial_account_id', 'target_amount'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'financial_account_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_amount' => ['type' => 'string', 'pattern' => '^[0-9]{1,16}(?:\\.[0-9]{1,4})?$'],
                        'target_date' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if (! isset(self::TITLES[$toolKey])) {
            throw new AuthorizationException('The requested personal-finance action is unavailable.');
        }

        return $this->withPersonalWorkspace(
            $trustedContext,
            function (Tenant $tenant, Workspace $workspace, User $actor) use ($toolKey, $arguments): array {
                $subject = match ($toolKey) {
                    'personal.finance.transaction.create' => 'تراکنش '.(string) $arguments['type'].' به مبلغ '.(string) $arguments['amount'].' '.(string) $arguments['currency'],
                    default => trim((string) $arguments['name']),
                };

                if ($subject === '') {
                    throw ValidationException::withMessages(['name' => 'عنوان رکورد الزامی است.']);
                }

                return [
                    'operation' => $toolKey,
                    'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
                    'subject_name' => mb_substr($subject, 0, 180, 'UTF-8'),
                    'summary' => mb_substr(self::TITLES[$toolKey].' — '.$subject, 0, 400, 'UTF-8'),
                ];
            },
        );
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        if (! isset(self::TITLES[$toolKey])) {
            throw new AuthorizationException('The requested personal-finance action is unavailable.');
        }

        return $this->withPersonalWorkspace(
            $trustedContext,
            function (Tenant $tenant, Workspace $workspace, User $actor) use ($toolKey, $arguments, $trustedContext): array {
                $recordId = match ($toolKey) {
                    'personal.finance.transaction.create' => $this->recordTransaction->execute($workspace, $actor, [
                        ...$arguments,
                        'idempotency_key' => $this->actionIdempotencyKey($trustedContext),
                    ]),
                    'personal.finance.account.create' => $this->createAccount->execute($workspace, $actor, $arguments),
                    'personal.finance.budget.create' => $this->createBudget->execute($workspace, $actor, $arguments),
                    'personal.finance.saving_goal.create' => $this->createSavingGoal->execute($workspace, $actor, $arguments),
                    default => throw new AuthorizationException('The requested personal-finance action is unavailable.'),
                };

                return [
                    'record_id' => (int) $recordId,
                    'name' => self::TITLES[$toolKey],
                    'kind' => match ($toolKey) {
                        'personal.finance.transaction.create' => 'transaction',
                        'personal.finance.account.create' => 'account',
                        'personal.finance.budget.create' => 'budget',
                        default => 'saving_goal',
                    },
                    'status' => 'created',
                ];
            },
        );
    }

    /** @param array<string, mixed> $trustedContext */
    private function actionIdempotencyKey(array $trustedContext): string
    {
        $publicId = $trustedContext['action_public_id'] ?? null;
        if (! is_string($publicId) || preg_match('/^[0-9a-f-]{36}$/i', $publicId) !== 1) {
            throw new AuthorizationException('A trusted action identity is required for personal-finance writes.');
        }

        return 'ai-action:'.$publicId;
    }

    /**
     * @param array<string, mixed> $trustedContext
     */
    private function withPersonalWorkspace(array $trustedContext, callable $callback): mixed
    {
        if (
            ($trustedContext['conversation_scope'] ?? null) !== 'private'
            || ($trustedContext['tenant'] ?? null) !== null
            || ($trustedContext['workspace'] ?? null) !== null
            || ($trustedContext['tenant_id'] ?? null) !== null
            || ($trustedContext['workspace_id'] ?? null) !== null
            || ($trustedContext['conversation_tenant_id'] ?? null) !== null
            || ($trustedContext['conversation_workspace_id'] ?? null) !== null
        ) {
            throw new AuthorizationException('Personal finance writes are available only in a private conversation.');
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

        if (
            ! $workspace instanceof Workspace
            || ! $workspace->isPersonal()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
        ) {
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

    /** @return array<string, mixed> */
    private function previewSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['operation', 'workspace_name', 'subject_name', 'summary'],
            'properties' => [
                'operation' => ['type' => 'string', 'maxLength' => 100],
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'subject_name' => ['type' => 'string', 'maxLength' => 180],
                'summary' => ['type' => 'string', 'maxLength' => 400],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function outputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['record_id', 'name', 'kind', 'status'],
            'properties' => [
                'record_id' => ['type' => 'integer', 'minimum' => 1],
                'name' => ['type' => 'string', 'maxLength' => 180],
                'kind' => ['type' => 'string', 'enum' => ['transaction', 'account', 'budget', 'saving_goal']],
                'status' => ['type' => 'string', 'enum' => ['created']],
            ],
        ];
    }
}

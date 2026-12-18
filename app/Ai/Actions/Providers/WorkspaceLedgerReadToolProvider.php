<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\ReadWorkspaceLedgerEntries;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;

final class WorkspaceLedgerReadToolProvider implements ExecutableAiToolProvider
{
    private const KEY = 'finance.ledger.entries.read';

    public function __construct(
        private readonly ReadWorkspaceLedgerEntries $ledger,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        if ($trustedContext !== [] && $this->workspaceScope($trustedContext) === null) {
            return [];
        }

        return [[
            'key' => self::KEY,
            'version' => '1.0.0',
            'title' => 'خواندن اسناد دفترکل',
            'description' => 'Read a bounded list of posted ledger entries and their debit/credit lines. Requires finance.view. Results are restricted to the active Tenant, Workspace and authorized branches. Date range is limited to 93 days; posting, editing, reversing, payments and reconciliation are not performed by this read tool.',
            'operation' => 'read',
            'permissions' => ['finance.view'],
            'scope' => 'workspace',
            'sensitivity' => 'financial_read',
            'risk' => 'low',
            'requires_approval' => false,
            'timeout_ms' => 15_000,
            'rate_limit_per_minute' => 6,
            'idempotency' => 'not_required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [],
                'properties' => [
                    'from' => ['type' => 'string', 'format' => 'date'],
                    'to' => ['type' => 'string', 'format' => 'date'],
                    'type' => ['type' => 'string', 'enum' => ['income', 'expense', 'transfer', 'journal', 'reversal']],
                    'branch_id' => ['type' => 'integer', 'minimum' => 1],
                    'account_id' => ['type' => 'integer', 'minimum' => 1],
                    'search' => ['type' => 'string', 'maxLength' => 120],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 30],
                ],
            ],
            'output_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['from', 'to', 'timezone', 'total', 'returned', 'truncated', 'entries'],
                'properties' => [
                    'from' => ['type' => 'string', 'format' => 'date'],
                    'to' => ['type' => 'string', 'format' => 'date'],
                    'timezone' => ['type' => 'string', 'maxLength' => 80],
                    'total' => ['type' => 'integer', 'minimum' => 0],
                    'returned' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 30],
                    'truncated' => ['type' => 'boolean'],
                    'entries' => [
                        'type' => 'array',
                        'maxItems' => 30,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['type', 'amount', 'currency', 'description', 'occurred_at', 'is_reversal', 'has_reversal', 'lines'],
                            'properties' => [
                                'type' => ['type' => 'string', 'enum' => ['income', 'expense', 'transfer', 'journal', 'reversal']],
                                'amount' => ['type' => 'string', 'maxLength' => 40],
                                'currency' => ['type' => 'string', 'maxLength' => 3],
                                'description' => ['type' => 'string', 'maxLength' => 255],
                                'occurred_at' => ['type' => 'string', 'maxLength' => 40],
                                'is_reversal' => ['type' => 'boolean'],
                                'has_reversal' => ['type' => 'boolean'],
                                'lines' => [
                                    'type' => 'array',
                                    'maxItems' => 40,
                                    'items' => [
                                        'type' => 'object',
                                        'additionalProperties' => false,
                                        'required' => ['side', 'amount', 'financial_account', 'category', 'cost_center', 'chart_account_code', 'chart_account_name'],
                                        'properties' => [
                                            'side' => ['type' => 'string', 'enum' => ['debit', 'credit']],
                                            'amount' => ['type' => 'string', 'maxLength' => 40],
                                            'financial_account' => ['type' => 'string', 'maxLength' => 160],
                                            'category' => ['type' => 'string', 'maxLength' => 160],
                                            'cost_center' => ['type' => 'string', 'maxLength' => 160],
                                            'chart_account_code' => ['type' => 'string', 'maxLength' => 64],
                                            'chart_account_name' => ['type' => 'string', 'maxLength' => 160],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]];
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey !== self::KEY) {
            throw new AuthorizationException('The requested financial read tool is unavailable.');
        }

        [, , $workspace] = $this->workspaceScopeOrFail($trustedContext);
        return $this->ledger->execute($workspace, $trustedContext['user'], $arguments);
    }

    /** @param array<string, mixed> $arguments
     * @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        throw new AuthorizationException('Financial ledger read tools cannot execute write operations.');
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function workspaceScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (($trustedContext['conversation_scope'] ?? null) !== 'workspace'
            || ! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || ! $workspace->isBusiness()
            || $workspace->isArchived()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            return null;
        }

        return [$actor, $tenant, $workspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceScope($trustedContext)
            ?? throw new AuthorizationException('A trusted active business workspace is required.');
    }
}

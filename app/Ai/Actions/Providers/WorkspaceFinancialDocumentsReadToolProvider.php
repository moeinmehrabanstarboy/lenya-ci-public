<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\FinancialDocumentService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;

final class WorkspaceFinancialDocumentsReadToolProvider implements ExecutableAiToolProvider
{
    private const PAYABLES_KEY = 'finance.payables.read';

    private const RECEIVABLES_KEY = 'finance.receivables.read';

    public function __construct(
        private readonly FinancialDocumentService $documents,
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

        return [
            $this->definition(
                self::PAYABLES_KEY,
                'خواندن خلاصه اسناد پرداختنی',
                'Read up to 30 supplier payables in the active Workspace. Payroll-linked documents, supplier identities, contact information, payment rows, notes, financial account IDs, journal IDs and internal record IDs are excluded. Requires finance.view; no payment or posting is performed.',
            ),
            $this->definition(
                self::RECEIVABLES_KEY,
                'خواندن خلاصه اسناد دریافتنی',
                'Read up to 30 customer receivables in the active Workspace. Customer identities/contact details, payment rows, notes, financial account IDs, journal IDs and internal record IDs are excluded. Requires finance.view; no collection or posting is performed.',
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function definition(string $key, string $title, string $description): array
    {
        return [
            'key' => $key,
            'version' => '1.0.0',
            'title' => $title,
            'description' => $description,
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
                    'search' => ['type' => 'string', 'maxLength' => 64],
                    'status' => ['type' => 'string', 'maxLength' => 20],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 30],
                ],
            ],
            'output_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['kind', 'total', 'returned', 'truncated', 'documents'],
                'properties' => [
                    'kind' => ['type' => 'string', 'enum' => ['payables', 'receivables']],
                    'total' => ['type' => 'integer', 'minimum' => 0],
                    'returned' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 30],
                    'truncated' => ['type' => 'boolean'],
                    'documents' => [
                        'type' => 'array',
                        'maxItems' => 30,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['number', 'issue_date', 'due_date', 'currency', 'total_amount', 'settled_amount', 'credited_amount', 'remaining_amount', 'status'],
                            'properties' => [
                                'number' => ['type' => 'string', 'maxLength' => 64],
                                'issue_date' => ['type' => 'string', 'format' => 'date'],
                                'due_date' => ['type' => 'string', 'format' => 'date'],
                                'currency' => ['type' => 'string', 'maxLength' => 3],
                                'total_amount' => ['type' => 'string', 'maxLength' => 40],
                                'settled_amount' => ['type' => 'string', 'maxLength' => 40],
                                'credited_amount' => ['type' => 'string', 'maxLength' => 40],
                                'remaining_amount' => ['type' => 'string', 'maxLength' => 40],
                                'status' => ['type' => 'string', 'maxLength' => 20],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->workspaceScopeOrFail($trustedContext);

        $kind = match ($toolKey) {
            self::PAYABLES_KEY => 'payables',
            self::RECEIVABLES_KEY => 'receivables',
            default => throw new AuthorizationException('The requested financial document read is unavailable.'),
        };

        return $this->documents->assistantFinancialDocumentsRead(
            (int) $workspace->getKey(),
            $actor,
            $kind,
            $arguments,
        );
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        throw new AuthorizationException('Financial document read tools cannot execute write operations.');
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

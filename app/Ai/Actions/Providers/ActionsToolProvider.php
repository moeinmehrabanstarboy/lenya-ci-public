<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Contracts\AiToolProvider;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\BuildFinancialReport;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class ActionsToolProvider implements AiToolProvider
{
    public function __construct(
        private readonly BuildFinancialReport $financialReports,
        private readonly CurrentTenant $currentTenant,
    ) {}

    public function definitions(array $trustedContext = []): array
    {
        return [[
            'key' => 'finance.report.read',
            'version' => '1.0.0',
            'description' => 'Read the authorized financial summary and category totals for the active workspace.',
            'operation' => 'read',
            'permissions' => ['finance.view', 'reports.view'],
            // The base service on this branch does not yet enforce a member branch scope.
            'allowed_roles' => ['owner', 'admin'],
            'scope' => 'workspace',
            'sensitivity' => 'financial',
            'requires_approval' => false,
            'timeout_ms' => 10_000,
            'rate_limit_per_minute' => 10,
            'idempotency' => 'not_required',
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [],
                'properties' => [
                    'from' => ['type' => 'string', 'format' => 'date'],
                    'to' => ['type' => 'string', 'format' => 'date'],
                    'branch_id' => ['type' => 'integer', 'minimum' => 1],
                ],
            ],
            'output_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['summary', 'categories'],
                'properties' => [
                    'summary' => [
                        'type' => 'array',
                        'maxItems' => 100,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['currency', 'incomeTotal', 'expenseTotal', 'netTotal'],
                            'properties' => [
                                'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                                'incomeTotal' => ['type' => 'string', 'maxLength' => 64],
                                'expenseTotal' => ['type' => 'string', 'maxLength' => 64],
                                'netTotal' => ['type' => 'string', 'maxLength' => 64],
                            ],
                        ],
                    ],
                    'categories' => [
                        'type' => 'array',
                        'maxItems' => 500,
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['id', 'name', 'type', 'currency', 'total'],
                            'properties' => [
                                'id' => ['type' => 'integer', 'minimum' => 1],
                                'name' => ['type' => 'string', 'maxLength' => 180],
                                'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                                'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                                'total' => ['type' => 'string', 'maxLength' => 64],
                            ],
                        ],
                    ],
                ],
            ],
        ]];
    }

    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey !== 'finance.report.read') {
            throw new InvalidArgumentException('Unknown or unavailable tool.');
        }

        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User || ! $tenant instanceof Tenant || ! $workspace instanceof Workspace) {
            throw new AuthorizationException('A trusted user, tenant and workspace context is required.');
        }

        if ($this->currentTenant->id() !== (int) $tenant->getKey()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException('The active tenant context does not match the requested workspace.');
        }

        if (isset($arguments['from'], $arguments['to']) && $arguments['from'] > $arguments['to']) {
            throw ValidationException::withMessages([
                'to' => 'تاریخ پایان باید بعد از تاریخ شروع باشد.',
            ]);
        }

        if (isset($arguments['branch_id']) && ! Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($arguments['branch_id'])
            ->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => 'شعبه انتخاب‌شده در این فضای کاری وجود ندارد.',
            ]);
        }

        return $this->financialReports->execute($workspace, $actor, $arguments);
    }
}

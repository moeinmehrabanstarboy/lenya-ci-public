<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Ai\Actions\ToolPermissionGuard;
use App\Ai\Knowledge\KnowledgeSourceManager;
use App\Ai\Knowledge\Models\AiKnowledgeSource;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\ListWorkspaceAuditEvents;
use App\Services\Financial\BuildFinancialReport;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\ListWorkspaceBudgets;
use App\Services\Manufacturing\ManufacturingService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Operations\StoreCatalogExtensionService;
use App\Services\Payroll\PayrollAuthorization;
use App\Services\Projects\ProjectAccountingService;
use App\Services\Workspaces\BuildVerticalOperationalReport;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\ManageBranchMembers;
use App\Services\Workspaces\UpdateBranch;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspaceAuthorization;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ActionsToolProvider implements ExecutableAiToolProvider
{
    public function __construct(
        private readonly BuildFinancialReport $financialReports,
        private readonly ListWorkspaceBudgets $workspaceBudgets,
        private readonly FinancialDocumentService $financialDocuments,
        private readonly ListWorkspaceAuditEvents $workspaceAuditEvents,
        private readonly BuildVerticalOperationalReport $verticalReports,
        private readonly ManufacturingService $manufacturing,
        private readonly KnowledgeSourceManager $knowledgeSources,
        private readonly SharedOperationsService $sharedOperations,
        private readonly StoreCatalogExtensionService $storeCatalogExtension,
        private readonly PayrollAuthorization $payrollAuthorization,
        private readonly ProjectAccountingService $projects,
        private readonly CreateBranch $createBranch,
        private readonly ManageBranchMembers $branchMembers,
        private readonly UpdateBranch $updateBranch,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
        private readonly WorkspaceAuthorization $workspaceAuthorization,
        private readonly ToolPermissionGuard $permissionGuard,
    ) {}

    public function definitions(array $trustedContext = []): array
    {
        $definitions = [
            [
                'key' => 'finance.report.read',
                'version' => '1.0.0',
                'description' => 'Read the authorized financial summary and category totals for the active workspace.',
                'operation' => 'read',
                'permissions' => ['finance.view', 'reports.view'],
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
            ],
            [
                'key' => 'finance.analytics.read',
                'version' => '1.0.0',
                'description' => 'Read recorded Workspace profit and loss, balance sheet, receivables/payables aging, bank balances and a deterministic 180-day cash-flow schedule. Results stay separated by currency. Forecasts are based on posted bank balances, open documents, cheques and working-calendar rules; they are not statistical predictions.',
                'operation' => 'read',
                'permissions' => ['finance.view', 'reports.view'],
                'scope' => 'workspace',
                'sensitivity' => 'financial',
                'requires_approval' => false,
                'timeout_ms' => 30_000,
                'rate_limit_per_minute' => 6,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [
                        'from' => ['type' => 'string', 'format' => 'date'],
                        'to' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [
                        'workspace_id', 'workspace_name', 'base_currency', 'timezone', 'period',
                        'profit_loss_by_currency', 'balance_sheet_by_currency',
                        'payables_aging_by_currency', 'receivables_aging_by_currency',
                        'bank_balances_by_currency', 'cash_flow_forecast', 'methodology',
                    ],
                    'properties' => [
                        'workspace_id' => ['type' => 'integer', 'minimum' => 1],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'base_currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                        'timezone' => ['type' => 'string', 'maxLength' => 80],
                        'period' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['from', 'to'],
                            'properties' => [
                                'from' => ['type' => 'string', 'maxLength' => 10],
                                'to' => ['type' => 'string', 'maxLength' => 10],
                            ],
                        ],
                        'profit_loss_by_currency' => [
                            'type' => 'array',
                            'maxItems' => 30,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['currency', 'income', 'expense', 'net'],
                                'properties' => [
                                    'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                                    'income' => ['type' => 'string', 'maxLength' => 64],
                                    'expense' => ['type' => 'string', 'maxLength' => 64],
                                    'net' => ['type' => 'string', 'maxLength' => 64],
                                ],
                            ],
                        ],
                        'balance_sheet_by_currency' => [
                            'type' => 'array',
                            'maxItems' => 30,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['currency', 'assets', 'liabilities', 'equity', 'currentEarnings', 'liabilitiesAndEquity'],
                                'properties' => [
                                    'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                                    'assets' => ['type' => 'string', 'maxLength' => 64],
                                    'liabilities' => ['type' => 'string', 'maxLength' => 64],
                                    'equity' => ['type' => 'string', 'maxLength' => 64],
                                    'currentEarnings' => ['type' => 'string', 'maxLength' => 64],
                                    'liabilitiesAndEquity' => ['type' => 'string', 'maxLength' => 64],
                                ],
                            ],
                        ],
                        'payables_aging_by_currency' => [
                            'type' => 'array',
                            'maxItems' => 30,
                            'items' => ['type' => 'object', 'additionalProperties' => true],
                        ],
                        'receivables_aging_by_currency' => [
                            'type' => 'array',
                            'maxItems' => 30,
                            'items' => ['type' => 'object', 'additionalProperties' => true],
                        ],
                        'bank_balances_by_currency' => [
                            'type' => 'array',
                            'maxItems' => 30,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['currency', 'account_count', 'balance_total'],
                                'properties' => [
                                    'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                                    'account_count' => ['type' => 'integer', 'minimum' => 0],
                                    'balance_total' => ['type' => 'string', 'maxLength' => 64],
                                ],
                            ],
                        ],
                        'cash_flow_forecast' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['as_of', 'horizon_days', 'monthly', 'currency_totals', 'counts', 'issues', 'truncated'],
                            'properties' => [
                                'as_of' => ['type' => 'string', 'maxLength' => 10],
                                'horizon_days' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 180],
                                'monthly' => ['type' => 'array', 'maxItems' => 60, 'items' => ['type' => 'object', 'additionalProperties' => true]],
                                'currency_totals' => ['type' => 'array', 'maxItems' => 30, 'items' => ['type' => 'object', 'additionalProperties' => true]],
                                'counts' => ['type' => 'object', 'additionalProperties' => true],
                                'issues' => ['type' => 'array', 'maxItems' => 10, 'items' => ['type' => 'object', 'additionalProperties' => true]],
                                'truncated' => ['type' => 'boolean'],
                            ],
                        ],
                        'methodology' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['recorded_data_only', 'cross_currency_conversion', 'forecast_basis', 'confidence_note'],
                            'properties' => [
                                'recorded_data_only' => ['type' => 'boolean'],
                                'cross_currency_conversion' => ['type' => 'string', 'enum' => ['disabled']],
                                'forecast_basis' => ['type' => 'string', 'maxLength' => 120],
                                'confidence_note' => ['type' => 'string', 'maxLength' => 240],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'finance.budgets.read',
                'version' => '1.0.0',
                'description' => 'Read workspace expense budgets, target amounts and current actuals. Available only to workspace owners and administrators.',
                'operation' => 'read',
                'permissions' => ['finance.view'],
                'allowed_roles' => ['owner', 'admin'],
                'scope' => 'workspace',
                'sensitivity' => 'financial',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 10,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['total', 'truncated', 'budgets'],
                    'properties' => [
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'budgets' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => [
                                    'id',
                                    'name',
                                    'categoryName',
                                    'branchName',
                                    'targetAmount',
                                    'actualAmount',
                                    'currency',
                                    'startsOn',
                                    'endsOn',
                                    'isActive',
                                ],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 150],
                                    'categoryName' => ['type' => 'string', 'maxLength' => 150],
                                    'branchName' => ['type' => 'string', 'maxLength' => 150],
                                    'targetAmount' => ['type' => 'string', 'maxLength' => 64],
                                    'actualAmount' => ['type' => 'string', 'maxLength' => 64],
                                    'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                                    'startsOn' => ['type' => 'string', 'format' => 'date'],
                                    'endsOn' => ['type' => 'string', 'format' => 'date'],
                                    'isActive' => ['type' => 'boolean'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'workspace.audit.read',
                'version' => '1.0.0',
                'description' => 'Read the latest workspace audit events visible to the active user. Sensitive event metadata is not exposed.',
                'operation' => 'read',
                'permissions' => ['members.view'],
                'scope' => 'workspace',
                'sensitivity' => 'workspace_audit',
                'requires_approval' => false,
                'timeout_ms' => 10_000,
                'rate_limit_per_minute' => 15,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['events'],
                    'properties' => [
                        'events' => [
                            'type' => 'array',
                            'maxItems' => 30,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => [
                                    'id',
                                    'event_key',
                                    'subject_type',
                                    'subject_id',
                                    'actor_name',
                                    'occurred_at',
                                ],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'event_key' => ['type' => 'string', 'maxLength' => 80],
                                    'subject_type' => ['type' => 'string', 'maxLength' => 50],
                                    'subject_id' => ['type' => 'integer', 'minimum' => 1],
                                    'actor_name' => ['type' => 'string', 'maxLength' => 150],
                                    'occurred_at' => ['type' => 'string', 'maxLength' => 40],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'vertical.report.read',
                'version' => '1.0.0',
                'description' => 'Read a permission-scoped operational report for the active workspace: store, restaurant, gaming or hospitality.',
                'operation' => 'read',
                'permissions' => ['workspace.view'],
                'scope' => 'workspace',
                'sensitivity' => 'operational_report',
                'requires_approval' => false,
                'timeout_ms' => 20_000,
                'rate_limit_per_minute' => 8,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['vertical'],
                    'properties' => [
                        'vertical' => [
                            'type' => 'string',
                            'enum' => ['store', 'restaurant', 'gaming', 'hospitality'],
                        ],
                        'branch_id' => ['type' => 'integer', 'minimum' => 1],
                        'from' => ['type' => 'string', 'format' => 'date'],
                        'to' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [
                        'vertical',
                        'title',
                        'subtitle',
                        'workspace_name',
                        'branch_name',
                        'from',
                        'to',
                        'can_view_financials',
                        'metrics',
                        'financial_totals',
                        'trend',
                    ],
                    'properties' => [
                        'vertical' => ['type' => 'string', 'enum' => ['store', 'restaurant', 'gaming', 'hospitality']],
                        'title' => ['type' => 'string', 'maxLength' => 200],
                        'subtitle' => ['type' => 'string', 'maxLength' => 250],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'branch_name' => ['type' => 'string', 'maxLength' => 150],
                        'from' => ['type' => 'string', 'format' => 'date'],
                        'to' => ['type' => 'string', 'format' => 'date'],
                        'can_view_financials' => ['type' => 'boolean'],
                        'metrics' => [
                            'type' => 'array',
                            'maxItems' => 10,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['label', 'value', 'hint'],
                                'properties' => [
                                    'label' => ['type' => 'string', 'maxLength' => 180],
                                    'value' => ['type' => 'string', 'maxLength' => 80],
                                    'hint' => ['type' => 'string', 'maxLength' => 220],
                                ],
                            ],
                        ],
                        'financial_totals' => [
                            'type' => 'array',
                            'maxItems' => 30,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['currency', 'amount', 'count'],
                                'properties' => [
                                    'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                                    'amount' => ['type' => 'string', 'maxLength' => 64],
                                    'count' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'trend' => [
                            'type' => 'array',
                            'maxItems' => 31,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['label', 'count'],
                                'properties' => [
                                    'label' => ['type' => 'string', 'maxLength' => 20],
                                    'count' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.list.read',
                'version' => '1.0.0',
                'description' => 'Read the first page of projects visible to the active workspace member without exposing project financial values.',
                'operation' => 'read',
                'permissions' => ['projects.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 10,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'total', 'truncated', 'projects'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'projects' => [
                            'type' => 'array',
                            'maxItems' => 15,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'code', 'title', 'status', 'starts_on', 'ends_on', 'client_name', 'contractor_name'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'title' => ['type' => 'string', 'maxLength' => 180],
                                    'status' => ['type' => 'string', 'maxLength' => 32],
                                    'starts_on' => ['type' => 'string', 'maxLength' => 10],
                                    'ends_on' => ['type' => 'string', 'maxLength' => 10],
                                    'client_name' => ['type' => 'string', 'maxLength' => 180],
                                    'contractor_name' => ['type' => 'string', 'maxLength' => 180],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.project.details.read',
                'version' => '1.0.0',
                'description' => 'Read one authorized project overview by project_id from projects.list.read. Returns only basic project metadata, physical progress, schedule and bounded WBS stage status. Financial values, partner contacts, contracts, documents, valuations and payments are excluded.',
                'operation' => 'read',
                'permissions' => ['projects.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 20_000,
                'rate_limit_per_minute' => 8,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['project_id'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['project', 'progress', 'schedule', 'stages'],
                    'properties' => [
                        'project' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['code', 'title', 'status', 'location', 'starts_on', 'ends_on'],
                            'properties' => [
                                'code' => ['type' => 'string', 'maxLength' => 64],
                                'title' => ['type' => 'string', 'maxLength' => 180],
                                'status' => ['type' => 'string', 'maxLength' => 32],
                                'location' => ['type' => 'string', 'maxLength' => 180],
                                'starts_on' => ['type' => 'string', 'maxLength' => 10],
                                'ends_on' => ['type' => 'string', 'maxLength' => 10],
                            ],
                        ],
                        'progress' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['physical', 'period_end'],
                            'properties' => [
                                'physical' => ['type' => 'string', 'maxLength' => 40],
                                'period_end' => ['type' => 'string', 'maxLength' => 10],
                            ],
                        ],
                        'schedule' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['is_delayed', 'planned_end'],
                            'properties' => [
                                'is_delayed' => ['type' => 'boolean'],
                                'planned_end' => ['type' => 'string', 'maxLength' => 10],
                            ],
                        ],
                        'stages' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['title', 'status', 'planned_start_on', 'planned_finish_on', 'weight_percent'],
                                'properties' => [
                                    'title' => ['type' => 'string', 'maxLength' => 180],
                                    'status' => ['type' => 'string', 'maxLength' => 32],
                                    'planned_start_on' => ['type' => 'string', 'maxLength' => 10],
                                    'planned_finish_on' => ['type' => 'string', 'maxLength' => 10],
                                    'weight_percent' => ['type' => 'string', 'maxLength' => 40],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.daily.logs.read',
                'version' => '1.0.0',
                'description' => 'Read the newest daily work logs for one project visible to the active workspace member. Returns bounded work descriptions, issues, weather and workforce counts only; database identifiers, employee identities, idempotency metadata and timestamps are excluded.',
                'operation' => 'read',
                'permissions' => ['projects.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 20_000,
                'rate_limit_per_minute' => 8,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['project_id'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['available_count', 'truncated', 'logs'],
                    'properties' => [
                        'available_count' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                        'truncated' => ['type' => 'boolean'],
                        'logs' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['log_date', 'work_description', 'issues', 'weather', 'workforce_count'],
                                'properties' => [
                                    'log_date' => ['type' => 'string', 'maxLength' => 10],
                                    'work_description' => ['type' => 'string', 'maxLength' => 2000],
                                    'issues' => ['type' => 'string', 'maxLength' => 500],
                                    'weather' => ['type' => 'string', 'maxLength' => 100],
                                    'workforce_count' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100000],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.period.report.read',
                'version' => '1.0.0',
                'description' => 'Read the authorized project accounting period report for a bounded date range. Requires both projects.view and finance.view. Each project row retains its currency. The existing domain service requires project currency to match its Organization base currency; this tool does not calculate a combined monetary total across projects.',
                'operation' => 'read',
                'permissions' => ['projects.view', 'finance.view'],
                'scope' => 'workspace',
                'sensitivity' => 'financial',
                'requires_approval' => false,
                'timeout_ms' => 20_000,
                'rate_limit_per_minute' => 6,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['starts_on', 'ends_on'],
                    'properties' => [
                        'starts_on' => ['type' => 'string', 'format' => 'date', 'minLength' => 10, 'maxLength' => 10],
                        'ends_on' => ['type' => 'string', 'format' => 'date', 'minLength' => 10, 'maxLength' => 10],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'period', 'total', 'truncated', 'projects'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'period' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['starts_on', 'ends_on'],
                            'properties' => [
                                'starts_on' => ['type' => 'string', 'maxLength' => 10],
                                'ends_on' => ['type' => 'string', 'maxLength' => 10],
                            ],
                        ],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'projects' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['project_id', 'code', 'title', 'currency', 'income', 'expenses', 'profit'],
                                'properties' => [
                                    'project_id' => ['type' => 'integer', 'minimum' => 1],
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'title' => ['type' => 'string', 'maxLength' => 180],
                                    'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                                    'income' => ['type' => 'string', 'maxLength' => 64],
                                    'expenses' => ['type' => 'string', 'maxLength' => 64],
                                    'profit' => ['type' => 'string', 'maxLength' => 64],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.project.create',
                'version' => '1.0.0',
                'title' => 'ایجاد پروژه جدید',
                'risk' => 'medium',
                'description' => 'Create a project in the active workspace after an explicit preview and approval, without setting or exposing financial values.',
                'operation' => 'write',
                'permissions' => ['projects.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'business_write',
                'requires_approval' => true,
                'timeout_ms' => 20_000,
                'rate_limit_per_minute' => 5,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['title'],
                    'properties' => [
                        'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180],
                        'branch_id' => ['type' => 'integer', 'minimum' => 1],
                        'client_party_id' => ['type' => 'integer', 'minimum' => 1],
                        'contractor_party_id' => ['type' => 'integer', 'minimum' => 1],
                        'location' => ['type' => 'string', 'maxLength' => 180],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                    ],
                ],
                'preview_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['summary', 'workspace_name', 'project'],
                    'properties' => [
                        'summary' => ['type' => 'string', 'maxLength' => 400],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'project' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['code', 'title', 'branch_name', 'client_name', 'contractor_name', 'location', 'starts_on', 'ends_on'],
                            'properties' => [
                                'code' => ['type' => 'string', 'maxLength' => 64],
                                'title' => ['type' => 'string', 'maxLength' => 180],
                                'branch_name' => ['type' => 'string', 'maxLength' => 180],
                                'client_name' => ['type' => 'string', 'maxLength' => 180],
                                'contractor_name' => ['type' => 'string', 'maxLength' => 180],
                                'location' => ['type' => 'string', 'maxLength' => 180],
                                'starts_on' => ['type' => 'string', 'maxLength' => 10],
                                'ends_on' => ['type' => 'string', 'maxLength' => 10],
                            ],
                        ],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['project_id', 'code', 'title', 'status'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'code' => ['type' => 'string', 'maxLength' => 64],
                        'title' => ['type' => 'string', 'maxLength' => 180],
                        'status' => ['type' => 'string', 'enum' => ['active']],
                    ],
                ],
            ],
            [
                'key' => 'manufacturing.orders.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded list of production orders visible to the active workspace member, using the existing manufacturing service and branch scope.',
                'operation' => 'read',
                'permissions' => ['manufacturing.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 20_000,
                'rate_limit_per_minute' => 8,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'as_of_date', 'total', 'truncated', 'orders'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'as_of_date' => ['type' => 'string', 'format' => 'date'],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'orders' => [
                            'type' => 'array',
                            'maxItems' => 10,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'order_number', 'product_name', 'planned_quantity', 'produced_quantity', 'status', 'schedule_status', 'warehouse_name'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'order_number' => ['type' => 'string', 'maxLength' => 80],
                                    'product_name' => ['type' => 'string', 'maxLength' => 180],
                                    'planned_quantity' => ['type' => 'string', 'maxLength' => 40],
                                    'produced_quantity' => ['type' => 'string', 'maxLength' => 40],
                                    'status' => ['type' => 'string', 'maxLength' => 32],
                                    'schedule_status' => ['type' => 'string', 'enum' => ['not_scheduled', 'late', 'early', 'on_time', 'overdue', 'on_track']],
                                    'warehouse_name' => ['type' => 'string', 'maxLength' => 180],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'manufacturing.order.details.read',
                'version' => '1.0.0',
                'description' => 'Read the bounded operational details of one production order. First identify its exact order_id from manufacturing.orders.read. The server rechecks workspace membership, manufacturing.view and branch visibility. Employee identities, financial costs, account references, ledger links and internal event IDs are not returned.',
                'operation' => 'read',
                'permissions' => ['manufacturing.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 20_000,
                'rate_limit_per_minute' => 8,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['order_id'],
                    'properties' => [
                        'order_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['order', 'materials', 'operations'],
                    'properties' => [
                        'order' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['order_number', 'product_name', 'planned_quantity', 'produced_quantity', 'status', 'schedule_status', 'planned_finish_on'],
                            'properties' => [
                                'order_number' => ['type' => 'string', 'maxLength' => 80],
                                'product_name' => ['type' => 'string', 'maxLength' => 180],
                                'planned_quantity' => ['type' => 'string', 'maxLength' => 40],
                                'produced_quantity' => ['type' => 'string', 'maxLength' => 40],
                                'status' => ['type' => 'string', 'maxLength' => 32],
                                'schedule_status' => ['type' => 'string', 'enum' => ['not_scheduled', 'late', 'early', 'on_time', 'overdue', 'on_track']],
                                'planned_finish_on' => ['type' => 'string', 'maxLength' => 10],
                            ],
                        ],
                        'materials' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['product_name', 'sku', 'required_quantity', 'consumed_quantity', 'scrap_quantity', 'remaining_required_quantity'],
                                'properties' => [
                                    'product_name' => ['type' => 'string', 'maxLength' => 180],
                                    'sku' => ['type' => 'string', 'maxLength' => 100],
                                    'required_quantity' => ['type' => 'string', 'maxLength' => 40],
                                    'consumed_quantity' => ['type' => 'string', 'maxLength' => 40],
                                    'scrap_quantity' => ['type' => 'string', 'maxLength' => 40],
                                    'remaining_required_quantity' => ['type' => 'string', 'maxLength' => 40],
                                ],
                            ],
                        ],
                        'operations' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['sequence', 'name', 'status', 'planned_minutes', 'actual_minutes', 'elapsed_seconds'],
                                'properties' => [
                                    'sequence' => ['type' => 'integer', 'minimum' => 0],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                    'status' => ['type' => 'string', 'maxLength' => 32],
                                    'planned_minutes' => ['type' => 'string', 'maxLength' => 40],
                                    'actual_minutes' => ['type' => 'string', 'maxLength' => 40],
                                    'elapsed_seconds' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'workspace.branch.create',
                'version' => '1.0.0',
                'title' => 'ایجاد شعبه جدید',
                'risk' => 'medium',
                'description' => 'Prepare and, after explicit approval, create a branch in the active business workspace.',
                'operation' => 'write',
                'permissions' => ['branches.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'business_write',
                'requires_approval' => true,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 5,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                        'phone' => ['type' => 'string', 'maxLength' => 30],
                        'email' => ['type' => 'string', 'format' => 'email', 'maxLength' => 150],
                        'country_code' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 2, 'pattern' => '/^[A-Za-z]{2}$/'],
                        'province' => ['type' => 'string', 'maxLength' => 100],
                        'city' => ['type' => 'string', 'maxLength' => 100],
                        'address' => ['type' => 'string', 'maxLength' => 1000],
                        'postal_code' => ['type' => 'string', 'maxLength' => 20],
                        'is_main' => ['type' => 'boolean'],
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                    ],
                ],
                'preview_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [
                        'summary',
                        'workspace_id',
                        'workspace_name',
                        'organization_id',
                        'organization_name',
                        'branch',
                        'previous_main_branch',
                    ],
                    'properties' => [
                        'summary' => ['type' => 'string', 'maxLength' => 250],
                        'workspace_id' => ['type' => 'integer', 'minimum' => 1],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'organization_id' => ['type' => 'integer', 'minimum' => 1],
                        'organization_name' => ['type' => 'string', 'maxLength' => 180],
                        'branch' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => [
                                'name', 'code', 'status', 'is_main', 'phone', 'email',
                                'country_code', 'province', 'city', 'address', 'postal_code',
                            ],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 150],
                                'code' => ['type' => 'string', 'maxLength' => 50],
                                'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                                'is_main' => ['type' => 'boolean'],
                                'phone' => ['type' => 'string', 'maxLength' => 30],
                                'email' => ['type' => 'string', 'maxLength' => 150],
                                'country_code' => ['type' => 'string', 'maxLength' => 2],
                                'province' => ['type' => 'string', 'maxLength' => 100],
                                'city' => ['type' => 'string', 'maxLength' => 100],
                                'address' => ['type' => 'string', 'maxLength' => 1000],
                                'postal_code' => ['type' => 'string', 'maxLength' => 20],
                            ],
                        ],
                        'previous_main_branch' => [
                            'type' => 'array',
                            'maxItems' => 1,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['branch_id', 'name', 'code'],
                                'properties' => [
                                    'branch_id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 150],
                                    'code' => ['type' => 'string', 'maxLength' => 50],
                                ],
                            ],
                        ],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['branch_id', 'name', 'code', 'status', 'is_main'],
                    'properties' => [
                        'branch_id' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'maxLength' => 150],
                        'code' => ['type' => 'string', 'maxLength' => 50],
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'is_main' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                'key' => 'store.inventory.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded, branch-authorized view of store inventory balances using the existing operations service.',
                'operation' => 'read',
                'permissions' => ['store.view'],
                'scope' => 'workspace',
                'sensitivity' => 'inventory',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 12,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'currency', 'total_products', 'total_warehouses', 'total_stock_lines', 'truncated', 'warehouses', 'balances'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'currency' => ['type' => 'string', 'maxLength' => 3],
                        'total_products' => ['type' => 'integer', 'minimum' => 0],
                        'total_warehouses' => ['type' => 'integer', 'minimum' => 0],
                        'total_stock_lines' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'warehouses' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'name', 'branch_name'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                    'branch_name' => ['type' => 'string', 'maxLength' => 180],
                                ],
                            ],
                        ],
                        'balances' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['product_id', 'product_name', 'sku', 'warehouse_id', 'warehouse_name', 'quantity', 'reserved_quantity', 'available_quantity'],
                                'properties' => [
                                    'product_id' => ['type' => 'integer', 'minimum' => 1],
                                    'product_name' => ['type' => 'string', 'maxLength' => 180],
                                    'sku' => ['type' => 'string', 'maxLength' => 100],
                                    'warehouse_id' => ['type' => 'integer', 'minimum' => 1],
                                    'warehouse_name' => ['type' => 'string', 'maxLength' => 180],
                                    'quantity' => ['type' => 'string', 'maxLength' => 40],
                                    'reserved_quantity' => ['type' => 'string', 'maxLength' => 40],
                                    'available_quantity' => ['type' => 'string', 'maxLength' => 40],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'store.catalog.products.read',
                'version' => '1.0.0',
                'description' => 'Search the active Workspace product catalogue. Returns only product identity, SKU/barcode, type, unit and inventory-tracking state. Use store.inventory.read for stock quantities. Inactive products are returned only when explicitly requested.',
                'operation' => 'read',
                'permissions' => ['operations.view'],
                'scope' => 'workspace',
                'sensitivity' => 'inventory',
                'requires_approval' => false,
                'timeout_ms' => 10_000,
                'rate_limit_per_minute' => 12,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [
                        'q' => ['type' => 'string', 'maxLength' => 100],
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'type' => ['type' => 'string', 'enum' => ['product', 'service']],
                        'page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000],
                        'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 25],
                        'sort' => ['type' => 'string', 'enum' => ['name', 'sku', 'newest']],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'total', 'current_page', 'per_page', 'last_page', 'has_more_pages', 'products'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'current_page' => ['type' => 'integer', 'minimum' => 1],
                        'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 25],
                        'last_page' => ['type' => 'integer', 'minimum' => 1],
                        'has_more_pages' => ['type' => 'boolean'],
                        'products' => [
                            'type' => 'array',
                            'maxItems' => 25,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'name', 'sku', 'barcode', 'type', 'unit', 'tracks_inventory', 'status'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                    'sku' => ['type' => 'string', 'maxLength' => 80],
                                    'barcode' => ['type' => 'string', 'maxLength' => 100],
                                    'type' => ['type' => 'string', 'enum' => ['product', 'service']],
                                    'unit' => ['type' => 'string', 'maxLength' => 32],
                                    'tracks_inventory' => ['type' => 'boolean'],
                                    'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'operations.inventory.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded, branch-authorized view of operational inventory balances using the existing operations service.',
                'operation' => 'read',
                'permissions' => ['operations.view'],
                'scope' => 'workspace',
                'sensitivity' => 'inventory',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 12,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'currency', 'total_products', 'total_warehouses', 'total_stock_lines', 'truncated', 'warehouses', 'balances'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'currency' => ['type' => 'string', 'maxLength' => 3],
                        'total_products' => ['type' => 'integer', 'minimum' => 0],
                        'total_warehouses' => ['type' => 'integer', 'minimum' => 0],
                        'total_stock_lines' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'warehouses' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'name', 'branch_name'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                    'branch_name' => ['type' => 'string', 'maxLength' => 180],
                                ],
                            ],
                        ],
                        'balances' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['product_id', 'product_name', 'sku', 'warehouse_id', 'warehouse_name', 'quantity', 'reserved_quantity', 'available_quantity'],
                                'properties' => [
                                    'product_id' => ['type' => 'integer', 'minimum' => 1],
                                    'product_name' => ['type' => 'string', 'maxLength' => 180],
                                    'sku' => ['type' => 'string', 'maxLength' => 100],
                                    'warehouse_id' => ['type' => 'integer', 'minimum' => 1],
                                    'warehouse_name' => ['type' => 'string', 'maxLength' => 180],
                                    'quantity' => ['type' => 'string', 'maxLength' => 40],
                                    'reserved_quantity' => ['type' => 'string', 'maxLength' => 40],
                                    'available_quantity' => ['type' => 'string', 'maxLength' => 40],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'store.dashboard.summary.read',
                'version' => '1.0.0',
                'description' => 'Read the Store dashboard summary by reusing the authorized SharedOperations dashboard data service. Returns bounded KPI counts, capabilities and recent sales/purchases/stock movement summaries. The product-catalog count is Workspace-wide as in the existing dashboard; warehouse, stock, order and movement counts follow the assigned branch scope. Sales and purchase amounts, customer/supplier identities, payment data, actors and internal IDs are never returned.',
                'operation' => 'read',
                'permissions' => ['store.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 8,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
                'output_schema' => $this->operationsDashboardSummaryOutputSchema(),
            ],
            [
                'key' => 'operations.dashboard.summary.read',
                'version' => '1.0.0',
                'description' => 'Read the Operations dashboard summary by reusing the authorized SharedOperations dashboard data service. Returns bounded KPI counts, capabilities and recent sales/purchases/stock movement summaries. The product-catalog count is Workspace-wide as in the existing dashboard; warehouse, stock, order and movement counts follow the assigned branch scope. Sales and purchase amounts, customer/supplier identities, payment data, actors and internal IDs are never returned.',
                'operation' => 'read',
                'permissions' => ['operations.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 8,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
                'output_schema' => $this->operationsDashboardSummaryOutputSchema(),
            ],
            [
                'key' => 'workspace.tax.submissions.read',
                'version' => '1.0.0',
                'description' => 'Read bounded tax invoice submission status and non-sensitive operational metadata in the authorized workspace and branch scope.',
                'operation' => 'read',
                'permissions' => ['tax_invoices.view'],
                'scope' => 'workspace',
                'sensitivity' => 'tax_operations',
                'requires_approval' => false,
                'timeout_ms' => 10_000,
                'rate_limit_per_minute' => 8,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'total', 'truncated', 'by_status', 'recent_submissions'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'by_status' => [
                            'type' => 'array',
                            'maxItems' => 30,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['status', 'count'],
                                'properties' => [
                                    'status' => ['type' => 'string', 'maxLength' => 32],
                                    'count' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'recent_submissions' => [
                            'type' => 'array',
                            'maxItems' => 30,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'status', 'provider_key', 'attempts', 'last_error_code', 'created_at'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'status' => ['type' => 'string', 'maxLength' => 32],
                                    'provider_key' => ['type' => 'string', 'maxLength' => 80],
                                    'attempts' => ['type' => 'integer', 'minimum' => 0],
                                    'last_error_code' => ['type' => 'string', 'maxLength' => 80],
                                    'created_at' => ['type' => 'string', 'maxLength' => 40],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'workspace.payroll.runs.read',
                'version' => '1.0.0',
                'description' => 'Read bounded payroll run status and period summaries using the existing payroll authorization and branch scope; compensation values and employee identities are excluded.',
                'operation' => 'read',
                'permissions' => ['payroll.view'],
                'scope' => 'workspace',
                'sensitivity' => 'payroll_operational',
                'requires_approval' => false,
                'timeout_ms' => 10_000,
                'rate_limit_per_minute' => 8,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'total', 'truncated', 'status_counts', 'recent_runs'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'status_counts' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['status', 'count'],
                                'properties' => [
                                    'status' => ['type' => 'string', 'maxLength' => 32],
                                    'count' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'recent_runs' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'status', 'period_code', 'period_title', 'branch_name', 'employee_count', 'currency', 'created_at'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'status' => ['type' => 'string', 'maxLength' => 32],
                                    'period_code' => ['type' => 'string', 'maxLength' => 80],
                                    'period_title' => ['type' => 'string', 'maxLength' => 180],
                                    'branch_name' => ['type' => 'string', 'maxLength' => 180],
                                    'employee_count' => ['type' => 'integer', 'minimum' => 0],
                                    'currency' => ['type' => 'string', 'maxLength' => 3],
                                    'created_at' => ['type' => 'string', 'maxLength' => 40],
                                ],
                            ],
                        ],
                    ],
                ],
            ],

            [
                'key' => 'workspace.branch.update',
                'version' => '1.0.0',
                'title' => 'ویرایش مشخصات شعبه',
                'risk' => 'medium',
                'description' => 'Before editing, call workspace.branches.read and resolve the requested branch in the active Workspace. Use the directory internal branch id when available; the assistant must never ask for a code or numeric ID. When the user selects among duplicate names by current city or province, match those visible attributes as well. The server rechecks Tenant, Workspace and Organization scope. Then update only the display name, city or province after explicit preview approval. Branch code, status, main-branch state and contact details are not editable.',
                'operation' => 'write',
                'permissions' => ['branches.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'business_write',
                'requires_approval' => true,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 5,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['branch_name'],
                    'properties' => [
                        'branch_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                        'branch_id' => ['type' => 'integer', 'minimum' => 1],
                        'branch_city' => ['type' => 'string', 'maxLength' => 100],
                        'branch_province' => ['type' => 'string', 'maxLength' => 100],
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                        'province' => ['type' => 'string', 'maxLength' => 100],
                        'city' => ['type' => 'string', 'maxLength' => 100],
                    ],
                ],
                'preview_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['summary', 'workspace_name', 'branch_name', 'branch_code', 'changes', 'impact'],
                    'properties' => [
                        'summary' => ['type' => 'string', 'maxLength' => 400],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'branch_name' => ['type' => 'string', 'maxLength' => 150],
                        'branch_code' => ['type' => 'string', 'maxLength' => 50],
                        'changes' => [
                            'type' => 'array',
                            'minItems' => 1,
                            'maxItems' => 3,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['field', 'label', 'before', 'after'],
                                'properties' => [
                                    'field' => ['type' => 'string', 'enum' => ['name', 'province', 'city']],
                                    'label' => ['type' => 'string', 'maxLength' => 40],
                                    'before' => ['type' => 'string', 'maxLength' => 150],
                                    'after' => ['type' => 'string', 'maxLength' => 150],
                                ],
                            ],
                        ],
                        'impact' => [
                            'type' => 'array',
                            'minItems' => 1,
                            'maxItems' => 3,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['label', 'value'],
                                'properties' => [
                                    'label' => ['type' => 'string', 'maxLength' => 40],
                                    'value' => ['type' => 'string', 'maxLength' => 150],
                                ],
                            ],
                        ],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['branch_name', 'branch_code', 'name', 'province', 'city'],
                    'properties' => [
                        'branch_name' => ['type' => 'string', 'maxLength' => 150],
                        'branch_code' => ['type' => 'string', 'maxLength' => 50],
                        'name' => ['type' => 'string', 'maxLength' => 150],
                        'province' => ['type' => 'string', 'maxLength' => 100],
                        'city' => ['type' => 'string', 'maxLength' => 100],
                    ],
                ],
            ],
            [
                'key' => 'workspace.branches.read',
                'version' => '1.0.0',
                'description' => 'List branches in the authorized active Tenant and Workspace organization. Uses the existing branches.view authorization and returns a bounded directory without contact information.',
                'operation' => 'read',
                'permissions' => ['branches.view'],
                'scope' => 'workspace',
                'sensitivity' => 'workspace_directory',
                'requires_approval' => false,
                'timeout_ms' => 10_000,
                'rate_limit_per_minute' => 15,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'organization_name', 'total', 'truncated', 'branches'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'organization_name' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'branches' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'name', 'code', 'province', 'city', 'status', 'is_main'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 150],
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'province' => ['type' => 'string', 'maxLength' => 100],
                                    'city' => ['type' => 'string', 'maxLength' => 100],
                                    'status' => ['type' => 'string', 'maxLength' => 20],
                                    'is_main' => ['type' => 'boolean'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'workspace.branch.staff.read',
                'version' => '1.0.0',
                'description' => 'Read the active staff roster for one authorized branch. The existing branch-members service enforces membership scope; account identifiers and email addresses are excluded.',
                'operation' => 'read',
                'permissions' => ['branches.view'],
                'scope' => 'workspace',
                'sensitivity' => 'workspace_member_directory',
                'requires_approval' => false,
                'timeout_ms' => 10_000,
                'rate_limit_per_minute' => 10,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['branch_id'],
                    'properties' => [
                        'branch_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'branch_name', 'total', 'truncated', 'members'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'branch_name' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'members' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['name', 'role', 'status', 'is_default'],
                                'properties' => [
                                    'name' => ['type' => 'string', 'maxLength' => 150],
                                    'role' => ['type' => 'string', 'maxLength' => 80],
                                    'status' => ['type' => 'string', 'maxLength' => 20],
                                    'is_default' => ['type' => 'boolean'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'workspace.knowledge.sources.manage.read',
                'version' => '1.0.0',
                'title' => 'فهرست مدیریتی اسناد دانشی',
                'description' => 'Read a bounded manager-only catalog of sources in the authenticated active business Workspace. Returns titles, MIME type, lifecycle status, size/counts, safe version numbers and opaque revisions needed for a separately approved document-version action. Never returns raw document content, original filenames, checksums, storage paths, ciphertext or internal version-group IDs. Upload binary documents through the existing authenticated Workspace knowledge UI; wait for ready status before requesting version promotion.',
                'operation' => 'read',
                'permissions' => ['workspace.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 10_000,
                'rate_limit_per_minute' => 6,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['all', 'ready', 'pending', 'processing', 'failed', 'deleting', 'superseded']],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'total', 'returned', 'truncated', 'sources'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 20],
                        'returned' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 20],
                        'truncated' => ['type' => 'boolean'],
                        'sources' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['source_id', 'title', 'mime_type', 'status', 'file_size_bytes', 'chunk_count', 'version_number', 'is_current_version', 'created_at', 'processed_at', 'retention_until', 'updated_at', 'revision'],
                                'properties' => [
                                    'source_id' => ['type' => 'integer', 'minimum' => 1],
                                    'title' => ['type' => 'string', 'maxLength' => 180],
                                    'mime_type' => ['type' => 'string', 'maxLength' => 120],
                                    'status' => ['type' => 'string', 'enum' => ['ready', 'pending', 'processing', 'failed', 'deleting', 'superseded']],
                                    'file_size_bytes' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 5242880],
                                    'chunk_count' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1400],
                                    'version_number' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 999999],
                                    'is_current_version' => ['type' => 'boolean'],
                                    'created_at' => ['type' => 'string', 'maxLength' => 40],
                                    'processed_at' => ['type' => 'string', 'maxLength' => 40],
                                    'retention_until' => ['type' => 'string', 'maxLength' => 40],
                                    'updated_at' => ['type' => 'string', 'maxLength' => 40],
                                    'revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'workspace.knowledge.source.promote_version',
                'version' => '1.0.0',
                'title' => 'ارتقای نسخهٔ سند PDF یا تصویر',
                'description' => 'Promote a separately uploaded, fully processed ready PDF/image source as the next version of an existing current PDF/image knowledge document in the authenticated active business Workspace. Binary upload is performed only through the existing authenticated Workspace knowledge UI. Requires workspace.manage, exact revisions for both source rows, confirm_promote=true and separate explicit approval. It retains the previous encrypted file and searchable chunks as a superseded version. PDF-to-image or image-to-PDF promotion is not supported.',
                'operation' => 'write',
                'permissions' => ['workspace.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'business_data_write',
                'risk' => 'medium',
                'requires_approval' => true,
                'timeout_ms' => 20_000,
                'rate_limit_per_minute' => 2,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['source_id', 'expected_updated_at', 'expected_revision', 'candidate_source_id', 'candidate_expected_updated_at', 'candidate_expected_revision', 'confirm_promote'],
                    'properties' => [
                        'source_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_updated_at' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 40],
                        'expected_revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
                        'candidate_source_id' => ['type' => 'integer', 'minimum' => 1],
                        'candidate_expected_updated_at' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 40],
                        'candidate_expected_revision' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
                        'confirm_promote' => ['type' => 'boolean'],
                    ],
                ],
                'preview_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['operation', 'scope', 'source_id', 'source_title', 'current_version', 'candidate_source_id', 'candidate_title', 'candidate_file_size_bytes', 'next_version', 'summary'],
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['document.version.promote']],
                        'scope' => ['type' => 'string', 'enum' => ['workspace']],
                        'source_id' => ['type' => 'integer', 'minimum' => 1],
                        'source_title' => ['type' => 'string', 'maxLength' => 180],
                        'current_version' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 999998],
                        'candidate_source_id' => ['type' => 'integer', 'minimum' => 1],
                        'candidate_title' => ['type' => 'string', 'maxLength' => 180],
                        'candidate_file_size_bytes' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5242880],
                        'next_version' => ['type' => 'integer', 'minimum' => 2, 'maximum' => 999999],
                        'summary' => ['type' => 'string', 'maxLength' => 400],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['status', 'previous_source_id', 'source_id', 'source_title', 'version_number'],
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['promoted']],
                        'previous_source_id' => ['type' => 'integer', 'minimum' => 1],
                        'source_id' => ['type' => 'integer', 'minimum' => 1],
                        'source_title' => ['type' => 'string', 'maxLength' => 180],
                        'version_number' => ['type' => 'integer', 'minimum' => 2, 'maximum' => 999999],
                    ],
                ],
            ],
        ];

        return $trustedContext === []
            ? $definitions
            : $this->permissionGuard->filterAllowed($definitions, $trustedContext);
    }

    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        return match ($toolKey) {
            'finance.report.read' => $this->previewFinancialReport($arguments, $trustedContext),
            'finance.analytics.read' => $this->previewFinancialAnalytics($arguments, $trustedContext),
            'finance.budgets.read' => $this->previewWorkspaceBudgets($trustedContext),
            'workspace.audit.read' => $this->previewWorkspaceAudit($trustedContext),
            'vertical.report.read' => $this->previewVerticalReport($arguments, $trustedContext),
            'projects.list.read' => $this->previewProjectList($trustedContext),
            'projects.project.details.read' => $this->previewProjectDetails($arguments, $trustedContext),
            'projects.daily.logs.read' => $this->previewProjectDailyLogs($arguments, $trustedContext),
            'projects.period.report.read' => $this->previewProjectPeriodReport($arguments, $trustedContext),
            'projects.project.create' => $this->previewProjectCreation($arguments, $trustedContext),
            'manufacturing.orders.read' => $this->previewManufacturingOrders($trustedContext),
            'manufacturing.order.details.read' => $this->previewManufacturingOrderDetails($arguments, $trustedContext),
            'workspace.branch.create' => $this->previewBranchCreation($arguments, $trustedContext),
            'store.catalog.products.read' => $this->previewStoreCatalogProducts($arguments, $trustedContext),
            'store.dashboard.summary.read', 'operations.dashboard.summary.read' => $this->previewOperationsDashboardSummary($trustedContext),
            'store.inventory.read', 'operations.inventory.read' => $this->previewWorkspaceInventory($trustedContext),
            'workspace.tax.submissions.read' => $this->previewWorkspaceTaxSubmissions($trustedContext),
            'workspace.payroll.runs.read' => $this->previewWorkspacePayrollRuns($trustedContext),
            'workspace.branches.read' => $this->previewWorkspaceBranches($trustedContext),
            'workspace.branch.staff.read' => $this->previewWorkspaceBranchStaff($arguments, $trustedContext),
            'workspace.branch.update' => $this->previewWorkspaceBranchUpdate($arguments, $trustedContext),
            'workspace.knowledge.sources.manage.read' => $this->previewKnowledgeSources($arguments, $trustedContext),
            'workspace.knowledge.source.promote_version' => $this->previewKnowledgeVersionPromotion($arguments, $trustedContext),
            default => throw new InvalidArgumentException('Unknown or unavailable tool.'),
        };
    }

    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey === 'projects.project.create') {
            return $this->executeProjectCreation($arguments, $trustedContext);
        }

        if ($toolKey === 'workspace.branch.update') {
            return $this->executeBranchUpdate($arguments, $trustedContext);
        }

        if ($toolKey === 'workspace.knowledge.source.promote_version') {
            return $this->executeKnowledgeVersionPromotion($arguments, $trustedContext);
        }

        if ($toolKey !== 'workspace.branch.create') {
            throw new AuthorizationException('This tool is not enabled for write execution.');
        }

        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        if (! $workspace->isBusiness()) {
            throw ValidationException::withMessages([
                'workspace' => 'ایجاد شعبه فقط در فضای کاری تجاری مجاز است.',
            ]);
        }

        if ($workspace->isArchived()) {
            throw (new ModelNotFoundException)->setModel(Workspace::class, [$workspace->getKey()]);
        }

        try {
            $branch = $this->createBranch->execute(
                $workspace,
                $actor,
                array_filter(
                    $arguments,
                    static fn (mixed $value): bool => $value !== null,
                ),
            );
        } catch (HttpExceptionInterface $exception) {
            $this->translateHttpException($exception);
        }

        if ((int) $branch->tenant_id !== (int) $tenant->getKey()
            || (int) $branch->workspace_id !== (int) $workspace->getKey()) {
            throw new AuthorizationException('The created branch is outside the authorized workspace.');
        }

        return [
            'branch_id' => (int) $branch->getKey(),
            'name' => (string) $branch->name,
            'code' => (string) $branch->code,
            'status' => (string) $branch->status,
            'is_main' => (bool) $branch->is_main,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    /** @param array<string, mixed> $arguments */
    private function resolveWorkspaceBranchForUpdate(
        array $arguments,
        int $tenantId,
        int $workspaceId,
        int $organizationId,
    ): Branch {
        $branchName = trim((string) ($arguments['branch_name'] ?? ''));
        $branchId = isset($arguments['branch_id']) ? (int) $arguments['branch_id'] : null;
        $branchCity = trim((string) ($arguments['branch_city'] ?? ''));
        $branchProvince = trim((string) ($arguments['branch_province'] ?? ''));

        if ($branchName === '') {
            throw ValidationException::withMessages([
                'branch_name' => 'نام شعبه را از فهرست شعب مجاز انتخاب کنید.',
            ]);
        }

        $query = Branch::query()
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('organization_id', $organizationId)
            ->where('name', $branchName);

        if ($branchId !== null) {
            $query->whereKey($branchId);
        }
        if ($branchCity !== '') {
            $query->where('city', $branchCity);
        }
        if ($branchProvince !== '') {
            $query->where('province', $branchProvince);
        }

        $matches = $query->limit(2)->get();

        if ($matches->isEmpty()) {
            throw (new ModelNotFoundException)->setModel(Branch::class, [$branchName]);
        }

        if ($matches->count() > 1) {
            throw ValidationException::withMessages([
                'branch_name' => 'چند شعبه با این نام وجود دارد؛ شهر یا استان فعلی شعبه را از فهرست مجاز مشخص کنید.',
            ]);
        }

        $branch = $matches->first();
        if (($branch instanceof Branch) === false) {
            throw (new ModelNotFoundException)->setModel(Branch::class, [$branchName]);
        }

        return $branch;
    }

    private function previewWorkspaceBranchUpdate(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw (new ModelNotFoundException)->setModel(Workspace::class, [$workspace->getKey()]);
        }

        try {
            $this->workspaceAuthorization->assertCanManage(
                $workspace,
                $tenant,
                $actor,
                true,
                'branches.manage',
            );
        } catch (HttpExceptionInterface $exception) {
            $this->translateHttpException($exception);
        }

        $organization = $workspace->organization()->first();
        if ($organization === null || $organization->isActive() === false) {
            throw ValidationException::withMessages([
                'workspace' => 'برای ویرایش شعبه، سازمان فعال لازم است.',
            ]);
        }

        $branch = $this->resolveWorkspaceBranchForUpdate(
            $arguments,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $organization->getKey(),
        );

        $updates = $this->normalizeBranchTextUpdates($arguments);
        if ($updates === []) {
            throw ValidationException::withMessages([
                'updates' => 'حداقل یکی از نام، استان یا شهر باید برای ویرایش مشخص شود.',
            ]);
        }

        $labels = [
            'name' => 'نام شعبه',
            'province' => 'استان',
            'city' => 'شهر',
        ];
        $changes = [];
        $impact = [];

        foreach ($updates as $field => $value) {
            $before = (string) ($branch->{$field} ?? '');
            if ($before === $value) {
                continue;
            }

            $changes[] = [
                'field' => $field,
                'label' => $labels[$field],
                'before' => mb_substr($before, 0, 150, 'UTF-8'),
                'after' => mb_substr($value, 0, 150, 'UTF-8'),
            ];
            $impact[] = [
                'label' => $labels[$field],
                'value' => $value === '' ? 'پاک شود' : mb_substr($value, 0, 150, 'UTF-8'),
            ];
        }

        if ($changes === []) {
            throw ValidationException::withMessages([
                'updates' => 'مشخصات واردشده با اطلاعات فعلی شعبه یکسان است.',
            ]);
        }

        return [
            'summary' => 'هدف این پیش‌نمایش شعبه «'.mb_substr((string) $branch->name, 0, 150, 'UTF-8').'» با کد «'.mb_substr((string) $branch->code, 0, 50, 'UTF-8').'» است. پس از تأیید فقط نام، استان و شهر تغییر می‌کند؛ کد، وضعیت و شعبه اصلی ثابت می‌مانند.',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'branch_name' => mb_substr((string) $branch->name, 0, 150, 'UTF-8'),
            'branch_code' => mb_substr((string) $branch->code, 0, 50, 'UTF-8'),
            'changes' => $changes,
            'impact' => $impact,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, string>
     */
    private function normalizeBranchTextUpdates(array $arguments): array
    {
        $updates = [];
        $limits = ['name' => 150, 'province' => 100, 'city' => 100];

        foreach ($limits as $field => $maxLength) {
            if (array_key_exists($field, $arguments) === false) {
                continue;
            }

            $value = trim((string) $arguments[$field]);
            if (mb_strlen($value, 'UTF-8') > $maxLength) {
                throw ValidationException::withMessages([
                    $field => 'طول مقدار واردشده بیش از حد مجاز است.',
                ]);
            }

            if ($field === 'name' && $value === '') {
                throw ValidationException::withMessages([
                    'name' => 'نام شعبه نمی‌تواند خالی باشد.',
                ]);
            }

            $updates[$field] = $value;
        }

        return $updates;
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeBranchUpdate(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw (new ModelNotFoundException)->setModel(Workspace::class, [$workspace->getKey()]);
        }

        $organization = $workspace->organization()->first();
        if ($organization === null || $organization->isActive() === false) {
            throw ValidationException::withMessages([
                'workspace' => 'برای ویرایش شعبه، سازمان فعال لازم است.',
            ]);
        }

        $branch = $this->resolveWorkspaceBranchForUpdate(
            $arguments,
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $organization->getKey(),
        );

        $updates = $this->normalizeBranchTextUpdates($arguments);
        if ($updates === []) {
            throw ValidationException::withMessages([
                'updates' => 'حداقل یکی از نام، استان یا شهر باید برای ویرایش مشخص شود.',
            ]);
        }

        try {
            $updated = $this->updateBranch->execute($branch, $actor, $updates);
        } catch (HttpExceptionInterface $exception) {
            $this->translateHttpException($exception);
        }

        if ((int) $updated->tenant_id !== (int) $tenant->getKey()
            || (int) $updated->workspace_id !== (int) $workspace->getKey()) {
            throw new AuthorizationException('The updated branch is outside the authorized workspace.');
        }

        return [
            'branch_name' => mb_substr((string) $updated->name, 0, 150, 'UTF-8'),
            'branch_code' => mb_substr((string) $updated->code, 0, 50, 'UTF-8'),
            'name' => mb_substr((string) $updated->name, 0, 150, 'UTF-8'),
            'province' => mb_substr((string) ($updated->province ?? ''), 0, 100, 'UTF-8'),
            'city' => mb_substr((string) ($updated->city ?? ''), 0, 100, 'UTF-8'),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewVerticalReport(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $vertical = (string) $arguments['vertical'];

        if ($vertical !== 'store' && ! isset($arguments['branch_id'])) {
            throw ValidationException::withMessages([
                'branch_id' => 'برای گزارش این بخش باید شعبه مشخص شود.',
            ]);
        }

        $organization = $workspace->organization()->first();
        $timezone = $organization?->timezone ?: (string) config('app.timezone', 'UTC');
        $toDate = isset($arguments['to'])
            ? CarbonImmutable::parse($arguments['to'], $timezone)
            : CarbonImmutable::now($timezone);
        $fromDate = isset($arguments['from'])
            ? CarbonImmutable::parse($arguments['from'], $timezone)
            : (isset($arguments['to']) ? $toDate->subDays(29) : $toDate->subDays(29));

        if ($fromDate->greaterThan($toDate)) {
            throw ValidationException::withMessages([
                'to' => 'تاریخ پایان گزارش نباید قبل از تاریخ شروع باشد.',
            ]);
        }

        if ($fromDate->addDays(366)->lessThan($toDate)) {
            throw ValidationException::withMessages([
                'from' => 'بازه گزارش نباید بیشتر از ۳۶۶ روز باشد.',
            ]);
        }

        $from = $fromDate->toDateString();
        $to = $toDate->toDateString();

        try {
            $report = $this->verticalReports->execute(
                $vertical,
                (int) $workspace->getKey(),
                isset($arguments['branch_id']) ? (int) $arguments['branch_id'] : null,
                $actor,
                ['from' => $from, 'to' => $to],
                '',
            );
        } catch (HttpExceptionInterface $exception) {
            $this->translateHttpException($exception);
        }

        return [
            'vertical' => $vertical,
            'title' => (string) $report['title'],
            'subtitle' => (string) $report['subtitle'],
            'workspace_name' => (string) $report['workspace']['name'],
            'branch_name' => (string) ($report['branch']['name'] ?? 'همه شعب مجاز'),
            'from' => $from,
            'to' => $to,
            'can_view_financials' => (bool) $report['canViewFinancials'],
            'metrics' => array_slice(array_map(static fn (array $metric): array => [
                'label' => (string) ($metric['label'] ?? ''),
                'value' => (string) ($metric['value'] ?? ''),
                'hint' => (string) ($metric['hint'] ?? ''),
            ], $report['metrics'] ?? []), 0, 10),
            'financial_totals' => array_slice(array_map(static fn (array $total): array => [
                'currency' => (string) $total['currency'],
                'amount' => (string) $total['amount'],
                'count' => (int) $total['count'],
            ], $report['financialTotals'] ?? []), 0, 30),
            'trend' => array_slice(array_map(static fn (array $point): array => [
                'label' => (string) $point['label'],
                'count' => (int) $point['count'],
            ], $report['trend'] ?? []), 0, 31),
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewWorkspaceBudgets(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $budgets = $this->workspaceBudgets->execute($workspace, $actor);
        $total = count($budgets);
        $visible = array_slice($budgets, 0, 50);

        return [
            'total' => $total,
            'truncated' => $total > count($visible),
            'budgets' => array_map(static fn (array $budget): array => [
                'id' => (int) $budget['id'],
                'name' => (string) $budget['name'],
                'categoryName' => (string) $budget['categoryName'],
                'branchName' => (string) ($budget['branchName'] ?? 'همه شعب'),
                'targetAmount' => (string) $budget['targetAmount'],
                'actualAmount' => (string) $budget['actualAmount'],
                'currency' => (string) $budget['currency'],
                'startsOn' => (string) $budget['startsOn'],
                'endsOn' => (string) $budget['endsOn'],
                'isActive' => (bool) $budget['isActive'],
            ], $visible),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewProjectDetails(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $projectId = (int) ($arguments['project_id'] ?? 0);

        if ($projectId < 1) {
            throw ValidationException::withMessages([
                'project_id' => 'یک پروژه معتبر را از فهرست پروژه‌های مجاز انتخاب کنید.',
            ]);
        }

        // The domain service rechecks membership, project visibility and branch scope.
        // Never pass its full dashboard payload through to the model.
        $details = $this->projects->dashboard(
            (int) $workspace->getKey(),
            $projectId,
            $actor,
        );
        $project = $details['project'] ?? null;

        if (! is_object($project)) {
            throw (new ModelNotFoundException)->setModel(Workspace::class, [$workspace->getKey()]);
        }

        $progress = is_array($details['progress'] ?? null) ? $details['progress'] : [];
        $schedule = is_array($details['schedule'] ?? null) ? $details['schedule'] : [];

        return [
            'project' => [
                'code' => mb_substr((string) ($project->code ?? ''), 0, 64, 'UTF-8'),
                'title' => mb_substr((string) ($project->title ?? ''), 0, 180, 'UTF-8'),
                'status' => mb_substr((string) ($project->status ?? ''), 0, 32, 'UTF-8'),
                'location' => mb_substr((string) ($project->location ?? ''), 0, 180, 'UTF-8'),
                'starts_on' => mb_substr((string) ($project->starts_on ?? ''), 0, 10, 'UTF-8'),
                'ends_on' => mb_substr((string) ($project->ends_on ?? ''), 0, 10, 'UTF-8'),
            ],
            'progress' => [
                'physical' => $this->fixedDecimal($progress['physical'] ?? '0'),
                'period_end' => mb_substr((string) ($progress['period_end'] ?? ''), 0, 10, 'UTF-8'),
            ],
            'schedule' => [
                'is_delayed' => (bool) ($schedule['is_delayed'] ?? false),
                'planned_end' => mb_substr((string) ($schedule['planned_end'] ?? ''), 0, 10, 'UTF-8'),
            ],
            'stages' => collect($details['stages'] ?? [])
                ->take(50)
                ->map(fn (object $stage): array => [
                    'title' => mb_substr((string) ($stage->title ?? ''), 0, 180, 'UTF-8'),
                    'status' => mb_substr((string) ($stage->status ?? ''), 0, 32, 'UTF-8'),
                    'planned_start_on' => mb_substr((string) ($stage->planned_start_on ?? ''), 0, 10, 'UTF-8'),
                    'planned_finish_on' => mb_substr((string) ($stage->planned_finish_on ?? ''), 0, 10, 'UTF-8'),
                    'weight_percent' => $this->fixedDecimal($stage->weight_percent ?? '0'),
                ])
                ->values()
                ->all(),
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewStoreCatalogProducts(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        return $this->storeCatalogExtension->listCatalogProducts(
            (int) $workspace->getKey(),
            $actor,
            $arguments,
        );
    }

    /** @return array<string, mixed> */
    private function operationsDashboardSummaryOutputSchema(): array
    {
        $recentOrder = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['order_number', 'status', 'created_at', 'posted_at'],
            'properties' => [
                'order_number' => ['type' => 'string', 'maxLength' => 64],
                'status' => ['type' => 'string', 'maxLength' => 24],
                'created_at' => ['type' => 'string', 'maxLength' => 40],
                'posted_at' => ['type' => 'string', 'maxLength' => 40],
            ],
        ];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => [
                'workspace_name', 'currency', 'metrics', 'capabilities',
                'recent_sales', 'recent_sales_truncated',
                'recent_purchases', 'recent_purchases_truncated',
                'recent_stock_movements', 'recent_stock_movements_truncated',
            ],
            'properties' => [
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'currency' => ['type' => 'string', 'maxLength' => 3],
                'metrics' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [
                        'total_products', 'total_warehouses', 'total_stock_lines',
                        'total_sales_orders', 'total_purchase_orders', 'total_inventory_movements',
                    ],
                    'properties' => [
                        'total_products' => ['type' => 'integer', 'minimum' => 0],
                        'total_warehouses' => ['type' => 'integer', 'minimum' => 0],
                        'total_stock_lines' => ['type' => 'integer', 'minimum' => 0],
                        'total_sales_orders' => ['type' => 'integer', 'minimum' => 0],
                        'total_purchase_orders' => ['type' => 'integer', 'minimum' => 0],
                        'total_inventory_movements' => ['type' => 'integer', 'minimum' => 0],
                    ],
                ],
                'capabilities' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['can_manage', 'can_manage_inventory', 'can_view_financials'],
                    'properties' => [
                        'can_manage' => ['type' => 'boolean'],
                        'can_manage_inventory' => ['type' => 'boolean'],
                        'can_view_financials' => ['type' => 'boolean'],
                    ],
                ],
                'recent_sales' => ['type' => 'array', 'maxItems' => 5, 'items' => $recentOrder],
                'recent_sales_truncated' => ['type' => 'boolean'],
                'recent_purchases' => ['type' => 'array', 'maxItems' => 5, 'items' => $recentOrder],
                'recent_purchases_truncated' => ['type' => 'boolean'],
                'recent_stock_movements' => [
                    'type' => 'array',
                    'maxItems' => 6,
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => [
                            'movement_type', 'product_name', 'quantity',
                            'unit', 'warehouse_name', 'created_at',
                        ],
                        'properties' => [
                            'movement_type' => ['type' => 'string', 'maxLength' => 30],
                            'product_name' => ['type' => 'string', 'maxLength' => 180],
                            'quantity' => ['type' => 'string', 'maxLength' => 40],
                            'unit' => ['type' => 'string', 'maxLength' => 48],
                            'warehouse_name' => ['type' => 'string', 'maxLength' => 180],
                            'created_at' => ['type' => 'string', 'maxLength' => 40],
                        ],
                    ],
                ],
                'recent_stock_movements_truncated' => ['type' => 'boolean'],
            ],
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewOperationsDashboardSummary(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $inventory = $this->sharedOperations->pageData(
            (int) $workspace->getKey(),
            $actor,
            'inventory',
        );
        $purchasing = $this->sharedOperations->pageData(
            (int) $workspace->getKey(),
            $actor,
            'purchasing',
        );

        $inventoryRecords = $inventory['records'];
        $salesPaginator = $inventoryRecords['orders'];
        $purchasePaginator = $purchasing['records']['orders'];
        $movementPaginator = $inventoryRecords['movements'];

        $recentSales = array_map(
            static fn (object $order): array => [
                'order_number' => mb_substr((string) ($order->number ?? ''), 0, 64, 'UTF-8'),
                'status' => mb_substr((string) ($order->status ?? ''), 0, 24, 'UTF-8'),
                'created_at' => mb_substr((string) ($order->created_at ?? ''), 0, 40, 'UTF-8'),
                'posted_at' => mb_substr((string) ($order->posted_at ?? ''), 0, 40, 'UTF-8'),
            ],
            array_slice($salesPaginator->items(), 0, 5),
        );

        $recentPurchases = array_map(
            static fn (object $order): array => [
                'order_number' => mb_substr((string) ($order->number ?? ''), 0, 64, 'UTF-8'),
                'status' => mb_substr((string) ($order->status ?? ''), 0, 24, 'UTF-8'),
                'created_at' => mb_substr((string) ($order->created_at ?? ''), 0, 40, 'UTF-8'),
                'posted_at' => mb_substr((string) ($order->posted_at ?? ''), 0, 40, 'UTF-8'),
            ],
            array_slice($purchasePaginator->items(), 0, 5),
        );

        $recentMovements = array_map(
            static function (object $movement): array {
                $unitName = trim((string) ($movement->entered_unit_name ?? ''));
                if ($unitName === '') {
                    $unitName = trim((string) ($movement->product_unit ?? ''));
                }

                $unitSymbol = trim((string) ($movement->entered_unit_symbol ?? ''));
                $unit = $unitSymbol !== '' ? $unitName.' ('.$unitSymbol.')' : $unitName;

                return [
                    'movement_type' => mb_substr((string) ($movement->type ?? ''), 0, 30, 'UTF-8'),
                    'product_name' => mb_substr((string) ($movement->product_name ?? ''), 0, 180, 'UTF-8'),
                    'quantity' => $this->fixedDecimal((string) ($movement->quantity ?? '0')),
                    'unit' => mb_substr($unit, 0, 48, 'UTF-8'),
                    'warehouse_name' => mb_substr((string) ($movement->warehouse_name ?? ''), 0, 180, 'UTF-8'),
                    'created_at' => mb_substr((string) ($movement->created_at ?? ''), 0, 40, 'UTF-8'),
                ];
            },
            array_slice($movementPaginator->items(), 0, 6),
        );

        return [
            'workspace_name' => mb_substr((string) $inventory['workspace']['name'], 0, 180, 'UTF-8'),
            'currency' => strtoupper(mb_substr((string) $inventory['workspace']['currency'], 0, 3, 'UTF-8')),
            'metrics' => [
                'total_products' => (int) $inventoryRecords['products']->total(),
                'total_warehouses' => (int) $inventoryRecords['warehouses']->count(),
                'total_stock_lines' => (int) $inventoryRecords['balances']->total(),
                'total_sales_orders' => (int) $salesPaginator->total(),
                'total_purchase_orders' => (int) $purchasePaginator->total(),
                'total_inventory_movements' => (int) $movementPaginator->total(),
            ],
            'capabilities' => [
                'can_manage' => (bool) $inventory['canManage'],
                'can_manage_inventory' => (bool) $inventory['canManageInventory'],
                'can_view_financials' => (bool) $inventory['canViewFinancials'],
            ],
            'recent_sales' => $recentSales,
            'recent_sales_truncated' => (int) $salesPaginator->total() > count($recentSales),
            'recent_purchases' => $recentPurchases,
            'recent_purchases_truncated' => (int) $purchasePaginator->total() > count($recentPurchases),
            'recent_stock_movements' => $recentMovements,
            'recent_stock_movements_truncated' => (int) $movementPaginator->total() > count($recentMovements),
        ];
    }

    private function previewWorkspaceInventory(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $data = $this->sharedOperations->pageData(
            (int) $workspace->getKey(),
            $actor,
            'inventory',
        );
        $records = $data['records'];
        $warehouses = $records['warehouses'];
        $balances = $records['balances'];
        $warehouseTotal = $warehouses->count();
        $visibleWarehouses = $warehouses->take(100)->map(static fn (object $warehouse): array => [
            'id' => (int) $warehouse->id,
            'name' => (string) $warehouse->name,
            'branch_name' => (string) ($warehouse->branch_name ?? 'بدون شعبه'),
        ])->values()->all();
        $balanceItems = $balances->items();
        $visibleBalances = array_map(static fn (object $balance): array => [
            'product_id' => (int) $balance->product_id,
            'product_name' => (string) $balance->product_name,
            'sku' => (string) ($balance->sku ?? ''),
            'warehouse_id' => (int) $balance->warehouse_id,
            'warehouse_name' => (string) $balance->warehouse_name,
            'quantity' => (string) $balance->quantity,
            'reserved_quantity' => (string) $balance->reserved_quantity,
            'available_quantity' => (string) $balance->available_quantity,
        ], $balanceItems);

        return [
            'workspace_name' => (string) $data['workspace']['name'],
            'currency' => strtoupper((string) $data['workspace']['currency']),
            'total_products' => (int) $records['products']->total(),
            'total_warehouses' => $warehouseTotal,
            'total_stock_lines' => (int) $balances->total(),
            'truncated' => $warehouseTotal > count($visibleWarehouses)
                || $balances->total() > count($visibleBalances),
            'warehouses' => $visibleWarehouses,
            'balances' => $visibleBalances,
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewWorkspaceTaxSubmissions(array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $membership = $workspace->users()
            ->whereKey($actor->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->first();

        if (! $membership) {
            throw new AuthorizationException('An active workspace membership is required.');
        }

        $branchScope = in_array((string) $membership->pivot->role, ['owner', 'admin'], true)
            ? null
            : DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->orderBy('branch_id')
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

        $query = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($submissions) => $submissions->whereIn('branch_id', $branchScope));

        $total = (clone $query)->count();
        $byStatus = (clone $query)
            ->select('status')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => (string) $row->status,
                'count' => (int) $row->count,
            ])
            ->all();

        $recent = (clone $query)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get([
                'id',
                'status',
                'provider_key',
                'attempts',
                'last_error_code',
                'created_at',
            ])
            ->map(static fn (object $submission): array => [
                'id' => (int) $submission->id,
                'status' => (string) $submission->status,
                'provider_key' => (string) $submission->provider_key,
                'attempts' => (int) $submission->attempts,
                'last_error_code' => (string) ($submission->last_error_code ?? ''),
                'created_at' => (string) $submission->created_at,
            ])
            ->all();

        return [
            'workspace_name' => (string) $workspace->name,
            'total' => $total,
            'truncated' => $total > count($recent),
            'by_status' => $byStatus,
            'recent_submissions' => $recent,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewWorkspaceBranches(array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw (new ModelNotFoundException)->setModel(Workspace::class, [$workspace->getKey()]);
        }

        $this->workspaceAuthorization->assertCanManage(
            $workspace,
            $tenant,
            $actor,
            false,
            'branches.view',
        );

        $organization = $workspace->organization()->first();
        if (! $organization) {
            throw ValidationException::withMessages([
                'workspace' => 'برای فضای کاری سازمانی ثبت نشده است.',
            ]);
        }

        $query = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->getKey());

        $total = (clone $query)->count();
        $branches = $query
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'code', 'province', 'city', 'status', 'is_main'])
            ->map(static fn (Branch $branch): array => [
                'id' => (int) $branch->getKey(),
                'name' => mb_substr((string) $branch->name, 0, 150, 'UTF-8'),
                'code' => mb_substr((string) $branch->code, 0, 64, 'UTF-8'),
                'province' => mb_substr((string) ($branch->province ?? ''), 0, 100, 'UTF-8'),
                'city' => mb_substr((string) ($branch->city ?? ''), 0, 100, 'UTF-8'),
                'status' => mb_substr((string) $branch->status, 0, 20, 'UTF-8'),
                'is_main' => (bool) $branch->is_main,
            ])
            ->values()
            ->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'organization_name' => mb_substr((string) $organization->name, 0, 180, 'UTF-8'),
            'total' => $total,
            'truncated' => $total > count($branches),
            'branches' => $branches,
        ];
    }

    private function previewWorkspaceBranchStaff(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $branch = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $arguments['branch_id'])
            ->where('status', 'active')
            ->firstOrFail();

        $paginator = $this->branchMembers->listing($branch, $actor, ['status' => 'active']);
        $members = $paginator->getCollection()
            ->map(static fn (object $member): array => [
                'name' => mb_substr((string) $member->name, 0, 150, 'UTF-8'),
                'role' => mb_substr((string) $member->role, 0, 80, 'UTF-8'),
                'status' => mb_substr((string) $member->status, 0, 20, 'UTF-8'),
                'is_default' => (bool) $member->is_default,
            ])
            ->values()
            ->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'branch_name' => mb_substr((string) $branch->name, 0, 180, 'UTF-8'),
            'total' => (int) $paginator->total(),
            'truncated' => (int) $paginator->total() > count($members),
            'members' => $members,
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewWorkspacePayrollRuns(array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $branchScope = $this->payrollAuthorization->branchScope(
            $workspace,
            $actor,
            'payroll.view',
        );

        $query = DB::table('payroll_runs as runs')
            ->join('payroll_periods as periods', function ($join): void {
                $join->on('periods.id', '=', 'runs.period_id')
                    ->on('periods.tenant_id', '=', 'runs.tenant_id')
                    ->on('periods.workspace_id', '=', 'runs.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'runs.branch_id')
                    ->on('branches.tenant_id', '=', 'runs.tenant_id')
                    ->on('branches.workspace_id', '=', 'runs.workspace_id');
            })
            ->where('runs.tenant_id', $tenant->getKey())
            ->where('runs.workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($runs) => $runs->whereIn('runs.branch_id', $branchScope));

        $total = (clone $query)->count();
        $statusCounts = (clone $query)
            ->select('runs.status')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('runs.status')
            ->orderBy('runs.status')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => (string) $row->status,
                'count' => (int) $row->count,
            ])
            ->all();

        $recentRuns = (clone $query)
            ->orderByDesc('runs.created_at')
            ->orderByDesc('runs.id')
            ->limit(20)
            ->get([
                'runs.id',
                'runs.status',
                'periods.period_code',
                'periods.title as period_title',
                'branches.name as branch_name',
                'runs.employee_count',
                'runs.currency',
                'runs.created_at',
            ])
            ->map(static fn (object $run): array => [
                'id' => (int) $run->id,
                'status' => (string) $run->status,
                'period_code' => (string) $run->period_code,
                'period_title' => (string) $run->period_title,
                'branch_name' => (string) ($run->branch_name ?? 'همه شعب'),
                'employee_count' => (int) $run->employee_count,
                'currency' => strtoupper((string) $run->currency),
                'created_at' => (string) $run->created_at,
            ])
            ->all();

        return [
            'workspace_name' => (string) $workspace->name,
            'total' => $total,
            'truncated' => $total > count($recentRuns),
            'status_counts' => $statusCounts,
            'recent_runs' => $recentRuns,
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewWorkspaceAudit(array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);

        $events = $this->workspaceAuditEvents->execute($workspace, $tenant, $actor);

        return [
            'events' => $events->map(static fn ($event): array => [
                'id' => (int) $event->getKey(),
                'event_key' => (string) $event->event_key,
                'subject_type' => (string) $event->subject_type,
                'subject_id' => (int) $event->subject_id,
                'actor_name' => (string) ($event->actor?->name ?? 'کاربر حذف‌شده'),
                'occurred_at' => $event->occurred_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewFinancialAnalytics(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);

        if ($this->currentTenant->id() !== (int) $tenant->getKey()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException('The active tenant context does not match the requested workspace.');
        }

        $this->assertCurrentWorkspace($workspace);

        if (isset($arguments['from'], $arguments['to']) && $arguments['from'] > $arguments['to']) {
            throw ValidationException::withMessages([
                'to' => 'تاریخ پایان باید بعد از تاریخ شروع باشد.',
            ]);
        }

        $filters = array_filter([
            'from' => $arguments['from'] ?? null,
            'to' => $arguments['to'] ?? null,
        ], static fn ($value): bool => is_string($value) && $value !== '');

        $analytics = $this->financialDocuments->analytics(
            (int) $workspace->getKey(),
            $actor,
            $filters,
            false,
        );

        $summarizeAging = static function (iterable $items): array {
            $totals = [];

            foreach ($items as $item) {
                if (! is_array($item) || ! is_string($item['currency'] ?? null)) {
                    continue;
                }

                $currency = strtoupper($item['currency']);
                $remaining = is_string($item['remaining'] ?? null) ? $item['remaining'] : '0.0000';
                $totals[$currency] ??= [
                    'currency' => $currency,
                    'document_count' => 0,
                    'remaining_total' => '0.0000',
                    'overdue_count' => 0,
                    'overdue_remaining' => '0.0000',
                ];
                $totals[$currency]['document_count']++;
                $totals[$currency]['remaining_total'] = Decimal::add(
                    $totals[$currency]['remaining_total'],
                    $remaining,
                );

                if ((int) ($item['daysOverdue'] ?? 0) > 0) {
                    $totals[$currency]['overdue_count']++;
                    $totals[$currency]['overdue_remaining'] = Decimal::add(
                        $totals[$currency]['overdue_remaining'],
                        $remaining,
                    );
                }
            }

            ksort($totals);

            return array_values($totals);
        };

        $bankTotals = [];
        foreach (($analytics['bankBalances'] ?? []) as $balance) {
            if (! is_array($balance) || ! is_string($balance['currency'] ?? null)) {
                continue;
            }

            $currency = strtoupper($balance['currency']);
            $bankTotals[$currency] ??= [
                'currency' => $currency,
                'account_count' => 0,
                'balance_total' => '0.0000',
            ];
            $bankTotals[$currency]['account_count']++;
            $bankTotals[$currency]['balance_total'] = Decimal::add(
                $bankTotals[$currency]['balance_total'],
                (string) ($balance['balance'] ?? '0.0000'),
            );
        }
        ksort($bankTotals);

        $forecast = is_array($analytics['cashFlowForecast'] ?? null)
            ? $analytics['cashFlowForecast']
            : [];
        $monthly = [];

        foreach (($forecast['rows'] ?? []) as $row) {
            if (! is_array($row) || ! is_string($row['date'] ?? null) || ! is_string($row['currency'] ?? null)) {
                continue;
            }

            $month = substr($row['date'], 0, 7);
            $currency = strtoupper($row['currency']);
            $key = $month.'|'.$currency;
            $monthly[$key] ??= [
                'month' => $month,
                'currency' => $currency,
                'incoming' => '0.0000',
                'outgoing' => '0.0000',
                'net' => '0.0000',
                'source_count' => 0,
                'overdue_count' => 0,
                'projected_bank_balance' => '',
            ];
            $monthly[$key]['incoming'] = Decimal::add(
                $monthly[$key]['incoming'],
                (string) ($row['incoming'] ?? '0.0000'),
            );
            $monthly[$key]['outgoing'] = Decimal::add(
                $monthly[$key]['outgoing'],
                (string) ($row['outgoing'] ?? '0.0000'),
            );
            $monthly[$key]['net'] = Decimal::subtract(
                $monthly[$key]['incoming'],
                $monthly[$key]['outgoing'],
            );
            $monthly[$key]['source_count'] += (int) ($row['sourceCount'] ?? 0);
            $monthly[$key]['overdue_count'] += (int) ($row['overdueCount'] ?? 0);
            $monthly[$key]['projected_bank_balance'] = is_string($row['projectedBankBalance'] ?? null)
                ? $row['projectedBankBalance']
                : '';
        }

        ksort($monthly);
        $issues = is_array($forecast['issues'] ?? null) ? $forecast['issues'] : [];

        return [
            'workspace_id' => (int) $workspace->getKey(),
            'workspace_name' => (string) $workspace->name,
            'base_currency' => strtoupper((string) data_get($analytics, 'policy.currency', '')),
            'timezone' => (string) data_get($analytics, 'policy.timezone', 'UTC'),
            'period' => [
                'from' => (string) ($arguments['from'] ?? ''),
                'to' => (string) ($arguments['to'] ?? ''),
            ],
            'profit_loss_by_currency' => array_slice(
                is_array(data_get($analytics, 'profitLoss.byCurrency')) ? $analytics['profitLoss']['byCurrency'] : [],
                0,
                30,
            ),
            'balance_sheet_by_currency' => array_slice(
                is_array(data_get($analytics, 'balanceSheet.byCurrency')) ? $analytics['balanceSheet']['byCurrency'] : [],
                0,
                30,
            ),
            'payables_aging_by_currency' => array_slice($summarizeAging($analytics['payablesAging'] ?? []), 0, 30),
            'receivables_aging_by_currency' => array_slice($summarizeAging($analytics['receivablesAging'] ?? []), 0, 30),
            'bank_balances_by_currency' => array_slice(array_values($bankTotals), 0, 30),
            'cash_flow_forecast' => [
                'as_of' => (string) ($forecast['asOf'] ?? ''),
                'horizon_days' => max(0, min(180, (int) ($forecast['horizonDays'] ?? 0))),
                'monthly' => array_slice(array_values($monthly), 0, 60),
                'currency_totals' => array_slice(
                    is_array($forecast['currencyTotals'] ?? null) ? $forecast['currencyTotals'] : [],
                    0,
                    30,
                ),
                'counts' => [
                    'payables' => (int) data_get($forecast, 'counts.payables', 0),
                    'receivables' => (int) data_get($forecast, 'counts.receivables', 0),
                    'cheques' => (int) data_get($forecast, 'counts.cheques', 0),
                    'unlinked_cheques' => (int) data_get($forecast, 'counts.unlinkedCheques', 0),
                    'truncated' => (bool) data_get($forecast, 'counts.truncated', false),
                ],
                'issues' => array_map(static fn (array $issue): array => [
                    'type' => (string) ($issue['type'] ?? 'unknown'),
                    'document_number' => mb_substr((string) ($issue['documentNumber'] ?? ''), 0, 60, 'UTF-8'),
                    'message' => mb_substr((string) ($issue['message'] ?? ''), 0, 120, 'UTF-8'),
                    'currency' => strtoupper((string) ($issue['currency'] ?? '')),
                ], array_slice(array_values(array_filter($issues, 'is_array')), 0, 10)),
                'truncated' => count($issues) > 10
                    || count($monthly) > 60
                    || (bool) data_get($forecast, 'counts.truncated', false),
            ],
            'methodology' => [
                'recorded_data_only' => true,
                'cross_currency_conversion' => 'disabled',
                'forecast_basis' => 'scheduled_open_documents_and_cheques',
                'confidence_note' => 'Deterministic 180-day schedule of recorded balances, open documents, cheques and working-calendar rules; not a statistical forecast.',
            ],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewKnowledgeSources(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw (new ModelNotFoundException)->setModel(Workspace::class, [$workspace->getKey()]);
        }

        $status = $arguments['status'] ?? 'all';
        $limit = $arguments['limit'] ?? 10;
        $allowedStatuses = ['all', 'ready', 'pending', 'processing', 'failed', 'deleting', 'superseded'];
        if (! is_string($status) || ! in_array($status, $allowedStatuses, true)) {
            throw ValidationException::withMessages(['status' => 'The knowledge source status filter is invalid.']);
        }
        if (! is_int($limit) || $limit < 1 || $limit > 20) {
            throw ValidationException::withMessages(['limit' => 'The knowledge source catalog limit must be between 1 and 20.']);
        }

        $all = $this->knowledgeSources->listForManagement($actor, 20);
        $filtered = $status === 'all'
            ? $all
            : $all->filter(static fn ($source): bool => (string) $source->status === $status)->values();
        $total = $filtered->count();

        $items = $filtered->take($limit)->map(function ($source): array {
            $metadata = is_array($source->metadata) ? $source->metadata : [];

            return [
                'source_id' => (int) $source->getKey(),
                'title' => mb_substr((string) $source->title, 0, 180, 'UTF-8'),
                'mime_type' => mb_substr((string) $source->mime_type, 0, 120, 'UTF-8'),
                'status' => (string) $source->status,
                'file_size_bytes' => max(0, min(5_242_880, (int) $source->file_size)),
                'chunk_count' => max(0, min(1400, (int) ($metadata['chunk_count'] ?? 0))),
                'version_number' => max(1, (int) ($metadata['version_number'] ?? 1)),
                'is_current_version' => (bool) ($metadata['is_current_version'] ?? ((string) $source->status !== 'superseded')),
                'created_at' => $source->created_at?->toISOString() ?? '',
                'processed_at' => $source->processed_at?->toISOString() ?? '',
                'retention_until' => $source->retention_until?->toISOString() ?? '',
                'updated_at' => $source->updated_at?->toISOString() ?? '',
                'revision' => $this->knowledgeSources->managementRevision($source),
            ];
        })->values()->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'total' => $total,
            'returned' => count($items),
            'truncated' => $total > $limit || $all->count() >= 20,
            'sources' => $items,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewKnowledgeVersionPromotion(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw (new ModelNotFoundException)->setModel(Workspace::class, [$workspace->getKey()]);
        }

        $data = $this->validatedKnowledgeVersionArguments($arguments);
        if ($data['source_id'] === $data['candidate_source_id']) {
            throw ValidationException::withMessages(['candidate_source_id' => 'Choose a different uploaded document as the new version.']);
        }
        if (! $data['confirm_promote']) {
            throw ValidationException::withMessages([
                'confirm_promote' => 'Explicit confirmation is required before promoting a new document version.',
            ]);
        }
        if ($data['source_id'] === $data['candidate_source_id']) {
            throw ValidationException::withMessages([
                'candidate_source_id' => 'Choose a different uploaded document as the new version.',
            ]);
        }

        $current = $this->knowledgeSources->findForManagement($actor, $data['source_id']);
        $candidate = $this->knowledgeSources->findForManagement($actor, $data['candidate_source_id']);
        $this->assertKnowledgeRevision($current, $data['expected_updated_at'], $data['expected_revision']);
        $this->assertKnowledgeRevision($candidate, $data['candidate_expected_updated_at'], $data['candidate_expected_revision']);

        if ($current->status !== 'ready' || $candidate->status !== 'ready') {
            throw ValidationException::withMessages([
                'candidate_source_id' => 'Both the current and replacement documents must be fully processed and ready.',
            ]);
        }

        $currentExtension = strtolower(pathinfo((string) $current->original_filename, PATHINFO_EXTENSION));
        $candidateExtension = strtolower(pathinfo((string) $candidate->original_filename, PATHINFO_EXTENSION));
        $currentIsPdf = $currentExtension === 'pdf';
        $candidateIsPdf = $candidateExtension === 'pdf';
        if (! in_array($currentExtension, ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'tif', 'tiff'], true)
            || ! in_array($candidateExtension, ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'tif', 'tiff'], true)
            || $currentIsPdf !== $candidateIsPdf) {
            throw ValidationException::withMessages([
                'candidate_source_id' => 'PDF documents can only be replaced by another PDF; image documents can only be replaced by another supported image.',
            ]);
        }

        $currentMetadata = is_array($current->metadata) ? $current->metadata : [];
        $candidateMetadata = is_array($candidate->metadata) ? $candidate->metadata : [];
        if (($currentMetadata['is_current_version'] ?? true) !== true
            || isset($candidateMetadata['version_group_id'])
            || hash_equals((string) $current->checksum, (string) $candidate->checksum)) {
            throw ValidationException::withMessages([
                'candidate_source_id' => 'Select the current version and a different newly uploaded standalone candidate.',
            ]);
        }

        $currentVersion = max(1, (int) ($currentMetadata['version_number'] ?? 1));
        if ($currentVersion >= 999_999) {
            throw ValidationException::withMessages([
                'source_id' => 'The document version limit has been reached.',
            ]);
        }

        return [
            'operation' => 'document.version.promote',
            'scope' => 'workspace',
            'source_id' => (int) $current->getKey(),
            'source_title' => mb_substr((string) $current->title, 0, 180, 'UTF-8'),
            'current_version' => $currentVersion,
            'candidate_source_id' => (int) $candidate->getKey(),
            'candidate_title' => mb_substr((string) $candidate->title, 0, 180, 'UTF-8'),
            'candidate_file_size_bytes' => max(1, min(5_242_880, (int) $candidate->file_size)),
            'next_version' => $currentVersion + 1,
            'summary' => 'پس از تأیید جداگانه، سند بارگذاری‌شدهٔ «'.$candidate->title.'» نسخهٔ '.($currentVersion + 1).' سند «'.$current->title.'» می‌شود. نسخهٔ قبلی با فایل رمزگذاری‌شده و نمایهٔ جست‌وجوی خود نگه داشته می‌شود، اما فقط نسخهٔ جدید در جست‌وجوی دانش فعال خواهد بود.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeKnowledgeVersionPromotion(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw (new ModelNotFoundException)->setModel(Workspace::class, [$workspace->getKey()]);
        }

        $data = $this->validatedKnowledgeVersionArguments($arguments);
        if (! $data['confirm_promote']) {
            throw ValidationException::withMessages([
                'confirm_promote' => 'Explicit confirmation is required before promoting a new document version.',
            ]);
        }

        $promoted = $this->knowledgeSources->promoteDocumentVersionIfRevision(
            $actor,
            $data['source_id'],
            $data['expected_updated_at'],
            $data['expected_revision'],
            $data['candidate_source_id'],
            $data['candidate_expected_updated_at'],
            $data['candidate_expected_revision'],
        );

        return [
            'status' => 'promoted',
            'previous_source_id' => (int) $promoted['previous_source_id'],
            'source_id' => (int) $promoted['source_id'],
            'source_title' => (string) $promoted['title'],
            'version_number' => (int) $promoted['version_number'],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array{source_id: int, expected_updated_at: string, expected_revision: string, candidate_source_id: int, candidate_expected_updated_at: string, candidate_expected_revision: string, confirm_promote: bool}
     */
    private function validatedKnowledgeVersionArguments(array $arguments): array
    {
        $allowed = [
            'source_id', 'expected_updated_at', 'expected_revision',
            'candidate_source_id', 'candidate_expected_updated_at', 'candidate_expected_revision',
            'confirm_promote',
        ];
        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'The document version action contains an unsupported argument.',
                ]);
            }
        }

        $integerFields = ['source_id', 'candidate_source_id'];
        foreach ($integerFields as $field) {
            if (! is_int($arguments[$field] ?? null) || $arguments[$field] < 1) {
                throw ValidationException::withMessages([
                    $field => 'A valid source selector is required.',
                ]);
            }
        }

        $stringFields = [
            'expected_updated_at', 'expected_revision',
            'candidate_expected_updated_at', 'candidate_expected_revision',
        ];
        foreach ($stringFields as $field) {
            if (! is_string($arguments[$field] ?? null) || trim($arguments[$field]) === '') {
                throw ValidationException::withMessages([
                    $field => 'The latest source revision is required.',
                ]);
            }
        }

        foreach (['expected_revision', 'candidate_expected_revision'] as $field) {
            if (preg_match('/^[a-f0-9]{64}$/D', $arguments[$field]) !== 1) {
                throw ValidationException::withMessages([
                    $field => 'The source revision format is invalid.',
                ]);
            }
        }

        if (($arguments['confirm_promote'] ?? null) !== true) {
            throw ValidationException::withMessages([
                'confirm_promote' => 'Explicit confirmation is required before promoting a new document version.',
            ]);
        }

        return [
            'source_id' => $arguments['source_id'],
            'expected_updated_at' => $arguments['expected_updated_at'],
            'expected_revision' => $arguments['expected_revision'],
            'candidate_source_id' => $arguments['candidate_source_id'],
            'candidate_expected_updated_at' => $arguments['candidate_expected_updated_at'],
            'candidate_expected_revision' => $arguments['candidate_expected_revision'],
            'confirm_promote' => true,
        ];
    }

    private function assertKnowledgeRevision(AiKnowledgeSource $source, string $expectedUpdatedAt, string $expectedRevision): void
    {
        $updatedAt = $source->updated_at?->toISOString() ?? '';
        if ($source->status !== 'ready'
            || $updatedAt === ''
            || ! hash_equals($updatedAt, $expectedUpdatedAt)
            || ! hash_equals($this->knowledgeSources->managementRevision($source), $expectedRevision)) {
            throw ValidationException::withMessages([
                'expected_revision' => 'The document changed or is not ready. Refresh the knowledge source catalog.',
            ]);
        }
    }

    private function previewFinancialReport(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);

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

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewBranchCreation(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        if (! $workspace->isBusiness()) {
            throw ValidationException::withMessages([
                'workspace' => 'ایجاد شعبه فقط در فضای کاری تجاری مجاز است.',
            ]);
        }

        if ($workspace->isArchived()) {
            throw (new ModelNotFoundException)->setModel(Workspace::class, [$workspace->getKey()]);
        }

        try {
            $this->workspaceAuthorization->assertCanManage(
                $workspace,
                $tenant,
                $actor,
                true,
                'branches.manage',
            );
        } catch (HttpExceptionInterface $exception) {
            $this->translateHttpException($exception);
        }

        $organization = $workspace->organization()->first();

        if (! $organization) {
            throw ValidationException::withMessages([
                'workspace' => 'The workspace does not have an organization.',
            ]);
        }

        if (! $organization->isActive()) {
            throw ValidationException::withMessages([
                'workspace' => 'برای ایجاد شعبه جدید، ابتدا سازمان را فعال کنید.',
            ]);
        }

        $previousMainBranch = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->getKey())
            ->where('is_main', true)
            ->first(['id', 'name', 'code']);
        $willBeMain = $previousMainBranch === null || (bool) ($arguments['is_main'] ?? false);
        $status = (string) ($arguments['status'] ?? 'active');

        if ($willBeMain && $status !== 'active') {
            throw ValidationException::withMessages([
                'status' => 'شعبه اصلی باید فعال باشد.',
            ]);
        }

        return [
            'summary' => 'ایجاد شعبه جدید در فضای کاری فعال',
            'workspace_id' => (int) $workspace->getKey(),
            'workspace_name' => (string) $workspace->name,
            'organization_id' => (int) $organization->getKey(),
            'organization_name' => (string) $organization->name,
            'branch' => [
                'name' => (string) $arguments['name'],
                'code' => 'تولید خودکار پس از تأیید',
                'status' => $status,
                'is_main' => $willBeMain,
                'phone' => (string) ($arguments['phone'] ?? ''),
                'email' => (string) ($arguments['email'] ?? ''),
                'country_code' => (string) ($arguments['country_code'] ?? 'IR'),
                'province' => (string) ($arguments['province'] ?? ''),
                'city' => (string) ($arguments['city'] ?? ''),
                'address' => (string) ($arguments['address'] ?? ''),
                'postal_code' => (string) ($arguments['postal_code'] ?? ''),
            ],
            'previous_main_branch' => $willBeMain && $previousMainBranch !== null
                ? [[
                    'branch_id' => (int) $previousMainBranch->id,
                    'name' => (string) $previousMainBranch->name,
                    'code' => (string) $previousMainBranch->code,
                ]]
                : [],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewProjectCreation(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw (new ModelNotFoundException)->setModel(Workspace::class, [$workspace->getKey()]);
        }

        $data = $this->projects->pageData((int) $workspace->getKey(), $actor);
        $title = trim((string) $arguments['title']);

        $branch = null;
        if (isset($arguments['branch_id'])) {
            $branch = collect($data['branches'])->first(
                static fn (object $item): bool => (int) $item->id === (int) $arguments['branch_id'],
            );
            if ($branch === null) {
                throw ValidationException::withMessages([
                    'branch_id' => 'شعبه انتخاب‌شده در محدوده دسترسی این کاربر نیست.',
                ]);
            }
        }

        $client = null;
        if (isset($arguments['client_party_id'])) {
            $client = collect($data['parties'])->first(
                static fn (object $item): bool => (int) $item->id === (int) $arguments['client_party_id']
                    && in_array($item->type, ['customer', 'both'], true),
            );
            if ($client === null) {
                throw ValidationException::withMessages([
                    'client_party_id' => 'طرف‌حساب انتخاب‌شده مشتری معتبر همین فضای کاری نیست.',
                ]);
            }
        }

        $contractor = null;
        if (isset($arguments['contractor_party_id'])) {
            $contractor = collect($data['parties'])->first(
                static fn (object $item): bool => (int) $item->id === (int) $arguments['contractor_party_id']
                    && in_array($item->type, ['supplier', 'both'], true),
            );
            if ($contractor === null) {
                throw ValidationException::withMessages([
                    'contractor_party_id' => 'طرف‌حساب انتخاب‌شده پیمانکار معتبر همین فضای کاری نیست.',
                ]);
            }
        }

        $startsOn = (string) ($arguments['starts_on'] ?? '');
        $endsOn = (string) ($arguments['ends_on'] ?? '');
        if ($startsOn !== '' && $endsOn !== '' && $endsOn < $startsOn) {
            throw ValidationException::withMessages([
                'ends_on' => 'تاریخ پایان پروژه قبل از شروع آن است.',
            ]);
        }

        return [
            'summary' => 'ثبت پروژه پس از تأیید صریح شما انجام خواهد شد.',
            'workspace_name' => (string) $workspace->name,
            'project' => [
                'code' => 'تولید خودکار پس از تأیید',
                'title' => $title,
                'branch_name' => (string) ($branch->name ?? ''),
                'client_name' => (string) ($client->name ?? ''),
                'contractor_name' => (string) ($contractor->name ?? ''),
                'location' => trim((string) ($arguments['location'] ?? '')),
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
            ],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeProjectCreation(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $actionKey = $this->actionIdempotencyKey($trustedContext);
        $data = $this->projects->pageData((int) $workspace->getKey(), $actor);

        $projectId = $this->projects->createProject((int) $workspace->getKey(), $actor, [
            'title' => $arguments['title'],
            'branch_id' => $arguments['branch_id'] ?? null,
            'client_party_id' => $arguments['client_party_id'] ?? null,
            'contractor_party_id' => $arguments['contractor_party_id'] ?? null,
            'location' => $arguments['location'] ?? null,
            'starts_on' => $arguments['starts_on'] ?? null,
            'ends_on' => $arguments['ends_on'] ?? null,
            'budget_amount' => '0.0000',
            'currency' => (string) $data['workspace']['currency'],
            'idempotency_key' => $actionKey,
        ]);

        $generatedCode = (string) DB::table('project_accounting_projects')
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $projectId)
            ->value('code');

        return [
            'project_id' => $projectId,
            'code' => $generatedCode,
            'title' => trim((string) $arguments['title']),
            'status' => 'active',
        ];
    }

    /** @param array<string, mixed> $trustedContext */
    private function actionIdempotencyKey(array $trustedContext): string
    {
        $publicId = $trustedContext['action_public_id'] ?? null;
        if (! is_string($publicId) || preg_match('/^[0-9a-f-]{36}$/i', $publicId) !== 1) {
            throw new AuthorizationException('A trusted action identity is required for write execution.');
        }

        return 'ai-action:'.$publicId;
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewProjectList(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $data = $this->projects->pageData((int) $workspace->getKey(), $actor);
        $paginator = $data['projects'];
        $projects = $paginator->getCollection()->take(15)->map(static fn (object $project): array => [
            'id' => (int) $project->id,
            'code' => (string) $project->code,
            'title' => (string) $project->title,
            'status' => (string) $project->status,
            'starts_on' => (string) ($project->starts_on ?? ''),
            'ends_on' => (string) ($project->ends_on ?? ''),
            'client_name' => (string) ($project->client_name ?? ''),
            'contractor_name' => (string) ($project->contractor_name ?? ''),
        ])->values()->all();

        return [
            'workspace_name' => (string) $data['workspace']['name'],
            'total' => (int) $paginator->total(),
            'truncated' => (int) $paginator->total() > count($projects),
            'projects' => $projects,
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewProjectDailyLogs(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $projectId = (int) ($arguments['project_id'] ?? 0);
        $limit = (int) ($arguments['limit'] ?? 20);

        if ($projectId < 1) {
            throw ValidationException::withMessages([
                'project_id' => 'یک پروژه معتبر را از فهرست پروژه‌های مجاز انتخاب کنید.',
            ]);
        }

        if ($limit < 1 || $limit > 50) {
            throw ValidationException::withMessages([
                'limit' => 'تعداد گزارش‌های روزانه باید بین ۱ تا ۵۰ باشد.',
            ]);
        }

        // The domain service rechecks membership, project visibility and branch scope.
        // Its raw daily-log records are reduced to a strict, bounded DTO before model exposure.
        $details = $this->projects->dashboard(
            (int) $workspace->getKey(),
            $projectId,
            $actor,
        );
        $availableLogs = collect($details['dailyLogs'] ?? []);
        $visibleLogs = $availableLogs
            ->take($limit)
            ->map(static fn (object $log): array => [
                'log_date' => mb_substr((string) ($log->log_date ?? ''), 0, 10, 'UTF-8'),
                'work_description' => mb_substr((string) ($log->work_description ?? ''), 0, 2000, 'UTF-8'),
                'issues' => mb_substr((string) ($log->issues ?? ''), 0, 500, 'UTF-8'),
                'weather' => mb_substr((string) ($log->weather ?? ''), 0, 100, 'UTF-8'),
                'workforce_count' => max(0, min(100000, (int) ($log->workforce_count ?? 0))),
            ])
            ->values()
            ->all();
        $availableCount = $availableLogs->count();

        return [
            'available_count' => $availableCount,
            'truncated' => $availableCount > count($visibleLogs) || $availableCount >= 100,
            'logs' => $visibleLogs,
        ];
    }

    private function previewProjectPeriodReport(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $startsOn = (string) $arguments['starts_on'];
        $endsOn = (string) $arguments['ends_on'];

        try {
            $periodStart = CarbonImmutable::parse($startsOn)->startOfDay();
            $periodEnd = CarbonImmutable::parse($endsOn)->startOfDay();
        } catch (\Throwable) {
            $periodStart = null;
            $periodEnd = null;
        }

        if ($periodStart === null || $periodEnd === null
            || $periodEnd->lt($periodStart)
            || $periodStart->diffInDays($periodEnd) > 366) {
            throw ValidationException::withMessages([
                'period' => 'بازه گزارش باید معتبر، غیرمعکوس و حداکثر ۳۶۶ روز باشد.',
            ]);
        }

        $rows = $this->projects->periodReport(
            (int) $workspace->getKey(),
            $actor,
            $startsOn,
            $endsOn,
        );
        $visibleRows = array_slice($rows, 0, 50);

        return [
            'workspace_name' => (string) $workspace->name,
            'period' => [
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
            ],
            'total' => count($rows),
            'truncated' => count($rows) > count($visibleRows),
            'projects' => array_map(static fn (array $row): array => [
                'project_id' => (int) $row['project_id'],
                'code' => mb_substr((string) $row['code'], 0, 64, 'UTF-8'),
                'title' => mb_substr((string) $row['title'], 0, 180, 'UTF-8'),
                'currency' => strtoupper((string) $row['currency']),
                'income' => Decimal::add((string) $row['income'], '0'),
                'expenses' => Decimal::add((string) $row['expenses'], '0'),
                'profit' => Decimal::add((string) $row['profit'], '0'),
            ], $visibleRows),
        ];
    }

    private function previewManufacturingOrders(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $data = $this->manufacturing->pageData((int) $workspace->getKey(), $actor);
        $paginator = $data['orders'];
        $orders = $paginator->getCollection()->take(10)->map(fn (object $order): array => [
            'id' => (int) $order->id,
            'order_number' => (string) $order->order_number,
            'product_name' => (string) $order->product_name,
            'planned_quantity' => $this->fixedDecimal($order->planned_quantity),
            'produced_quantity' => $this->fixedDecimal($order->produced_quantity),
            'status' => (string) $order->status,
            'schedule_status' => (string) $order->schedule_status,
            'warehouse_name' => (string) $order->warehouse_name,
        ])->values()->all();

        return [
            'workspace_name' => (string) $data['workspace']['name'],
            'as_of_date' => (string) $data['asOfDate'],
            'total' => (int) $paginator->total(),
            'truncated' => (int) $paginator->total() > count($orders),
            'orders' => $orders,
        ];
    }

    private function previewManufacturingOrderDetails(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $orderId = (int) ($arguments['order_id'] ?? 0);
        if ($orderId < 1) {
            throw ValidationException::withMessages([
                'order_id' => 'یک شناسه سفارش تولید معتبر لازم است.',
            ]);
        }

        $details = $this->manufacturing->orderDetails(
            (int) $workspace->getKey(),
            $orderId,
            $actor,
        );
        $order = $details['order'] ?? null;

        if (! is_object($order)) {
            throw (new ModelNotFoundException)->setModel(Workspace::class, [$workspace->getKey()]);
        }

        $label = static fn (mixed $value, int $limit = 180): string => mb_substr(
            trim((string) ($value ?? '')),
            0,
            $limit,
            'UTF-8',
        );

        return [
            'order' => [
                'order_number' => $label($order->order_number ?? ''),
                'product_name' => $label($order->product_name ?? ''),
                'planned_quantity' => $this->fixedDecimal($order->planned_quantity ?? '0'),
                'produced_quantity' => $this->fixedDecimal($order->produced_quantity ?? '0'),
                'status' => $label($order->status ?? '', 32),
                'schedule_status' => in_array(
                    $order->schedule_status ?? null,
                    ['not_scheduled', 'late', 'early', 'on_time', 'overdue', 'on_track'],
                    true,
                ) ? $order->schedule_status : 'not_scheduled',
                'planned_finish_on' => $label($order->planned_finish_on ?? '', 10),
            ],
            'materials' => collect($details['materials'] ?? [])
                ->take(50)
                ->map(fn (object $material): array => [
                    'product_name' => $label($material->product_name ?? ''),
                    'sku' => $label($material->sku ?? '', 100),
                    'required_quantity' => $this->fixedDecimal($material->required_quantity ?? '0'),
                    'consumed_quantity' => $this->fixedDecimal($material->consumed_quantity ?? '0'),
                    'scrap_quantity' => $this->fixedDecimal($material->scrap_quantity ?? '0'),
                    'remaining_required_quantity' => $this->fixedDecimal($material->remaining_required_quantity ?? '0'),
                ])
                ->values()
                ->all(),
            'operations' => collect($details['operations'] ?? [])
                ->take(50)
                ->map(fn (object $operation): array => [
                    'sequence' => max(0, (int) ($operation->sequence ?? 0)),
                    'name' => $label($operation->name ?? ''),
                    'status' => $label($operation->status ?? '', 32),
                    'planned_minutes' => $this->fixedDecimal($operation->planned_minutes ?? '0'),
                    'actual_minutes' => $this->fixedDecimal($operation->actual_minutes ?? '0'),
                    'elapsed_seconds' => max(0, (int) ($operation->elapsed_seconds ?? 0)),
                ])
                ->values()
                ->all(),
        ];
    }

    private function fixedDecimal(mixed $value, int $scale = 4): string
    {
        $decimal = trim((string) $value);

        if (preg_match('/^(-?)([0-9]+)(?:\\.([0-9]+))?$/D', $decimal, $matches) !== 1) {
            throw new InvalidArgumentException('A persisted manufacturing quantity must be a plain decimal value.');
        }

        $fraction = $matches[3] ?? '';

        if (strlen($fraction) > $scale && trim(substr($fraction, $scale), '0') !== '') {
            throw new InvalidArgumentException('A manufacturing quantity exceeds its declared decimal scale.');
        }

        $whole = ltrim($matches[2], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = str_pad(substr($fraction, 0, $scale), $scale, '0');
        $isZero = $whole === '0' && trim($fraction, '0') === '';
        $sign = ($matches[1] ?? '') === '-' && ! $isZero ? '-' : '';

        return $sign.$whole.'.'.$fraction;
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function trustedModels(array $trustedContext): array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User || ! $tenant instanceof Tenant || ! $workspace instanceof Workspace) {
            throw new AuthorizationException('A trusted user, tenant and workspace context is required.');
        }

        return [$actor, $tenant, $workspace];
    }

    private function assertCurrentWorkspace(Workspace $workspace): void
    {
        if ($this->currentWorkspace->id() !== (int) $workspace->getKey()
            || $this->currentTenant->id() !== (int) $workspace->tenant_id) {
            throw new AuthorizationException('The active tenant or workspace context is invalid.');
        }
    }

    private function translateHttpException(HttpExceptionInterface $exception): never
    {
        match ($exception->getStatusCode()) {
            403 => throw new AuthorizationException('The user is not authorized for this workspace operation.'),
            404 => throw (new ModelNotFoundException)->setModel(Workspace::class),
            422 => throw ValidationException::withMessages([
                'workspace' => 'فضای کاری برای این عملیات در وضعیت مجاز قرار ندارد.',
            ]),
            default => throw $exception,
        };
    }
}

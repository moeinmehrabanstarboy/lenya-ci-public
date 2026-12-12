<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Ai\Actions\ToolPermissionGuard;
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
use App\Services\Payroll\PayrollAuthorization;
use App\Services\Projects\ProjectAccountingService;
use App\Services\Workspaces\BuildVerticalOperationalReport;
use App\Services\Workspaces\CreateBranch;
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
        private readonly SharedOperationsService $sharedOperations,
        private readonly PayrollAuthorization $payrollAuthorization,
        private readonly ProjectAccountingService $projects,
        private readonly CreateBranch $createBranch,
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
                'description' => 'Read the active Workspace financial intelligence using the existing ledger analytics service: profit and loss, balance sheet, receivables/payables aging, bank balances and a deterministic 180-day cash-flow forecast. Values remain separated by currency. The forecast is based on posted bank balances, open documents, linked cheques and working-calendar rules; it is not a statistical prediction.',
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
                        'workspace_id', 'workspace_name', 'base_currency', 'timezone',
                        'period', 'profit_loss_by_currency', 'balance_sheet_by_currency',
                        'payables_aging_by_currency', 'receivables_aging_by_currency',
                        'bank_balances_by_currency', 'cash_flow_forecast', 'methodology',
                    ],
                    'properties' => [
                        'workspace_id' => ['type' => 'integer', 'minimum' => 1],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'base_currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}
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
                    'required' => ['code', 'title'],
                    'properties' => [
                        'code' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64, 'pattern' => '/^[A-Za-z0-9._-]+$/'],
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
                        'summary' => ['type' => 'string', 'maxLength' => 250],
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
                    'required' => ['name', 'code'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                        'code' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 50, 'pattern' => '/^[A-Za-z0-9._-]+$/'],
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
            'projects.project.create' => $this->previewProjectCreation($arguments, $trustedContext),
            'manufacturing.orders.read' => $this->previewManufacturingOrders($trustedContext),
            'workspace.branch.create' => $this->previewBranchCreation($arguments, $trustedContext),
            'store.inventory.read', 'operations.inventory.read' => $this->previewWorkspaceInventory($trustedContext),
            'workspace.tax.submissions.read' => $this->previewWorkspaceTaxSubmissions($trustedContext),
            'workspace.payroll.runs.read' => $this->previewWorkspacePayrollRuns($trustedContext),
            default => throw new InvalidArgumentException('Unknown or unavailable tool.'),
        };
    }

    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey === 'projects.project.create') {
            return $this->executeProjectCreation($arguments, $trustedContext);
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

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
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

        $analytics = $this->financialDocuments->analytics(
            (int) $workspace->getKey(),
            $actor,
            array_filter([
                'from' => $arguments['from'] ?? null,
                'to' => $arguments['to'] ?? null,
            ], static fn ($value): bool => is_string($value) && $value !== ''),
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
                'monthly' => array_slice(array_values($monthly), 0, 180),
                'currency_totals' => array_slice(is_array($forecast['currencyTotals'] ?? null) ? $forecast['currencyTotals'] : [], 0, 30),
                'counts' => [
                    'payables' => (int) data_get($forecast, 'counts.payables', 0),
                    'receivables' => (int) data_get($forecast, 'counts.receivables', 0),
                    'cheques' => (int) data_get($forecast, 'counts.cheques', 0),
                    'unlinked_cheques' => (int) data_get($forecast, 'counts.unlinkedCheques', 0),
                    'truncated' => (bool) data_get($forecast, 'counts.truncated', false),
                ],
                'issues' => array_map(static fn (array $issue): array => [
                    'type' => (string) ($issue['type'] ?? 'unknown'),
                    'document_number' => mb_substr((string) ($issue['documentNumber'] ?? ''), 0, 80, 'UTF-8'),
                    'message' => mb_substr((string) ($issue['message'] ?? ''), 0, 240, 'UTF-8'),
                    'currency' => strtoupper((string) ($issue['currency'] ?? '')),
                ], array_slice(array_values(array_filter($issues, 'is_array')), 0, 20)),
                'truncated' => count($issues) > 20
                    || count($monthly) > 180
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

        $duplicateCode = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->getKey())
            ->where('code', $arguments['code'])
            ->exists();

        if ($duplicateCode) {
            throw ValidationException::withMessages([
                'code' => 'کد این شعبه قبلاً در سازمان استفاده شده است.',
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
                'code' => (string) $arguments['code'],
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
        $code = strtoupper(trim((string) $arguments['code']));
        $title = trim((string) $arguments['title']);

        if (DB::table('project_accounting_projects')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('code', $code)
            ->exists()) {
            throw ValidationException::withMessages([
                'code' => 'کد این پروژه قبلاً در فضای کاری استفاده شده است.',
            ]);
        }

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
                'code' => $code,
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
            'code' => $arguments['code'],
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

        return [
            'project_id' => $projectId,
            'code' => strtoupper(trim((string) $arguments['code'])),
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
],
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
                        'profit_loss_by_currency' => ['type' => 'array', 'maxItems' => 30, 'items' => ['type' => 'object', 'additionalProperties' => true]],
                        'balance_sheet_by_currency' => ['type' => 'array', 'maxItems' => 30, 'items' => ['type' => 'object', 'additionalProperties' => true]],
                        'payables_aging_by_currency' => ['type' => 'array', 'maxItems' => 30, 'items' => ['type' => 'object', 'additionalProperties' => true]],
                        'receivables_aging_by_currency' => ['type' => 'array', 'maxItems' => 30, 'items' => ['type' => 'object', 'additionalProperties' => true]],
                        'bank_balances_by_currency' => ['type' => 'array', 'maxItems' => 30, 'items' => ['type' => 'object', 'additionalProperties' => true]],
                        'cash_flow_forecast' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['as_of', 'horizon_days', 'monthly', 'currency_totals', 'counts', 'issues', 'truncated'],
                            'properties' => [
                                'as_of' => ['type' => 'string', 'maxLength' => 10],
                                'horizon_days' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 180],
                                'monthly' => ['type' => 'array', 'maxItems' => 180, 'items' => ['type' => 'object', 'additionalProperties' => true]],
                                'currency_totals' => ['type' => 'array', 'maxItems' => 30, 'items' => ['type' => 'object', 'additionalProperties' => true]],
                                'counts' => ['type' => 'object', 'additionalProperties' => true],
                                'issues' => ['type' => 'array', 'maxItems' => 20, 'items' => ['type' => 'object', 'additionalProperties' => true]],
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
                    'required' => ['code', 'title'],
                    'properties' => [
                        'code' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64, 'pattern' => '/^[A-Za-z0-9._-]+$/'],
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
                        'summary' => ['type' => 'string', 'maxLength' => 250],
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
                    'required' => ['name', 'code'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                        'code' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 50, 'pattern' => '/^[A-Za-z0-9._-]+$/'],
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
        ];

        return $trustedContext === []
            ? $definitions
            : $this->permissionGuard->filterAllowed($definitions, $trustedContext);
    }

    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        return match ($toolKey) {
            'finance.report.read' => $this->previewFinancialReport($arguments, $trustedContext),
            'finance.budgets.read' => $this->previewWorkspaceBudgets($trustedContext),
            'workspace.audit.read' => $this->previewWorkspaceAudit($trustedContext),
            'vertical.report.read' => $this->previewVerticalReport($arguments, $trustedContext),
            'projects.list.read' => $this->previewProjectList($trustedContext),
            'projects.project.create' => $this->previewProjectCreation($arguments, $trustedContext),
            'manufacturing.orders.read' => $this->previewManufacturingOrders($trustedContext),
            'workspace.branch.create' => $this->previewBranchCreation($arguments, $trustedContext),
            'store.inventory.read', 'operations.inventory.read' => $this->previewWorkspaceInventory($trustedContext),
            'workspace.tax.submissions.read' => $this->previewWorkspaceTaxSubmissions($trustedContext),
            'workspace.payroll.runs.read' => $this->previewWorkspacePayrollRuns($trustedContext),
            default => throw new InvalidArgumentException('Unknown or unavailable tool.'),
        };
    }

    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey === 'projects.project.create') {
            return $this->executeProjectCreation($arguments, $trustedContext);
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

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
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

        $duplicateCode = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->getKey())
            ->where('code', $arguments['code'])
            ->exists();

        if ($duplicateCode) {
            throw ValidationException::withMessages([
                'code' => 'کد این شعبه قبلاً در سازمان استفاده شده است.',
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
                'code' => (string) $arguments['code'],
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
        $code = strtoupper(trim((string) $arguments['code']));
        $title = trim((string) $arguments['title']);

        if (DB::table('project_accounting_projects')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('code', $code)
            ->exists()) {
            throw ValidationException::withMessages([
                'code' => 'کد این پروژه قبلاً در فضای کاری استفاده شده است.',
            ]);
        }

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
                'code' => $code,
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
            'code' => $arguments['code'],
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

        return [
            'project_id' => $projectId,
            'code' => strtoupper(trim((string) $arguments['code'])),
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

<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Ai\Actions\ToolPermissionGuard;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\FinancialBudget;
use App\Models\FinancialCategory;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\ListWorkspaceAuditEvents;
use App\Services\Financial\BuildFinancialReport;
use App\Services\Financial\ChequeManagementService;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialBudget;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\ListWorkspaceBudgets;
use App\Services\Financial\SetFinancialAccountStatus;
use App\Services\Financial\SetFinancialBudgetStatus;
use App\Services\Financial\SetFinancialReferenceStatus;
use App\Services\Financial\UpdateFinancialAccount;
use App\Services\Manufacturing\ManufacturingService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Operations\StoreCatalogExtensionService;
use App\Services\Payroll\PayrollAuthorization;
use App\Services\Payroll\PayrollTimeEntryService;
use App\Services\Projects\ProjectAccountingService;
use App\Services\Workspaces\BranchOperationTransferService;
use App\Services\Workspaces\BuildVerticalOperationalReport;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\ManageBranchMembers;
use App\Services\Workspaces\UpdateBranch;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspaceAuthorization;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ActionsToolProvider implements ExecutableAiToolProvider
{
    public function __construct(
        private readonly BuildFinancialReport $financialReports,
        private readonly CreateFinancialAccount $createFinancialAccount,
        private readonly CreateFinancialBudget $createFinancialBudget,
        private readonly CreateFinancialCategory $createFinancialCategory,
        private readonly UpdateFinancialAccount $updateFinancialAccount,
        private readonly SetFinancialAccountStatus $setFinancialAccountStatus,
        private readonly SetFinancialBudgetStatus $setFinancialBudgetStatus,
        private readonly SetFinancialReferenceStatus $setFinancialReferenceStatus,
        private readonly FinancialAccountAuthorization $financialAccountAuthorization,
        private readonly ListWorkspaceBudgets $workspaceBudgets,
        private readonly FinancialDocumentService $financialDocuments,
        private readonly ChequeManagementService $chequeManagement,
        private readonly ListWorkspaceAuditEvents $workspaceAuditEvents,
        private readonly BuildVerticalOperationalReport $verticalReports,
        private readonly ManufacturingService $manufacturing,
        private readonly SharedOperationsService $sharedOperations,
        private readonly StoreCatalogExtensionService $storeCatalogExtension,
        private readonly PayrollAuthorization $payrollAuthorization,
        private readonly PayrollTimeEntryService $payrollTimeEntries,
        private readonly ProjectAccountingService $projects,
        private readonly CreateBranch $createBranch,
        private readonly BranchOperationTransferService $branchTransfers,
        private readonly ManageBranchMembers $branchMembers,
        private readonly UpdateBranch $updateBranch,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
        private readonly WorkspaceAuthorization $workspaceAuthorization,
        private readonly WorkspaceProfileAccess $profileAccess,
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
                'key' => 'workspace.members.directory.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded directory of active members in the current workspace. Return display name, workspace role and membership status only. Never expose email addresses, phone numbers, permission internals or invitation tokens.',
                'operation' => 'read',
                'permissions' => ['members.view'],
                'scope' => 'workspace',
                'sensitivity' => 'workspace_member_directory',
                'requires_approval' => false,
                'timeout_ms' => 10_000,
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
                    'required' => ['total', 'truncated', 'members'],
                    'properties' => [
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'members' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['selector_id', 'name', 'role', 'status'],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 150],
                                    'role' => ['type' => 'string', 'maxLength' => 48],
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'finance.accounts.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded directory of financial accounts in the active workspace. Return account_id and expected_revision as model-only selectors plus name, type, currency and active state. Never expose bank institution names, account numbers, reference hints or balances.',
                'operation' => 'read',
                'permissions' => ['finance.view'],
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
                    'properties' => [],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['total', 'truncated', 'accounts'],
                    'properties' => [
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'accounts' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['account_id', 'name', 'type', 'currency', 'is_active', 'expected_revision'],
                                'properties' => [
                                    'account_id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                    'type' => ['type' => 'string', 'maxLength' => 40],
                                    'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                                    'is_active' => ['type' => 'boolean'],
                                    'expected_revision' => ['type' => 'string', 'pattern' => '/^[a-f0-9]{64}$/', 'maxLength' => 64],
                                ],
                            ],
                        ],
                    ],
                ],
            ],

            [
                'key' => 'finance.account.create',
                'version' => '1.0.0',
                'title' => 'ایجاد حساب مالی',
                'description' => 'Create a financial account in the active workspace after explicit approval. Only name, type, currency and an authorized branch are accepted; institution names, account numbers and reference hints cannot be set by this tool.',
                'risk' => 'medium',
                'operation' => 'write',
                'permissions' => ['finance.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'financial',
                'requires_approval' => true,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 5,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'type', 'currency'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['cash', 'bank', 'wallet', 'other']],
                        'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                        'branch_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                'preview_schema' => $this->financialAccountPreviewSchema(),
                'output_schema' => $this->financialAccountOutputSchema(),
            ],
            [
                'key' => 'finance.account.update',
                'version' => '1.0.0',
                'title' => 'ویرایش حساب مالی',
                'description' => 'Update the name, type, currency or branch of an authorized financial account after explicit approval and an exact updated_at revision check. The domain service blocks type/currency/branch changes after ledger activity.',
                'risk' => 'medium',
                'operation' => 'write',
                'permissions' => ['finance.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'financial',
                'requires_approval' => true,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 5,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['account_id', 'expected_revision', 'name', 'type', 'currency'],
                    'properties' => [
                        'account_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'string', 'pattern' => '/^[a-f0-9]{64}$/', 'maxLength' => 64],
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['cash', 'bank', 'wallet', 'other']],
                        'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                        'branch_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                'preview_schema' => $this->financialAccountPreviewSchema(),
                'output_schema' => $this->financialAccountOutputSchema(),
            ],
            [
                'key' => 'finance.account.status.set',
                'version' => '1.0.0',
                'title' => 'تغییر وضعیت حساب مالی',
                'description' => 'Activate or deactivate an authorized financial account after explicit approval and an exact updated_at revision check. This does not delete the account or alter posted ledger entries.',
                'risk' => 'medium',
                'operation' => 'write',
                'permissions' => ['finance.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'financial',
                'requires_approval' => true,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 5,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['account_id', 'expected_revision', 'is_active'],
                    'properties' => [
                        'account_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'string', 'pattern' => '/^[a-f0-9]{64}$/', 'maxLength' => 64],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'preview_schema' => $this->financialAccountStatusPreviewSchema(),
                'output_schema' => $this->financialAccountOutputSchema(),
            ],

            [
                'key' => 'finance.categories.read',
                'version' => '1.0.0',
                'description' => 'Read the bounded income and expense category directory for the authorized workspace, including inactive categories when requested. Return category name, type and system status; selector_id and expected_revision are model-only follow-up arguments and must never be shown. No financial totals or account data are returned.',
                'operation' => 'read',
                'permissions' => ['finance.view'],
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
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['total', 'truncated', 'categories'],
                    'properties' => [
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'categories' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['category_id', 'name', 'type', 'is_system', 'is_active', 'expected_revision'],
                                'properties' => [
                                    'category_id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 150],
                                    'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                                    'is_system' => ['type' => 'boolean'],
                                    'is_active' => ['type' => 'boolean'],
                                    'expected_revision' => ['type' => 'string', 'pattern' => '/^[a-f0-9]{64}$/', 'maxLength' => 64],
                                ],
                            ],
                        ],
                    ],
                ],
            ],

            [
                'key' => 'finance.category.create',
                'version' => '1.0.0',
                'title' => 'ایجاد دسته‌بندی مالی',
                'description' => 'Create an income or expense category after explicit approval. The existing domain service enforces workspace-wide finance management, duplicate-name checks, chart-of-accounts synchronization and audit.',
                'risk' => 'medium',
                'operation' => 'write',
                'permissions' => ['finance.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'financial',
                'requires_approval' => true,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 5,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['type', 'name'],
                    'properties' => [
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                    ],
                ],
                'preview_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['operation', 'workspace_name', 'category_name', 'category_type', 'summary'],
                    'properties' => [
                        'operation' => ['type' => 'string', 'maxLength' => 100],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'category_name' => ['type' => 'string', 'maxLength' => 120],
                        'category_type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'summary' => ['type' => 'string', 'maxLength' => 400],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['record_id', 'name', 'type', 'is_active'],
                    'properties' => [
                        'record_id' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'maxLength' => 120],
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                'key' => 'finance.category.status.set',
                'version' => '1.0.0',
                'title' => 'تغییر وضعیت دسته‌بندی مالی',
                'description' => 'Activate or deactivate one authorized income or expense category after explicit approval. The exact category selector and revision must come from the latest finance.categories.read result. System categories cannot be deactivated; workspace-wide finance permission is required. No deletion or category edits are exposed.',
                'risk' => 'medium',
                'operation' => 'write',
                'permissions' => ['finance.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'financial',
                'requires_approval' => true,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 5,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['category_id', 'expected_revision', 'is_active'],
                    'properties' => [
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'string', 'pattern' => '/^[a-f0-9]{64}$/', 'maxLength' => 64],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'preview_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['operation', 'workspace_name', 'category_name', 'category_type', 'previous_active', 'target_active', 'summary'],
                    'properties' => [
                        'operation' => ['type' => 'string', 'maxLength' => 100],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'category_name' => ['type' => 'string', 'maxLength' => 150],
                        'category_type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'previous_active' => ['type' => 'boolean'],
                        'target_active' => ['type' => 'boolean'],
                        'summary' => ['type' => 'string', 'maxLength' => 400],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['record_id', 'name', 'type', 'is_active'],
                    'properties' => [
                        'record_id' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'maxLength' => 150],
                        'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                'key' => 'finance.budget.create',
                'version' => '1.0.0',
                'title' => 'ایجاد بودجه هزینه',
                'description' => 'Create an expense budget after explicit approval. Category, currency, date range and optional branch are revalidated by CreateFinancialBudget; overlapping active budgets are rejected.',
                'risk' => 'medium',
                'operation' => 'write',
                'permissions' => ['finance.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'financial',
                'requires_approval' => true,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 5,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['name', 'category_id', 'target_amount', 'currency', 'starts_on', 'ends_on'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'category_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_amount' => ['type' => 'string', 'pattern' => '/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/'],
                        'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                        'starts_on' => ['type' => 'string', 'format' => 'date'],
                        'ends_on' => ['type' => 'string', 'format' => 'date'],
                        'branch_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                'preview_schema' => $this->financialBudgetPreviewSchema(),
                'output_schema' => $this->financialBudgetOutputSchema(),
            ],
            [
                'key' => 'finance.budget.status.set',
                'version' => '1.0.0',
                'title' => 'تغییر وضعیت بودجه',
                'description' => 'Activate or deactivate an authorized financial budget after explicit approval. The domain service rejects activation when an overlapping active budget exists for the same category, currency and branch.',
                'risk' => 'medium',
                'operation' => 'write',
                'permissions' => ['finance.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'financial',
                'requires_approval' => true,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 5,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['budget_id', 'is_active'],
                    'properties' => [
                        'budget_id' => ['type' => 'integer', 'minimum' => 1],
                        'is_active' => ['type' => 'boolean'],
                    ],
                ],
                'preview_schema' => $this->financialBudgetStatusPreviewSchema(),
                'output_schema' => $this->financialBudgetOutputSchema(),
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
                'description' => 'Read a permission-scoped Store, Restaurant, Gaming or Hospitality dashboard report for the active workspace. Returns bounded KPI cards, a daily trend, safe aggregate top-item/category breakdowns and channel details where supported. Financial totals are returned only when the domain service confirms finance.view; follow financial_note to interpret each total. No customer/guest/player identities, order rows, payment records or internal IDs are returned.',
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
                        'financial_note',
                        'trend',
                        'breakdown_title',
                        'breakdown',
                        'details_title',
                        'details',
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
                        'financial_note' => ['type' => 'string', 'maxLength' => 220],
                        'breakdown_title' => ['type' => 'string', 'maxLength' => 180],
                        'breakdown' => [
                            'type' => 'array',
                            'maxItems' => 8,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['name', 'quantity'],
                                'properties' => [
                                    'name' => ['type' => 'string', 'maxLength' => 150],
                                    'quantity' => ['type' => 'string', 'maxLength' => 40],
                                ],
                            ],
                        ],
                        'details_title' => ['type' => 'string', 'maxLength' => 180],
                        'details' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['name', 'quantity'],
                                'properties' => [
                                    'name' => ['type' => 'string', 'maxLength' => 150],
                                    'quantity' => ['type' => 'string', 'maxLength' => 40],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.dashboard.summary.read',
                'version' => '1.0.0',
                'description' => 'Read a branch-scoped project portfolio dashboard with project status distribution, overdue/ending-soon counts, contract and progress-report status summaries, and recent project metadata. Requires projects.view. Optional budget, posted income, expense and profit aggregates are included per currency only when finance.view is separately authorized and use the same branch scope. Client/contractor identities, contract terms, payment details, valuation details, journal data and internal IDs are never included.',
                'operation' => 'read',
                'permissions' => ['projects.view'],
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
                    'required' => [
                        'workspace_name', 'currency', 'scope_note', 'can_view_finance',
                        'metrics', 'status_counts', 'contract_status_counts',
                        'progress_report_status_counts', 'recent_projects', 'recent_projects_truncated',
                        'financial_summary_by_currency', 'financial_summary_truncated',
                    ],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'currency' => ['type' => 'string', 'maxLength' => 3],
                        'scope_note' => ['type' => 'string', 'maxLength' => 220],
                        'can_view_finance' => ['type' => 'boolean'],
                        'metrics' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => [
                                'total_projects', 'overdue_projects', 'ending_soon_projects',
                                'total_contracts', 'total_progress_reports',
                            ],
                            'properties' => [
                                'total_projects' => ['type' => 'integer', 'minimum' => 0],
                                'overdue_projects' => ['type' => 'integer', 'minimum' => 0],
                                'ending_soon_projects' => ['type' => 'integer', 'minimum' => 0],
                                'total_contracts' => ['type' => 'integer', 'minimum' => 0],
                                'total_progress_reports' => ['type' => 'integer', 'minimum' => 0],
                            ],
                        ],
                        'status_counts' => [
                            'type' => 'array',
                            'maxItems' => 12,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['status', 'total'],
                                'properties' => [
                                    'status' => ['type' => 'string', 'maxLength' => 20],
                                    'total' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'contract_status_counts' => [
                            'type' => 'array',
                            'maxItems' => 12,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['status', 'total'],
                                'properties' => [
                                    'status' => ['type' => 'string', 'maxLength' => 20],
                                    'total' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'progress_report_status_counts' => [
                            'type' => 'array',
                            'maxItems' => 8,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['status', 'total'],
                                'properties' => [
                                    'status' => ['type' => 'string', 'maxLength' => 20],
                                    'total' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'recent_projects' => [
                            'type' => 'array',
                            'maxItems' => 5,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['code', 'title', 'status', 'starts_on', 'ends_on'],
                                'properties' => [
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'title' => ['type' => 'string', 'maxLength' => 180],
                                    'status' => ['type' => 'string', 'maxLength' => 20],
                                    'starts_on' => ['type' => 'string', 'maxLength' => 10],
                                    'ends_on' => ['type' => 'string', 'maxLength' => 10],
                                ],
                            ],
                        ],
                        'recent_projects_truncated' => ['type' => 'boolean'],
                        'financial_summary_by_currency' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['currency', 'project_count', 'budget_total', 'income_total', 'expense_total', 'profit_total'],
                                'properties' => [
                                    'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                                    'project_count' => ['type' => 'integer', 'minimum' => 0],
                                    'budget_total' => ['type' => 'string', 'maxLength' => 40],
                                    'income_total' => ['type' => 'string', 'maxLength' => 40],
                                    'expense_total' => ['type' => 'string', 'maxLength' => 40],
                                    'profit_total' => ['type' => 'string', 'maxLength' => 40],
                                ],
                            ],
                        ],
                        'financial_summary_truncated' => ['type' => 'boolean'],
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
                'description' => 'Read one authorized project overview after resolving its exact project_id from projects.list.read. ProjectAccountingService rechecks Workspace membership, project visibility and branch scope. Returns project schedule, physical progress and bounded WBS stage status only; financial values, partner contacts, documents and payment details are excluded.',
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
                'key' => 'projects.progress.report.details.read',
                'version' => '1.0.0',
                'description' => 'Read one authorized project progress report and its bounded stage-level progress items. Financial progress appears only when the actor has finance.view; submitter and approver identities are never returned.',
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
                    'required' => ['project_id', 'report_id'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'report_id' => ['type' => 'integer', 'minimum' => 1],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'project_title', 'report', 'item_total', 'items_truncated', 'items'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'project_title' => ['type' => 'string', 'maxLength' => 180],
                        'report' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['report_number', 'period_start', 'period_end', 'status', 'summary', 'physical_progress_percent'],
                            'properties' => [
                                'report_number' => ['type' => 'string', 'maxLength' => 64],
                                'period_start' => ['type' => 'string', 'maxLength' => 10],
                                'period_end' => ['type' => 'string', 'maxLength' => 10],
                                'status' => ['type' => 'string', 'maxLength' => 24],
                                'summary' => ['type' => 'string', 'maxLength' => 1200],
                                'physical_progress_percent' => ['type' => 'string', 'maxLength' => 40],
                                'financial_progress_percent' => ['type' => 'string', 'maxLength' => 40],
                                'correction_of_report_number' => ['type' => 'string', 'maxLength' => 64],
                                'submitted_at' => ['type' => 'string', 'maxLength' => 40],
                                'approved_at' => ['type' => 'string', 'maxLength' => 40],
                                'rejected_at' => ['type' => 'string', 'maxLength' => 40],
                                'rejection_reason' => ['type' => 'string', 'maxLength' => 1000],
                            ],
                        ],
                        'item_total' => ['type' => 'integer', 'minimum' => 0],
                        'items_truncated' => ['type' => 'boolean'],
                        'items' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['stage_code', 'stage_title', 'physical_progress_percent', 'notes'],
                                'properties' => [
                                    'stage_code' => ['type' => 'string', 'maxLength' => 64],
                                    'stage_title' => ['type' => 'string', 'maxLength' => 180],
                                    'physical_progress_percent' => ['type' => 'string', 'maxLength' => 40],
                                    'financial_progress_percent' => ['type' => 'string', 'maxLength' => 40],
                                    'notes' => ['type' => 'string', 'maxLength' => 500],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.daily.logs.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded list of project daily work logs. The result excludes creator identities, internal IDs, hashes, idempotency keys and other persistence metadata.',
                'operation' => 'read',
                'permissions' => ['projects.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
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
                    'required' => ['workspace_name', 'project_title', 'total', 'truncated', 'logs'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'project_title' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'logs' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['log_date', 'work_description', 'issues', 'weather'],
                                'properties' => [
                                    'log_date' => ['type' => 'string', 'maxLength' => 10],
                                    'work_description' => ['type' => 'string', 'maxLength' => 1200],
                                    'issues' => ['type' => 'string', 'maxLength' => 800],
                                    'weather' => ['type' => 'string', 'maxLength' => 120],
                                    'workforce_count' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.progress.reports.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded list of project progress reports and their lifecycle status. Financial progress is included only when the actor has finance.view; submitter and approver identities are always excluded.',
                'operation' => 'read',
                'permissions' => ['projects.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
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
                    'required' => ['workspace_name', 'project_title', 'total', 'truncated', 'reports'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'project_title' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'reports' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['report_id', 'report_number', 'period_start', 'period_end', 'status', 'summary', 'physical_progress_percent'],
                                'properties' => [
                                    'report_id' => ['type' => 'integer', 'minimum' => 1],
                                    'report_number' => ['type' => 'string', 'maxLength' => 64],
                                    'period_start' => ['type' => 'string', 'maxLength' => 10],
                                    'period_end' => ['type' => 'string', 'maxLength' => 10],
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'summary' => ['type' => 'string', 'maxLength' => 1200],
                                    'physical_progress_percent' => ['type' => 'string', 'maxLength' => 40],
                                    'financial_progress_percent' => ['type' => 'string', 'maxLength' => 40],
                                    'correction_of_report_number' => ['type' => 'string', 'maxLength' => 64],
                                    'submitted_at' => ['type' => 'string', 'maxLength' => 40],
                                    'approved_at' => ['type' => 'string', 'maxLength' => 40],
                                    'rejected_at' => ['type' => 'string', 'maxLength' => 40],
                                    'rejection_reason' => ['type' => 'string', 'maxLength' => 1000],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.contracts.read',
                'version' => '1.0.0',
                'description' => 'Read contract identifiers and a bounded summary of the latest contract revision for an authorized project. Requires both projects.view and finance.view. Legal terms, guarantee documents, partner contact details and signatures are excluded.',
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
                    'required' => ['project_id'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'project_title', 'total', 'truncated', 'contracts'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'project_title' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'contracts' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['contract_id', 'contract_number', 'contract_type', 'status'],
                                'properties' => [
                                    'contract_id' => ['type' => 'integer', 'minimum' => 1],
                                    'contract_number' => ['type' => 'string', 'maxLength' => 80],
                                    'contract_type' => ['type' => 'string', 'maxLength' => 24],
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'latest_revision' => [
                                        'type' => 'object',
                                        'additionalProperties' => false,
                                        'required' => ['revision_number', 'status', 'contract_amount', 'currency', 'advance_percent', 'retention_percent', 'starts_on', 'ends_on'],
                                        'properties' => [
                                            'revision_number' => ['type' => 'integer', 'minimum' => 1],
                                            'status' => ['type' => 'string', 'maxLength' => 24],
                                            'contract_amount' => ['type' => 'string', 'maxLength' => 64],
                                            'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                                            'advance_percent' => ['type' => 'string', 'maxLength' => 40],
                                            'retention_percent' => ['type' => 'string', 'maxLength' => 40],
                                            'starts_on' => ['type' => 'string', 'maxLength' => 10],
                                            'ends_on' => ['type' => 'string', 'maxLength' => 10],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.valuations.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded list of project valuations, including draft/approval/settlement status and aggregate amounts. Requires both projects.view and finance.view. Payment account names, journal IDs and payment notes are excluded.',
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
                    'required' => ['project_id'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'project_title', 'total', 'truncated', 'valuations'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'project_title' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'valuations' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['valuation_id', 'contract_id', 'valuation_number', 'valuation_type', 'period_start', 'period_end', 'status', 'gross_amount', 'net_amount', 'received_amount'],
                                'properties' => [
                                    'valuation_id' => ['type' => 'integer', 'minimum' => 1],
                                    'contract_id' => ['type' => 'integer', 'minimum' => 1],
                                    'valuation_number' => ['type' => 'string', 'maxLength' => 64],
                                    'valuation_type' => ['type' => 'string', 'maxLength' => 24],
                                    'period_start' => ['type' => 'string', 'maxLength' => 10],
                                    'period_end' => ['type' => 'string', 'maxLength' => 10],
                                    'due_on' => ['type' => 'string', 'maxLength' => 10],
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'gross_amount' => ['type' => 'string', 'maxLength' => 64],
                                    'net_amount' => ['type' => 'string', 'maxLength' => 64],
                                    'received_amount' => ['type' => 'string', 'maxLength' => 64],
                                    'retention_amount' => ['type' => 'string', 'maxLength' => 64],
                                    'remaining_payable_amount' => ['type' => 'string', 'maxLength' => 64],
                                    'has_active_correction' => ['type' => 'boolean'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.documents.read',
                'version' => '1.0.0',
                'description' => 'Read only project document metadata. This tool never returns document bytes, storage paths, disk names, hashes, signed URLs or other file access material.',
                'operation' => 'read',
                'permissions' => ['projects.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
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
                    'required' => ['workspace_name', 'project_title', 'total', 'truncated', 'documents'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'project_title' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'documents' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['document_id', 'name', 'mime_type', 'size_bytes', 'created_at'],
                                'properties' => [
                                    'document_id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 255],
                                    'mime_type' => ['type' => 'string', 'maxLength' => 120],
                                    'size_bytes' => ['type' => 'integer', 'minimum' => 1],
                                    'created_at' => ['type' => 'string', 'maxLength' => 40],
                                    'progress_report_id' => ['type' => 'integer', 'minimum' => 1],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.wbs.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded project WBS revision history and the current working stage schedule. Budgets, internal record IDs and approver identities are excluded.',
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
                    'required' => ['workspace_name', 'project_title', 'revision_total', 'revisions_truncated', 'revisions', 'stage_total', 'stages_truncated', 'stages'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'project_title' => ['type' => 'string', 'maxLength' => 180],
                        'revision_total' => ['type' => 'integer', 'minimum' => 0],
                        'revisions_truncated' => ['type' => 'boolean'],
                        'revisions' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['revision_number', 'status', 'change_reason', 'created_at'],
                                'properties' => [
                                    'revision_number' => ['type' => 'integer', 'minimum' => 1],
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'change_reason' => ['type' => 'string', 'maxLength' => 2000],
                                    'created_at' => ['type' => 'string', 'maxLength' => 40],
                                    'approved_at' => ['type' => 'string', 'maxLength' => 40],
                                ],
                            ],
                        ],
                        'stage_total' => ['type' => 'integer', 'minimum' => 0],
                        'stages_truncated' => ['type' => 'boolean'],
                        'stages' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['code', 'title', 'status', 'weight_percent'],
                                'properties' => [
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'title' => ['type' => 'string', 'maxLength' => 180],
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'weight_percent' => ['type' => 'string', 'maxLength' => 40],
                                    'parent_stage_code' => ['type' => 'string', 'maxLength' => 64],
                                    'planned_start_on' => ['type' => 'string', 'maxLength' => 10],
                                    'planned_finish_on' => ['type' => 'string', 'maxLength' => 10],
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
                    'required' => ['operation', 'summary', 'workspace_name', 'project'],
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['projects.project.create']],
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
                'key' => 'manufacturing.reference_data.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded, privacy-safe directory of active manufacturing products, warehouses, work centers, work stations and BOMs visible in the current Workspace and accessible branches. Selector values are model-only inputs for registered manufacturing tools and must never be shown to the user.',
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
                    'required' => [
                        'workspace_name',
                        'products_total', 'products_truncated', 'products',
                        'warehouses_total', 'warehouses_truncated', 'warehouses',
                        'work_centers_total', 'work_centers_truncated', 'work_centers',
                        'work_stations_total', 'work_stations_truncated', 'work_stations',
                        'boms_total', 'boms_truncated', 'boms',
                    ],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'products_total' => ['type' => 'integer', 'minimum' => 0],
                        'products_truncated' => ['type' => 'boolean'],
                        'products' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['selector_id', 'sku', 'name', 'unit', 'unit_id'],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'sku' => ['type' => 'string', 'maxLength' => 100],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                    'unit' => ['type' => 'string', 'maxLength' => 40],
                                    'unit_id' => ['type' => 'integer', 'minimum' => 1],
                                ],
                            ],
                        ],
                        'warehouses_total' => ['type' => 'integer', 'minimum' => 0],
                        'warehouses_truncated' => ['type' => 'boolean'],
                        'warehouses' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['selector_id', 'code', 'name'],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                ],
                            ],
                        ],
                        'work_centers_total' => ['type' => 'integer', 'minimum' => 0],
                        'work_centers_truncated' => ['type' => 'boolean'],
                        'work_centers' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['selector_id', 'code', 'name', 'minutes_per_shift', 'shifts_per_day'],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'name' => ['type' => 'string', 'maxLength' => 160],
                                    'minutes_per_shift' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1440],
                                    'shifts_per_day' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 4],
                                ],
                            ],
                        ],
                        'work_stations_total' => ['type' => 'integer', 'minimum' => 0],
                        'work_stations_truncated' => ['type' => 'boolean'],
                        'work_stations' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['selector_id', 'work_center_id', 'code', 'name'],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'work_center_id' => ['type' => 'integer', 'minimum' => 1],
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'name' => ['type' => 'string', 'maxLength' => 160],
                                ],
                            ],
                        ],
                        'boms_total' => ['type' => 'integer', 'minimum' => 0],
                        'boms_truncated' => ['type' => 'boolean'],
                        'boms' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => [
                                    'selector_id', 'product_selector_id', 'product_name', 'sku',
                                    'version', 'status', 'output_quantity', 'yield_percent', 'allowed_scrap_percent',
                                ],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'product_selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'product_name' => ['type' => 'string', 'maxLength' => 180],
                                    'sku' => ['type' => 'string', 'maxLength' => 100],
                                    'version' => ['type' => 'integer', 'minimum' => 1],
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'output_quantity' => ['type' => 'string', 'maxLength' => 40],
                                    'yield_percent' => ['type' => 'string', 'maxLength' => 40],
                                    'allowed_scrap_percent' => ['type' => 'string', 'maxLength' => 40],
                                    'valid_from' => ['type' => 'string', 'maxLength' => 10],
                                    'valid_until' => ['type' => 'string', 'maxLength' => 10],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'manufacturing.dashboard.summary.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded aggregate manufacturing schedule and work-center capacity summary for the active Workspace and authorized branches. It returns counts, workload and capacity totals only. Conversion-cost amounts are included only when the domain service confirms finance.view. It never returns production-order rows, employee identities, time logs, BOM component details, account identifiers or ledger rows.',
                'operation' => 'read',
                'permissions' => ['manufacturing.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 20_000,
                'rate_limit_per_minute' => 6,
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
                    'required' => [
                        'workspace_name',
                        'as_of_date',
                        'schedule',
                        'work_centers_total',
                        'work_centers_truncated',
                        'work_centers',
                        'capacity_forecast',
                        'costing_policy',
                    ],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'as_of_date' => ['type' => 'string', 'format' => 'date'],
                        'schedule' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['active', 'overdue', 'due_soon', 'completed_late', 'completed_on_time'],
                            'properties' => [
                                'active' => ['type' => 'integer', 'minimum' => 0],
                                'overdue' => ['type' => 'integer', 'minimum' => 0],
                                'due_soon' => ['type' => 'integer', 'minimum' => 0],
                                'completed_late' => ['type' => 'integer', 'minimum' => 0],
                                'completed_on_time' => ['type' => 'integer', 'minimum' => 0],
                            ],
                        ],
                        'work_centers_total' => ['type' => 'integer', 'minimum' => 0],
                        'work_centers_truncated' => ['type' => 'boolean'],
                        'work_centers' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['name', 'planned_backlog_minutes', 'weekly_capacity_minutes', 'daily_capacity_minutes'],
                                'properties' => [
                                    'name' => ['type' => 'string', 'maxLength' => 160],
                                    'planned_backlog_minutes' => ['type' => 'string', 'maxLength' => 40],
                                    'weekly_capacity_minutes' => ['type' => 'integer', 'minimum' => 0],
                                    'daily_capacity_minutes' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'capacity_forecast' => [
                            'type' => 'array',
                            'maxItems' => 14,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => [
                                    'date', 'working_centers', 'capacity_minutes',
                                    'used_minutes', 'remaining_minutes', 'overloaded_centers',
                                ],
                                'properties' => [
                                    'date' => ['type' => 'string', 'format' => 'date'],
                                    'working_centers' => ['type' => 'integer', 'minimum' => 0],
                                    'capacity_minutes' => ['type' => 'string', 'maxLength' => 40],
                                    'used_minutes' => ['type' => 'string', 'maxLength' => 40],
                                    'remaining_minutes' => ['type' => 'string', 'maxLength' => 40],
                                    'overloaded_centers' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'costing_policy' => ['type' => 'string', 'enum' => ['unselected', 'moving_weighted_average']],
                        'conversion_cost_summary' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => [
                                'currency', 'planned_labor', 'planned_overhead', 'planned_total',
                                'actual_labor', 'actual_overhead', 'actual_operation', 'actual_total', 'variance',
                            ],
                            'properties' => [
                                'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                                'planned_labor' => ['type' => 'string', 'maxLength' => 40],
                                'planned_overhead' => ['type' => 'string', 'maxLength' => 40],
                                'planned_total' => ['type' => 'string', 'maxLength' => 40],
                                'actual_labor' => ['type' => 'string', 'maxLength' => 40],
                                'actual_overhead' => ['type' => 'string', 'maxLength' => 40],
                                'actual_operation' => ['type' => 'string', 'maxLength' => 40],
                                'actual_total' => ['type' => 'string', 'maxLength' => 40],
                                'variance' => ['type' => 'string', 'maxLength' => 40],
                            ],
                        ],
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
                                    'schedule_status' => ['type' => 'string', 'enum' => ['not_scheduled', 'late', 'early', 'on_time', 'past_due_date', 'on_track']],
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
                'description' => 'Read bounded operational details for one production order. First identify its exact order_id from manufacturing.orders.read. The service rechecks active Workspace membership, manufacturing.view and branch visibility. Employee names and time logs are included only when payroll.view and the order branch scope are authorized. Direct costs, planned/actual conversion costs and WIP amounts are included only when finance.view is authorized. Notes, employee contact data, internal IDs, account references and ledger links are never returned. Model-only material and operation selectors must never be shown.',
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
                                'schedule_status' => ['type' => 'string', 'enum' => ['not_scheduled', 'late', 'early', 'on_time', 'past_due_date', 'on_track']],
                                'planned_finish_on' => ['type' => 'string', 'maxLength' => 10],
                            ],
                        ],
                        'materials' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['selector_id', 'product_name', 'sku', 'required_quantity', 'reserved_quantity', 'consumed_quantity', 'scrap_quantity', 'remaining_required_quantity'],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'product_name' => ['type' => 'string', 'maxLength' => 180],
                                    'sku' => ['type' => 'string', 'maxLength' => 100],
                                    'reserved_quantity' => ['type' => 'string', 'maxLength' => 40],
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
                                'required' => ['selector_id', 'sequence', 'name', 'status', 'planned_minutes', 'actual_minutes', 'elapsed_seconds'],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'sequence' => ['type' => 'integer', 'minimum' => 0],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                    'status' => ['type' => 'string', 'maxLength' => 32],
                                    'planned_minutes' => ['type' => 'string', 'maxLength' => 40],
                                    'actual_minutes' => ['type' => 'string', 'maxLength' => 40],
                                    'elapsed_seconds' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'employees' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['eligible_operators_total', 'eligible_operators_truncated', 'eligible_operators', 'time_logs_total', 'time_logs_truncated', 'time_logs'],
                            'properties' => [
                                'eligible_operators_total' => ['type' => 'integer', 'minimum' => 0],
                                'eligible_operators_truncated' => ['type' => 'boolean'],
                                'eligible_operators' => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'string', 'maxLength' => 180]],
                                'time_logs_total' => ['type' => 'integer', 'minimum' => 0],
                                'time_logs_truncated' => ['type' => 'boolean'],
                                'time_logs' => [
                                    'type' => 'array', 'maxItems' => 100,
                                    'items' => [
                                        'type' => 'object', 'additionalProperties' => false,
                                        'required' => ['employee_name', 'operation_name', 'started_at', 'ended_at', 'minutes'],
                                        'properties' => [
                                            'employee_name' => ['type' => 'string', 'maxLength' => 180],
                                            'operation_name' => ['type' => 'string', 'maxLength' => 180],
                                            'started_at' => ['type' => 'string', 'maxLength' => 40],
                                            'ended_at' => ['type' => 'string', 'maxLength' => 40],
                                            'minutes' => ['type' => 'string', 'maxLength' => 40],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'financial' => [
                            'type' => 'object', 'additionalProperties' => false,
                            'required' => [
                                'currency', 'direct_cost_total', 'direct_cost_by_type', 'planned_labor_cost',
                                'planned_overhead_cost', 'planned_conversion_cost', 'actual_conversion_cost',
                                'conversion_cost_variance', 'wip_debit_total', 'wip_credit_total', 'wip_balance',
                                'cost_entries_total', 'cost_entries_truncated', 'cost_entries',
                                'wip_entries_total', 'wip_entries_truncated', 'wip_entries',
                            ],
                            'properties' => [
                                'currency' => ['type' => 'string', 'maxLength' => 3],
                                'direct_cost_total' => ['type' => 'string', 'maxLength' => 40],
                                'direct_cost_by_type' => [
                                    'type' => 'array', 'maxItems' => 10,
                                    'items' => [
                                        'type' => 'object', 'additionalProperties' => false,
                                        'required' => ['cost_type', 'amount'],
                                        'properties' => [
                                            'cost_type' => ['type' => 'string', 'maxLength' => 24],
                                            'amount' => ['type' => 'string', 'maxLength' => 40],
                                        ],
                                    ],
                                ],
                                'planned_labor_cost' => ['type' => 'string', 'maxLength' => 40],
                                'planned_overhead_cost' => ['type' => 'string', 'maxLength' => 40],
                                'planned_conversion_cost' => ['type' => 'string', 'maxLength' => 40],
                                'actual_conversion_cost' => ['type' => 'string', 'maxLength' => 40],
                                'conversion_cost_variance' => ['type' => 'string', 'maxLength' => 40],
                                'wip_debit_total' => ['type' => 'string', 'maxLength' => 40],
                                'wip_credit_total' => ['type' => 'string', 'maxLength' => 40],
                                'wip_balance' => ['type' => 'string', 'maxLength' => 40],
                                'cost_entries_total' => ['type' => 'integer', 'minimum' => 0],
                                'cost_entries_truncated' => ['type' => 'boolean'],
                                'cost_entries' => [
                                    'type' => 'array', 'maxItems' => 100,
                                    'items' => [
                                        'type' => 'object', 'additionalProperties' => false,
                                        'required' => ['cost_type', 'amount', 'currency'],
                                        'properties' => [
                                            'cost_type' => ['type' => 'string', 'maxLength' => 24],
                                            'amount' => ['type' => 'string', 'maxLength' => 40],
                                            'currency' => ['type' => 'string', 'maxLength' => 3],
                                        ],
                                    ],
                                ],
                                'wip_entries_total' => ['type' => 'integer', 'minimum' => 0],
                                'wip_entries_truncated' => ['type' => 'boolean'],
                                'wip_entries' => [
                                    'type' => 'array', 'maxItems' => 100,
                                    'items' => [
                                        'type' => 'object', 'additionalProperties' => false,
                                        'required' => [
                                            'entry_type', 'quantity', 'unit_cost', 'amount', 'currency', 'occurred_at',
                                            'reversed_quantity', 'reversed_amount',
                                            'remaining_reversible_quantity', 'remaining_reversible_amount',
                                        ],
                                        'properties' => [
                                            'entry_type' => ['type' => 'string', 'maxLength' => 24],
                                            'quantity' => ['type' => 'string', 'maxLength' => 40],
                                            'unit_cost' => ['type' => 'string', 'maxLength' => 40],
                                            'amount' => ['type' => 'string', 'maxLength' => 40],
                                            'currency' => ['type' => 'string', 'maxLength' => 3],
                                            'occurred_at' => ['type' => 'string', 'maxLength' => 40],
                                            'reversed_quantity' => ['type' => 'string', 'maxLength' => 40],
                                            'reversed_amount' => ['type' => 'string', 'maxLength' => 40],
                                            'remaining_reversible_quantity' => ['type' => 'string', 'maxLength' => 40],
                                            'remaining_reversible_amount' => ['type' => 'string', 'maxLength' => 40],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'workspace.payroll.time.entries.summary.read',
                'version' => '1.0.0',
                'description' => 'Read a privacy-preserving aggregate of recent payroll time entries. The existing PayrollTimeEntryService enforces payroll.view and branch scope. Output contains only counts and total minutes by entry type/status; employee names, codes, IDs, notes and individual time-entry rows are never returned.',
                'operation' => 'read',
                'permissions' => ['payroll.view'],
                'scope' => 'workspace',
                'sensitivity' => 'payroll_operational',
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
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'sampled_entries', 'truncated', 'by_type', 'by_status', 'draft_periods_available'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'sampled_entries' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 250],
                        'truncated' => ['type' => 'boolean'],
                        'by_type' => [
                            'type' => 'array',
                            'maxItems' => 10,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['type', 'count', 'total_minutes'],
                                'properties' => [
                                    'type' => ['type' => 'string', 'maxLength' => 24],
                                    'count' => ['type' => 'integer', 'minimum' => 0],
                                    'total_minutes' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'by_status' => [
                            'type' => 'array',
                            'maxItems' => 10,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['status', 'count'],
                                'properties' => [
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'count' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'draft_periods_available' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 12],
                    ],
                ],
            ],
            [
                'key' => 'finance.cheques.summary.read',
                'version' => '1.0.0',
                'description' => 'Read a privacy-preserving aggregate of cheque records in the authorized Workspace/branch scope. ChequeManagementService enforces cheques.view and branch/payroll-cheque visibility. Output includes counts by direction/status and sampled due-date buckets only; cheque numbers, bank/party names, account IDs, amounts, references and notes are excluded.',
                'operation' => 'read',
                'permissions' => ['cheques.view'],
                'scope' => 'workspace',
                'sensitivity' => 'financial_operational',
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
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'total_records', 'sampled_records', 'truncated', 'by_direction', 'by_status', 'due_buckets'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'total_records' => ['type' => 'integer', 'minimum' => 0],
                        'sampled_records' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 25],
                        'truncated' => ['type' => 'boolean'],
                        'by_direction' => [
                            'type' => 'array',
                            'maxItems' => 5,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['direction', 'count'],
                                'properties' => [
                                    'direction' => ['type' => 'string', 'maxLength' => 24],
                                    'count' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'by_status' => [
                            'type' => 'array',
                            'maxItems' => 12,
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
                        'due_buckets' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['past_due_date', 'due_within_7_days', 'later'],
                            'properties' => [
                                'past_due_date' => ['type' => 'integer', 'minimum' => 0],
                                'due_within_7_days' => ['type' => 'integer', 'minimum' => 0],
                                'later' => ['type' => 'integer', 'minimum' => 0],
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
                'key' => 'store.dashboard.summary.read',
                'version' => '1.0.0',
                'description' => 'Read the Store operational dashboard summary using the same scoped data service as the business dashboard. Returns catalog, visible warehouse/stock, sales/purchase and movement counts plus a small sanitized recent-activity list. Does not expose party names, order amounts, payments or internal IDs.',
                'operation' => 'read',
                'permissions' => ['store.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 10,
                'idempotency' => 'not_required',
                'input_schema' => ['type' => 'object', 'additionalProperties' => false, 'required' => [], 'properties' => []],
                'output_schema' => $this->operationsDashboardSummaryOutputSchema(),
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
                'key' => 'store.variants.read',
                'version' => '1.0.0',
                'description' => 'Read the variants belonging to one product in the active Store workspace. Returns bounded variant names, SKU/barcode, safe attribute values, status and revision only. Does not expose stock movements, price lists, customer data or financial amounts.',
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
                    'required' => ['product_id'],
                    'properties' => [
                        'product_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'parent_product', 'variants'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'parent_product' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['name', 'sku'],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 180],
                                'sku' => ['type' => 'string', 'maxLength' => 80],
                            ],
                        ],
                        'variants' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'name', 'sku', 'barcode', 'attributes', 'status', 'revision'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                    'sku' => ['type' => 'string', 'maxLength' => 80],
                                    'barcode' => ['type' => 'string', 'maxLength' => 100],
                                    'attributes' => [
                                        'type' => 'object',
                                        'maxProperties' => 20,
                                        'additionalProperties' => ['type' => 'string', 'maxLength' => 100],
                                    ],
                                    'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                                    'revision' => ['type' => 'integer', 'minimum' => 1],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'store.variant.create',
                'version' => '1.0.0',
                'title' => 'ایجاد تنوع کالا',
                'description' => 'Create a child variant under an active parent product in the active Store workspace. Read store.variants.read first to resolve the parent; the server generates the SKU. Requires explicit approval.',
                'risk' => 'medium',
                'operation' => 'write',
                'permissions' => ['operations.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'inventory',
                'requires_approval' => true,
                'timeout_ms' => 12_000,
                'rate_limit_per_minute' => 6,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['parent_product_id', 'name'],
                    'properties' => [
                        'parent_product_id' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'barcode' => ['type' => 'string', 'maxLength' => 100],
                        'attributes' => ['type' => 'object', 'additionalProperties' => true],
                    ],
                ],
                'preview_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['summary', 'workspace_name', 'parent_product', 'variant'],
                    'properties' => [
                        'summary' => ['type' => 'string', 'maxLength' => 300],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'parent_product' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['name', 'sku'],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 180],
                                'sku' => ['type' => 'string', 'maxLength' => 80],
                            ],
                        ],
                        'variant' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['name', 'sku', 'barcode', 'attributes', 'status'],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 120],
                                'sku' => ['type' => 'string', 'maxLength' => 80],
                                'barcode' => ['type' => 'string', 'maxLength' => 100],
                                'attributes' => ['type' => 'object', 'additionalProperties' => true],
                                'status' => ['type' => 'string', 'enum' => ['active']],
                            ],
                        ],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['variant_id', 'parent_product_id', 'name', 'sku', 'barcode', 'attributes', 'status', 'revision'],
                    'properties' => [
                        'variant_id' => ['type' => 'integer', 'minimum' => 1],
                        'parent_product_id' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'maxLength' => 180],
                        'sku' => ['type' => 'string', 'maxLength' => 80],
                        'barcode' => ['type' => 'string', 'maxLength' => 100],
                        'attributes' => ['type' => 'object', 'additionalProperties' => true],
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'revision' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
            [
                'key' => 'store.variant.update',
                'version' => '1.0.0',
                'title' => 'ویرایش مشخصات تنوع کالا',
                'description' => 'Update a child variant label, barcode and attributes. Read store.variants.read first and supply its current revision. SKU is immutable; the domain service rejects label changes after operational history exists. Requires explicit approval.',
                'risk' => 'medium',
                'operation' => 'write',
                'permissions' => ['operations.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'inventory',
                'requires_approval' => true,
                'timeout_ms' => 12_000,
                'rate_limit_per_minute' => 6,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['variant_id', 'expected_revision', 'name', 'barcode', 'attributes'],
                    'properties' => [
                        'variant_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'barcode' => ['type' => 'string', 'maxLength' => 100],
                        'attributes' => ['type' => 'object', 'additionalProperties' => true],
                    ],
                ],
                'preview_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['summary', 'workspace_name', 'parent_product', 'variant_id', 'expected_revision', 'before', 'after'],
                    'properties' => [
                        'summary' => ['type' => 'string', 'maxLength' => 400],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'parent_product' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['name', 'sku'],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 180],
                                'sku' => ['type' => 'string', 'maxLength' => 80],
                            ],
                        ],
                        'variant_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'before' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['name', 'barcode', 'attributes'],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 180],
                                'barcode' => ['type' => 'string', 'maxLength' => 100],
                                'attributes' => ['type' => 'object', 'additionalProperties' => true],
                            ],
                        ],
                        'after' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['name', 'barcode', 'attributes'],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 180],
                                'barcode' => ['type' => 'string', 'maxLength' => 100],
                                'attributes' => ['type' => 'object', 'additionalProperties' => true],
                            ],
                        ],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['variant_id', 'parent_product_id', 'name', 'sku', 'barcode', 'attributes', 'status', 'revision'],
                    'properties' => [
                        'variant_id' => ['type' => 'integer', 'minimum' => 1],
                        'parent_product_id' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'maxLength' => 180],
                        'sku' => ['type' => 'string', 'maxLength' => 80],
                        'barcode' => ['type' => 'string', 'maxLength' => 100],
                        'attributes' => ['type' => 'object', 'additionalProperties' => true],
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'revision' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
            [
                'key' => 'store.variant.status.set',
                'version' => '1.0.0',
                'title' => 'تغییر وضعیت تنوع کالا',
                'description' => 'Set a child variant active or inactive. Read store.variants.read first and supply its current revision. This is reversible and does not delete product or inventory history; requires explicit approval.',
                'risk' => 'medium',
                'operation' => 'write',
                'permissions' => ['operations.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'inventory',
                'requires_approval' => true,
                'timeout_ms' => 12_000,
                'rate_limit_per_minute' => 6,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['variant_id', 'expected_revision', 'status'],
                    'properties' => [
                        'variant_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                    ],
                ],
                'preview_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['summary', 'workspace_name', 'parent_product', 'variant_id', 'name', 'sku', 'from_status', 'to_status', 'expected_revision'],
                    'properties' => [
                        'summary' => ['type' => 'string', 'maxLength' => 300],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'parent_product' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['name', 'sku'],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 180],
                                'sku' => ['type' => 'string', 'maxLength' => 80],
                            ],
                        ],
                        'variant_id' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'maxLength' => 180],
                        'sku' => ['type' => 'string', 'maxLength' => 80],
                        'from_status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'to_status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['variant_id', 'parent_product_id', 'name', 'sku', 'barcode', 'attributes', 'status', 'revision'],
                    'properties' => [
                        'variant_id' => ['type' => 'integer', 'minimum' => 1],
                        'parent_product_id' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'maxLength' => 180],
                        'sku' => ['type' => 'string', 'maxLength' => 80],
                        'barcode' => ['type' => 'string', 'maxLength' => 100],
                        'attributes' => ['type' => 'object', 'additionalProperties' => true],
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'revision' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
            [
                'key' => 'store.reference_data.read',
                'version' => '1.0.0',
                'description' => 'Read the active branches, authorized warehouses, active product categories and measurement units for the current Store workspace. The response is bounded and excludes customer, order, stock, price and financial records.',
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
                    'properties' => [],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'branches', 'warehouses', 'categories', 'units'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'branches' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'name'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                ],
                            ],
                        ],
                        'warehouses' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'name', 'code', 'branch_name'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                    'code' => ['type' => 'string', 'maxLength' => 80],
                                    'branch_name' => ['type' => 'string', 'maxLength' => 180],
                                ],
                            ],
                        ],
                        'categories' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'name'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                ],
                            ],
                        ],
                        'units' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'code', 'name', 'category', 'dimension', 'symbol', 'ucum_code'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'name' => ['type' => 'string', 'maxLength' => 120],
                                    'category' => ['type' => 'string', 'maxLength' => 32],
                                    'dimension' => ['type' => 'string', 'maxLength' => 32],
                                    'symbol' => ['type' => 'string', 'maxLength' => 24],
                                    'ucum_code' => ['type' => 'string', 'maxLength' => 32],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'store.orders.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded list of sales or purchase order numbers, statuses, dates, warehouses and line counts in the active Store workspace. Never returns customer/supplier identity, line prices, totals, payment details or financial account data.',
                'operation' => 'read',
                'permissions' => ['operations.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 12_000,
                'rate_limit_per_minute' => 8,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['kind'],
                    'properties' => [
                        'kind' => ['type' => 'string', 'enum' => ['sales', 'purchases']],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'kind', 'total', 'truncated', 'orders'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'kind' => ['type' => 'string', 'enum' => ['sales', 'purchases']],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'orders' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['number', 'status', 'created_at', 'posted_at', 'warehouse_name', 'branch_name', 'item_count'],
                                'properties' => [
                                    'number' => ['type' => 'string', 'maxLength' => 80],
                                    'status' => ['type' => 'string', 'maxLength' => 32],
                                    'created_at' => ['type' => 'string', 'maxLength' => 40],
                                    'posted_at' => ['type' => 'string', 'maxLength' => 40],
                                    'warehouse_name' => ['type' => 'string', 'maxLength' => 180],
                                    'branch_name' => ['type' => 'string', 'maxLength' => 180],
                                    'item_count' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'store.order.items.read',
                'version' => '1.0.0',
                'description' => 'Read the bounded product lines for one exact authorized Store sales or purchase order. Returns product name, SKU, unit, ordered quantity and returned quantity. Excludes party identity/contact, prices, totals, payments and financial account data.',
                'operation' => 'read',
                'permissions' => ['operations.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 12_000,
                'rate_limit_per_minute' => 8,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['kind', 'order_number'],
                    'properties' => [
                        'kind' => ['type' => 'string', 'enum' => ['sales', 'purchases']],
                        'order_number' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'kind', 'order_number', 'status', 'created_at', 'posted_at', 'warehouse_name', 'branch_name', 'total_items', 'truncated', 'items'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'kind' => ['type' => 'string', 'enum' => ['sales', 'purchases']],
                        'order_number' => ['type' => 'string', 'maxLength' => 64],
                        'status' => ['type' => 'string', 'maxLength' => 32],
                        'created_at' => ['type' => 'string', 'maxLength' => 40],
                        'posted_at' => ['type' => 'string', 'maxLength' => 40],
                        'warehouse_name' => ['type' => 'string', 'maxLength' => 180],
                        'branch_name' => ['type' => 'string', 'maxLength' => 180],
                        'total_items' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'items' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['product_name', 'sku', 'unit', 'quantity', 'returned_quantity'],
                                'properties' => [
                                    'product_name' => ['type' => 'string', 'maxLength' => 180],
                                    'sku' => ['type' => 'string', 'maxLength' => 80],
                                    'unit' => ['type' => 'string', 'maxLength' => 32],
                                    'quantity' => ['type' => 'string', 'maxLength' => 40],
                                    'returned_quantity' => ['type' => 'string', 'maxLength' => 40],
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
                'key' => 'operations.dashboard.summary.read',
                'version' => '1.0.0',
                'description' => 'Read the shared Operations dashboard summary using the existing workspace/branch-scoped service. Returns aggregate catalog, warehouse/stock, sales/purchase and movement counts plus sanitized order/movement activity. Financial values and party/customer identities are never returned.',
                'operation' => 'read',
                'permissions' => ['operations.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 10,
                'idempotency' => 'not_required',
                'input_schema' => ['type' => 'object', 'additionalProperties' => false, 'required' => [], 'properties' => []],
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
                'description' => 'Read bounded payroll run status and period summaries using the existing payroll authorization and branch scope. Optional per-run gross, deductions, tax, insurance and net totals are returned only after a separate payroll.compensation.view check and matching branch scope; currencies remain separate. Individual employee identities and payslip line details are not returned here.',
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
                                    'financial_totals' => [
                                        'type' => 'object',
                                        'additionalProperties' => false,
                                        'required' => [
                                            'gross_total', 'deduction_total', 'tax_total',
                                            'employee_insurance_total', 'employer_insurance_total', 'net_total',
                                        ],
                                        'properties' => [
                                            'gross_total' => ['type' => 'string', 'maxLength' => 40],
                                            'deduction_total' => ['type' => 'string', 'maxLength' => 40],
                                            'tax_total' => ['type' => 'string', 'maxLength' => 40],
                                            'employee_insurance_total' => ['type' => 'string', 'maxLength' => 40],
                                            'employer_insurance_total' => ['type' => 'string', 'maxLength' => 40],
                                            'net_total' => ['type' => 'string', 'maxLength' => 40],
                                        ],
                                    ],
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
                'key' => 'workspace.branch.transfers.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded status summary of branch inventory transfers for an exact branch selected from workspace.branches.read. The domain service rechecks branch and workspace access. Return status, branch labels, timestamps and item count only; omit references, reasons, notes, internal IDs and item-level financial data.',
                'operation' => 'read',
                'permissions' => ['operations.view'],
                'allowed_roles' => ['owner', 'admin', 'manager'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 8,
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
                    'required' => ['branch_name', 'total', 'current_page', 'last_page', 'has_more', 'transfers'],
                    'properties' => [
                        'branch_name' => ['type' => 'string', 'maxLength' => 150],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'current_page' => ['type' => 'integer', 'minimum' => 1],
                        'last_page' => ['type' => 'integer', 'minimum' => 1],
                        'has_more' => ['type' => 'boolean'],
                        'transfers' => [
                            'type' => 'array',
                            'maxItems' => 15,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['status', 'source_branch', 'destination_branch', 'created_at', 'item_count'],
                                'properties' => [
                                    'status' => ['type' => 'string', 'maxLength' => 32],
                                    'source_branch' => ['type' => 'string', 'maxLength' => 150],
                                    'destination_branch' => ['type' => 'string', 'maxLength' => 150],
                                    'created_at' => ['type' => 'string', 'maxLength' => 40],
                                    'requested_at' => ['type' => 'string', 'maxLength' => 40],
                                    'shipped_at' => ['type' => 'string', 'maxLength' => 40],
                                    'received_at' => ['type' => 'string', 'maxLength' => 40],
                                    'completed_at' => ['type' => 'string', 'maxLength' => 40],
                                    'item_count' => ['type' => 'integer', 'minimum' => 0],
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
                'key' => 'operations.party.directory.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded customer/supplier directory for the active Workspace using existing profile, permission and branch restrictions. Returns only internal party selector/revision plus business name, code, type and status; phone, email, address and contact fields are excluded.',
                'operation' => 'read',
                'permissions' => ['workspace.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_party_directory',
                'requires_approval' => false,
                'timeout_ms' => 12_000,
                'rate_limit_per_minute' => 10,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [
                        'search' => ['type' => 'string', 'maxLength' => 100],
                        'party_kind' => ['type' => 'string', 'enum' => ['all', 'customer', 'supplier']],
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'party_kind', 'status', 'page', 'last_page', 'per_page', 'total', 'truncated', 'parties'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'party_kind' => ['type' => 'string', 'enum' => ['all', 'customer', 'supplier']],
                        'status' => ['type' => 'string', 'enum' => ['all', 'active', 'inactive']],
                        'page' => ['type' => 'integer', 'minimum' => 1],
                        'last_page' => ['type' => 'integer', 'minimum' => 1],
                        'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'parties' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['party_id', 'revision', 'name', 'code', 'type', 'status'],
                                'properties' => [
                                    'party_id' => ['type' => 'integer', 'minimum' => 1],
                                    'revision' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'type' => ['type' => 'string', 'enum' => ['customer', 'supplier', 'both']],
                                    'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'operations.cash.shifts.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded list of cash-shift operational statuses in the active workspace. Requires finance.view; SharedOperationsService rechecks membership and branch visibility. Only status and shift timing are returned; cash amounts, account IDs, operator identities and transaction details are excluded.',
                'operation' => 'read',
                'permissions' => ['finance.view'],
                'scope' => 'workspace',
                'sensitivity' => 'financial_operational',
                'requires_approval' => false,
                'timeout_ms' => 12_000,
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
                    'required' => ['workspace_name', 'total', 'truncated', 'shifts'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'shifts' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['status', 'opened_at', 'closed_at', 'elapsed_seconds'],
                                'properties' => [
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'opened_at' => ['type' => 'string', 'maxLength' => 40],
                                    'closed_at' => ['type' => 'string', 'maxLength' => 40],
                                    'elapsed_seconds' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        if ($trustedContext !== []) {
            [, , $workspace] = $this->trustedModels($trustedContext);
            $this->assertCurrentWorkspace($workspace);
            $partyPermission = $this->partyDirectoryPermission($workspace);

            foreach ($definitions as $index => $definition) {
                if (($definition['key'] ?? null) !== 'operations.party.directory.read') {
                    continue;
                }

                if ($partyPermission === null) {
                    unset($definitions[$index]);
                } else {
                    $definitions[$index]['permissions'] = [$partyPermission];
                }

                break;
            }

            try {
                $this->profileAccess->assertSupportsModule($workspace, 'store');
            } catch (AuthorizationException) {
                $storeToolKeys = [
                    'store.catalog.products.read',
                    'store.inventory.read',
                    'store.order.items.read',
                    'store.orders.read',
                    'store.reference_data.read',
                    'store.variant.create',
                    'store.variant.status.set',
                    'store.variant.update',
                    'store.variants.read',
                ];

                $definitions = array_values(array_filter(
                    $definitions,
                    static fn (array $definition): bool => ! in_array(
                        $definition['key'] ?? null,
                        $storeToolKeys,
                        true,
                    ),
                ));
            }

            $definitions = array_values($definitions);
        }

        return $trustedContext === []
            ? $definitions
            : $this->permissionGuard->filterAllowed($definitions, $trustedContext);
    }

    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        return match ($toolKey) {
            'finance.report.read' => $this->previewFinancialReport($arguments, $trustedContext),
            'finance.accounts.read' => $this->previewFinancialAccounts($trustedContext),
            'finance.account.create' => $this->previewFinancialAccountCreation($arguments, $trustedContext),
            'finance.account.update' => $this->previewFinancialAccountUpdate($arguments, $trustedContext),
            'finance.account.status.set' => $this->previewFinancialAccountStatus($arguments, $trustedContext),
            'finance.categories.read' => $this->previewFinancialCategories($trustedContext, $arguments),
            'finance.category.create' => $this->previewFinancialCategoryCreation($arguments, $trustedContext),
            'finance.category.status.set' => $this->previewFinancialCategoryStatus($arguments, $trustedContext),
            'finance.budget.create' => $this->previewFinancialBudgetCreation($arguments, $trustedContext),
            'finance.budget.status.set' => $this->previewFinancialBudgetStatus($arguments, $trustedContext),
            'workspace.members.directory.read' => $this->previewWorkspaceMemberDirectory($trustedContext),
            'finance.analytics.read' => $this->previewFinancialAnalytics($arguments, $trustedContext),
            'finance.budgets.read' => $this->previewWorkspaceBudgets($trustedContext),
            'workspace.audit.read' => $this->previewWorkspaceAudit($trustedContext),
            'vertical.report.read' => $this->previewVerticalReport($arguments, $trustedContext),
            'projects.dashboard.summary.read' => $this->previewProjectDashboardSummary($trustedContext),
            'projects.list.read' => $this->previewProjectList($trustedContext),
            'projects.project.details.read' => $this->previewProjectDetails($arguments, $trustedContext),
            'projects.period.report.read' => $this->previewProjectPeriodReport($arguments, $trustedContext),
            'projects.daily.logs.read' => $this->previewProjectDailyLogs($arguments, $trustedContext),
            'projects.progress.reports.read' => $this->previewProjectProgressReports($arguments, $trustedContext),
            'projects.progress.report.details.read' => $this->previewProjectProgressReportDetails($arguments, $trustedContext),
            'projects.contracts.read' => $this->previewProjectContracts($arguments, $trustedContext),
            'projects.valuations.read' => $this->previewProjectValuations($arguments, $trustedContext),
            'projects.documents.read' => $this->previewProjectDocuments($arguments, $trustedContext),
            'projects.wbs.read' => $this->previewProjectWbs($arguments, $trustedContext),
            'projects.project.create' => $this->previewProjectCreation($arguments, $trustedContext),
            'manufacturing.dashboard.summary.read' => $this->previewManufacturingDashboardSummary($trustedContext),
            'manufacturing.orders.read' => $this->previewManufacturingOrders($trustedContext),
            'manufacturing.reference_data.read' => $this->previewManufacturingReferenceData($trustedContext),
            'manufacturing.order.details.read' => $this->previewManufacturingOrderDetails($arguments, $trustedContext),
            'workspace.branch.create' => $this->previewBranchCreation($arguments, $trustedContext),
            'store.catalog.products.read' => $this->previewStoreCatalogProducts($arguments, $trustedContext),
            'store.variants.read' => $this->previewStoreVariants($arguments, $trustedContext),
            'store.variant.create' => $this->previewStoreVariantCreation($arguments, $trustedContext),
            'store.variant.update' => $this->previewStoreVariantUpdate($arguments, $trustedContext),
            'store.variant.status.set' => $this->previewStoreVariantStatus($arguments, $trustedContext),
            'store.reference_data.read' => $this->previewStoreReferenceData($trustedContext),
            'store.orders.read' => $this->previewStoreOrders($arguments, $trustedContext),
            'store.order.items.read' => $this->previewStoreOrderItems($arguments, $trustedContext),
            'store.inventory.read', 'operations.inventory.read' => $this->previewWorkspaceInventory($trustedContext),
            'store.dashboard.summary.read', 'operations.dashboard.summary.read' => $this->previewOperationsDashboardSummary($trustedContext),
            'workspace.tax.submissions.read' => $this->previewWorkspaceTaxSubmissions($trustedContext),
            'workspace.payroll.runs.read' => $this->previewWorkspacePayrollRuns($trustedContext),
            'finance.cheques.summary.read' => $this->previewFinanceChequeSummary($trustedContext),
            'workspace.payroll.time.entries.summary.read' => $this->previewWorkspacePayrollTimeEntries($trustedContext),
            'workspace.branches.read' => $this->previewWorkspaceBranches($trustedContext),
            'workspace.branch.transfers.read' => $this->previewBranchTransfers($arguments, $trustedContext),
            'workspace.branch.staff.read' => $this->previewWorkspaceBranchStaff($arguments, $trustedContext),
            'operations.party.directory.read' => $this->previewOperationsPartyDirectory($arguments, $trustedContext),
            'operations.cash.shifts.read' => $this->previewOperationsCashShifts($trustedContext),
            'workspace.branch.update' => $this->previewWorkspaceBranchUpdate($arguments, $trustedContext),
            default => throw new InvalidArgumentException('Unknown or unavailable tool.'),
        };
    }

    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {

        if (in_array($toolKey, ['store.variant.create', 'store.variant.update', 'store.variant.status.set'], true)) {
            return match ($toolKey) {
                'store.variant.create' => $this->executeStoreVariantCreation($arguments, $trustedContext),
                'store.variant.update' => $this->executeStoreVariantUpdate($arguments, $trustedContext),
                'store.variant.status.set' => $this->executeStoreVariantStatus($arguments, $trustedContext),
            };
        }

        if (in_array($toolKey, ['finance.account.create', 'finance.account.update', 'finance.account.status.set', 'finance.category.create', 'finance.category.status.set', 'finance.budget.create', 'finance.budget.status.set'], true)) {
            return match ($toolKey) {
                'finance.account.create' => $this->executeFinancialAccountCreation($arguments, $trustedContext),
                'finance.account.update' => $this->executeFinancialAccountUpdate($arguments, $trustedContext),
                'finance.account.status.set' => $this->executeFinancialAccountStatus($arguments, $trustedContext),
                'finance.category.create' => $this->executeFinancialCategoryCreation($arguments, $trustedContext),
                'finance.category.status.set' => $this->executeFinancialCategoryStatus($arguments, $trustedContext),
                'finance.budget.create' => $this->executeFinancialBudgetCreation($arguments, $trustedContext),
                'finance.budget.status.set' => $this->executeFinancialBudgetStatus($arguments, $trustedContext),
            };
        }

        if ($toolKey === 'projects.project.create') {
            return $this->executeProjectCreation($arguments, $trustedContext);
        }

        if ($toolKey === 'workspace.branch.update') {
            return $this->executeBranchUpdate($arguments, $trustedContext);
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

        // Dashboard report pages use a bounded inclusive 93-calendar-day window.
        if ($fromDate->addDays(92)->lessThan($toDate)) {
            throw ValidationException::withMessages([
                'from' => 'بازه گزارش نباید بیشتر از ۹۳ روز باشد.',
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
                'label' => (string) ($point['label'] ?? ''),
                'count' => max(0, (int) ($point['count'] ?? 0)),
            ], $report['trend'] ?? []), 0, 31),
            'financial_note' => mb_substr((string) ($report['financialNote'] ?? ''), 0, 220, 'UTF-8'),
            'breakdown_title' => mb_substr((string) ($report['breakdownTitle'] ?? ''), 0, 180, 'UTF-8'),
            'breakdown' => array_slice(array_map(static fn (array $item): array => [
                'name' => mb_substr((string) ($item['name'] ?? ''), 0, 150, 'UTF-8'),
                'quantity' => mb_substr((string) ($item['quantity'] ?? '0'), 0, 40, 'UTF-8'),
            ], $report['breakdown'] ?? []), 0, 8),
            'details_title' => mb_substr((string) ($report['detailsTitle'] ?? ''), 0, 180, 'UTF-8'),
            'details' => array_slice(array_map(static fn (array $item): array => [
                'name' => mb_substr((string) ($item['name'] ?? ''), 0, 150, 'UTF-8'),
                'quantity' => mb_substr((string) ($item['quantity'] ?? '0'), 0, 40, 'UTF-8'),
            ], $report['details'] ?? []), 0, 20),
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewBranchTransfers(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $branchId = (int) ($arguments['branch_id'] ?? 0);
        if ($branchId < 1) {
            throw ValidationException::withMessages([
                'branch_id' => 'یک شعبه معتبر را از فهرست شعب مجاز انتخاب کنید.',
            ]);
        }

        $this->profileAccess->assertSupportsAnyModule($workspace, ['operations', 'inventory']);

        $branch = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($branchId)
            ->firstOrFail();

        $data = $this->branchTransfers->pageData($branch, $actor);
        $paginator = $data['transfers'];
        $transfers = collect($paginator->items())->map(static fn (object $transfer): array => [
            'status' => (string) $transfer->status,
            'source_branch' => mb_substr((string) $transfer->source_branch_name, 0, 150, 'UTF-8'),
            'destination_branch' => mb_substr((string) $transfer->destination_branch_name, 0, 150, 'UTF-8'),
            'created_at' => (string) $transfer->created_at,
            'requested_at' => $transfer->requested_at === null ? '' : (string) $transfer->requested_at,
            'shipped_at' => $transfer->shipped_at === null ? '' : (string) $transfer->shipped_at,
            'received_at' => $transfer->received_at === null ? '' : (string) $transfer->received_at,
            'completed_at' => $transfer->completed_at === null ? '' : (string) $transfer->completed_at,
            'item_count' => is_countable($transfer->items ?? null) ? count($transfer->items) : 0,
        ])->values()->all();

        return [
            'branch_name' => mb_substr((string) data_get($data, 'branch.name'), 0, 150, 'UTF-8'),
            'total' => (int) $paginator->total(),
            'current_page' => (int) $paginator->currentPage(),
            'last_page' => max(1, (int) $paginator->lastPage()),
            'has_more' => $paginator->hasMorePages(),
            'transfers' => $transfers,
        ];
    }

    private function previewWorkspaceMemberDirectory(array $trustedContext): array
    {
        [, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $query = $workspace->users()
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->orderBy('users.name')
            ->orderBy('users.id');

        $total = (clone $query)->count();
        $members = $query
            ->limit(101)
            ->get(['users.id', 'users.name'])
            ->take(100)
            ->map(static fn (User $member): array => [
                'selector_id' => (int) $member->getKey(),
                'name' => mb_substr((string) $member->name, 0, 150, 'UTF-8'),
                'role' => mb_substr((string) $member->pivot->role, 0, 48, 'UTF-8'),
                'status' => mb_substr((string) $member->pivot->status, 0, 24, 'UTF-8'),
            ])
            ->values()
            ->all();

        return [
            'total' => $total,
            'truncated' => $total > count($members),
            'members' => $members,
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewFinancialAccountCreation(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanManage($workspace, $tenant, $actor, true);

        $name = trim((string) ($arguments['name'] ?? ''));
        $type = (string) ($arguments['type'] ?? '');
        $currency = strtoupper(trim((string) ($arguments['currency'] ?? '')));
        $branchId = isset($arguments['branch_id']) ? (int) $arguments['branch_id'] : null;

        if ($name === '' || mb_strlen($name) > 120
            || ! in_array($type, FinancialAccount::TYPES, true)
            || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw ValidationException::withMessages(['account' => 'مشخصات حساب مالی معتبر نیست.']);
        }

        $this->financialAccountAuthorization->assertCanAccessBranch($workspace, $tenant, $actor, $branchId);
        $branchName = 'همه شعب';
        if ($branchId !== null) {
            $branchName = (string) Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->whereKey($branchId)
                ->value('name');
            if ($branchName === '') {
                throw new AuthorizationException('شعبه انتخاب‌شده فعال یا در دسترس نیست.');
            }
        }

        return [
            'operation' => 'finance.account.create',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'account_name' => mb_substr($name, 0, 120, 'UTF-8'),
            'account_type' => $type,
            'currency' => $currency,
            'branch_name' => mb_substr($branchName, 0, 150, 'UTF-8'),
            'summary' => 'ایجاد حساب مالی '.$name.' از نوع '.$type.' با ارز '.$currency,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewFinancialAccountUpdate(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanManage($workspace, $tenant, $actor, true);

        $account = $this->resolveFinancialAccount($arguments, $tenant, $workspace);
        $this->financialAccountAuthorization->assertCanAccessBranch(
            $workspace,
            $tenant,
            $actor,
            $account->branch_id === null ? null : (int) $account->branch_id,
        );
        $expected = (string) ($arguments['expected_revision'] ?? '');
        $revision = $account->revisionFingerprint();
        if (preg_match('/^[a-f0-9]{64}$/', $expected) !== 1 || ! hash_equals($revision, $expected)) {
            throw ValidationException::withMessages(['expected_revision' => 'نسخه حساب مالی تغییر کرده است؛ فهرست را تازه‌سازی کنید.']);
        }

        $name = trim((string) ($arguments['name'] ?? ''));
        $type = (string) ($arguments['type'] ?? '');
        $currency = strtoupper(trim((string) ($arguments['currency'] ?? '')));
        $branchId = isset($arguments['branch_id']) ? (int) $arguments['branch_id'] : ($account->branch_id === null ? null : (int) $account->branch_id);
        if ($name === '' || mb_strlen($name) > 120
            || ! in_array($type, FinancialAccount::TYPES, true)
            || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw ValidationException::withMessages(['account' => 'مشخصات حساب مالی معتبر نیست.']);
        }
        $this->financialAccountAuthorization->assertCanAccessBranch($workspace, $tenant, $actor, $branchId);
        $branchName = 'همه شعب';
        if ($branchId !== null) {
            $branchName = (string) Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->whereKey($branchId)
                ->value('name');
            if ($branchName === '') {
                throw new AuthorizationException('شعبه انتخاب‌شده فعال یا در دسترس نیست.');
            }
        }

        return [
            'operation' => 'finance.account.update',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'account_name' => mb_substr((string) $account->name, 0, 120, 'UTF-8'),
            'target_name' => mb_substr($name, 0, 120, 'UTF-8'),
            'account_type' => $type,
            'currency' => $currency,
            'branch_name' => mb_substr($branchName, 0, 150, 'UTF-8'),
            'summary' => 'به‌روزرسانی حساب مالی '.$account->name.' به '.$name,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewFinancialAccountStatus(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanManage($workspace, $tenant, $actor, true);
        $account = $this->resolveFinancialAccount($arguments, $tenant, $workspace);
        $this->financialAccountAuthorization->assertCanAccessBranch(
            $workspace,
            $tenant,
            $actor,
            $account->branch_id === null ? null : (int) $account->branch_id,
        );

        $expected = (string) ($arguments['expected_revision'] ?? '');
        $revision = $account->revisionFingerprint() ?? '';
        if ($expected === '' || ! hash_equals($revision, $expected)) {
            throw ValidationException::withMessages(['expected_revision' => 'نسخه حساب مالی تغییر کرده است؛ فهرست را تازه‌سازی کنید.']);
        }

        return [
            'operation' => 'finance.account.status.set',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'account_name' => mb_substr((string) $account->name, 0, 120, 'UTF-8'),
            'current_active' => (bool) $account->is_active,
            'target_active' => (bool) ($arguments['is_active'] ?? false),
            'summary' => ((bool) ($arguments['is_active'] ?? false) ? 'فعال‌سازی' : 'غیرفعال‌سازی').' حساب مالی '.$account->name,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeFinancialAccountCreation(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $account = $this->createFinancialAccount->execute($workspace, $actor, [
            'name' => $arguments['name'],
            'type' => $arguments['type'],
            'currency' => $arguments['currency'],
            'branch_id' => $arguments['branch_id'] ?? null,
        ]);

        return $this->financialAccountResult($account);
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeFinancialAccountUpdate(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $account = $this->resolveFinancialAccount($arguments, $tenant, $workspace);
        $branchId = isset($arguments['branch_id']) ? (int) $arguments['branch_id'] : ($account->branch_id === null ? null : (int) $account->branch_id);

        $updated = $this->updateFinancialAccount->execute($workspace, $account, $actor, [
            'name' => $arguments['name'],
            'type' => $arguments['type'],
            'currency' => $arguments['currency'],
            'branch_id' => $branchId,
            'institution_name' => $account->institution_name,
            'reference_hint' => $account->reference_hint,
        ], (string) $arguments['expected_revision']);

        return $this->financialAccountResult($updated);
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeFinancialAccountStatus(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $account = $this->resolveFinancialAccount($arguments, $tenant, $workspace);
        $updated = $this->setFinancialAccountStatus->execute(
            $workspace,
            $account,
            $actor,
            (bool) $arguments['is_active'],
            (string) $arguments['expected_revision'],
        );

        return $this->financialAccountResult($updated);
    }

    /** @param array<string, mixed> $arguments
     */
    private function resolveFinancialAccount(array $arguments, Tenant $tenant, Workspace $workspace): FinancialAccount
    {
        $accountId = (int) ($arguments['account_id'] ?? 0);
        if ($accountId < 1) {
            throw ValidationException::withMessages(['account_id' => 'حساب مالی معتبر را از فهرست مجاز انتخاب کنید.']);
        }

        return FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($accountId)
            ->firstOrFail();
    }

    private function financialAccountResult(FinancialAccount $account): array
    {
        return [
            'record_id' => (int) $account->getKey(),
            'name' => (string) $account->name,
            'type' => (string) $account->type,
            'currency' => (string) $account->currency,
            'is_active' => (bool) $account->is_active,
        ];
    }

    /** @return array<string, mixed> */
    private function financialAccountPreviewSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['operation', 'workspace_name', 'account_name', 'account_type', 'currency', 'branch_name', 'summary'],
            'properties' => [
                'operation' => ['type' => 'string', 'maxLength' => 100],
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'account_name' => ['type' => 'string', 'maxLength' => 120],
                'target_name' => ['type' => 'string', 'maxLength' => 120],
                'account_type' => ['type' => 'string', 'maxLength' => 40],
                'currency' => ['type' => 'string', 'maxLength' => 3],
                'branch_name' => ['type' => 'string', 'maxLength' => 150],
                'summary' => ['type' => 'string', 'maxLength' => 400],
                'current_active' => ['type' => 'boolean'],
                'target_active' => ['type' => 'boolean'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function financialAccountStatusPreviewSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['operation', 'workspace_name', 'account_name', 'current_active', 'target_active', 'summary'],
            'properties' => [
                'operation' => ['type' => 'string', 'maxLength' => 100],
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'account_name' => ['type' => 'string', 'maxLength' => 120],
                'current_active' => ['type' => 'boolean'],
                'target_active' => ['type' => 'boolean'],
                'summary' => ['type' => 'string', 'maxLength' => 400],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function financialAccountOutputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['record_id', 'name', 'type', 'currency', 'is_active'],
            'properties' => [
                'record_id' => ['type' => 'integer', 'minimum' => 1],
                'name' => ['type' => 'string', 'maxLength' => 120],
                'type' => ['type' => 'string', 'maxLength' => 40],
                'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                'is_active' => ['type' => 'boolean'],
            ],
        ];
    }

    private function previewFinancialCategoryStatus(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanManage($workspace, $tenant, $actor, true);
        $this->financialAccountAuthorization->assertCanManageWorkspaceWide($workspace, $tenant, $actor);

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $arguments['category_id'])
            ->firstOrFail();

        $expectedRevision = (string) $arguments['expected_revision'];
        if (! hash_equals(
            SetFinancialReferenceStatus::financialCategoryRevisionFingerprint($category),
            $expectedRevision,
        )) {
            throw ValidationException::withMessages([
                'expected_revision' => 'اطلاعات دسته‌بندی پس از آخرین خواندن تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        $targetActive = (bool) $arguments['is_active'];
        if ($category->is_system && ! $targetActive) {
            throw ValidationException::withMessages([
                'category_id' => 'دسته‌بندی‌های پیش‌فرض سامانه قابل غیرفعال‌سازی نیستند.',
            ]);
        }

        return [
            'operation' => 'finance.category.status.set',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'category_name' => mb_substr((string) $category->name, 0, 150, 'UTF-8'),
            'category_type' => (string) $category->type,
            'previous_active' => (bool) $category->is_active,
            'target_active' => $targetActive,
            'summary' => 'تغییر وضعیت دسته‌بندی «'.$category->name.'» از '.($category->is_active ? 'فعال' : 'غیرفعال').' به '.($targetActive ? 'فعال' : 'غیرفعال').'؛ دسته‌بندی‌های سیستمی در برابر غیرفعال‌سازی محافظت می‌شوند.',
        ];
    }

    private function executeFinancialCategoryStatus(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $category = FinancialCategory::query()
            ->where('tenant_id', $trustedContext['tenant']->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $arguments['category_id'])
            ->firstOrFail();

        $updated = $this->setFinancialReferenceStatus->setCategoryStatus(
            $workspace,
            $category,
            $actor,
            (bool) $arguments['is_active'],
            (string) $arguments['expected_revision'],
        );

        return [
            'record_id' => (int) $updated->getKey(),
            'name' => mb_substr((string) $updated->name, 0, 150, 'UTF-8'),
            'type' => (string) $updated->type,
            'is_active' => (bool) $updated->is_active,
        ];
    }

    private function previewFinancialCategoryCreation(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanManage($workspace, $tenant, $actor, true);
        $this->financialAccountAuthorization->assertCanManageWorkspaceWide($workspace, $tenant, $actor);

        $type = (string) ($arguments['type'] ?? '');
        $name = trim((string) ($arguments['name'] ?? ''));
        if (! in_array($type, FinancialCategory::TYPES, true) || $name === '' || mb_strlen($name) > 120) {
            throw ValidationException::withMessages(['category' => 'مشخصات دسته‌بندی مالی معتبر نیست.']);
        }

        $duplicate = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', $type)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['name' => 'این دسته‌بندی از قبل وجود دارد.']);
        }

        return [
            'operation' => 'finance.category.create',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'category_name' => mb_substr($name, 0, 120, 'UTF-8'),
            'category_type' => $type,
            'summary' => 'ایجاد دسته‌بندی '.($type === 'income' ? 'درآمد' : 'هزینه').' با نام '.$name,
        ];
    }

    private function executeFinancialCategoryCreation(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $category = $this->createFinancialCategory->execute(
            $workspace,
            $actor,
            (string) $arguments['type'],
            (string) $arguments['name'],
        );

        return [
            'record_id' => (int) $category->getKey(),
            'name' => (string) $category->name,
            'type' => (string) $category->type,
            'is_active' => (bool) $category->is_active,
        ];
    }

    private function previewFinancialCategories(array $trustedContext, array $arguments = []): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanView($workspace, $tenant, $actor);

        $query = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when(isset($arguments['type']), fn ($builder) => $builder->where('type', $arguments['type']))
            ->when(array_key_exists('is_active', $arguments), fn ($builder) => $builder->where('is_active', (bool) $arguments['is_active']))
            ->orderBy('type')
            ->orderBy('name')
            ->orderBy('id');

        $total = (clone $query)->count();
        $categories = $query
            ->limit(101)
            ->get()
            ->take(100)
            ->map(static fn (FinancialCategory $category): array => [
                'category_id' => (int) $category->getKey(),
                'name' => mb_substr((string) $category->name, 0, 150, 'UTF-8'),
                'type' => (string) $category->type,
                'is_system' => (bool) $category->is_system,
                'is_active' => (bool) $category->is_active,
                'expected_revision' => SetFinancialReferenceStatus::financialCategoryRevisionFingerprint($category),
            ])
            ->values()
            ->all();

        return [
            'total' => $total,
            'truncated' => $total > count($categories),
            'categories' => $categories,
        ];
    }

    private function previewFinancialBudgetCreation(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanManage($workspace, $tenant, $actor, true);

        $name = trim((string) ($arguments['name'] ?? ''));
        $amount = (string) ($arguments['target_amount'] ?? '');
        $currency = strtoupper(trim((string) ($arguments['currency'] ?? '')));
        $categoryId = (int) ($arguments['category_id'] ?? 0);
        $startsOn = (string) ($arguments['starts_on'] ?? '');
        $endsOn = (string) ($arguments['ends_on'] ?? '');
        $branchId = isset($arguments['branch_id']) ? (int) $arguments['branch_id'] : null;

        if ($name === '' || mb_strlen($name) > 120 || $categoryId < 1
            || ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $amount)
            || ! preg_match('/[1-9]/', $amount)
            || preg_match('/^[A-Z]{3}$/', $currency) !== 1
            || $startsOn === '' || $endsOn === '' || $startsOn > $endsOn) {
            throw ValidationException::withMessages(['budget' => 'مشخصات بودجه معتبر نیست.']);
        }

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'expense')
            ->where('is_active', true)
            ->whereKey($categoryId)
            ->firstOrFail();
        $this->financialAccountAuthorization->assertCanAccessBranch($workspace, $tenant, $actor, $branchId);

        $overlap = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('category_id', $categoryId)
            ->where('currency', $currency)
            ->where('is_active', true)
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn);
        $branchId === null ? $overlap->whereNull('branch_id') : $overlap->where('branch_id', $branchId);
        if ($overlap->exists()) {
            throw ValidationException::withMessages(['starts_on' => 'برای این دسته‌بندی، ارز و شعبه در این بازه بودجه فعال دیگری وجود دارد.']);
        }

        $branchName = 'همه شعب';
        if ($branchId !== null) {
            $branchName = (string) Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->whereKey($branchId)
                ->value('name');
            if ($branchName === '') {
                throw new AuthorizationException('شعبه انتخاب‌شده فعال یا در دسترس نیست.');
            }
        }

        return [
            'operation' => 'finance.budget.create',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'budget_name' => mb_substr($name, 0, 120, 'UTF-8'),
            'category_name' => mb_substr((string) $category->name, 0, 150, 'UTF-8'),
            'target_amount' => $amount,
            'currency' => $currency,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'branch_name' => mb_substr($branchName, 0, 150, 'UTF-8'),
            'summary' => 'ایجاد بودجه '.$name.' برای دسته '.$category->name.' به مبلغ '.$amount.' '.$currency,
        ];
    }

    private function previewFinancialBudgetStatus(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanManage($workspace, $tenant, $actor, true);
        $budget = $this->resolveFinancialBudget($arguments, $tenant, $workspace);
        $this->financialAccountAuthorization->assertCanAccessBranch(
            $workspace,
            $tenant,
            $actor,
            $budget->branch_id === null ? null : (int) $budget->branch_id,
        );

        $targetActive = (bool) ($arguments['is_active'] ?? false);
        if ($targetActive && ! $budget->is_active) {
            $overlap = FinancialBudget::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('category_id', $budget->category_id)
                ->where('currency', $budget->currency)
                ->where('is_active', true)
                ->where('id', '<>', $budget->getKey())
                ->whereDate('starts_on', '<=', $budget->ends_on)
                ->whereDate('ends_on', '>=', $budget->starts_on);
            $budget->branch_id === null ? $overlap->whereNull('branch_id') : $overlap->where('branch_id', $budget->branch_id);
            if ($overlap->exists()) {
                throw ValidationException::withMessages(['is_active' => 'برای این دسته‌بندی، ارز و شعبه در این بازه بودجه فعال دیگری وجود دارد.']);
            }
        }

        return [
            'operation' => 'finance.budget.status.set',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'budget_name' => mb_substr((string) $budget->name, 0, 120, 'UTF-8'),
            'category_name' => mb_substr((string) ($budget->category?->name ?? ''), 0, 150, 'UTF-8'),
            'target_amount' => (string) $budget->target_amount,
            'currency' => (string) $budget->currency,
            'branch_name' => mb_substr((string) ($budget->branch?->name ?? 'همه شعب'), 0, 150, 'UTF-8'),
            'starts_on' => $budget->starts_on->toDateString(),
            'ends_on' => $budget->ends_on->toDateString(),
            'current_active' => (bool) $budget->is_active,
            'target_active' => $targetActive,
            'summary' => ($targetActive ? 'فعال‌سازی' : 'غیرفعال‌سازی').' بودجه '.$budget->name,
        ];
    }

    private function executeFinancialBudgetCreation(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $budget = $this->createFinancialBudget->execute($workspace, $actor, $arguments);

        return $this->financialBudgetResult($budget);
    }

    private function executeFinancialBudgetStatus(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $budget = $this->resolveFinancialBudget($arguments, $tenant, $workspace);
        $updated = $this->setFinancialBudgetStatus->execute(
            $workspace,
            $budget,
            $actor,
            (bool) $arguments['is_active'],
        );

        return $this->financialBudgetResult($updated);
    }

    private function resolveFinancialBudget(array $arguments, Tenant $tenant, Workspace $workspace): FinancialBudget
    {
        $budgetId = (int) ($arguments['budget_id'] ?? 0);
        if ($budgetId < 1) {
            throw ValidationException::withMessages(['budget_id' => 'بودجه معتبر را از فهرست مجاز انتخاب کنید.']);
        }

        return FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->with(['category:id,name', 'branch:id,name'])
            ->whereKey($budgetId)
            ->firstOrFail();
    }

    private function financialBudgetResult(FinancialBudget $budget): array
    {
        return [
            'record_id' => (int) $budget->getKey(),
            'name' => (string) $budget->name,
            'currency' => (string) $budget->currency,
            'is_active' => (bool) $budget->is_active,
        ];
    }

    private function financialBudgetPreviewSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['operation', 'workspace_name', 'budget_name', 'category_name', 'target_amount', 'currency', 'starts_on', 'ends_on', 'branch_name', 'summary'],
            'properties' => [
                'operation' => ['type' => 'string', 'maxLength' => 100],
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'budget_name' => ['type' => 'string', 'maxLength' => 120],
                'category_name' => ['type' => 'string', 'maxLength' => 150],
                'target_amount' => ['type' => 'string', 'maxLength' => 64],
                'currency' => ['type' => 'string', 'maxLength' => 3],
                'starts_on' => ['type' => 'string', 'format' => 'date'],
                'ends_on' => ['type' => 'string', 'format' => 'date'],
                'branch_name' => ['type' => 'string', 'maxLength' => 150],
                'summary' => ['type' => 'string', 'maxLength' => 400],
                'current_active' => ['type' => 'boolean'],
                'target_active' => ['type' => 'boolean'],
            ],
        ];
    }

    private function financialBudgetStatusPreviewSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['operation', 'workspace_name', 'budget_name', 'category_name', 'target_amount', 'currency', 'branch_name', 'starts_on', 'ends_on', 'current_active', 'target_active', 'summary'],
            'properties' => [
                'operation' => ['type' => 'string', 'maxLength' => 100],
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'budget_name' => ['type' => 'string', 'maxLength' => 120],
                'category_name' => ['type' => 'string', 'maxLength' => 150],
                'target_amount' => ['type' => 'string', 'maxLength' => 64],
                'currency' => ['type' => 'string', 'maxLength' => 3],
                'branch_name' => ['type' => 'string', 'maxLength' => 150],
                'starts_on' => ['type' => 'string', 'format' => 'date'],
                'ends_on' => ['type' => 'string', 'format' => 'date'],
                'current_active' => ['type' => 'boolean'],
                'target_active' => ['type' => 'boolean'],
                'summary' => ['type' => 'string', 'maxLength' => 400],
            ],
        ];
    }

    private function financialBudgetOutputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['record_id', 'name', 'currency', 'is_active'],
            'properties' => [
                'record_id' => ['type' => 'integer', 'minimum' => 1],
                'name' => ['type' => 'string', 'maxLength' => 120],
                'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                'is_active' => ['type' => 'boolean'],
            ],
        ];
    }

    private function previewFinancialAccounts(array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $membership = $workspace->users()
            ->whereKey($actor->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->first();

        if ($membership === null) {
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

        $query = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());

        if ($branchScope !== null) {
            if ($branchScope === []) {
                $query->whereRaw('1 = 0');
            } else {
                // Branch members cannot see workspace-wide accounts or accounts
                // assigned to a branch outside their active membership scope.
                $query->whereIn('branch_id', $branchScope);
            }
        }

        $total = (clone $query)->count();
        $accounts = $query
            ->orderBy('name')
            ->orderBy('id')
            ->limit(101)
            ->get(['id', 'name', 'type', 'currency', 'is_active', 'updated_at'])
            ->take(100)
            ->map(static fn (FinancialAccount $account): array => [
                'account_id' => (int) $account->getKey(),
                'name' => mb_substr((string) $account->name, 0, 180, 'UTF-8'),
                'type' => (string) $account->type,
                'currency' => (string) $account->currency,
                'is_active' => (bool) $account->is_active,
                'expected_revision' => $account->revisionFingerprint(),
            ])
            ->values()
            ->all();

        return [
            'total' => $total,
            'truncated' => $total > count($accounts),
            'accounts' => $accounts,
        ];
    }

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

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewStoreVariantCreation(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $parentProductId = (int) ($arguments['parent_product_id'] ?? 0);
        if ($parentProductId < 1) {
            throw ValidationException::withMessages([
                'parent_product_id' => 'کالای پایه معتبر نیست.',
            ]);
        }

        $name = trim((string) ($arguments['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => 'نام تنوع کالا الزامی است.',
            ]);
        }

        $detail = $this->storeCatalogExtension->productDetail(
            (int) $workspace->getKey(),
            $parentProductId,
            $actor,
        );
        $product = is_array($detail['product'] ?? null) ? $detail['product'] : [];
        $parent = is_array($detail['parent'] ?? null) ? $detail['parent'] : [];

        if (($product['parentProductId'] ?? null) !== null || ($product['status'] ?? null) !== 'active') {
            throw ValidationException::withMessages([
                'parent_product_id' => 'برای ساخت تنوع باید یک کالای پایه فعال انتخاب شود.',
            ]);
        }

        if (mb_strlen((string) ($parent['name'] ?? '').' — '.$name, 'UTF-8') > 180) {
            throw ValidationException::withMessages([
                'name' => 'نام ترکیبی کالای پایه و تنوع نباید بیشتر از ۱۸۰ نویسه باشد.',
            ]);
        }

        $attributes = $this->validatedStoreVariantAttributes($arguments['attributes'] ?? []);
        $barcode = trim((string) ($arguments['barcode'] ?? ''));

        return [
            'summary' => mb_substr('ایجاد تنوع «'.$name.'» برای کالای «'.(string) ($parent['name'] ?? '').'» پس از تأیید.', 0, 300, 'UTF-8'),
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'parent_product' => [
                'name' => mb_substr((string) ($parent['name'] ?? ''), 0, 180, 'UTF-8'),
                'sku' => mb_substr((string) ($parent['sku'] ?? ''), 0, 80, 'UTF-8'),
            ],
            'variant' => [
                'name' => mb_substr($name, 0, 120, 'UTF-8'),
                'sku' => 'پس از تأیید توسط سامانه تولید می‌شود',
                'barcode' => mb_substr($barcode, 0, 100, 'UTF-8'),
                'attributes' => $attributes,
                'status' => 'active',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewStoreVariantUpdate(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $variantId = (int) ($arguments['variant_id'] ?? 0);
        $expectedRevision = (int) ($arguments['expected_revision'] ?? 0);
        if ($variantId < 1 || $expectedRevision < 1) {
            throw ValidationException::withMessages([
                'variant_id' => 'شناسه و نسخه تنوع کالا معتبر نیست.',
            ]);
        }

        $detail = $this->storeCatalogExtension->productDetail(
            (int) $workspace->getKey(),
            $variantId,
            $actor,
        );
        $variant = is_array($detail['product'] ?? null) ? $detail['product'] : [];
        $parent = is_array($detail['parent'] ?? null) ? $detail['parent'] : [];

        if (($variant['parentProductId'] ?? null) === null) {
            throw ValidationException::withMessages([
                'variant_id' => 'این شناسه متعلق به کالای پایه است، نه یک تنوع.',
            ]);
        }

        if ((int) ($variant['revision'] ?? 0) !== $expectedRevision) {
            abort(409, 'تنوع کالا پس از آخرین خواندن تغییر کرده است؛ فهرست را دوباره بخوانید.');
        }

        $name = trim((string) ($arguments['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => 'نام تنوع کالا الزامی است.',
            ]);
        }

        if (mb_strlen((string) ($parent['name'] ?? '').' — '.$name, 'UTF-8') > 180) {
            throw ValidationException::withMessages([
                'name' => 'نام ترکیبی کالای پایه و تنوع نباید بیشتر از ۱۸۰ نویسه باشد.',
            ]);
        }

        $attributes = $this->validatedStoreVariantAttributes($arguments['attributes'] ?? []);
        $barcode = trim((string) ($arguments['barcode'] ?? ''));
        $beforeAttributes = $this->safeStoreVariantAttributes($variant['attributes'] ?? []);

        return [
            'summary' => 'ویرایش مشخصات تنوع «'.(string) ($variant['name'] ?? '').'» پس از تأیید.',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'parent_product' => [
                'name' => mb_substr((string) ($parent['name'] ?? ''), 0, 180, 'UTF-8'),
                'sku' => mb_substr((string) ($parent['sku'] ?? ''), 0, 80, 'UTF-8'),
            ],
            'variant_id' => $variantId,
            'expected_revision' => $expectedRevision,
            'before' => [
                'name' => mb_substr((string) ($variant['name'] ?? ''), 0, 180, 'UTF-8'),
                'barcode' => mb_substr((string) ($variant['barcode'] ?? ''), 0, 100, 'UTF-8'),
                'attributes' => $beforeAttributes,
            ],
            'after' => [
                'name' => mb_substr((string) ($parent['name'] ?? '').' — '.$name, 0, 180, 'UTF-8'),
                'barcode' => mb_substr($barcode, 0, 100, 'UTF-8'),
                'attributes' => $attributes,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewStoreVariantStatus(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $variantId = (int) ($arguments['variant_id'] ?? 0);
        $expectedRevision = (int) ($arguments['expected_revision'] ?? 0);
        $nextStatus = $arguments['status'] ?? null;
        if ($variantId < 1 || $expectedRevision < 1 || ! is_string($nextStatus)
            || ! in_array($nextStatus, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'variant' => 'شناسه، نسخه یا وضعیت تنوع کالا معتبر نیست.',
            ]);
        }

        $detail = $this->storeCatalogExtension->productDetail(
            (int) $workspace->getKey(),
            $variantId,
            $actor,
        );
        $variant = is_array($detail['product'] ?? null) ? $detail['product'] : [];
        $parent = is_array($detail['parent'] ?? null) ? $detail['parent'] : [];

        if (($variant['parentProductId'] ?? null) === null) {
            throw ValidationException::withMessages([
                'variant_id' => 'تغییر وضعیت فقط برای تنوع کالا مجاز است.',
            ]);
        }

        if ((int) ($variant['revision'] ?? 0) !== $expectedRevision) {
            abort(409, 'تنوع کالا پس از آخرین خواندن تغییر کرده است؛ فهرست را دوباره بخوانید.');
        }

        $currentStatus = (string) ($variant['status'] ?? '');
        if ($currentStatus === $nextStatus) {
            throw ValidationException::withMessages([
                'status' => 'تنوع کالا هم‌اکنون همین وضعیت را دارد.',
            ]);
        }

        return [
            'summary' => 'تغییر وضعیت تنوع «'.(string) ($variant['name'] ?? '').'» از '.$currentStatus.' به '.$nextStatus.' پس از تأیید.',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'parent_product' => [
                'name' => mb_substr((string) ($parent['name'] ?? ''), 0, 180, 'UTF-8'),
                'sku' => mb_substr((string) ($parent['sku'] ?? ''), 0, 80, 'UTF-8'),
            ],
            'variant_id' => $variantId,
            'name' => mb_substr((string) ($variant['name'] ?? ''), 0, 180, 'UTF-8'),
            'sku' => mb_substr((string) ($variant['sku'] ?? ''), 0, 80, 'UTF-8'),
            'from_status' => $currentStatus,
            'to_status' => $nextStatus,
            'expected_revision' => $expectedRevision,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function validatedStoreVariantAttributes(mixed $attributes): array
    {
        if (! is_array($attributes) || (count($attributes) > 0 && array_is_list($attributes)) || count($attributes) > 20) {
            throw ValidationException::withMessages([
                'attributes' => 'ویژگی‌ها باید یک شیء با حداکثر ۲۰ ویژگی باشند.',
            ]);
        }

        $validated = [];
        foreach ($attributes as $key => $value) {
            if (! is_string($key) || trim($key) === '' || mb_strlen($key, 'UTF-8') > 60
                || ! is_string($value) || mb_strlen($value, 'UTF-8') > 100) {
                throw ValidationException::withMessages([
                    'attributes' => 'نام و مقدار هر ویژگی باید متنی و در محدوده مجاز باشد.',
                ]);
            }

            $validated[trim($key)] = $value;
        }

        return $validated;
    }

    /**
     * @return array<string, string>
     */
    private function safeStoreVariantAttributes(mixed $attributes): array
    {
        if (! is_array($attributes) || (count($attributes) > 0 && array_is_list($attributes))) {
            return [];
        }

        $safe = [];
        foreach (array_slice($attributes, 0, 20, true) as $key => $value) {
            if (is_string($key) && trim($key) !== '' && is_scalar($value)
                && mb_strlen($key, 'UTF-8') <= 60 && mb_strlen((string) $value, 'UTF-8') <= 100) {
                $safe[trim($key)] = (string) $value;
            }
        }

        return $safe;
    }

    private function previewStoreVariants(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $productId = $arguments['product_id'] ?? null;
        if (! is_int($productId) || $productId < 1) {
            throw ValidationException::withMessages([
                'product_id' => 'شناسه کالای پایه معتبر نیست.',
            ]);
        }

        $detail = $this->storeCatalogExtension->productDetail(
            (int) $workspace->getKey(),
            $productId,
            $actor,
        );
        $parent = is_array($detail['parent'] ?? null) ? $detail['parent'] : [];
        $variants = collect($detail['variants'] ?? [])
            ->take(50)
            ->map(function (mixed $variant): array {
                $attributes = data_get($variant, 'attributes', []);
                if (! is_array($attributes)) {
                    $attributes = [];
                }

                $safeAttributes = [];
                foreach (array_slice($attributes, 0, 20, true) as $key => $value) {
                    if (
                        is_string($key)
                        && trim($key) !== ''
                        && (is_string($value) || is_int($value) || is_float($value) || is_bool($value))
                    ) {
                        $safeAttributes[mb_substr($key, 0, 60, 'UTF-8')] = mb_substr((string) $value, 0, 100, 'UTF-8');
                    }
                }

                return [
                    'id' => (int) data_get($variant, 'id', 0),
                    'name' => mb_substr((string) data_get($variant, 'name', ''), 0, 180, 'UTF-8'),
                    'sku' => mb_substr((string) data_get($variant, 'sku', ''), 0, 80, 'UTF-8'),
                    'barcode' => mb_substr((string) data_get($variant, 'barcode', ''), 0, 100, 'UTF-8'),
                    'attributes' => $safeAttributes,
                    'status' => (string) data_get($variant, 'status', 'inactive'),
                    'revision' => max(1, (int) data_get($variant, 'revision', 1)),
                ];
            })
            ->values()
            ->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'parent_product' => [
                'name' => mb_substr((string) data_get($parent, 'name', ''), 0, 180, 'UTF-8'),
                'sku' => mb_substr((string) data_get($parent, 'sku', ''), 0, 80, 'UTF-8'),
            ],
            'variants' => $variants,
        ];
    }

    private function previewStoreOrderItems(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $kind = $arguments['kind'] ?? null;
        $orderNumber = $arguments['order_number'] ?? null;
        if (
            ! is_string($kind)
            || ! in_array($kind, ['sales', 'purchases'], true)
            || ! is_string($orderNumber)
            || trim($orderNumber) === ''
            || mb_strlen(trim($orderNumber), 'UTF-8') > 64
        ) {
            throw ValidationException::withMessages([
                'order_number' => 'شماره سفارش یا نوع آن معتبر نیست.',
            ]);
        }

        return $this->storeCatalogExtension->orderItems(
            (int) $workspace->getKey(),
            $actor,
            $kind,
            trim($orderNumber),
        );
    }

    private function previewStoreReferenceData(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        return $this->storeCatalogExtension->referenceData(
            (int) $workspace->getKey(),
            $actor,
        );
    }

    private function previewStoreOrders(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $kind = $arguments['kind'] ?? null;
        if (! is_string($kind) || ! in_array($kind, ['sales', 'purchases'], true)) {
            throw ValidationException::withMessages([
                'kind' => 'نوع سفارش معتبر نیست.',
            ]);
        }

        return $this->storeCatalogExtension->orderSummaries(
            (int) $workspace->getKey(),
            $actor,
            $kind,
        );
    }

    /** @return array<string, mixed> */
    private function operationsDashboardSummaryOutputSchema(): array
    {
        $order = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['order_number', 'status', 'created_at', 'posted_at'],
            'properties' => [
                'order_number' => ['type' => 'string', 'maxLength' => 64],
                'status' => ['type' => 'string', 'maxLength' => 32],
                'created_at' => ['type' => 'string', 'maxLength' => 40],
                'posted_at' => ['type' => 'string', 'maxLength' => 40],
            ],
        ];
        $movement = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['movement_type', 'product_name', 'quantity', 'unit', 'warehouse_name', 'created_at'],
            'properties' => [
                'movement_type' => ['type' => 'string', 'maxLength' => 40],
                'product_name' => ['type' => 'string', 'maxLength' => 180],
                'quantity' => ['type' => 'string', 'maxLength' => 40],
                'unit' => ['type' => 'string', 'maxLength' => 40],
                'warehouse_name' => ['type' => 'string', 'maxLength' => 150],
                'created_at' => ['type' => 'string', 'maxLength' => 40],
            ],
        ];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => [
                'workspace_name', 'currency', 'scope_note', 'metrics', 'can_manage',
                'can_manage_inventory', 'can_view_financials', 'recent_sales',
                'recent_sales_truncated', 'recent_purchases', 'recent_purchases_truncated',
                'recent_movements', 'recent_movements_truncated',
            ],
            'properties' => [
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'currency' => ['type' => 'string', 'maxLength' => 3],
                'scope_note' => ['type' => 'string', 'maxLength' => 220],
                'metrics' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [
                        'catalog_products_total', 'active_catalog_items', 'active_inventory_products',
                        'visible_warehouses_total', 'visible_active_warehouses_total',
                        'visible_stock_lines_total', 'visible_sales_orders_total',
                        'visible_purchase_orders_total', 'visible_inventory_movements_total',
                        'visible_active_parties_total',
                    ],
                    'properties' => [
                        'catalog_products_total' => ['type' => 'integer', 'minimum' => 0],
                        'active_catalog_items' => ['type' => 'integer', 'minimum' => 0],
                        'active_inventory_products' => ['type' => 'integer', 'minimum' => 0],
                        'visible_warehouses_total' => ['type' => 'integer', 'minimum' => 0],
                        'visible_active_warehouses_total' => ['type' => 'integer', 'minimum' => 0],
                        'visible_stock_lines_total' => ['type' => 'integer', 'minimum' => 0],
                        'visible_sales_orders_total' => ['type' => 'integer', 'minimum' => 0],
                        'visible_purchase_orders_total' => ['type' => 'integer', 'minimum' => 0],
                        'visible_inventory_movements_total' => ['type' => 'integer', 'minimum' => 0],
                        'visible_active_parties_total' => ['type' => 'integer', 'minimum' => 0],
                    ],
                ],
                'can_manage' => ['type' => 'boolean'],
                'can_manage_inventory' => ['type' => 'boolean'],
                'can_view_financials' => ['type' => 'boolean'],
                'recent_sales' => ['type' => 'array', 'maxItems' => 5, 'items' => $order],
                'recent_sales_truncated' => ['type' => 'boolean'],
                'recent_purchases' => ['type' => 'array', 'maxItems' => 5, 'items' => $order],
                'recent_purchases_truncated' => ['type' => 'boolean'],
                'recent_movements' => ['type' => 'array', 'maxItems' => 6, 'items' => $movement],
                'recent_movements_truncated' => ['type' => 'boolean'],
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

        $inventory = $this->sharedOperations->pageData((int) $workspace->getKey(), $actor, 'inventory');
        $purchasing = $this->sharedOperations->pageData((int) $workspace->getKey(), $actor, 'purchasing');
        $records = $inventory['records'];
        $sales = $records['orders'];
        $purchases = $purchasing['records']['orders'];
        $warehouses = $records['warehouses'];
        $movements = $records['movements'];

        $mapOrders = static fn (array $orders): array => array_map(
            static fn (object $order): array => [
                'order_number' => mb_substr((string) $order->number, 0, 64, 'UTF-8'),
                'status' => (string) $order->status,
                'created_at' => (string) $order->created_at,
                'posted_at' => (string) ($order->posted_at ?? ''),
            ],
            array_slice($orders, 0, 5),
        );
        $recentMovements = array_map(
            static fn (object $movement): array => [
                'movement_type' => (string) $movement->type,
                'product_name' => mb_substr((string) $movement->product_name, 0, 180, 'UTF-8'),
                'quantity' => (string) ($movement->entered_quantity ?? $movement->quantity),
                'unit' => mb_substr((string) ($movement->entered_unit_name ?: $movement->stock_unit_name ?: $movement->product_unit ?: ''), 0, 40, 'UTF-8'),
                'warehouse_name' => mb_substr((string) $movement->warehouse_name, 0, 150, 'UTF-8'),
                'created_at' => (string) $movement->created_at,
            ],
            array_slice($movements->items(), 0, 6),
        );
        $salesItems = $sales->items();
        $purchaseItems = $purchases->items();
        $guideCounts = $inventory['guideCounts'] ?? [];

        return [
            'workspace_name' => (string) $inventory['workspace']['name'],
            'currency' => strtoupper((string) $inventory['workspace']['currency']),
            'scope_note' => 'سفارش‌ها، انبارها و گردش موجودی فقط در شعب قابل مشاهده محاسبه شده‌اند؛ شمار کاتالوگ کالا در سطح فضای کاری است.',
            'metrics' => [
                'catalog_products_total' => (int) $records['products']->total(),
                'active_catalog_items' => (int) ($guideCounts['activeCatalogItems'] ?? 0),
                'active_inventory_products' => (int) ($guideCounts['activeInventoryProducts'] ?? 0),
                'visible_warehouses_total' => (int) $warehouses->count(),
                'visible_active_warehouses_total' => (int) $warehouses->where('status', 'active')->count(),
                'visible_stock_lines_total' => (int) $records['balances']->total(),
                'visible_sales_orders_total' => (int) $sales->total(),
                'visible_purchase_orders_total' => (int) $purchases->total(),
                'visible_inventory_movements_total' => (int) $movements->total(),
                'visible_active_parties_total' => (int) ($guideCounts['activeParties'] ?? 0),
            ],
            'can_manage' => (bool) $inventory['canManage'],
            'can_manage_inventory' => (bool) $inventory['canManageInventory'],
            'can_view_financials' => (bool) $inventory['canViewFinancials'],
            'recent_sales' => $mapOrders($salesItems),
            'recent_sales_truncated' => $sales->total() > min(5, count($salesItems)),
            'recent_purchases' => $mapOrders($purchaseItems),
            'recent_purchases_truncated' => $purchases->total() > min(5, count($purchaseItems)),
            'recent_movements' => $recentMovements,
            'recent_movements_truncated' => $movements->total() > count($recentMovements),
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
    private function partyDirectoryPermission(Workspace $workspace): ?string
    {
        try {
            $profile = $this->profileAccess->profile($workspace);
        } catch (AuthorizationException) {
            return null;
        }

        if (($profile['family'] ?? null) === 'contracting') {
            return 'projects.view';
        }

        $businessType = $profile['business_type'] ?? null;
        if (in_array($businessType, ['retail', 'store', 'shop', 'market'], true)) {
            return 'store.view';
        }

        $modules = $profile['modules'] ?? [];
        if (is_array($modules) && array_intersect(['operations', 'inventory'], $modules) !== []) {
            return 'operations.view';
        }

        return null;
    }

    private function previewOperationsPartyDirectory(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $partyKind = $arguments['party_kind'] ?? 'all';
        if (! in_array($partyKind, ['all', 'customer', 'supplier'], true)) {
            throw ValidationException::withMessages([
                'party_kind' => 'نوع طرف تجاری معتبر نیست.',
            ]);
        }

        $status = $arguments['status'] ?? null;
        if ($status !== null && ! in_array($status, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'status' => 'وضعیت طرف تجاری معتبر نیست.',
            ]);
        }

        $directory = $this->sharedOperations->partyDirectoryData(
            (int) $workspace->getKey(),
            $actor,
            [
                'search' => is_string($arguments['search'] ?? null)
                    ? mb_substr(trim($arguments['search']), 0, 100, 'UTF-8')
                    : '',
                'status' => $status,
                'party_kind' => $partyKind === 'all' ? null : $partyKind,
                'page' => max(1, min(1000, (int) ($arguments['page'] ?? 1))),
            ],
        );

        $paginator = data_get($directory, 'records.parties');
        if (! $paginator instanceof LengthAwarePaginator) {
            throw new \LogicException('The party directory returned an invalid pagination result.');
        }

        $parties = $paginator->getCollection()
            ->map(static fn (object $party): array => [
                'party_id' => (int) $party->id,
                'revision' => max(1, (int) ($party->revision ?? 1)),
                'name' => mb_substr((string) $party->name, 0, 180, 'UTF-8'),
                'code' => mb_substr((string) ($party->code ?? ''), 0, 64, 'UTF-8'),
                'type' => (string) $party->type,
                'status' => (string) $party->status,
            ])
            ->values()
            ->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'party_kind' => $partyKind,
            'status' => $status ?? 'all',
            'page' => (int) $paginator->currentPage(),
            'last_page' => max(1, (int) $paginator->lastPage()),
            'per_page' => max(1, min(20, (int) $paginator->perPage())),
            'total' => (int) $paginator->total(),
            'truncated' => $paginator->hasMorePages(),
            'parties' => $parties,
        ];
    }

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
    private function previewWorkspacePayrollTimeEntries(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $data = $this->payrollTimeEntries->pageData($workspace, $actor);
        $entries = collect($data['entries'] ?? []);
        $byType = $entries
            ->groupBy(static fn (array $entry): string => (string) ($entry['type'] ?? 'unknown'))
            ->map(static fn ($group, string $type): array => [
                'type' => mb_substr($type, 0, 24, 'UTF-8'),
                'count' => $group->count(),
                'total_minutes' => (int) $group->sum(static fn (array $entry): int => max(0, (int) ($entry['minutes'] ?? 0))),
            ])
            ->values()
            ->all();
        $byStatus = $entries
            ->groupBy(static fn (array $entry): string => (string) ($entry['status'] ?? 'unknown'))
            ->map(static fn ($group, string $status): array => [
                'status' => mb_substr($status, 0, 24, 'UTF-8'),
                'count' => $group->count(),
            ])
            ->values()
            ->all();

        return [
            'workspace_name' => (string) $workspace->name,
            'sampled_entries' => $entries->count(),
            'truncated' => $entries->count() >= 250,
            'by_type' => $byType,
            'by_status' => $byStatus,
            'draft_periods_available' => min(12, count($data['periods'] ?? [])),
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewFinanceChequeSummary(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $data = $this->chequeManagement->pageData(
            (int) $workspace->getKey(),
            $actor,
            ['page' => 1, 'per_page' => 25],
        );
        $cheques = collect($data['cheques'] ?? []);
        $today = today()->toDateString();
        $nextWeek = today()->addDays(7)->toDateString();

        return [
            'workspace_name' => (string) $workspace->name,
            'total_records' => (int) data_get($data, 'pagination.total', 0),
            'sampled_records' => $cheques->count(),
            'truncated' => (int) data_get($data, 'pagination.total', 0) > $cheques->count(),
            'by_direction' => $cheques
                ->groupBy(static fn (array $cheque): string => (string) ($cheque['direction'] ?? 'unknown'))
                ->map(static fn ($group, string $direction): array => [
                    'direction' => mb_substr($direction, 0, 24, 'UTF-8'),
                    'count' => $group->count(),
                ])
                ->values()
                ->all(),
            'by_status' => $cheques
                ->groupBy(static fn (array $cheque): string => (string) ($cheque['status'] ?? 'unknown'))
                ->map(static fn ($group, string $status): array => [
                    'status' => mb_substr($status, 0, 32, 'UTF-8'),
                    'count' => $group->count(),
                ])
                ->values()
                ->all(),
            'due_buckets' => [
                'past_due_date' => $cheques->filter(static fn (array $cheque): bool => (string) ($cheque['due_date'] ?? '') !== ''
                    && (string) $cheque['due_date'] < $today)->count(),
                'due_within_7_days' => $cheques->filter(static fn (array $cheque): bool => (string) ($cheque['due_date'] ?? '') >= $today
                    && (string) ($cheque['due_date'] ?? '') <= $nextWeek)->count(),
                'later' => $cheques->filter(static fn (array $cheque): bool => (string) ($cheque['due_date'] ?? '') > $nextWeek)->count(),
            ],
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
                'runs.branch_id',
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
                'branch_id' => $run->branch_id === null ? null : (int) $run->branch_id,
                'created_at' => (string) $run->created_at,
            ])
            ->all();

        // Run-level amounts are a separate field group. Recheck compensation
        // access and filter again by its own branch scope before selecting totals.
        $compensationByRun = collect();
        try {
            $compensationScope = $this->payrollAuthorization->branchScope(
                $workspace,
                $actor,
                'payroll.compensation.view',
            );
            $runIds = array_column($recentRuns, 'id');
            if ($runIds !== []) {
                $compensationByRun = DB::table('payroll_runs')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereIn('id', $runIds)
                    ->when($compensationScope !== null, fn ($runs) => $runs->whereIn('branch_id', $compensationScope))
                    ->get([
                        'id', 'gross_total', 'deduction_total', 'tax_total',
                        'employee_insurance_total', 'employer_insurance_total', 'net_total',
                    ])
                    ->keyBy('id');
            }
        } catch (AuthorizationException) {
            // payroll.view remains enough for operational run status, not amounts.
        }

        $recentRuns = collect($recentRuns)->map(static function (array $run) use ($compensationByRun): array {
            $totals = $compensationByRun->get($run['id']);
            unset($run['branch_id']);
            if ($totals !== null) {
                $run['financial_totals'] = [
                    'gross_total' => (string) $totals->gross_total,
                    'deduction_total' => (string) $totals->deduction_total,
                    'tax_total' => (string) $totals->tax_total,
                    'employee_insurance_total' => (string) $totals->employee_insurance_total,
                    'employer_insurance_total' => (string) $totals->employer_insurance_total,
                    'net_total' => (string) $totals->net_total,
                ];
            }

            return $run;
        })->all();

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
    private function previewOperationsCashShifts(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        return $this->sharedOperations->cashShiftDirectoryData(
            (int) $workspace->getKey(),
            $actor,
        );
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
            'operation' => 'projects.project.create',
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

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeStoreVariantCreation(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $variantId = $this->storeCatalogExtension->createVariant(
            (int) $workspace->getKey(),
            (int) $arguments['parent_product_id'],
            $actor,
            [
                'name' => trim((string) $arguments['name']),
                'barcode' => trim((string) ($arguments['barcode'] ?? '')),
                'attributes' => $this->validatedStoreVariantAttributes($arguments['attributes'] ?? []),
                'idempotency_key' => $this->actionIdempotencyKey($trustedContext),
            ],
        );

        return $this->storeVariantResult((int) $workspace->getKey(), $variantId, (int) $arguments['parent_product_id'], $actor);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeStoreVariantUpdate(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $variantId = (int) $arguments['variant_id'];
        $detail = $this->storeCatalogExtension->productDetail(
            (int) $workspace->getKey(),
            $variantId,
            $actor,
        );
        $variant = is_array($detail['product'] ?? null) ? $detail['product'] : [];
        $parentProductId = (int) ($variant['parentProductId'] ?? 0);
        if ($parentProductId < 1) {
            throw ValidationException::withMessages([
                'variant_id' => 'ویرایش فقط برای تنوع کالا مجاز است.',
            ]);
        }

        $this->storeCatalogExtension->updateVariant(
            (int) $workspace->getKey(),
            $variantId,
            $actor,
            (int) $arguments['expected_revision'],
            [
                'name' => trim((string) $arguments['name']),
                'barcode' => trim((string) $arguments['barcode']),
                'attributes' => $this->validatedStoreVariantAttributes($arguments['attributes']),
                'idempotency_key' => $this->actionIdempotencyKey($trustedContext),
            ],
        );

        return $this->storeVariantResult((int) $workspace->getKey(), $variantId, $parentProductId, $actor);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeStoreVariantStatus(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $variantId = (int) $arguments['variant_id'];
        $detail = $this->storeCatalogExtension->productDetail(
            (int) $workspace->getKey(),
            $variantId,
            $actor,
        );
        $variant = is_array($detail['product'] ?? null) ? $detail['product'] : [];
        $parentProductId = (int) ($variant['parentProductId'] ?? 0);
        if ($parentProductId < 1) {
            throw ValidationException::withMessages([
                'variant_id' => 'تغییر وضعیت فقط برای تنوع کالا مجاز است.',
            ]);
        }

        $this->storeCatalogExtension->setVariantStatus(
            (int) $workspace->getKey(),
            $variantId,
            $actor,
            (int) $arguments['expected_revision'],
            (string) $arguments['status'],
            $this->actionIdempotencyKey($trustedContext),
        );

        return $this->storeVariantResult((int) $workspace->getKey(), $variantId, $parentProductId, $actor);
    }

    /**
     * @return array<string, mixed>
     */
    private function storeVariantResult(int $workspaceId, int $variantId, int $parentProductId, User $actor): array
    {
        $detail = $this->storeCatalogExtension->productDetail($workspaceId, $variantId, $actor);
        $variant = is_array($detail['product'] ?? null) ? $detail['product'] : [];

        if ($variant === [] || (int) ($variant['parentProductId'] ?? 0) !== $parentProductId) {
            throw new AuthorizationException('The variant is outside the authorized parent product.');
        }

        return [
            'variant_id' => (int) $variant['id'],
            'parent_product_id' => $parentProductId,
            'name' => mb_substr((string) ($variant['name'] ?? ''), 0, 180, 'UTF-8'),
            'sku' => mb_substr((string) ($variant['sku'] ?? ''), 0, 80, 'UTF-8'),
            'barcode' => mb_substr((string) ($variant['barcode'] ?? ''), 0, 100, 'UTF-8'),
            'attributes' => $this->safeStoreVariantAttributes($variant['attributes'] ?? []),
            'status' => in_array(($variant['status'] ?? null), ['active', 'inactive'], true)
                ? (string) $variant['status']
                : 'inactive',
            'revision' => max(1, (int) ($variant['revision'] ?? 1)),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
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
    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewProjectDashboardSummary(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        return $this->projects->dashboardSummary((int) $workspace->getKey(), $actor);
    }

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

    /**
     * Load one project using the same scoped domain service used by the project page.
     *
     * @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array{workspace: Workspace, details: array<string, mixed>, project: object}
     */
    private function projectReadContext(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $projectId = (int) ($arguments['project_id'] ?? 0);
        if ($projectId < 1) {
            throw ValidationException::withMessages([
                'project_id' => 'یک پروژه معتبر را از فهرست پروژه‌های مجاز انتخاب کنید.',
            ]);
        }

        $details = $this->projects->dashboard(
            (int) $workspace->getKey(),
            $projectId,
            $actor,
        );
        $project = $details['project'] ?? null;
        if (! is_object($project)) {
            throw (new ModelNotFoundException)->setModel(Workspace::class, [$workspace->getKey()]);
        }

        return ['workspace' => $workspace, 'details' => $details, 'project' => $project];
    }

    /** @param  array<string, mixed>  $1 */
    private function projectReadLimit(array $arguments): int
    {
        $limit = (int) ($arguments['limit'] ?? 50);
        if ($limit < 1 || $limit > 50) {
            throw ValidationException::withMessages([
                'limit' => 'تعداد رکوردهای درخواستی باید بین ۱ تا ۵۰ باشد.',
            ]);
        }

        return $limit;
    }

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    private function previewProjectProgressReportDetails(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $limit = $this->projectReadLimit($arguments);
        $details = $this->projects->assistantProgressReportDetails(
            (int) $workspace->getKey(),
            (int) ($arguments['project_id'] ?? 0),
            (int) ($arguments['report_id'] ?? 0),
            $actor,
            $limit,
        );
        $projectTitle = (string) ($details['project_title'] ?? '');

        $report = [
            'report_number' => (string) ($details['report_number'] ?? ''),
            'period_start' => (string) ($details['period_start'] ?? ''),
            'period_end' => (string) ($details['period_end'] ?? ''),
            'status' => (string) ($details['status'] ?? ''),
            'summary' => (string) ($details['summary'] ?? ''),
            'physical_progress_percent' => (string) ($details['physical_progress_percent'] ?? '0.0000'),
        ];

        foreach ([
            'financial_progress_percent',
            'correction_of_report_number',
            'submitted_at',
            'approved_at',
            'rejected_at',
            'rejection_reason',
        ] as $optionalField) {
            if (array_key_exists($optionalField, $details) && $details[$optionalField] !== null) {
                $report[$optionalField] = $details[$optionalField];
            }
        }

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'project_title' => mb_substr($projectTitle, 0, 180, 'UTF-8'),
            'report' => $report,
            'item_total' => max(0, (int) ($details['items_total'] ?? 0)),
            'items_truncated' => (bool) ($details['items_truncated'] ?? false),
            'items' => array_values(is_array($details['items'] ?? null) ? $details['items'] : []),
        ];
    }

    private function previewProjectDailyLogs(array $arguments, array $trustedContext): array
    {
        ['workspace' => $workspace, 'details' => $details, 'project' => $project] = $this->projectReadContext($arguments, $trustedContext);
        $limit = $this->projectReadLimit($arguments);
        $rows = collect($details['dailyLogs'] ?? []);
        $items = $rows->take($limit)->map(static fn (object $log): array => [
            'log_date' => mb_substr((string) ($log->log_date ?? ''), 0, 10, 'UTF-8'),
            'work_description' => mb_substr((string) ($log->work_description ?? ''), 0, 1200, 'UTF-8'),
            'issues' => mb_substr((string) ($log->issues ?? ''), 0, 800, 'UTF-8'),
            'weather' => mb_substr((string) ($log->weather ?? ''), 0, 120, 'UTF-8'),
            'workforce_count' => isset($log->workforce_count) ? max(0, (int) $log->workforce_count) : 0,
        ])->values()->all();
        $sampleCount = $rows->count();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'project_title' => mb_substr((string) ($project->title ?? ''), 0, 180, 'UTF-8'),
            'total' => $sampleCount,
            'truncated' => $sampleCount > count($items) || $sampleCount >= 100,
            'logs' => $items,
        ];
    }

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    private function previewProjectProgressReports(array $arguments, array $trustedContext): array
    {
        ['workspace' => $workspace, 'details' => $details, 'project' => $project] = $this->projectReadContext($arguments, $trustedContext);
        $limit = $this->projectReadLimit($arguments);
        $rows = collect($details['progressReports'] ?? []);
        $items = $rows->take($limit)->map(function (object $report): array {
            $item = [
                'report_id' => (int) $report->id,
                'report_number' => mb_substr((string) ($report->report_number ?? ''), 0, 64, 'UTF-8'),
                'period_start' => mb_substr((string) ($report->period_start ?? ''), 0, 10, 'UTF-8'),
                'period_end' => mb_substr((string) ($report->period_end ?? ''), 0, 10, 'UTF-8'),
                'status' => mb_substr((string) ($report->status ?? ''), 0, 24, 'UTF-8'),
                'summary' => mb_substr((string) ($report->summary ?? ''), 0, 1200, 'UTF-8'),
                'physical_progress_percent' => $this->fixedDecimal($report->weighted_physical_progress ?? '0'),
            ];
            if (($report->weighted_financial_progress ?? null) !== null) {
                $item['financial_progress_percent'] = $this->fixedDecimal($report->weighted_financial_progress);
            }
            if (($report->correction_of_report_number ?? null) !== null) {
                $item['correction_of_report_number'] = mb_substr((string) $report->correction_of_report_number, 0, 64, 'UTF-8');
            }
            foreach (['submitted_at', 'approved_at', 'rejected_at'] as $dateField) {
                if (($report->{$dateField} ?? null) !== null) {
                    $item[$dateField] = mb_substr((string) $report->{$dateField}, 0, 40, 'UTF-8');
                }
            }
            if (($report->rejection_reason ?? null) !== null && $report->rejection_reason !== '') {
                $item['rejection_reason'] = mb_substr((string) $report->rejection_reason, 0, 1000, 'UTF-8');
            }

            return $item;
        })->values()->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'project_title' => mb_substr((string) ($project->title ?? ''), 0, 180, 'UTF-8'),
            'total' => $rows->count(),
            'truncated' => $rows->count() > count($items),
            'reports' => $items,
        ];
    }

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    private function previewProjectContracts(array $arguments, array $trustedContext): array
    {
        ['workspace' => $workspace, 'details' => $details, 'project' => $project] = $this->projectReadContext($arguments, $trustedContext);
        if (($details['canViewFinance'] ?? false) !== true) {
            throw new AuthorizationException('برای مشاهده قراردادهای پروژه مجوز مشاهده مالی لازم است.');
        }

        $limit = $this->projectReadLimit($arguments);
        $rows = collect($details['contracts'] ?? []);
        $revisions = collect($details['contractRevisions'] ?? []);
        $items = $rows->take($limit)->map(static function (object $contract) use ($revisions): array {
            $item = [
                'contract_id' => (int) $contract->id,
                'contract_number' => mb_substr((string) ($contract->contract_number ?? ''), 0, 80, 'UTF-8'),
                'contract_type' => mb_substr((string) ($contract->contract_type ?? ''), 0, 24, 'UTF-8'),
                'status' => mb_substr((string) ($contract->status ?? ''), 0, 24, 'UTF-8'),
            ];
            $revision = $revisions->first(
                static fn (object $candidate): bool => (int) ($candidate->contract_id ?? 0) === (int) $contract->id,
            );
            if ($revision !== null) {
                $item['latest_revision'] = [
                    'revision_number' => max(1, (int) ($revision->revision_number ?? 1)),
                    'status' => mb_substr((string) ($revision->status ?? ''), 0, 24, 'UTF-8'),
                    'contract_amount' => Decimal::add((string) ($revision->contract_amount ?? '0'), '0'),
                    'currency' => strtoupper(mb_substr((string) ($revision->currency ?? ''), 0, 3, 'UTF-8')),
                    'advance_percent' => Decimal::add((string) ($revision->advance_percent ?? '0'), '0'),
                    'retention_percent' => Decimal::add((string) ($revision->retention_percent ?? '0'), '0'),
                    'starts_on' => mb_substr((string) ($revision->starts_on ?? ''), 0, 10, 'UTF-8'),
                    'ends_on' => mb_substr((string) ($revision->ends_on ?? ''), 0, 10, 'UTF-8'),
                ];
            }

            return $item;
        })->values()->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'project_title' => mb_substr((string) ($project->title ?? ''), 0, 180, 'UTF-8'),
            'total' => $rows->count(),
            'truncated' => $rows->count() > count($items),
            'contracts' => $items,
        ];
    }

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    private function previewProjectValuations(array $arguments, array $trustedContext): array
    {
        ['workspace' => $workspace, 'details' => $details, 'project' => $project] = $this->projectReadContext($arguments, $trustedContext);
        if (($details['canViewFinance'] ?? false) !== true) {
            throw new AuthorizationException('برای مشاهده صورت‌وضعیت‌های پروژه مجوز مشاهده مالی لازم است.');
        }

        $limit = $this->projectReadLimit($arguments);
        $rows = collect($details['valuations'] ?? []);
        $items = $rows->take($limit)->map(static fn (object $valuation): array => [
            'valuation_id' => (int) $valuation->id,
            'contract_id' => (int) $valuation->contract_id,
            'valuation_number' => mb_substr((string) ($valuation->valuation_number ?? ''), 0, 64, 'UTF-8'),
            'valuation_type' => mb_substr((string) ($valuation->valuation_type ?? ''), 0, 24, 'UTF-8'),
            'period_start' => mb_substr((string) ($valuation->period_start ?? ''), 0, 10, 'UTF-8'),
            'period_end' => mb_substr((string) ($valuation->period_end ?? ''), 0, 10, 'UTF-8'),
            'due_on' => mb_substr((string) ($valuation->due_on ?? ''), 0, 10, 'UTF-8'),
            'status' => mb_substr((string) ($valuation->status ?? ''), 0, 24, 'UTF-8'),
            'gross_amount' => Decimal::add((string) ($valuation->gross_amount ?? '0'), '0'),
            'net_amount' => Decimal::add((string) ($valuation->net_amount ?? '0'), '0'),
            'received_amount' => Decimal::add((string) ($valuation->received_amount ?? '0'), '0'),
            'retention_amount' => Decimal::add((string) ($valuation->retention_amount ?? '0'), '0'),
            'remaining_payable_amount' => Decimal::add((string) ($valuation->remaining_payable_amount ?? '0'), '0'),
            'has_active_correction' => (bool) ($valuation->has_active_correction ?? false),
        ])->values()->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'project_title' => mb_substr((string) ($project->title ?? ''), 0, 180, 'UTF-8'),
            'total' => $rows->count(),
            'truncated' => $rows->count() > count($items),
            'valuations' => $items,
        ];
    }

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    private function previewProjectDocuments(array $arguments, array $trustedContext): array
    {
        ['workspace' => $workspace, 'details' => $details, 'project' => $project] = $this->projectReadContext($arguments, $trustedContext);
        $limit = $this->projectReadLimit($arguments);
        $rows = collect($details['documents'] ?? []);
        $items = $rows->take($limit)->map(static function (object $document): array {
            $item = [
                'document_id' => (int) $document->id,
                'name' => mb_substr((string) ($document->original_name ?? ''), 0, 255, 'UTF-8'),
                'mime_type' => mb_substr((string) ($document->mime_type ?? ''), 0, 120, 'UTF-8'),
                'size_bytes' => max(1, (int) ($document->size_bytes ?? 1)),
                'created_at' => mb_substr((string) ($document->created_at ?? ''), 0, 40, 'UTF-8'),
            ];
            if (($document->progress_report_id ?? null) !== null) {
                $item['progress_report_id'] = (int) $document->progress_report_id;
            }

            return $item;
        })->values()->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'project_title' => mb_substr((string) ($project->title ?? ''), 0, 180, 'UTF-8'),
            'total' => $rows->count(),
            'truncated' => $rows->count() > count($items),
            'documents' => $items,
        ];
    }

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    private function previewProjectWbs(array $arguments, array $trustedContext): array
    {
        ['workspace' => $workspace, 'details' => $details, 'project' => $project] = $this->projectReadContext($arguments, $trustedContext);
        $limit = $this->projectReadLimit($arguments);
        $revisions = collect($details['wbsRevisions'] ?? []);
        $revisionItems = $revisions->take($limit)->map(static function (object $revision): array {
            $item = [
                'revision_number' => max(1, (int) ($revision->revision_number ?? 1)),
                'status' => mb_substr((string) ($revision->status ?? ''), 0, 24, 'UTF-8'),
                'change_reason' => mb_substr((string) ($revision->change_reason ?? ''), 0, 2000, 'UTF-8'),
                'created_at' => mb_substr((string) ($revision->created_at ?? ''), 0, 40, 'UTF-8'),
            ];

            if (($revision->approved_at ?? null) !== null) {
                $item['approved_at'] = mb_substr((string) $revision->approved_at, 0, 40, 'UTF-8');
            }

            return $item;
        })->values()->all();

        $stageRows = collect($details['wbsStages'] ?? []);
        $stagesById = $stageRows->keyBy(static fn (object $stage): int => (int) $stage->id);
        $stageItems = $stageRows->take($limit)->map(function (object $stage) use ($stagesById): array {
            $item = [
                'code' => mb_substr((string) ($stage->code ?? ''), 0, 64, 'UTF-8'),
                'title' => mb_substr((string) ($stage->title ?? ''), 0, 180, 'UTF-8'),
                'status' => mb_substr((string) ($stage->status ?? ''), 0, 24, 'UTF-8'),
                'weight_percent' => $this->fixedDecimal($stage->weight_percent ?? '0'),
            ];

            $parentId = (int) ($stage->parent_stage_id ?? 0);
            $parent = $parentId > 0 ? $stagesById->get($parentId) : null;
            if ($parent !== null) {
                $item['parent_stage_code'] = mb_substr((string) ($parent->code ?? ''), 0, 64, 'UTF-8');
            }

            foreach (['planned_start_on', 'planned_finish_on'] as $dateField) {
                if (($stage->{$dateField} ?? null) !== null) {
                    $item[$dateField] = mb_substr((string) $stage->{$dateField}, 0, 10, 'UTF-8');
                }
            }

            return $item;
        })->values()->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'project_title' => mb_substr((string) ($project->title ?? ''), 0, 180, 'UTF-8'),
            'revision_total' => $revisions->count(),
            'revisions_truncated' => $revisions->count() > count($revisionItems),
            'revisions' => $revisionItems,
            'stage_total' => $stageRows->count(),
            'stages_truncated' => $stageRows->count() > count($stageItems),
            'stages' => $stageItems,
        ];
    }

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    private function previewManufacturingReferenceData(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $data = $this->manufacturing->pageData((int) $workspace->getKey(), $actor);
        $limit = 50;
        $products = collect($data['products'] ?? [])
            ->filter(static fn (object $product): bool => (int) ($product->unit_id ?? 0) > 0)
            ->values();
        $warehouses = collect($data['warehouses'] ?? []);
        $centers = collect($data['workCenters'] ?? []);
        $stations = collect($data['workStations'] ?? []);
        $boms = collect($data['boms'] ?? []);

        $toText = static fn (mixed $value, int $max = 180): string => mb_substr(
            trim((string) ($value ?? '')),
            0,
            $max,
            'UTF-8',
        );

        $productRows = $products->take($limit)->map(static fn (object $product): array => [
            'selector_id' => (int) $product->id,
            'sku' => $toText($product->sku ?? '', 100),
            'name' => $toText($product->name ?? ''),
            'unit' => $toText($product->unit ?? '', 40),
            'unit_id' => (int) $product->unit_id,
        ])->values()->all();

        $warehouseRows = $warehouses->take($limit)->map(static fn (object $warehouse): array => [
            'selector_id' => (int) $warehouse->id,
            'code' => $toText($warehouse->code ?? '', 64),
            'name' => $toText($warehouse->name ?? ''),
        ])->values()->all();

        $centerRows = $centers->take($limit)->map(static fn (object $center): array => [
            'selector_id' => (int) $center->id,
            'code' => $toText($center->code ?? '', 64),
            'name' => $toText($center->name ?? '', 160),
            'minutes_per_shift' => max(1, min(1440, (int) ($center->minutes_per_shift ?? 480))),
            'shifts_per_day' => max(1, min(4, (int) ($center->shifts_per_day ?? 1))),
        ])->values()->all();

        $stationRows = $stations->take($limit)->map(static fn (object $station): array => [
            'selector_id' => (int) $station->id,
            'work_center_id' => (int) $station->work_center_id,
            'code' => $toText($station->code ?? '', 64),
            'name' => $toText($station->name ?? '', 160),
        ])->values()->all();

        $bomRows = $boms->take($limit)->map(function (object $bom) use ($toText): array {
            $row = [
                'selector_id' => (int) $bom->id,
                'product_selector_id' => (int) $bom->product_id,
                'product_name' => $toText($bom->product_name ?? ''),
                'sku' => $toText($bom->sku ?? '', 100),
                'version' => max(1, (int) ($bom->version ?? 1)),
                'status' => $toText($bom->status ?? '', 24),
                'output_quantity' => $this->fixedDecimal($bom->output_quantity ?? '0'),
                'yield_percent' => $this->fixedDecimal($bom->yield_percent ?? '0'),
                'allowed_scrap_percent' => $this->fixedDecimal($bom->allowed_scrap_percent ?? '0'),
            ];
            foreach (['valid_from', 'valid_until'] as $dateField) {
                if (($bom->{$dateField} ?? null) !== null) {
                    $row[$dateField] = $toText($bom->{$dateField}, 10);
                }
            }

            return $row;
        })->values()->all();

        return [
            'workspace_name' => $toText($data['workspace']['name'] ?? ''),
            'products_total' => $products->count(),
            'products_truncated' => $products->count() > count($productRows),
            'products' => $productRows,
            'warehouses_total' => $warehouses->count(),
            'warehouses_truncated' => $warehouses->count() > count($warehouseRows),
            'warehouses' => $warehouseRows,
            'work_centers_total' => $centers->count(),
            'work_centers_truncated' => $centers->count() > count($centerRows),
            'work_centers' => $centerRows,
            'work_stations_total' => $stations->count(),
            'work_stations_truncated' => $stations->count() > count($stationRows),
            'work_stations' => $stationRows,
            'boms_total' => $boms->count(),
            'boms_truncated' => $boms->count() > count($bomRows) || $boms->count() >= 100,
            'boms' => $bomRows,
        ];
    }

    private function previewManufacturingDashboardSummary(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        // ManufacturingService is the authority for branch-limited data and
        // independently removes financial fields when finance.view is absent.
        $data = $this->manufacturing->pageData((int) $workspace->getKey(), $actor);
        $schedule = (array) ($data['scheduleSummary'] ?? []);
        $allCenters = collect($data['workCenters'] ?? []);
        $centerRows = $allCenters->take(20)->map(static fn (object $center): array => [
            'name' => mb_substr(trim((string) ($center->name ?? '')), 0, 160, 'UTF-8'),
            'planned_backlog_minutes' => (string) ($center->planned_backlog_minutes ?? '0.0000'),
            'weekly_capacity_minutes' => max(0, (int) ($center->weekly_capacity_minutes ?? 0)),
            'daily_capacity_minutes' => max(0, (int) ($center->daily_capacity_minutes ?? 0)),
        ])->values()->all();

        $dailyForecast = $allCenters
            ->flatMap(static fn (object $center): array => is_array($center->capacity_forecast ?? null)
                ? $center->capacity_forecast
                : [])
            ->groupBy('date')
            ->sortKeys()
            ->take(14)
            ->map(static function ($rows, string $date): array {
                $capacity = $rows->reduce(
                    static fn (string $total, array $row): string => Decimal::add(
                        $total,
                        (string) ($row['capacity_minutes'] ?? '0'),
                    ),
                    '0.0000',
                );
                $used = $rows->reduce(
                    static fn (string $total, array $row): string => Decimal::add(
                        $total,
                        (string) ($row['used_minutes'] ?? '0'),
                    ),
                    '0.0000',
                );
                $remaining = $rows->reduce(
                    static fn (string $total, array $row): string => Decimal::add(
                        $total,
                        (string) ($row['remaining_minutes'] ?? '0'),
                    ),
                    '0.0000',
                );

                return [
                    'date' => (string) $date,
                    'working_centers' => $rows->filter(static fn (array $row): bool => ($row['is_working_day'] ?? false) === true
                        && (int) ($row['capacity_minutes'] ?? 0) > 0)->count(),
                    'capacity_minutes' => $capacity,
                    'used_minutes' => $used,
                    'remaining_minutes' => $remaining,
                    'overloaded_centers' => $rows->filter(static fn (array $row): bool => ($row['is_over_capacity'] ?? false) === true)->count(),
                ];
            })
            ->values()
            ->all();

        $policy = (string) data_get($data, 'costingPolicy.inventory_valuation_method', 'unselected');
        if (! in_array($policy, ['unselected', 'moving_weighted_average'], true)) {
            $policy = 'unselected';
        }

        $result = [
            'workspace_name' => mb_substr((string) data_get($data, 'workspace.name', ''), 0, 180, 'UTF-8'),
            'as_of_date' => (string) ($data['asOfDate'] ?? today()->toDateString()),
            'schedule' => [
                'active' => max(0, (int) ($schedule['active'] ?? 0)),
                'overdue' => max(0, (int) ($schedule['overdue'] ?? 0)),
                'due_soon' => max(0, (int) ($schedule['due_soon'] ?? 0)),
                'completed_late' => max(0, (int) ($schedule['completed_late'] ?? 0)),
                'completed_on_time' => max(0, (int) ($schedule['completed_on_time'] ?? 0)),
            ],
            'work_centers_total' => $allCenters->count(),
            'work_centers_truncated' => $allCenters->count() > count($centerRows),
            'work_centers' => $centerRows,
            'capacity_forecast' => $dailyForecast,
            'costing_policy' => $policy,
        ];

        $conversionCosts = $data['conversionCostSummary'] ?? null;
        if (is_array($conversionCosts)) {
            $result['conversion_cost_summary'] = [
                'currency' => strtoupper(mb_substr((string) ($conversionCosts['currency'] ?? ''), 0, 3, 'UTF-8')),
                'planned_labor' => $this->fixedDecimal($conversionCosts['planned_labor'] ?? '0'),
                'planned_overhead' => $this->fixedDecimal($conversionCosts['planned_overhead'] ?? '0'),
                'planned_total' => $this->fixedDecimal($conversionCosts['planned_total'] ?? '0'),
                'actual_labor' => $this->fixedDecimal($conversionCosts['actual_labor'] ?? '0'),
                'actual_overhead' => $this->fixedDecimal($conversionCosts['actual_overhead'] ?? '0'),
                'actual_operation' => $this->fixedDecimal($conversionCosts['actual_operation'] ?? '0'),
                'actual_total' => $this->fixedDecimal($conversionCosts['actual_total'] ?? '0'),
                'variance' => $this->fixedDecimal($conversionCosts['variance'] ?? '0'),
            ];
        }

        return $result;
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

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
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

        $result = [
            'order' => [
                'order_number' => $label($order->order_number ?? ''),
                'product_name' => $label($order->product_name ?? ''),
                'planned_quantity' => $this->fixedDecimal($order->planned_quantity ?? '0'),
                'produced_quantity' => $this->fixedDecimal($order->produced_quantity ?? '0'),
                'status' => $label($order->status ?? '', 32),
                'schedule_status' => in_array(
                    $order->schedule_status ?? null,
                    ['not_scheduled', 'late', 'early', 'on_time', 'past_due_date', 'on_track'],
                    true,
                ) ? $order->schedule_status : 'not_scheduled',
                'planned_finish_on' => $label($order->planned_finish_on ?? '', 10),
            ],
            'materials' => collect($details['materials'] ?? [])
                ->take(50)
                ->map(fn (object $material): array => [
                    'selector_id' => (int) ($material->id ?? 0),
                    'product_name' => $label($material->product_name ?? ''),
                    'sku' => $label($material->sku ?? '', 100),
                    'required_quantity' => $this->fixedDecimal($material->required_quantity ?? '0'),
                    'reserved_quantity' => $this->fixedDecimal($material->reserved_quantity ?? '0'),
                    'consumed_quantity' => $this->fixedDecimal($material->consumed_quantity ?? '0'),
                    'scrap_quantity' => $this->fixedDecimal($material->scrap_quantity ?? '0'),
                    'remaining_required_quantity' => $this->fixedDecimal($material->remaining_required_quantity ?? '0'),
                ])
                ->values()
                ->all(),
            'operations' => collect($details['operations'] ?? [])
                ->take(50)
                ->map(fn (object $operation): array => [
                    'selector_id' => (int) ($operation->id ?? 0),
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

        try {
            $this->payrollAuthorization->assertBranchAccess(
                $workspace,
                $actor,
                'payroll.view',
                isset($order->branch_id) ? (int) $order->branch_id : null,
            );
            $eligibleOperators = collect($details['operators'] ?? [])
                ->map(fn (object $operator): string => $label($operator->name ?? ''))
                ->filter(static fn (string $name): bool => $name !== '')
                ->unique()
                ->values();
            $timeLogs = collect($details['timeLogs'] ?? []);
            $operationNames = collect($details['operations'] ?? [])
                ->mapWithKeys(fn (object $operation): array => [
                    (int) ($operation->id ?? 0) => $label($operation->name ?? ''),
                ]);
            $result['employees'] = [
                'eligible_operators_total' => $eligibleOperators->count(),
                'eligible_operators_truncated' => $eligibleOperators->count() > 100,
                'eligible_operators' => $eligibleOperators->take(100)->all(),
                'time_logs_total' => $timeLogs->count(),
                'time_logs_truncated' => $timeLogs->count() > 100,
                'time_logs' => $timeLogs->take(100)->map(fn (object $log): array => [
                    'employee_name' => $label($log->operator_name ?? ''),
                    'operation_name' => $operationNames->get((int) ($log->operation_id ?? 0), ''),
                    'started_at' => $label($log->started_at ?? '', 40),
                    'ended_at' => $label($log->ended_at ?? '', 40),
                    'minutes' => $this->fixedDecimal($log->minutes ?? '0'),
                ])->values()->all(),
            ];
        } catch (AuthorizationException) {
            // Omit staff details when payroll permission or branch scope is absent.
        }

        if (($details['canViewFinance'] ?? false) === true) {
            $costEntries = collect($details['costs'] ?? []);
            $wipEntries = collect($details['wipEntries'] ?? []);
            $result['financial'] = [
                'currency' => strtoupper($label($details['currency'] ?? '', 3)),
                'direct_cost_total' => $this->fixedDecimal($details['directCostTotal'] ?? '0'),
                'direct_cost_by_type' => collect($details['directCostByType'] ?? [])
                    ->map(fn (mixed $amount, string $type): array => [
                        'cost_type' => $label($type, 24),
                        'amount' => $this->fixedDecimal($amount),
                    ])->values()->all(),
                'planned_labor_cost' => $this->fixedDecimal($details['plannedLaborCost'] ?? '0'),
                'planned_overhead_cost' => $this->fixedDecimal($details['plannedOverheadCost'] ?? '0'),
                'planned_conversion_cost' => $this->fixedDecimal($details['plannedConversionCost'] ?? '0'),
                'actual_conversion_cost' => $this->fixedDecimal($details['actualConversionCost'] ?? '0'),
                'conversion_cost_variance' => $this->fixedDecimal($details['conversionCostVariance'] ?? '0'),
                'wip_debit_total' => $this->fixedDecimal($details['wipDebitTotal'] ?? '0'),
                'wip_credit_total' => $this->fixedDecimal($details['wipCreditTotal'] ?? '0'),
                'wip_balance' => $this->fixedDecimal($details['wipBalance'] ?? '0'),
                'cost_entries_total' => $costEntries->count(),
                'cost_entries_truncated' => $costEntries->count() > 100,
                'cost_entries' => $costEntries->take(100)->map(fn (object $entry): array => [
                    'cost_type' => $label($entry->cost_type ?? '', 24),
                    'amount' => $this->fixedDecimal($entry->amount ?? '0'),
                    'currency' => strtoupper($label($entry->currency ?? $details['currency'] ?? '', 3)),
                ])->values()->all(),
                'wip_entries_total' => $wipEntries->count(),
                'wip_entries_truncated' => $wipEntries->count() > 100,
                'wip_entries' => $wipEntries->take(100)->map(fn (object $entry): array => [
                    'entry_type' => $label($entry->entry_type ?? '', 24),
                    'quantity' => $this->fixedDecimal($entry->quantity ?? '0'),
                    'unit_cost' => $this->fixedDecimal($entry->unit_cost ?? '0'),
                    'amount' => $this->fixedDecimal($entry->amount ?? '0'),
                    'currency' => strtoupper($label($entry->currency ?? '', 3)),
                    'occurred_at' => $label($entry->occurred_at ?? $entry->created_at ?? '', 40),
                    'reversed_quantity' => $this->fixedDecimal($entry->reversed_quantity ?? '0'),
                    'reversed_amount' => $this->fixedDecimal($entry->reversed_amount ?? '0'),
                    'remaining_reversible_quantity' => $this->fixedDecimal($entry->remaining_reversible_quantity ?? '0'),
                    'remaining_reversible_amount' => $this->fixedDecimal($entry->remaining_reversible_amount ?? '0'),
                ])->values()->all(),
            ];
        }

        return $result;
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

    /** @param  array<string, mixed>  $1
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
                                    'project_count' => ['type' => 'integer', 'minimum' => 0],
                                    'budget_total' => ['type' => 'string', 'maxLength' => 40],
                                    'income_total' => ['type' => 'string', 'maxLength' => 40],
                                    'expense_total' => ['type' => 'string', 'maxLength' => 40],
                                    'profit_total' => ['type' => 'string', 'maxLength' => 40],
                                ],
                            ],
                        ],
                        'financial_summary_truncated' => ['type' => 'boolean'],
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
                'description' => 'Read one authorized project overview after resolving its exact project_id from projects.list.read. ProjectAccountingService rechecks Workspace membership, project visibility and branch scope. Returns project schedule, physical progress and bounded WBS stage status only; financial values, partner contacts, documents and payment details are excluded.',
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
                'key' => 'projects.progress.report.details.read',
                'version' => '1.0.0',
                'description' => 'Read one authorized project progress report and its bounded stage-level progress items. Financial progress appears only when the actor has finance.view; submitter and approver identities are never returned.',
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
                    'required' => ['project_id', 'report_id'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'report_id' => ['type' => 'integer', 'minimum' => 1],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'project_title', 'report', 'item_total', 'items_truncated', 'items'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'project_title' => ['type' => 'string', 'maxLength' => 180],
                        'report' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['report_number', 'period_start', 'period_end', 'status', 'summary', 'physical_progress_percent'],
                            'properties' => [
                                'report_number' => ['type' => 'string', 'maxLength' => 64],
                                'period_start' => ['type' => 'string', 'maxLength' => 10],
                                'period_end' => ['type' => 'string', 'maxLength' => 10],
                                'status' => ['type' => 'string', 'maxLength' => 24],
                                'summary' => ['type' => 'string', 'maxLength' => 1200],
                                'physical_progress_percent' => ['type' => 'string', 'maxLength' => 40],
                                'financial_progress_percent' => ['type' => 'string', 'maxLength' => 40],
                                'correction_of_report_number' => ['type' => 'string', 'maxLength' => 64],
                                'submitted_at' => ['type' => 'string', 'maxLength' => 40],
                                'approved_at' => ['type' => 'string', 'maxLength' => 40],
                                'rejected_at' => ['type' => 'string', 'maxLength' => 40],
                                'rejection_reason' => ['type' => 'string', 'maxLength' => 1000],
                            ],
                        ],
                        'item_total' => ['type' => 'integer', 'minimum' => 0],
                        'items_truncated' => ['type' => 'boolean'],
                        'items' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['stage_code', 'stage_title', 'physical_progress_percent', 'notes'],
                                'properties' => [
                                    'stage_code' => ['type' => 'string', 'maxLength' => 64],
                                    'stage_title' => ['type' => 'string', 'maxLength' => 180],
                                    'physical_progress_percent' => ['type' => 'string', 'maxLength' => 40],
                                    'financial_progress_percent' => ['type' => 'string', 'maxLength' => 40],
                                    'notes' => ['type' => 'string', 'maxLength' => 500],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.daily.logs.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded list of project daily work logs. The result excludes creator identities, internal IDs, hashes, idempotency keys and other persistence metadata.',
                'operation' => 'read',
                'permissions' => ['projects.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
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
                    'required' => ['workspace_name', 'project_title', 'total', 'truncated', 'logs'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'project_title' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'logs' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['log_date', 'work_description', 'issues', 'weather'],
                                'properties' => [
                                    'log_date' => ['type' => 'string', 'maxLength' => 10],
                                    'work_description' => ['type' => 'string', 'maxLength' => 1200],
                                    'issues' => ['type' => 'string', 'maxLength' => 800],
                                    'weather' => ['type' => 'string', 'maxLength' => 120],
                                    'workforce_count' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.progress.reports.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded list of project progress reports and their lifecycle status. Financial progress is included only when the actor has finance.view; submitter and approver identities are always excluded.',
                'operation' => 'read',
                'permissions' => ['projects.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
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
                    'required' => ['workspace_name', 'project_title', 'total', 'truncated', 'reports'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'project_title' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'reports' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['report_id', 'report_number', 'period_start', 'period_end', 'status', 'summary', 'physical_progress_percent'],
                                'properties' => [
                                    'report_id' => ['type' => 'integer', 'minimum' => 1],
                                    'report_number' => ['type' => 'string', 'maxLength' => 64],
                                    'period_start' => ['type' => 'string', 'maxLength' => 10],
                                    'period_end' => ['type' => 'string', 'maxLength' => 10],
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'summary' => ['type' => 'string', 'maxLength' => 1200],
                                    'physical_progress_percent' => ['type' => 'string', 'maxLength' => 40],
                                    'financial_progress_percent' => ['type' => 'string', 'maxLength' => 40],
                                    'correction_of_report_number' => ['type' => 'string', 'maxLength' => 64],
                                    'submitted_at' => ['type' => 'string', 'maxLength' => 40],
                                    'approved_at' => ['type' => 'string', 'maxLength' => 40],
                                    'rejected_at' => ['type' => 'string', 'maxLength' => 40],
                                    'rejection_reason' => ['type' => 'string', 'maxLength' => 1000],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.contracts.read',
                'version' => '1.0.0',
                'description' => 'Read contract identifiers and a bounded summary of the latest contract revision for an authorized project. Requires both projects.view and finance.view. Legal terms, guarantee documents, partner contact details and signatures are excluded.',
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
                    'required' => ['project_id'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'project_title', 'total', 'truncated', 'contracts'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'project_title' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'contracts' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['contract_id', 'contract_number', 'contract_type', 'status'],
                                'properties' => [
                                    'contract_id' => ['type' => 'integer', 'minimum' => 1],
                                    'contract_number' => ['type' => 'string', 'maxLength' => 80],
                                    'contract_type' => ['type' => 'string', 'maxLength' => 24],
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'latest_revision' => [
                                        'type' => 'object',
                                        'additionalProperties' => false,
                                        'required' => ['revision_number', 'status', 'contract_amount', 'currency', 'advance_percent', 'retention_percent', 'starts_on', 'ends_on'],
                                        'properties' => [
                                            'revision_number' => ['type' => 'integer', 'minimum' => 1],
                                            'status' => ['type' => 'string', 'maxLength' => 24],
                                            'contract_amount' => ['type' => 'string', 'maxLength' => 64],
                                            'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                                            'advance_percent' => ['type' => 'string', 'maxLength' => 40],
                                            'retention_percent' => ['type' => 'string', 'maxLength' => 40],
                                            'starts_on' => ['type' => 'string', 'maxLength' => 10],
                                            'ends_on' => ['type' => 'string', 'maxLength' => 10],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.valuations.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded list of project valuations, including draft/approval/settlement status and aggregate amounts. Requires both projects.view and finance.view. Payment account names, journal IDs and payment notes are excluded.',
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
                    'required' => ['project_id'],
                    'properties' => [
                        'project_id' => ['type' => 'integer', 'minimum' => 1],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'project_title', 'total', 'truncated', 'valuations'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'project_title' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'valuations' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['valuation_id', 'contract_id', 'valuation_number', 'valuation_type', 'period_start', 'period_end', 'status', 'gross_amount', 'net_amount', 'received_amount'],
                                'properties' => [
                                    'valuation_id' => ['type' => 'integer', 'minimum' => 1],
                                    'contract_id' => ['type' => 'integer', 'minimum' => 1],
                                    'valuation_number' => ['type' => 'string', 'maxLength' => 64],
                                    'valuation_type' => ['type' => 'string', 'maxLength' => 24],
                                    'period_start' => ['type' => 'string', 'maxLength' => 10],
                                    'period_end' => ['type' => 'string', 'maxLength' => 10],
                                    'due_on' => ['type' => 'string', 'maxLength' => 10],
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'gross_amount' => ['type' => 'string', 'maxLength' => 64],
                                    'net_amount' => ['type' => 'string', 'maxLength' => 64],
                                    'received_amount' => ['type' => 'string', 'maxLength' => 64],
                                    'retention_amount' => ['type' => 'string', 'maxLength' => 64],
                                    'remaining_payable_amount' => ['type' => 'string', 'maxLength' => 64],
                                    'has_active_correction' => ['type' => 'boolean'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.documents.read',
                'version' => '1.0.0',
                'description' => 'Read only project document metadata. This tool never returns document bytes, storage paths, disk names, hashes, signed URLs or other file access material.',
                'operation' => 'read',
                'permissions' => ['projects.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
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
                    'required' => ['workspace_name', 'project_title', 'total', 'truncated', 'documents'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'project_title' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'documents' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['document_id', 'name', 'mime_type', 'size_bytes', 'created_at'],
                                'properties' => [
                                    'document_id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 255],
                                    'mime_type' => ['type' => 'string', 'maxLength' => 120],
                                    'size_bytes' => ['type' => 'integer', 'minimum' => 1],
                                    'created_at' => ['type' => 'string', 'maxLength' => 40],
                                    'progress_report_id' => ['type' => 'integer', 'minimum' => 1],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'projects.wbs.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded project WBS revision history and the current working stage schedule. Budgets, internal record IDs and approver identities are excluded.',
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
                    'required' => ['workspace_name', 'project_title', 'revision_total', 'revisions_truncated', 'revisions', 'stage_total', 'stages_truncated', 'stages'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'project_title' => ['type' => 'string', 'maxLength' => 180],
                        'revision_total' => ['type' => 'integer', 'minimum' => 0],
                        'revisions_truncated' => ['type' => 'boolean'],
                        'revisions' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['revision_number', 'status', 'change_reason', 'created_at'],
                                'properties' => [
                                    'revision_number' => ['type' => 'integer', 'minimum' => 1],
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'change_reason' => ['type' => 'string', 'maxLength' => 2000],
                                    'created_at' => ['type' => 'string', 'maxLength' => 40],
                                    'approved_at' => ['type' => 'string', 'maxLength' => 40],
                                ],
                            ],
                        ],
                        'stage_total' => ['type' => 'integer', 'minimum' => 0],
                        'stages_truncated' => ['type' => 'boolean'],
                        'stages' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['code', 'title', 'status', 'weight_percent'],
                                'properties' => [
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'title' => ['type' => 'string', 'maxLength' => 180],
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'weight_percent' => ['type' => 'string', 'maxLength' => 40],
                                    'parent_stage_code' => ['type' => 'string', 'maxLength' => 64],
                                    'planned_start_on' => ['type' => 'string', 'maxLength' => 10],
                                    'planned_finish_on' => ['type' => 'string', 'maxLength' => 10],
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
                    'required' => ['operation', 'summary', 'workspace_name', 'project'],
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['projects.project.create']],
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
                'key' => 'manufacturing.reference_data.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded, privacy-safe directory of active manufacturing products, warehouses, work centers, work stations and BOMs visible in the current Workspace and accessible branches. Selector values are model-only inputs for registered manufacturing tools and must never be shown to the user.',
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
                    'required' => [
                        'workspace_name',
                        'products_total', 'products_truncated', 'products',
                        'warehouses_total', 'warehouses_truncated', 'warehouses',
                        'work_centers_total', 'work_centers_truncated', 'work_centers',
                        'work_stations_total', 'work_stations_truncated', 'work_stations',
                        'boms_total', 'boms_truncated', 'boms',
                    ],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'products_total' => ['type' => 'integer', 'minimum' => 0],
                        'products_truncated' => ['type' => 'boolean'],
                        'products' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['selector_id', 'sku', 'name', 'unit', 'unit_id'],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'sku' => ['type' => 'string', 'maxLength' => 100],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                    'unit' => ['type' => 'string', 'maxLength' => 40],
                                    'unit_id' => ['type' => 'integer', 'minimum' => 1],
                                ],
                            ],
                        ],
                        'warehouses_total' => ['type' => 'integer', 'minimum' => 0],
                        'warehouses_truncated' => ['type' => 'boolean'],
                        'warehouses' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['selector_id', 'code', 'name'],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                ],
                            ],
                        ],
                        'work_centers_total' => ['type' => 'integer', 'minimum' => 0],
                        'work_centers_truncated' => ['type' => 'boolean'],
                        'work_centers' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['selector_id', 'code', 'name', 'minutes_per_shift', 'shifts_per_day'],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'name' => ['type' => 'string', 'maxLength' => 160],
                                    'minutes_per_shift' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1440],
                                    'shifts_per_day' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 4],
                                ],
                            ],
                        ],
                        'work_stations_total' => ['type' => 'integer', 'minimum' => 0],
                        'work_stations_truncated' => ['type' => 'boolean'],
                        'work_stations' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['selector_id', 'work_center_id', 'code', 'name'],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'work_center_id' => ['type' => 'integer', 'minimum' => 1],
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'name' => ['type' => 'string', 'maxLength' => 160],
                                ],
                            ],
                        ],
                        'boms_total' => ['type' => 'integer', 'minimum' => 0],
                        'boms_truncated' => ['type' => 'boolean'],
                        'boms' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => [
                                    'selector_id', 'product_selector_id', 'product_name', 'sku',
                                    'version', 'status', 'output_quantity', 'yield_percent', 'allowed_scrap_percent',
                                ],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'product_selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'product_name' => ['type' => 'string', 'maxLength' => 180],
                                    'sku' => ['type' => 'string', 'maxLength' => 100],
                                    'version' => ['type' => 'integer', 'minimum' => 1],
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'output_quantity' => ['type' => 'string', 'maxLength' => 40],
                                    'yield_percent' => ['type' => 'string', 'maxLength' => 40],
                                    'allowed_scrap_percent' => ['type' => 'string', 'maxLength' => 40],
                                    'valid_from' => ['type' => 'string', 'maxLength' => 10],
                                    'valid_until' => ['type' => 'string', 'maxLength' => 10],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'manufacturing.dashboard.summary.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded aggregate manufacturing schedule and work-center capacity summary for the active Workspace and authorized branches. It returns counts, workload and capacity totals only. Conversion-cost amounts are included only when the domain service confirms finance.view. It never returns production-order rows, employee identities, time logs, BOM component details, account identifiers or ledger rows.',
                'operation' => 'read',
                'permissions' => ['manufacturing.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 20_000,
                'rate_limit_per_minute' => 6,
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
                    'required' => [
                        'workspace_name',
                        'as_of_date',
                        'schedule',
                        'work_centers_total',
                        'work_centers_truncated',
                        'work_centers',
                        'capacity_forecast',
                        'costing_policy',
                    ],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'as_of_date' => ['type' => 'string', 'format' => 'date'],
                        'schedule' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['active', 'overdue', 'due_soon', 'completed_late', 'completed_on_time'],
                            'properties' => [
                                'active' => ['type' => 'integer', 'minimum' => 0],
                                'overdue' => ['type' => 'integer', 'minimum' => 0],
                                'due_soon' => ['type' => 'integer', 'minimum' => 0],
                                'completed_late' => ['type' => 'integer', 'minimum' => 0],
                                'completed_on_time' => ['type' => 'integer', 'minimum' => 0],
                            ],
                        ],
                        'work_centers_total' => ['type' => 'integer', 'minimum' => 0],
                        'work_centers_truncated' => ['type' => 'boolean'],
                        'work_centers' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['name', 'planned_backlog_minutes', 'weekly_capacity_minutes', 'daily_capacity_minutes'],
                                'properties' => [
                                    'name' => ['type' => 'string', 'maxLength' => 160],
                                    'planned_backlog_minutes' => ['type' => 'string', 'maxLength' => 40],
                                    'weekly_capacity_minutes' => ['type' => 'integer', 'minimum' => 0],
                                    'daily_capacity_minutes' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'capacity_forecast' => [
                            'type' => 'array',
                            'maxItems' => 14,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => [
                                    'date', 'working_centers', 'capacity_minutes',
                                    'used_minutes', 'remaining_minutes', 'overloaded_centers',
                                ],
                                'properties' => [
                                    'date' => ['type' => 'string', 'format' => 'date'],
                                    'working_centers' => ['type' => 'integer', 'minimum' => 0],
                                    'capacity_minutes' => ['type' => 'string', 'maxLength' => 40],
                                    'used_minutes' => ['type' => 'string', 'maxLength' => 40],
                                    'remaining_minutes' => ['type' => 'string', 'maxLength' => 40],
                                    'overloaded_centers' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'costing_policy' => ['type' => 'string', 'enum' => ['unselected', 'moving_weighted_average']],
                        'conversion_cost_summary' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => [
                                'currency', 'planned_labor', 'planned_overhead', 'planned_total',
                                'actual_labor', 'actual_overhead', 'actual_operation', 'actual_total', 'variance',
                            ],
                            'properties' => [
                                'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                                'planned_labor' => ['type' => 'string', 'maxLength' => 40],
                                'planned_overhead' => ['type' => 'string', 'maxLength' => 40],
                                'planned_total' => ['type' => 'string', 'maxLength' => 40],
                                'actual_labor' => ['type' => 'string', 'maxLength' => 40],
                                'actual_overhead' => ['type' => 'string', 'maxLength' => 40],
                                'actual_operation' => ['type' => 'string', 'maxLength' => 40],
                                'actual_total' => ['type' => 'string', 'maxLength' => 40],
                                'variance' => ['type' => 'string', 'maxLength' => 40],
                            ],
                        ],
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
                                    'schedule_status' => ['type' => 'string', 'enum' => ['not_scheduled', 'late', 'early', 'on_time', 'past_due_date', 'on_track']],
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
                'description' => 'Read bounded operational details for one production order. First identify its exact order_id from manufacturing.orders.read. The service rechecks active Workspace membership, manufacturing.view and branch visibility. Employee names and time logs are included only when payroll.view and the order branch scope are authorized. Direct costs, planned/actual conversion costs and WIP amounts are included only when finance.view is authorized. Notes, employee contact data, internal IDs, account references and ledger links are never returned. Model-only material and operation selectors must never be shown.',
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
                                'schedule_status' => ['type' => 'string', 'enum' => ['not_scheduled', 'late', 'early', 'on_time', 'past_due_date', 'on_track']],
                                'planned_finish_on' => ['type' => 'string', 'maxLength' => 10],
                            ],
                        ],
                        'materials' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['selector_id', 'product_name', 'sku', 'required_quantity', 'reserved_quantity', 'consumed_quantity', 'scrap_quantity', 'remaining_required_quantity'],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'product_name' => ['type' => 'string', 'maxLength' => 180],
                                    'sku' => ['type' => 'string', 'maxLength' => 100],
                                    'reserved_quantity' => ['type' => 'string', 'maxLength' => 40],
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
                                'required' => ['selector_id', 'sequence', 'name', 'status', 'planned_minutes', 'actual_minutes', 'elapsed_seconds'],
                                'properties' => [
                                    'selector_id' => ['type' => 'integer', 'minimum' => 1],
                                    'sequence' => ['type' => 'integer', 'minimum' => 0],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                    'status' => ['type' => 'string', 'maxLength' => 32],
                                    'planned_minutes' => ['type' => 'string', 'maxLength' => 40],
                                    'actual_minutes' => ['type' => 'string', 'maxLength' => 40],
                                    'elapsed_seconds' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'employees' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['eligible_operators_total', 'eligible_operators_truncated', 'eligible_operators', 'time_logs_total', 'time_logs_truncated', 'time_logs'],
                            'properties' => [
                                'eligible_operators_total' => ['type' => 'integer', 'minimum' => 0],
                                'eligible_operators_truncated' => ['type' => 'boolean'],
                                'eligible_operators' => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'string', 'maxLength' => 180]],
                                'time_logs_total' => ['type' => 'integer', 'minimum' => 0],
                                'time_logs_truncated' => ['type' => 'boolean'],
                                'time_logs' => [
                                    'type' => 'array', 'maxItems' => 100,
                                    'items' => [
                                        'type' => 'object', 'additionalProperties' => false,
                                        'required' => ['employee_name', 'operation_name', 'started_at', 'ended_at', 'minutes'],
                                        'properties' => [
                                            'employee_name' => ['type' => 'string', 'maxLength' => 180],
                                            'operation_name' => ['type' => 'string', 'maxLength' => 180],
                                            'started_at' => ['type' => 'string', 'maxLength' => 40],
                                            'ended_at' => ['type' => 'string', 'maxLength' => 40],
                                            'minutes' => ['type' => 'string', 'maxLength' => 40],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'financial' => [
                            'type' => 'object', 'additionalProperties' => false,
                            'required' => [
                                'currency', 'direct_cost_total', 'direct_cost_by_type', 'planned_labor_cost',
                                'planned_overhead_cost', 'planned_conversion_cost', 'actual_conversion_cost',
                                'conversion_cost_variance', 'wip_debit_total', 'wip_credit_total', 'wip_balance',
                                'cost_entries_total', 'cost_entries_truncated', 'cost_entries',
                                'wip_entries_total', 'wip_entries_truncated', 'wip_entries',
                            ],
                            'properties' => [
                                'currency' => ['type' => 'string', 'maxLength' => 3],
                                'direct_cost_total' => ['type' => 'string', 'maxLength' => 40],
                                'direct_cost_by_type' => [
                                    'type' => 'array', 'maxItems' => 10,
                                    'items' => [
                                        'type' => 'object', 'additionalProperties' => false,
                                        'required' => ['cost_type', 'amount'],
                                        'properties' => [
                                            'cost_type' => ['type' => 'string', 'maxLength' => 24],
                                            'amount' => ['type' => 'string', 'maxLength' => 40],
                                        ],
                                    ],
                                ],
                                'planned_labor_cost' => ['type' => 'string', 'maxLength' => 40],
                                'planned_overhead_cost' => ['type' => 'string', 'maxLength' => 40],
                                'planned_conversion_cost' => ['type' => 'string', 'maxLength' => 40],
                                'actual_conversion_cost' => ['type' => 'string', 'maxLength' => 40],
                                'conversion_cost_variance' => ['type' => 'string', 'maxLength' => 40],
                                'wip_debit_total' => ['type' => 'string', 'maxLength' => 40],
                                'wip_credit_total' => ['type' => 'string', 'maxLength' => 40],
                                'wip_balance' => ['type' => 'string', 'maxLength' => 40],
                                'cost_entries_total' => ['type' => 'integer', 'minimum' => 0],
                                'cost_entries_truncated' => ['type' => 'boolean'],
                                'cost_entries' => [
                                    'type' => 'array', 'maxItems' => 100,
                                    'items' => [
                                        'type' => 'object', 'additionalProperties' => false,
                                        'required' => ['cost_type', 'amount', 'currency'],
                                        'properties' => [
                                            'cost_type' => ['type' => 'string', 'maxLength' => 24],
                                            'amount' => ['type' => 'string', 'maxLength' => 40],
                                            'currency' => ['type' => 'string', 'maxLength' => 3],
                                        ],
                                    ],
                                ],
                                'wip_entries_total' => ['type' => 'integer', 'minimum' => 0],
                                'wip_entries_truncated' => ['type' => 'boolean'],
                                'wip_entries' => [
                                    'type' => 'array', 'maxItems' => 100,
                                    'items' => [
                                        'type' => 'object', 'additionalProperties' => false,
                                        'required' => [
                                            'entry_type', 'quantity', 'unit_cost', 'amount', 'currency', 'occurred_at',
                                            'reversed_quantity', 'reversed_amount',
                                            'remaining_reversible_quantity', 'remaining_reversible_amount',
                                        ],
                                        'properties' => [
                                            'entry_type' => ['type' => 'string', 'maxLength' => 24],
                                            'quantity' => ['type' => 'string', 'maxLength' => 40],
                                            'unit_cost' => ['type' => 'string', 'maxLength' => 40],
                                            'amount' => ['type' => 'string', 'maxLength' => 40],
                                            'currency' => ['type' => 'string', 'maxLength' => 3],
                                            'occurred_at' => ['type' => 'string', 'maxLength' => 40],
                                            'reversed_quantity' => ['type' => 'string', 'maxLength' => 40],
                                            'reversed_amount' => ['type' => 'string', 'maxLength' => 40],
                                            'remaining_reversible_quantity' => ['type' => 'string', 'maxLength' => 40],
                                            'remaining_reversible_amount' => ['type' => 'string', 'maxLength' => 40],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'workspace.payroll.time.entries.summary.read',
                'version' => '1.0.0',
                'description' => 'Read a privacy-preserving aggregate of recent payroll time entries. The existing PayrollTimeEntryService enforces payroll.view and branch scope. Output contains only counts and total minutes by entry type/status; employee names, codes, IDs, notes and individual time-entry rows are never returned.',
                'operation' => 'read',
                'permissions' => ['payroll.view'],
                'scope' => 'workspace',
                'sensitivity' => 'payroll_operational',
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
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'sampled_entries', 'truncated', 'by_type', 'by_status', 'draft_periods_available'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'sampled_entries' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 250],
                        'truncated' => ['type' => 'boolean'],
                        'by_type' => [
                            'type' => 'array',
                            'maxItems' => 10,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['type', 'count', 'total_minutes'],
                                'properties' => [
                                    'type' => ['type' => 'string', 'maxLength' => 24],
                                    'count' => ['type' => 'integer', 'minimum' => 0],
                                    'total_minutes' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'by_status' => [
                            'type' => 'array',
                            'maxItems' => 10,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['status', 'count'],
                                'properties' => [
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'count' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'draft_periods_available' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 12],
                    ],
                ],
            ],
            [
                'key' => 'finance.cheques.summary.read',
                'version' => '1.0.0',
                'description' => 'Read a privacy-preserving aggregate of cheque records in the authorized Workspace/branch scope. ChequeManagementService enforces cheques.view and branch/payroll-cheque visibility. Output includes counts by direction/status and sampled due-date buckets only; cheque numbers, bank/party names, account IDs, amounts, references and notes are excluded.',
                'operation' => 'read',
                'permissions' => ['cheques.view'],
                'scope' => 'workspace',
                'sensitivity' => 'financial_operational',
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
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'total_records', 'sampled_records', 'truncated', 'by_direction', 'by_status', 'due_buckets'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'total_records' => ['type' => 'integer', 'minimum' => 0],
                        'sampled_records' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 25],
                        'truncated' => ['type' => 'boolean'],
                        'by_direction' => [
                            'type' => 'array',
                            'maxItems' => 5,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['direction', 'count'],
                                'properties' => [
                                    'direction' => ['type' => 'string', 'maxLength' => 24],
                                    'count' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                        'by_status' => [
                            'type' => 'array',
                            'maxItems' => 12,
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
                        'due_buckets' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['past_due_date', 'due_within_7_days', 'later'],
                            'properties' => [
                                'past_due_date' => ['type' => 'integer', 'minimum' => 0],
                                'due_within_7_days' => ['type' => 'integer', 'minimum' => 0],
                                'later' => ['type' => 'integer', 'minimum' => 0],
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
                'key' => 'store.dashboard.summary.read',
                'version' => '1.0.0',
                'description' => 'Read the Store operational dashboard summary using the same scoped data service as the business dashboard. Returns catalog, visible warehouse/stock, sales/purchase and movement counts plus a small sanitized recent-activity list. Does not expose party names, order amounts, payments or internal IDs.',
                'operation' => 'read',
                'permissions' => ['store.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 10,
                'idempotency' => 'not_required',
                'input_schema' => ['type' => 'object', 'additionalProperties' => false, 'required' => [], 'properties' => []],
                'output_schema' => $this->operationsDashboardSummaryOutputSchema(),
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
                'key' => 'store.variants.read',
                'version' => '1.0.0',
                'description' => 'Read the variants belonging to one product in the active Store workspace. Returns bounded variant names, SKU/barcode, safe attribute values, status and revision only. Does not expose stock movements, price lists, customer data or financial amounts.',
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
                    'required' => ['product_id'],
                    'properties' => [
                        'product_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'parent_product', 'variants'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'parent_product' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['name', 'sku'],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 180],
                                'sku' => ['type' => 'string', 'maxLength' => 80],
                            ],
                        ],
                        'variants' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'name', 'sku', 'barcode', 'attributes', 'status', 'revision'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                    'sku' => ['type' => 'string', 'maxLength' => 80],
                                    'barcode' => ['type' => 'string', 'maxLength' => 100],
                                    'attributes' => [
                                        'type' => 'object',
                                        'maxProperties' => 20,
                                        'additionalProperties' => ['type' => 'string', 'maxLength' => 100],
                                    ],
                                    'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                                    'revision' => ['type' => 'integer', 'minimum' => 1],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'store.variant.create',
                'version' => '1.0.0',
                'title' => 'ایجاد تنوع کالا',
                'description' => 'Create a child variant under an active parent product in the active Store workspace. Read store.variants.read first to resolve the parent; the server generates the SKU. Requires explicit approval.',
                'risk' => 'medium',
                'operation' => 'write',
                'permissions' => ['operations.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'inventory',
                'requires_approval' => true,
                'timeout_ms' => 12_000,
                'rate_limit_per_minute' => 6,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['parent_product_id', 'name'],
                    'properties' => [
                        'parent_product_id' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'barcode' => ['type' => 'string', 'maxLength' => 100],
                        'attributes' => ['type' => 'object', 'additionalProperties' => true],
                    ],
                ],
                'preview_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['summary', 'workspace_name', 'parent_product', 'variant'],
                    'properties' => [
                        'summary' => ['type' => 'string', 'maxLength' => 300],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'parent_product' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['name', 'sku'],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 180],
                                'sku' => ['type' => 'string', 'maxLength' => 80],
                            ],
                        ],
                        'variant' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['name', 'sku', 'barcode', 'attributes', 'status'],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 120],
                                'sku' => ['type' => 'string', 'maxLength' => 80],
                                'barcode' => ['type' => 'string', 'maxLength' => 100],
                                'attributes' => ['type' => 'object', 'additionalProperties' => true],
                                'status' => ['type' => 'string', 'enum' => ['active']],
                            ],
                        ],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['variant_id', 'parent_product_id', 'name', 'sku', 'barcode', 'attributes', 'status', 'revision'],
                    'properties' => [
                        'variant_id' => ['type' => 'integer', 'minimum' => 1],
                        'parent_product_id' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'maxLength' => 180],
                        'sku' => ['type' => 'string', 'maxLength' => 80],
                        'barcode' => ['type' => 'string', 'maxLength' => 100],
                        'attributes' => ['type' => 'object', 'additionalProperties' => true],
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'revision' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
            [
                'key' => 'store.variant.update',
                'version' => '1.0.0',
                'title' => 'ویرایش مشخصات تنوع کالا',
                'description' => 'Update a child variant label, barcode and attributes. Read store.variants.read first and supply its current revision. SKU is immutable; the domain service rejects label changes after operational history exists. Requires explicit approval.',
                'risk' => 'medium',
                'operation' => 'write',
                'permissions' => ['operations.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'inventory',
                'requires_approval' => true,
                'timeout_ms' => 12_000,
                'rate_limit_per_minute' => 6,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['variant_id', 'expected_revision', 'name', 'barcode', 'attributes'],
                    'properties' => [
                        'variant_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'barcode' => ['type' => 'string', 'maxLength' => 100],
                        'attributes' => ['type' => 'object', 'additionalProperties' => true],
                    ],
                ],
                'preview_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['summary', 'workspace_name', 'parent_product', 'variant_id', 'expected_revision', 'before', 'after'],
                    'properties' => [
                        'summary' => ['type' => 'string', 'maxLength' => 400],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'parent_product' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['name', 'sku'],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 180],
                                'sku' => ['type' => 'string', 'maxLength' => 80],
                            ],
                        ],
                        'variant_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'before' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['name', 'barcode', 'attributes'],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 180],
                                'barcode' => ['type' => 'string', 'maxLength' => 100],
                                'attributes' => ['type' => 'object', 'additionalProperties' => true],
                            ],
                        ],
                        'after' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['name', 'barcode', 'attributes'],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 180],
                                'barcode' => ['type' => 'string', 'maxLength' => 100],
                                'attributes' => ['type' => 'object', 'additionalProperties' => true],
                            ],
                        ],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['variant_id', 'parent_product_id', 'name', 'sku', 'barcode', 'attributes', 'status', 'revision'],
                    'properties' => [
                        'variant_id' => ['type' => 'integer', 'minimum' => 1],
                        'parent_product_id' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'maxLength' => 180],
                        'sku' => ['type' => 'string', 'maxLength' => 80],
                        'barcode' => ['type' => 'string', 'maxLength' => 100],
                        'attributes' => ['type' => 'object', 'additionalProperties' => true],
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'revision' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
            [
                'key' => 'store.variant.status.set',
                'version' => '1.0.0',
                'title' => 'تغییر وضعیت تنوع کالا',
                'description' => 'Set a child variant active or inactive. Read store.variants.read first and supply its current revision. This is reversible and does not delete product or inventory history; requires explicit approval.',
                'risk' => 'medium',
                'operation' => 'write',
                'permissions' => ['operations.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'inventory',
                'requires_approval' => true,
                'timeout_ms' => 12_000,
                'rate_limit_per_minute' => 6,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['variant_id', 'expected_revision', 'status'],
                    'properties' => [
                        'variant_id' => ['type' => 'integer', 'minimum' => 1],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                    ],
                ],
                'preview_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['summary', 'workspace_name', 'parent_product', 'variant_id', 'name', 'sku', 'from_status', 'to_status', 'expected_revision'],
                    'properties' => [
                        'summary' => ['type' => 'string', 'maxLength' => 300],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'parent_product' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['name', 'sku'],
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 180],
                                'sku' => ['type' => 'string', 'maxLength' => 80],
                            ],
                        ],
                        'variant_id' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'maxLength' => 180],
                        'sku' => ['type' => 'string', 'maxLength' => 80],
                        'from_status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'to_status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'expected_revision' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['variant_id', 'parent_product_id', 'name', 'sku', 'barcode', 'attributes', 'status', 'revision'],
                    'properties' => [
                        'variant_id' => ['type' => 'integer', 'minimum' => 1],
                        'parent_product_id' => ['type' => 'integer', 'minimum' => 1],
                        'name' => ['type' => 'string', 'maxLength' => 180],
                        'sku' => ['type' => 'string', 'maxLength' => 80],
                        'barcode' => ['type' => 'string', 'maxLength' => 100],
                        'attributes' => ['type' => 'object', 'additionalProperties' => true],
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'revision' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
            [
                'key' => 'store.reference_data.read',
                'version' => '1.0.0',
                'description' => 'Read the active branches, authorized warehouses, active product categories and measurement units for the current Store workspace. The response is bounded and excludes customer, order, stock, price and financial records.',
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
                    'properties' => [],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'branches', 'warehouses', 'categories', 'units'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'branches' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'name'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                ],
                            ],
                        ],
                        'warehouses' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'name', 'code', 'branch_name'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                    'code' => ['type' => 'string', 'maxLength' => 80],
                                    'branch_name' => ['type' => 'string', 'maxLength' => 180],
                                ],
                            ],
                        ],
                        'categories' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'name'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                ],
                            ],
                        ],
                        'units' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['id', 'code', 'name', 'category', 'dimension', 'symbol', 'ucum_code'],
                                'properties' => [
                                    'id' => ['type' => 'integer', 'minimum' => 1],
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'name' => ['type' => 'string', 'maxLength' => 120],
                                    'category' => ['type' => 'string', 'maxLength' => 32],
                                    'dimension' => ['type' => 'string', 'maxLength' => 32],
                                    'symbol' => ['type' => 'string', 'maxLength' => 24],
                                    'ucum_code' => ['type' => 'string', 'maxLength' => 32],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'store.orders.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded list of sales or purchase order numbers, statuses, dates, warehouses and line counts in the active Store workspace. Never returns customer/supplier identity, line prices, totals, payment details or financial account data.',
                'operation' => 'read',
                'permissions' => ['operations.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 12_000,
                'rate_limit_per_minute' => 8,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['kind'],
                    'properties' => [
                        'kind' => ['type' => 'string', 'enum' => ['sales', 'purchases']],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'kind', 'total', 'truncated', 'orders'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'kind' => ['type' => 'string', 'enum' => ['sales', 'purchases']],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'orders' => [
                            'type' => 'array',
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['number', 'status', 'created_at', 'posted_at', 'warehouse_name', 'branch_name', 'item_count'],
                                'properties' => [
                                    'number' => ['type' => 'string', 'maxLength' => 80],
                                    'status' => ['type' => 'string', 'maxLength' => 32],
                                    'created_at' => ['type' => 'string', 'maxLength' => 40],
                                    'posted_at' => ['type' => 'string', 'maxLength' => 40],
                                    'warehouse_name' => ['type' => 'string', 'maxLength' => 180],
                                    'branch_name' => ['type' => 'string', 'maxLength' => 180],
                                    'item_count' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'store.order.items.read',
                'version' => '1.0.0',
                'description' => 'Read the bounded product lines for one exact authorized Store sales or purchase order. Returns product name, SKU, unit, ordered quantity and returned quantity. Excludes party identity/contact, prices, totals, payments and financial account data.',
                'operation' => 'read',
                'permissions' => ['operations.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 12_000,
                'rate_limit_per_minute' => 8,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['kind', 'order_number'],
                    'properties' => [
                        'kind' => ['type' => 'string', 'enum' => ['sales', 'purchases']],
                        'order_number' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'kind', 'order_number', 'status', 'created_at', 'posted_at', 'warehouse_name', 'branch_name', 'total_items', 'truncated', 'items'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'kind' => ['type' => 'string', 'enum' => ['sales', 'purchases']],
                        'order_number' => ['type' => 'string', 'maxLength' => 64],
                        'status' => ['type' => 'string', 'maxLength' => 32],
                        'created_at' => ['type' => 'string', 'maxLength' => 40],
                        'posted_at' => ['type' => 'string', 'maxLength' => 40],
                        'warehouse_name' => ['type' => 'string', 'maxLength' => 180],
                        'branch_name' => ['type' => 'string', 'maxLength' => 180],
                        'total_items' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'items' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['product_name', 'sku', 'unit', 'quantity', 'returned_quantity'],
                                'properties' => [
                                    'product_name' => ['type' => 'string', 'maxLength' => 180],
                                    'sku' => ['type' => 'string', 'maxLength' => 80],
                                    'unit' => ['type' => 'string', 'maxLength' => 32],
                                    'quantity' => ['type' => 'string', 'maxLength' => 40],
                                    'returned_quantity' => ['type' => 'string', 'maxLength' => 40],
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
                'key' => 'operations.dashboard.summary.read',
                'version' => '1.0.0',
                'description' => 'Read the shared Operations dashboard summary using the existing workspace/branch-scoped service. Returns aggregate catalog, warehouse/stock, sales/purchase and movement counts plus sanitized order/movement activity. Financial values and party/customer identities are never returned.',
                'operation' => 'read',
                'permissions' => ['operations.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 10,
                'idempotency' => 'not_required',
                'input_schema' => ['type' => 'object', 'additionalProperties' => false, 'required' => [], 'properties' => []],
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
                'description' => 'Read bounded payroll run status and period summaries using the existing payroll authorization and branch scope. Optional per-run gross, deductions, tax, insurance and net totals are returned only after a separate payroll.compensation.view check and matching branch scope; currencies remain separate. Individual employee identities and payslip line details are not returned here.',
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
                                    'financial_totals' => [
                                        'type' => 'object',
                                        'additionalProperties' => false,
                                        'required' => [
                                            'gross_total', 'deduction_total', 'tax_total',
                                            'employee_insurance_total', 'employer_insurance_total', 'net_total',
                                        ],
                                        'properties' => [
                                            'gross_total' => ['type' => 'string', 'maxLength' => 40],
                                            'deduction_total' => ['type' => 'string', 'maxLength' => 40],
                                            'tax_total' => ['type' => 'string', 'maxLength' => 40],
                                            'employee_insurance_total' => ['type' => 'string', 'maxLength' => 40],
                                            'employer_insurance_total' => ['type' => 'string', 'maxLength' => 40],
                                            'net_total' => ['type' => 'string', 'maxLength' => 40],
                                        ],
                                    ],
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
                'key' => 'workspace.branch.transfers.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded status summary of branch inventory transfers for an exact branch selected from workspace.branches.read. The domain service rechecks branch and workspace access. Return status, branch labels, timestamps and item count only; omit references, reasons, notes, internal IDs and item-level financial data.',
                'operation' => 'read',
                'permissions' => ['operations.view'],
                'allowed_roles' => ['owner', 'admin', 'manager'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'requires_approval' => false,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 8,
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
                    'required' => ['branch_name', 'total', 'current_page', 'last_page', 'has_more', 'transfers'],
                    'properties' => [
                        'branch_name' => ['type' => 'string', 'maxLength' => 150],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'current_page' => ['type' => 'integer', 'minimum' => 1],
                        'last_page' => ['type' => 'integer', 'minimum' => 1],
                        'has_more' => ['type' => 'boolean'],
                        'transfers' => [
                            'type' => 'array',
                            'maxItems' => 15,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['status', 'source_branch', 'destination_branch', 'created_at', 'item_count'],
                                'properties' => [
                                    'status' => ['type' => 'string', 'maxLength' => 32],
                                    'source_branch' => ['type' => 'string', 'maxLength' => 150],
                                    'destination_branch' => ['type' => 'string', 'maxLength' => 150],
                                    'created_at' => ['type' => 'string', 'maxLength' => 40],
                                    'requested_at' => ['type' => 'string', 'maxLength' => 40],
                                    'shipped_at' => ['type' => 'string', 'maxLength' => 40],
                                    'received_at' => ['type' => 'string', 'maxLength' => 40],
                                    'completed_at' => ['type' => 'string', 'maxLength' => 40],
                                    'item_count' => ['type' => 'integer', 'minimum' => 0],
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
                'key' => 'operations.party.directory.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded customer/supplier directory for the active Workspace using existing profile, permission and branch restrictions. Returns only internal party selector/revision plus business name, code, type and status; phone, email, address and contact fields are excluded.',
                'operation' => 'read',
                'permissions' => ['workspace.view'],
                'scope' => 'workspace',
                'sensitivity' => 'business_party_directory',
                'requires_approval' => false,
                'timeout_ms' => 12_000,
                'rate_limit_per_minute' => 10,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [
                        'search' => ['type' => 'string', 'maxLength' => 100],
                        'party_kind' => ['type' => 'string', 'enum' => ['all', 'customer', 'supplier']],
                        'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                        'page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'party_kind', 'status', 'page', 'last_page', 'per_page', 'total', 'truncated', 'parties'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'party_kind' => ['type' => 'string', 'enum' => ['all', 'customer', 'supplier']],
                        'status' => ['type' => 'string', 'enum' => ['all', 'active', 'inactive']],
                        'page' => ['type' => 'integer', 'minimum' => 1],
                        'last_page' => ['type' => 'integer', 'minimum' => 1],
                        'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'parties' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['party_id', 'revision', 'name', 'code', 'type', 'status'],
                                'properties' => [
                                    'party_id' => ['type' => 'integer', 'minimum' => 1],
                                    'revision' => ['type' => 'integer', 'minimum' => 1],
                                    'name' => ['type' => 'string', 'maxLength' => 180],
                                    'code' => ['type' => 'string', 'maxLength' => 64],
                                    'type' => ['type' => 'string', 'enum' => ['customer', 'supplier', 'both']],
                                    'status' => ['type' => 'string', 'enum' => ['active', 'inactive']],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'key' => 'operations.cash.shifts.read',
                'version' => '1.0.0',
                'description' => 'Read a bounded list of cash-shift operational statuses in the active workspace. Requires finance.view; SharedOperationsService rechecks membership and branch visibility. Only status and shift timing are returned; cash amounts, account IDs, operator identities and transaction details are excluded.',
                'operation' => 'read',
                'permissions' => ['finance.view'],
                'scope' => 'workspace',
                'sensitivity' => 'financial_operational',
                'requires_approval' => false,
                'timeout_ms' => 12_000,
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
                    'required' => ['workspace_name', 'total', 'truncated', 'shifts'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'total' => ['type' => 'integer', 'minimum' => 0],
                        'truncated' => ['type' => 'boolean'],
                        'shifts' => [
                            'type' => 'array',
                            'maxItems' => 20,
                            'items' => [
                                'type' => 'object',
                                'additionalProperties' => false,
                                'required' => ['status', 'opened_at', 'closed_at', 'elapsed_seconds'],
                                'properties' => [
                                    'status' => ['type' => 'string', 'maxLength' => 24],
                                    'opened_at' => ['type' => 'string', 'maxLength' => 40],
                                    'closed_at' => ['type' => 'string', 'maxLength' => 40],
                                    'elapsed_seconds' => ['type' => 'integer', 'minimum' => 0],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        if ($trustedContext !== []) {
            [, , $workspace] = $this->trustedModels($trustedContext);
            $this->assertCurrentWorkspace($workspace);
            $partyPermission = $this->partyDirectoryPermission($workspace);

            foreach ($definitions as $index => $definition) {
                if (($definition['key'] ?? null) !== 'operations.party.directory.read') {
                    continue;
                }

                if ($partyPermission === null) {
                    unset($definitions[$index]);
                } else {
                    $definitions[$index]['permissions'] = [$partyPermission];
                }

                break;
            }

            try {
                $this->profileAccess->assertSupportsModule($workspace, 'store');
            } catch (AuthorizationException) {
                $storeToolKeys = [
                    'store.catalog.products.read',
                    'store.inventory.read',
                    'store.order.items.read',
                    'store.orders.read',
                    'store.reference_data.read',
                    'store.variant.create',
                    'store.variant.status.set',
                    'store.variant.update',
                    'store.variants.read',
                ];

                $definitions = array_values(array_filter(
                    $definitions,
                    static fn (array $definition): bool => ! in_array(
                        $definition['key'] ?? null,
                        $storeToolKeys,
                        true,
                    ),
                ));
            }

            $definitions = array_values($definitions);
        }

        return $trustedContext === []
            ? $definitions
            : $this->permissionGuard->filterAllowed($definitions, $trustedContext);
    }

    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        return match ($toolKey) {
            'finance.report.read' => $this->previewFinancialReport($arguments, $trustedContext),
            'finance.accounts.read' => $this->previewFinancialAccounts($trustedContext),
            'finance.account.create' => $this->previewFinancialAccountCreation($arguments, $trustedContext),
            'finance.account.update' => $this->previewFinancialAccountUpdate($arguments, $trustedContext),
            'finance.account.status.set' => $this->previewFinancialAccountStatus($arguments, $trustedContext),
            'finance.categories.read' => $this->previewFinancialCategories($trustedContext, $arguments),
            'finance.category.create' => $this->previewFinancialCategoryCreation($arguments, $trustedContext),
            'finance.category.status.set' => $this->previewFinancialCategoryStatus($arguments, $trustedContext),
            'finance.budget.create' => $this->previewFinancialBudgetCreation($arguments, $trustedContext),
            'finance.budget.status.set' => $this->previewFinancialBudgetStatus($arguments, $trustedContext),
            'workspace.members.directory.read' => $this->previewWorkspaceMemberDirectory($trustedContext),
            'finance.analytics.read' => $this->previewFinancialAnalytics($arguments, $trustedContext),
            'finance.budgets.read' => $this->previewWorkspaceBudgets($trustedContext),
            'workspace.audit.read' => $this->previewWorkspaceAudit($trustedContext),
            'vertical.report.read' => $this->previewVerticalReport($arguments, $trustedContext),
            'projects.dashboard.summary.read' => $this->previewProjectDashboardSummary($trustedContext),
            'projects.list.read' => $this->previewProjectList($trustedContext),
            'projects.project.details.read' => $this->previewProjectDetails($arguments, $trustedContext),
            'projects.period.report.read' => $this->previewProjectPeriodReport($arguments, $trustedContext),
            'projects.daily.logs.read' => $this->previewProjectDailyLogs($arguments, $trustedContext),
            'projects.progress.reports.read' => $this->previewProjectProgressReports($arguments, $trustedContext),
            'projects.progress.report.details.read' => $this->previewProjectProgressReportDetails($arguments, $trustedContext),
            'projects.contracts.read' => $this->previewProjectContracts($arguments, $trustedContext),
            'projects.valuations.read' => $this->previewProjectValuations($arguments, $trustedContext),
            'projects.documents.read' => $this->previewProjectDocuments($arguments, $trustedContext),
            'projects.wbs.read' => $this->previewProjectWbs($arguments, $trustedContext),
            'projects.project.create' => $this->previewProjectCreation($arguments, $trustedContext),
            'manufacturing.dashboard.summary.read' => $this->previewManufacturingDashboardSummary($trustedContext),
            'manufacturing.orders.read' => $this->previewManufacturingOrders($trustedContext),
            'manufacturing.reference_data.read' => $this->previewManufacturingReferenceData($trustedContext),
            'manufacturing.order.details.read' => $this->previewManufacturingOrderDetails($arguments, $trustedContext),
            'workspace.branch.create' => $this->previewBranchCreation($arguments, $trustedContext),
            'store.catalog.products.read' => $this->previewStoreCatalogProducts($arguments, $trustedContext),
            'store.variants.read' => $this->previewStoreVariants($arguments, $trustedContext),
            'store.variant.create' => $this->previewStoreVariantCreation($arguments, $trustedContext),
            'store.variant.update' => $this->previewStoreVariantUpdate($arguments, $trustedContext),
            'store.variant.status.set' => $this->previewStoreVariantStatus($arguments, $trustedContext),
            'store.reference_data.read' => $this->previewStoreReferenceData($trustedContext),
            'store.orders.read' => $this->previewStoreOrders($arguments, $trustedContext),
            'store.order.items.read' => $this->previewStoreOrderItems($arguments, $trustedContext),
            'store.inventory.read', 'operations.inventory.read' => $this->previewWorkspaceInventory($trustedContext),
            'store.dashboard.summary.read', 'operations.dashboard.summary.read' => $this->previewOperationsDashboardSummary($trustedContext),
            'workspace.tax.submissions.read' => $this->previewWorkspaceTaxSubmissions($trustedContext),
            'workspace.payroll.runs.read' => $this->previewWorkspacePayrollRuns($trustedContext),
            'finance.cheques.summary.read' => $this->previewFinanceChequeSummary($trustedContext),
            'workspace.payroll.time.entries.summary.read' => $this->previewWorkspacePayrollTimeEntries($trustedContext),
            'workspace.branches.read' => $this->previewWorkspaceBranches($trustedContext),
            'workspace.branch.transfers.read' => $this->previewBranchTransfers($arguments, $trustedContext),
            'workspace.branch.staff.read' => $this->previewWorkspaceBranchStaff($arguments, $trustedContext),
            'operations.party.directory.read' => $this->previewOperationsPartyDirectory($arguments, $trustedContext),
            'operations.cash.shifts.read' => $this->previewOperationsCashShifts($trustedContext),
            'workspace.branch.update' => $this->previewWorkspaceBranchUpdate($arguments, $trustedContext),
            default => throw new InvalidArgumentException('Unknown or unavailable tool.'),
        };
    }

    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {

        if (in_array($toolKey, ['store.variant.create', 'store.variant.update', 'store.variant.status.set'], true)) {
            return match ($toolKey) {
                'store.variant.create' => $this->executeStoreVariantCreation($arguments, $trustedContext),
                'store.variant.update' => $this->executeStoreVariantUpdate($arguments, $trustedContext),
                'store.variant.status.set' => $this->executeStoreVariantStatus($arguments, $trustedContext),
            };
        }

        if (in_array($toolKey, ['finance.account.create', 'finance.account.update', 'finance.account.status.set', 'finance.category.create', 'finance.category.status.set', 'finance.budget.create', 'finance.budget.status.set'], true)) {
            return match ($toolKey) {
                'finance.account.create' => $this->executeFinancialAccountCreation($arguments, $trustedContext),
                'finance.account.update' => $this->executeFinancialAccountUpdate($arguments, $trustedContext),
                'finance.account.status.set' => $this->executeFinancialAccountStatus($arguments, $trustedContext),
                'finance.category.create' => $this->executeFinancialCategoryCreation($arguments, $trustedContext),
                'finance.category.status.set' => $this->executeFinancialCategoryStatus($arguments, $trustedContext),
                'finance.budget.create' => $this->executeFinancialBudgetCreation($arguments, $trustedContext),
                'finance.budget.status.set' => $this->executeFinancialBudgetStatus($arguments, $trustedContext),
            };
        }

        if ($toolKey === 'projects.project.create') {
            return $this->executeProjectCreation($arguments, $trustedContext);
        }

        if ($toolKey === 'workspace.branch.update') {
            return $this->executeBranchUpdate($arguments, $trustedContext);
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

        // Dashboard report pages use a bounded inclusive 93-calendar-day window.
        if ($fromDate->addDays(92)->lessThan($toDate)) {
            throw ValidationException::withMessages([
                'from' => 'بازه گزارش نباید بیشتر از ۹۳ روز باشد.',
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
                'label' => (string) ($point['label'] ?? ''),
                'count' => max(0, (int) ($point['count'] ?? 0)),
            ], $report['trend'] ?? []), 0, 31),
            'financial_note' => mb_substr((string) ($report['financialNote'] ?? ''), 0, 220, 'UTF-8'),
            'breakdown_title' => mb_substr((string) ($report['breakdownTitle'] ?? ''), 0, 180, 'UTF-8'),
            'breakdown' => array_slice(array_map(static fn (array $item): array => [
                'name' => mb_substr((string) ($item['name'] ?? ''), 0, 150, 'UTF-8'),
                'quantity' => mb_substr((string) ($item['quantity'] ?? '0'), 0, 40, 'UTF-8'),
            ], $report['breakdown'] ?? []), 0, 8),
            'details_title' => mb_substr((string) ($report['detailsTitle'] ?? ''), 0, 180, 'UTF-8'),
            'details' => array_slice(array_map(static fn (array $item): array => [
                'name' => mb_substr((string) ($item['name'] ?? ''), 0, 150, 'UTF-8'),
                'quantity' => mb_substr((string) ($item['quantity'] ?? '0'), 0, 40, 'UTF-8'),
            ], $report['details'] ?? []), 0, 20),
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewBranchTransfers(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $branchId = (int) ($arguments['branch_id'] ?? 0);
        if ($branchId < 1) {
            throw ValidationException::withMessages([
                'branch_id' => 'یک شعبه معتبر را از فهرست شعب مجاز انتخاب کنید.',
            ]);
        }

        $this->profileAccess->assertSupportsAnyModule($workspace, ['operations', 'inventory']);

        $branch = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($branchId)
            ->firstOrFail();

        $data = $this->branchTransfers->pageData($branch, $actor);
        $paginator = $data['transfers'];
        $transfers = collect($paginator->items())->map(static fn (object $transfer): array => [
            'status' => (string) $transfer->status,
            'source_branch' => mb_substr((string) $transfer->source_branch_name, 0, 150, 'UTF-8'),
            'destination_branch' => mb_substr((string) $transfer->destination_branch_name, 0, 150, 'UTF-8'),
            'created_at' => (string) $transfer->created_at,
            'requested_at' => $transfer->requested_at === null ? '' : (string) $transfer->requested_at,
            'shipped_at' => $transfer->shipped_at === null ? '' : (string) $transfer->shipped_at,
            'received_at' => $transfer->received_at === null ? '' : (string) $transfer->received_at,
            'completed_at' => $transfer->completed_at === null ? '' : (string) $transfer->completed_at,
            'item_count' => is_countable($transfer->items ?? null) ? count($transfer->items) : 0,
        ])->values()->all();

        return [
            'branch_name' => mb_substr((string) data_get($data, 'branch.name'), 0, 150, 'UTF-8'),
            'total' => (int) $paginator->total(),
            'current_page' => (int) $paginator->currentPage(),
            'last_page' => max(1, (int) $paginator->lastPage()),
            'has_more' => $paginator->hasMorePages(),
            'transfers' => $transfers,
        ];
    }

    private function previewWorkspaceMemberDirectory(array $trustedContext): array
    {
        [, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $query = $workspace->users()
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->orderBy('users.name')
            ->orderBy('users.id');

        $total = (clone $query)->count();
        $members = $query
            ->limit(101)
            ->get(['users.id', 'users.name'])
            ->take(100)
            ->map(static fn (User $member): array => [
                'selector_id' => (int) $member->getKey(),
                'name' => mb_substr((string) $member->name, 0, 150, 'UTF-8'),
                'role' => mb_substr((string) $member->pivot->role, 0, 48, 'UTF-8'),
                'status' => mb_substr((string) $member->pivot->status, 0, 24, 'UTF-8'),
            ])
            ->values()
            ->all();

        return [
            'total' => $total,
            'truncated' => $total > count($members),
            'members' => $members,
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewFinancialAccountCreation(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanManage($workspace, $tenant, $actor, true);

        $name = trim((string) ($arguments['name'] ?? ''));
        $type = (string) ($arguments['type'] ?? '');
        $currency = strtoupper(trim((string) ($arguments['currency'] ?? '')));
        $branchId = isset($arguments['branch_id']) ? (int) $arguments['branch_id'] : null;

        if ($name === '' || mb_strlen($name) > 120
            || ! in_array($type, FinancialAccount::TYPES, true)
            || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw ValidationException::withMessages(['account' => 'مشخصات حساب مالی معتبر نیست.']);
        }

        $this->financialAccountAuthorization->assertCanAccessBranch($workspace, $tenant, $actor, $branchId);
        $branchName = 'همه شعب';
        if ($branchId !== null) {
            $branchName = (string) Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->whereKey($branchId)
                ->value('name');
            if ($branchName === '') {
                throw new AuthorizationException('شعبه انتخاب‌شده فعال یا در دسترس نیست.');
            }
        }

        return [
            'operation' => 'finance.account.create',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'account_name' => mb_substr($name, 0, 120, 'UTF-8'),
            'account_type' => $type,
            'currency' => $currency,
            'branch_name' => mb_substr($branchName, 0, 150, 'UTF-8'),
            'summary' => 'ایجاد حساب مالی '.$name.' از نوع '.$type.' با ارز '.$currency,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewFinancialAccountUpdate(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanManage($workspace, $tenant, $actor, true);

        $account = $this->resolveFinancialAccount($arguments, $tenant, $workspace);
        $this->financialAccountAuthorization->assertCanAccessBranch(
            $workspace,
            $tenant,
            $actor,
            $account->branch_id === null ? null : (int) $account->branch_id,
        );
        $expected = (string) ($arguments['expected_revision'] ?? '');
        $revision = $account->revisionFingerprint();
        if (preg_match('/^[a-f0-9]{64}$/', $expected) !== 1 || ! hash_equals($revision, $expected)) {
            throw ValidationException::withMessages(['expected_revision' => 'نسخه حساب مالی تغییر کرده است؛ فهرست را تازه‌سازی کنید.']);
        }

        $name = trim((string) ($arguments['name'] ?? ''));
        $type = (string) ($arguments['type'] ?? '');
        $currency = strtoupper(trim((string) ($arguments['currency'] ?? '')));
        $branchId = isset($arguments['branch_id']) ? (int) $arguments['branch_id'] : ($account->branch_id === null ? null : (int) $account->branch_id);
        if ($name === '' || mb_strlen($name) > 120
            || ! in_array($type, FinancialAccount::TYPES, true)
            || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw ValidationException::withMessages(['account' => 'مشخصات حساب مالی معتبر نیست.']);
        }
        $this->financialAccountAuthorization->assertCanAccessBranch($workspace, $tenant, $actor, $branchId);
        $branchName = 'همه شعب';
        if ($branchId !== null) {
            $branchName = (string) Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->whereKey($branchId)
                ->value('name');
            if ($branchName === '') {
                throw new AuthorizationException('شعبه انتخاب‌شده فعال یا در دسترس نیست.');
            }
        }

        return [
            'operation' => 'finance.account.update',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'account_name' => mb_substr((string) $account->name, 0, 120, 'UTF-8'),
            'target_name' => mb_substr($name, 0, 120, 'UTF-8'),
            'account_type' => $type,
            'currency' => $currency,
            'branch_name' => mb_substr($branchName, 0, 150, 'UTF-8'),
            'summary' => 'به‌روزرسانی حساب مالی '.$account->name.' به '.$name,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewFinancialAccountStatus(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanManage($workspace, $tenant, $actor, true);
        $account = $this->resolveFinancialAccount($arguments, $tenant, $workspace);
        $this->financialAccountAuthorization->assertCanAccessBranch(
            $workspace,
            $tenant,
            $actor,
            $account->branch_id === null ? null : (int) $account->branch_id,
        );

        $expected = (string) ($arguments['expected_revision'] ?? '');
        $revision = $account->revisionFingerprint() ?? '';
        if ($expected === '' || ! hash_equals($revision, $expected)) {
            throw ValidationException::withMessages(['expected_revision' => 'نسخه حساب مالی تغییر کرده است؛ فهرست را تازه‌سازی کنید.']);
        }

        return [
            'operation' => 'finance.account.status.set',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'account_name' => mb_substr((string) $account->name, 0, 120, 'UTF-8'),
            'current_active' => (bool) $account->is_active,
            'target_active' => (bool) ($arguments['is_active'] ?? false),
            'summary' => ((bool) ($arguments['is_active'] ?? false) ? 'فعال‌سازی' : 'غیرفعال‌سازی').' حساب مالی '.$account->name,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeFinancialAccountCreation(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $account = $this->createFinancialAccount->execute($workspace, $actor, [
            'name' => $arguments['name'],
            'type' => $arguments['type'],
            'currency' => $arguments['currency'],
            'branch_id' => $arguments['branch_id'] ?? null,
        ]);

        return $this->financialAccountResult($account);
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeFinancialAccountUpdate(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $account = $this->resolveFinancialAccount($arguments, $tenant, $workspace);
        $branchId = isset($arguments['branch_id']) ? (int) $arguments['branch_id'] : ($account->branch_id === null ? null : (int) $account->branch_id);

        $updated = $this->updateFinancialAccount->execute($workspace, $account, $actor, [
            'name' => $arguments['name'],
            'type' => $arguments['type'],
            'currency' => $arguments['currency'],
            'branch_id' => $branchId,
            'institution_name' => $account->institution_name,
            'reference_hint' => $account->reference_hint,
        ], (string) $arguments['expected_revision']);

        return $this->financialAccountResult($updated);
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeFinancialAccountStatus(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $account = $this->resolveFinancialAccount($arguments, $tenant, $workspace);
        $updated = $this->setFinancialAccountStatus->execute(
            $workspace,
            $account,
            $actor,
            (bool) $arguments['is_active'],
            (string) $arguments['expected_revision'],
        );

        return $this->financialAccountResult($updated);
    }

    /** @param array<string, mixed> $arguments
     */
    private function resolveFinancialAccount(array $arguments, Tenant $tenant, Workspace $workspace): FinancialAccount
    {
        $accountId = (int) ($arguments['account_id'] ?? 0);
        if ($accountId < 1) {
            throw ValidationException::withMessages(['account_id' => 'حساب مالی معتبر را از فهرست مجاز انتخاب کنید.']);
        }

        return FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($accountId)
            ->firstOrFail();
    }

    private function financialAccountResult(FinancialAccount $account): array
    {
        return [
            'record_id' => (int) $account->getKey(),
            'name' => (string) $account->name,
            'type' => (string) $account->type,
            'currency' => (string) $account->currency,
            'is_active' => (bool) $account->is_active,
        ];
    }

    /** @return array<string, mixed> */
    private function financialAccountPreviewSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['operation', 'workspace_name', 'account_name', 'account_type', 'currency', 'branch_name', 'summary'],
            'properties' => [
                'operation' => ['type' => 'string', 'maxLength' => 100],
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'account_name' => ['type' => 'string', 'maxLength' => 120],
                'target_name' => ['type' => 'string', 'maxLength' => 120],
                'account_type' => ['type' => 'string', 'maxLength' => 40],
                'currency' => ['type' => 'string', 'maxLength' => 3],
                'branch_name' => ['type' => 'string', 'maxLength' => 150],
                'summary' => ['type' => 'string', 'maxLength' => 400],
                'current_active' => ['type' => 'boolean'],
                'target_active' => ['type' => 'boolean'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function financialAccountStatusPreviewSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['operation', 'workspace_name', 'account_name', 'current_active', 'target_active', 'summary'],
            'properties' => [
                'operation' => ['type' => 'string', 'maxLength' => 100],
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'account_name' => ['type' => 'string', 'maxLength' => 120],
                'current_active' => ['type' => 'boolean'],
                'target_active' => ['type' => 'boolean'],
                'summary' => ['type' => 'string', 'maxLength' => 400],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function financialAccountOutputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['record_id', 'name', 'type', 'currency', 'is_active'],
            'properties' => [
                'record_id' => ['type' => 'integer', 'minimum' => 1],
                'name' => ['type' => 'string', 'maxLength' => 120],
                'type' => ['type' => 'string', 'maxLength' => 40],
                'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                'is_active' => ['type' => 'boolean'],
            ],
        ];
    }

    private function previewFinancialCategoryStatus(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanManage($workspace, $tenant, $actor, true);
        $this->financialAccountAuthorization->assertCanManageWorkspaceWide($workspace, $tenant, $actor);

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $arguments['category_id'])
            ->firstOrFail();

        $expectedRevision = (string) $arguments['expected_revision'];
        if (! hash_equals(
            SetFinancialReferenceStatus::financialCategoryRevisionFingerprint($category),
            $expectedRevision,
        )) {
            throw ValidationException::withMessages([
                'expected_revision' => 'اطلاعات دسته‌بندی پس از آخرین خواندن تغییر کرده است؛ فهرست را دوباره بخوانید.',
            ]);
        }

        $targetActive = (bool) $arguments['is_active'];
        if ($category->is_system && ! $targetActive) {
            throw ValidationException::withMessages([
                'category_id' => 'دسته‌بندی‌های پیش‌فرض سامانه قابل غیرفعال‌سازی نیستند.',
            ]);
        }

        return [
            'operation' => 'finance.category.status.set',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'category_name' => mb_substr((string) $category->name, 0, 150, 'UTF-8'),
            'category_type' => (string) $category->type,
            'previous_active' => (bool) $category->is_active,
            'target_active' => $targetActive,
            'summary' => 'تغییر وضعیت دسته‌بندی «'.$category->name.'» از '.($category->is_active ? 'فعال' : 'غیرفعال').' به '.($targetActive ? 'فعال' : 'غیرفعال').'؛ دسته‌بندی‌های سیستمی در برابر غیرفعال‌سازی محافظت می‌شوند.',
        ];
    }

    private function executeFinancialCategoryStatus(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $category = FinancialCategory::query()
            ->where('tenant_id', $trustedContext['tenant']->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey((int) $arguments['category_id'])
            ->firstOrFail();

        $updated = $this->setFinancialReferenceStatus->setCategoryStatus(
            $workspace,
            $category,
            $actor,
            (bool) $arguments['is_active'],
            (string) $arguments['expected_revision'],
        );

        return [
            'record_id' => (int) $updated->getKey(),
            'name' => mb_substr((string) $updated->name, 0, 150, 'UTF-8'),
            'type' => (string) $updated->type,
            'is_active' => (bool) $updated->is_active,
        ];
    }

    private function previewFinancialCategoryCreation(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanManage($workspace, $tenant, $actor, true);
        $this->financialAccountAuthorization->assertCanManageWorkspaceWide($workspace, $tenant, $actor);

        $type = (string) ($arguments['type'] ?? '');
        $name = trim((string) ($arguments['name'] ?? ''));
        if (! in_array($type, FinancialCategory::TYPES, true) || $name === '' || mb_strlen($name) > 120) {
            throw ValidationException::withMessages(['category' => 'مشخصات دسته‌بندی مالی معتبر نیست.']);
        }

        $duplicate = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', $type)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['name' => 'این دسته‌بندی از قبل وجود دارد.']);
        }

        return [
            'operation' => 'finance.category.create',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'category_name' => mb_substr($name, 0, 120, 'UTF-8'),
            'category_type' => $type,
            'summary' => 'ایجاد دسته‌بندی '.($type === 'income' ? 'درآمد' : 'هزینه').' با نام '.$name,
        ];
    }

    private function executeFinancialCategoryCreation(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $category = $this->createFinancialCategory->execute(
            $workspace,
            $actor,
            (string) $arguments['type'],
            (string) $arguments['name'],
        );

        return [
            'record_id' => (int) $category->getKey(),
            'name' => (string) $category->name,
            'type' => (string) $category->type,
            'is_active' => (bool) $category->is_active,
        ];
    }

    private function previewFinancialCategories(array $trustedContext, array $arguments = []): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanView($workspace, $tenant, $actor);

        $query = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->when(isset($arguments['type']), fn ($builder) => $builder->where('type', $arguments['type']))
            ->when(array_key_exists('is_active', $arguments), fn ($builder) => $builder->where('is_active', (bool) $arguments['is_active']))
            ->orderBy('type')
            ->orderBy('name')
            ->orderBy('id');

        $total = (clone $query)->count();
        $categories = $query
            ->limit(101)
            ->get()
            ->take(100)
            ->map(static fn (FinancialCategory $category): array => [
                'category_id' => (int) $category->getKey(),
                'name' => mb_substr((string) $category->name, 0, 150, 'UTF-8'),
                'type' => (string) $category->type,
                'is_system' => (bool) $category->is_system,
                'is_active' => (bool) $category->is_active,
                'expected_revision' => SetFinancialReferenceStatus::financialCategoryRevisionFingerprint($category),
            ])
            ->values()
            ->all();

        return [
            'total' => $total,
            'truncated' => $total > count($categories),
            'categories' => $categories,
        ];
    }

    private function previewFinancialBudgetCreation(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanManage($workspace, $tenant, $actor, true);

        $name = trim((string) ($arguments['name'] ?? ''));
        $amount = (string) ($arguments['target_amount'] ?? '');
        $currency = strtoupper(trim((string) ($arguments['currency'] ?? '')));
        $categoryId = (int) ($arguments['category_id'] ?? 0);
        $startsOn = (string) ($arguments['starts_on'] ?? '');
        $endsOn = (string) ($arguments['ends_on'] ?? '');
        $branchId = isset($arguments['branch_id']) ? (int) $arguments['branch_id'] : null;

        if ($name === '' || mb_strlen($name) > 120 || $categoryId < 1
            || ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $amount)
            || ! preg_match('/[1-9]/', $amount)
            || preg_match('/^[A-Z]{3}$/', $currency) !== 1
            || $startsOn === '' || $endsOn === '' || $startsOn > $endsOn) {
            throw ValidationException::withMessages(['budget' => 'مشخصات بودجه معتبر نیست.']);
        }

        $category = FinancialCategory::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('type', 'expense')
            ->where('is_active', true)
            ->whereKey($categoryId)
            ->firstOrFail();
        $this->financialAccountAuthorization->assertCanAccessBranch($workspace, $tenant, $actor, $branchId);

        $overlap = FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('category_id', $categoryId)
            ->where('currency', $currency)
            ->where('is_active', true)
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn);
        $branchId === null ? $overlap->whereNull('branch_id') : $overlap->where('branch_id', $branchId);
        if ($overlap->exists()) {
            throw ValidationException::withMessages(['starts_on' => 'برای این دسته‌بندی، ارز و شعبه در این بازه بودجه فعال دیگری وجود دارد.']);
        }

        $branchName = 'همه شعب';
        if ($branchId !== null) {
            $branchName = (string) Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->whereKey($branchId)
                ->value('name');
            if ($branchName === '') {
                throw new AuthorizationException('شعبه انتخاب‌شده فعال یا در دسترس نیست.');
            }
        }

        return [
            'operation' => 'finance.budget.create',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'budget_name' => mb_substr($name, 0, 120, 'UTF-8'),
            'category_name' => mb_substr((string) $category->name, 0, 150, 'UTF-8'),
            'target_amount' => $amount,
            'currency' => $currency,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'branch_name' => mb_substr($branchName, 0, 150, 'UTF-8'),
            'summary' => 'ایجاد بودجه '.$name.' برای دسته '.$category->name.' به مبلغ '.$amount.' '.$currency,
        ];
    }

    private function previewFinancialBudgetStatus(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->financialAccountAuthorization->assertCanManage($workspace, $tenant, $actor, true);
        $budget = $this->resolveFinancialBudget($arguments, $tenant, $workspace);
        $this->financialAccountAuthorization->assertCanAccessBranch(
            $workspace,
            $tenant,
            $actor,
            $budget->branch_id === null ? null : (int) $budget->branch_id,
        );

        $targetActive = (bool) ($arguments['is_active'] ?? false);
        if ($targetActive && ! $budget->is_active) {
            $overlap = FinancialBudget::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('category_id', $budget->category_id)
                ->where('currency', $budget->currency)
                ->where('is_active', true)
                ->where('id', '<>', $budget->getKey())
                ->whereDate('starts_on', '<=', $budget->ends_on)
                ->whereDate('ends_on', '>=', $budget->starts_on);
            $budget->branch_id === null ? $overlap->whereNull('branch_id') : $overlap->where('branch_id', $budget->branch_id);
            if ($overlap->exists()) {
                throw ValidationException::withMessages(['is_active' => 'برای این دسته‌بندی، ارز و شعبه در این بازه بودجه فعال دیگری وجود دارد.']);
            }
        }

        return [
            'operation' => 'finance.budget.status.set',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'budget_name' => mb_substr((string) $budget->name, 0, 120, 'UTF-8'),
            'category_name' => mb_substr((string) ($budget->category?->name ?? ''), 0, 150, 'UTF-8'),
            'target_amount' => (string) $budget->target_amount,
            'currency' => (string) $budget->currency,
            'branch_name' => mb_substr((string) ($budget->branch?->name ?? 'همه شعب'), 0, 150, 'UTF-8'),
            'starts_on' => $budget->starts_on->toDateString(),
            'ends_on' => $budget->ends_on->toDateString(),
            'current_active' => (bool) $budget->is_active,
            'target_active' => $targetActive,
            'summary' => ($targetActive ? 'فعال‌سازی' : 'غیرفعال‌سازی').' بودجه '.$budget->name,
        ];
    }

    private function executeFinancialBudgetCreation(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $budget = $this->createFinancialBudget->execute($workspace, $actor, $arguments);

        return $this->financialBudgetResult($budget);
    }

    private function executeFinancialBudgetStatus(array $arguments, array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $budget = $this->resolveFinancialBudget($arguments, $tenant, $workspace);
        $updated = $this->setFinancialBudgetStatus->execute(
            $workspace,
            $budget,
            $actor,
            (bool) $arguments['is_active'],
        );

        return $this->financialBudgetResult($updated);
    }

    private function resolveFinancialBudget(array $arguments, Tenant $tenant, Workspace $workspace): FinancialBudget
    {
        $budgetId = (int) ($arguments['budget_id'] ?? 0);
        if ($budgetId < 1) {
            throw ValidationException::withMessages(['budget_id' => 'بودجه معتبر را از فهرست مجاز انتخاب کنید.']);
        }

        return FinancialBudget::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->with(['category:id,name', 'branch:id,name'])
            ->whereKey($budgetId)
            ->firstOrFail();
    }

    private function financialBudgetResult(FinancialBudget $budget): array
    {
        return [
            'record_id' => (int) $budget->getKey(),
            'name' => (string) $budget->name,
            'currency' => (string) $budget->currency,
            'is_active' => (bool) $budget->is_active,
        ];
    }

    private function financialBudgetPreviewSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['operation', 'workspace_name', 'budget_name', 'category_name', 'target_amount', 'currency', 'starts_on', 'ends_on', 'branch_name', 'summary'],
            'properties' => [
                'operation' => ['type' => 'string', 'maxLength' => 100],
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'budget_name' => ['type' => 'string', 'maxLength' => 120],
                'category_name' => ['type' => 'string', 'maxLength' => 150],
                'target_amount' => ['type' => 'string', 'maxLength' => 64],
                'currency' => ['type' => 'string', 'maxLength' => 3],
                'starts_on' => ['type' => 'string', 'format' => 'date'],
                'ends_on' => ['type' => 'string', 'format' => 'date'],
                'branch_name' => ['type' => 'string', 'maxLength' => 150],
                'summary' => ['type' => 'string', 'maxLength' => 400],
                'current_active' => ['type' => 'boolean'],
                'target_active' => ['type' => 'boolean'],
            ],
        ];
    }

    private function financialBudgetStatusPreviewSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['operation', 'workspace_name', 'budget_name', 'category_name', 'target_amount', 'currency', 'branch_name', 'starts_on', 'ends_on', 'current_active', 'target_active', 'summary'],
            'properties' => [
                'operation' => ['type' => 'string', 'maxLength' => 100],
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'budget_name' => ['type' => 'string', 'maxLength' => 120],
                'category_name' => ['type' => 'string', 'maxLength' => 150],
                'target_amount' => ['type' => 'string', 'maxLength' => 64],
                'currency' => ['type' => 'string', 'maxLength' => 3],
                'branch_name' => ['type' => 'string', 'maxLength' => 150],
                'starts_on' => ['type' => 'string', 'format' => 'date'],
                'ends_on' => ['type' => 'string', 'format' => 'date'],
                'current_active' => ['type' => 'boolean'],
                'target_active' => ['type' => 'boolean'],
                'summary' => ['type' => 'string', 'maxLength' => 400],
            ],
        ];
    }

    private function financialBudgetOutputSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['record_id', 'name', 'currency', 'is_active'],
            'properties' => [
                'record_id' => ['type' => 'integer', 'minimum' => 1],
                'name' => ['type' => 'string', 'maxLength' => 120],
                'currency' => ['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'],
                'is_active' => ['type' => 'boolean'],
            ],
        ];
    }

    private function previewFinancialAccounts(array $trustedContext): array
    {
        [$actor, $tenant, $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $membership = $workspace->users()
            ->whereKey($actor->getKey())
            ->wherePivot('tenant_id', $tenant->getKey())
            ->wherePivot('status', 'active')
            ->first();

        if ($membership === null) {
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

        $query = FinancialAccount::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());

        if ($branchScope !== null) {
            if ($branchScope === []) {
                $query->whereRaw('1 = 0');
            } else {
                // Branch members cannot see workspace-wide accounts or accounts
                // assigned to a branch outside their active membership scope.
                $query->whereIn('branch_id', $branchScope);
            }
        }

        $total = (clone $query)->count();
        $accounts = $query
            ->orderBy('name')
            ->orderBy('id')
            ->limit(101)
            ->get(['id', 'name', 'type', 'currency', 'is_active', 'updated_at'])
            ->take(100)
            ->map(static fn (FinancialAccount $account): array => [
                'account_id' => (int) $account->getKey(),
                'name' => mb_substr((string) $account->name, 0, 180, 'UTF-8'),
                'type' => (string) $account->type,
                'currency' => (string) $account->currency,
                'is_active' => (bool) $account->is_active,
                'expected_revision' => $account->revisionFingerprint(),
            ])
            ->values()
            ->all();

        return [
            'total' => $total,
            'truncated' => $total > count($accounts),
            'accounts' => $accounts,
        ];
    }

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

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewStoreVariantCreation(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $parentProductId = (int) ($arguments['parent_product_id'] ?? 0);
        if ($parentProductId < 1) {
            throw ValidationException::withMessages([
                'parent_product_id' => 'کالای پایه معتبر نیست.',
            ]);
        }

        $name = trim((string) ($arguments['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => 'نام تنوع کالا الزامی است.',
            ]);
        }

        $detail = $this->storeCatalogExtension->productDetail(
            (int) $workspace->getKey(),
            $parentProductId,
            $actor,
        );
        $product = is_array($detail['product'] ?? null) ? $detail['product'] : [];
        $parent = is_array($detail['parent'] ?? null) ? $detail['parent'] : [];

        if (($product['parentProductId'] ?? null) !== null || ($product['status'] ?? null) !== 'active') {
            throw ValidationException::withMessages([
                'parent_product_id' => 'برای ساخت تنوع باید یک کالای پایه فعال انتخاب شود.',
            ]);
        }

        if (mb_strlen((string) ($parent['name'] ?? '').' — '.$name, 'UTF-8') > 180) {
            throw ValidationException::withMessages([
                'name' => 'نام ترکیبی کالای پایه و تنوع نباید بیشتر از ۱۸۰ نویسه باشد.',
            ]);
        }

        $attributes = $this->validatedStoreVariantAttributes($arguments['attributes'] ?? []);
        $barcode = trim((string) ($arguments['barcode'] ?? ''));

        return [
            'summary' => mb_substr('ایجاد تنوع «'.$name.'» برای کالای «'.(string) ($parent['name'] ?? '').'» پس از تأیید.', 0, 300, 'UTF-8'),
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'parent_product' => [
                'name' => mb_substr((string) ($parent['name'] ?? ''), 0, 180, 'UTF-8'),
                'sku' => mb_substr((string) ($parent['sku'] ?? ''), 0, 80, 'UTF-8'),
            ],
            'variant' => [
                'name' => mb_substr($name, 0, 120, 'UTF-8'),
                'sku' => 'پس از تأیید توسط سامانه تولید می‌شود',
                'barcode' => mb_substr($barcode, 0, 100, 'UTF-8'),
                'attributes' => $attributes,
                'status' => 'active',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewStoreVariantUpdate(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $variantId = (int) ($arguments['variant_id'] ?? 0);
        $expectedRevision = (int) ($arguments['expected_revision'] ?? 0);
        if ($variantId < 1 || $expectedRevision < 1) {
            throw ValidationException::withMessages([
                'variant_id' => 'شناسه و نسخه تنوع کالا معتبر نیست.',
            ]);
        }

        $detail = $this->storeCatalogExtension->productDetail(
            (int) $workspace->getKey(),
            $variantId,
            $actor,
        );
        $variant = is_array($detail['product'] ?? null) ? $detail['product'] : [];
        $parent = is_array($detail['parent'] ?? null) ? $detail['parent'] : [];

        if (($variant['parentProductId'] ?? null) === null) {
            throw ValidationException::withMessages([
                'variant_id' => 'این شناسه متعلق به کالای پایه است، نه یک تنوع.',
            ]);
        }

        if ((int) ($variant['revision'] ?? 0) !== $expectedRevision) {
            abort(409, 'تنوع کالا پس از آخرین خواندن تغییر کرده است؛ فهرست را دوباره بخوانید.');
        }

        $name = trim((string) ($arguments['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => 'نام تنوع کالا الزامی است.',
            ]);
        }

        if (mb_strlen((string) ($parent['name'] ?? '').' — '.$name, 'UTF-8') > 180) {
            throw ValidationException::withMessages([
                'name' => 'نام ترکیبی کالای پایه و تنوع نباید بیشتر از ۱۸۰ نویسه باشد.',
            ]);
        }

        $attributes = $this->validatedStoreVariantAttributes($arguments['attributes'] ?? []);
        $barcode = trim((string) ($arguments['barcode'] ?? ''));
        $beforeAttributes = $this->safeStoreVariantAttributes($variant['attributes'] ?? []);

        return [
            'summary' => 'ویرایش مشخصات تنوع «'.(string) ($variant['name'] ?? '').'» پس از تأیید.',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'parent_product' => [
                'name' => mb_substr((string) ($parent['name'] ?? ''), 0, 180, 'UTF-8'),
                'sku' => mb_substr((string) ($parent['sku'] ?? ''), 0, 80, 'UTF-8'),
            ],
            'variant_id' => $variantId,
            'expected_revision' => $expectedRevision,
            'before' => [
                'name' => mb_substr((string) ($variant['name'] ?? ''), 0, 180, 'UTF-8'),
                'barcode' => mb_substr((string) ($variant['barcode'] ?? ''), 0, 100, 'UTF-8'),
                'attributes' => $beforeAttributes,
            ],
            'after' => [
                'name' => mb_substr((string) ($parent['name'] ?? '').' — '.$name, 0, 180, 'UTF-8'),
                'barcode' => mb_substr($barcode, 0, 100, 'UTF-8'),
                'attributes' => $attributes,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function previewStoreVariantStatus(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $variantId = (int) ($arguments['variant_id'] ?? 0);
        $expectedRevision = (int) ($arguments['expected_revision'] ?? 0);
        $nextStatus = $arguments['status'] ?? null;
        if ($variantId < 1 || $expectedRevision < 1 || ! is_string($nextStatus)
            || ! in_array($nextStatus, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'variant' => 'شناسه، نسخه یا وضعیت تنوع کالا معتبر نیست.',
            ]);
        }

        $detail = $this->storeCatalogExtension->productDetail(
            (int) $workspace->getKey(),
            $variantId,
            $actor,
        );
        $variant = is_array($detail['product'] ?? null) ? $detail['product'] : [];
        $parent = is_array($detail['parent'] ?? null) ? $detail['parent'] : [];

        if (($variant['parentProductId'] ?? null) === null) {
            throw ValidationException::withMessages([
                'variant_id' => 'تغییر وضعیت فقط برای تنوع کالا مجاز است.',
            ]);
        }

        if ((int) ($variant['revision'] ?? 0) !== $expectedRevision) {
            abort(409, 'تنوع کالا پس از آخرین خواندن تغییر کرده است؛ فهرست را دوباره بخوانید.');
        }

        $currentStatus = (string) ($variant['status'] ?? '');
        if ($currentStatus === $nextStatus) {
            throw ValidationException::withMessages([
                'status' => 'تنوع کالا هم‌اکنون همین وضعیت را دارد.',
            ]);
        }

        return [
            'summary' => 'تغییر وضعیت تنوع «'.(string) ($variant['name'] ?? '').'» از '.$currentStatus.' به '.$nextStatus.' پس از تأیید.',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'parent_product' => [
                'name' => mb_substr((string) ($parent['name'] ?? ''), 0, 180, 'UTF-8'),
                'sku' => mb_substr((string) ($parent['sku'] ?? ''), 0, 80, 'UTF-8'),
            ],
            'variant_id' => $variantId,
            'name' => mb_substr((string) ($variant['name'] ?? ''), 0, 180, 'UTF-8'),
            'sku' => mb_substr((string) ($variant['sku'] ?? ''), 0, 80, 'UTF-8'),
            'from_status' => $currentStatus,
            'to_status' => $nextStatus,
            'expected_revision' => $expectedRevision,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function validatedStoreVariantAttributes(mixed $attributes): array
    {
        if (! is_array($attributes) || (count($attributes) > 0 && array_is_list($attributes)) || count($attributes) > 20) {
            throw ValidationException::withMessages([
                'attributes' => 'ویژگی‌ها باید یک شیء با حداکثر ۲۰ ویژگی باشند.',
            ]);
        }

        $validated = [];
        foreach ($attributes as $key => $value) {
            if (! is_string($key) || trim($key) === '' || mb_strlen($key, 'UTF-8') > 60
                || ! is_string($value) || mb_strlen($value, 'UTF-8') > 100) {
                throw ValidationException::withMessages([
                    'attributes' => 'نام و مقدار هر ویژگی باید متنی و در محدوده مجاز باشد.',
                ]);
            }

            $validated[trim($key)] = $value;
        }

        return $validated;
    }

    /**
     * @return array<string, string>
     */
    private function safeStoreVariantAttributes(mixed $attributes): array
    {
        if (! is_array($attributes) || (count($attributes) > 0 && array_is_list($attributes))) {
            return [];
        }

        $safe = [];
        foreach (array_slice($attributes, 0, 20, true) as $key => $value) {
            if (is_string($key) && trim($key) !== '' && is_scalar($value)
                && mb_strlen($key, 'UTF-8') <= 60 && mb_strlen((string) $value, 'UTF-8') <= 100) {
                $safe[trim($key)] = (string) $value;
            }
        }

        return $safe;
    }

    private function previewStoreVariants(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $productId = $arguments['product_id'] ?? null;
        if (! is_int($productId) || $productId < 1) {
            throw ValidationException::withMessages([
                'product_id' => 'شناسه کالای پایه معتبر نیست.',
            ]);
        }

        $detail = $this->storeCatalogExtension->productDetail(
            (int) $workspace->getKey(),
            $productId,
            $actor,
        );
        $parent = is_array($detail['parent'] ?? null) ? $detail['parent'] : [];
        $variants = collect($detail['variants'] ?? [])
            ->take(50)
            ->map(function (mixed $variant): array {
                $attributes = data_get($variant, 'attributes', []);
                if (! is_array($attributes)) {
                    $attributes = [];
                }

                $safeAttributes = [];
                foreach (array_slice($attributes, 0, 20, true) as $key => $value) {
                    if (
                        is_string($key)
                        && trim($key) !== ''
                        && (is_string($value) || is_int($value) || is_float($value) || is_bool($value))
                    ) {
                        $safeAttributes[mb_substr($key, 0, 60, 'UTF-8')] = mb_substr((string) $value, 0, 100, 'UTF-8');
                    }
                }

                return [
                    'id' => (int) data_get($variant, 'id', 0),
                    'name' => mb_substr((string) data_get($variant, 'name', ''), 0, 180, 'UTF-8'),
                    'sku' => mb_substr((string) data_get($variant, 'sku', ''), 0, 80, 'UTF-8'),
                    'barcode' => mb_substr((string) data_get($variant, 'barcode', ''), 0, 100, 'UTF-8'),
                    'attributes' => $safeAttributes,
                    'status' => (string) data_get($variant, 'status', 'inactive'),
                    'revision' => max(1, (int) data_get($variant, 'revision', 1)),
                ];
            })
            ->values()
            ->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'parent_product' => [
                'name' => mb_substr((string) data_get($parent, 'name', ''), 0, 180, 'UTF-8'),
                'sku' => mb_substr((string) data_get($parent, 'sku', ''), 0, 80, 'UTF-8'),
            ],
            'variants' => $variants,
        ];
    }

    private function previewStoreOrderItems(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $kind = $arguments['kind'] ?? null;
        $orderNumber = $arguments['order_number'] ?? null;
        if (
            ! is_string($kind)
            || ! in_array($kind, ['sales', 'purchases'], true)
            || ! is_string($orderNumber)
            || trim($orderNumber) === ''
            || mb_strlen(trim($orderNumber), 'UTF-8') > 64
        ) {
            throw ValidationException::withMessages([
                'order_number' => 'شماره سفارش یا نوع آن معتبر نیست.',
            ]);
        }

        return $this->storeCatalogExtension->orderItems(
            (int) $workspace->getKey(),
            $actor,
            $kind,
            trim($orderNumber),
        );
    }

    private function previewStoreReferenceData(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        return $this->storeCatalogExtension->referenceData(
            (int) $workspace->getKey(),
            $actor,
        );
    }

    private function previewStoreOrders(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $kind = $arguments['kind'] ?? null;
        if (! is_string($kind) || ! in_array($kind, ['sales', 'purchases'], true)) {
            throw ValidationException::withMessages([
                'kind' => 'نوع سفارش معتبر نیست.',
            ]);
        }

        return $this->storeCatalogExtension->orderSummaries(
            (int) $workspace->getKey(),
            $actor,
            $kind,
        );
    }

    /** @return array<string, mixed> */
    private function operationsDashboardSummaryOutputSchema(): array
    {
        $order = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['order_number', 'status', 'created_at', 'posted_at'],
            'properties' => [
                'order_number' => ['type' => 'string', 'maxLength' => 64],
                'status' => ['type' => 'string', 'maxLength' => 32],
                'created_at' => ['type' => 'string', 'maxLength' => 40],
                'posted_at' => ['type' => 'string', 'maxLength' => 40],
            ],
        ];
        $movement = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['movement_type', 'product_name', 'quantity', 'unit', 'warehouse_name', 'created_at'],
            'properties' => [
                'movement_type' => ['type' => 'string', 'maxLength' => 40],
                'product_name' => ['type' => 'string', 'maxLength' => 180],
                'quantity' => ['type' => 'string', 'maxLength' => 40],
                'unit' => ['type' => 'string', 'maxLength' => 40],
                'warehouse_name' => ['type' => 'string', 'maxLength' => 150],
                'created_at' => ['type' => 'string', 'maxLength' => 40],
            ],
        ];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => [
                'workspace_name', 'currency', 'scope_note', 'metrics', 'can_manage',
                'can_manage_inventory', 'can_view_financials', 'recent_sales',
                'recent_sales_truncated', 'recent_purchases', 'recent_purchases_truncated',
                'recent_movements', 'recent_movements_truncated',
            ],
            'properties' => [
                'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                'currency' => ['type' => 'string', 'maxLength' => 3],
                'scope_note' => ['type' => 'string', 'maxLength' => 220],
                'metrics' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [
                        'catalog_products_total', 'active_catalog_items', 'active_inventory_products',
                        'visible_warehouses_total', 'visible_active_warehouses_total',
                        'visible_stock_lines_total', 'visible_sales_orders_total',
                        'visible_purchase_orders_total', 'visible_inventory_movements_total',
                        'visible_active_parties_total',
                    ],
                    'properties' => [
                        'catalog_products_total' => ['type' => 'integer', 'minimum' => 0],
                        'active_catalog_items' => ['type' => 'integer', 'minimum' => 0],
                        'active_inventory_products' => ['type' => 'integer', 'minimum' => 0],
                        'visible_warehouses_total' => ['type' => 'integer', 'minimum' => 0],
                        'visible_active_warehouses_total' => ['type' => 'integer', 'minimum' => 0],
                        'visible_stock_lines_total' => ['type' => 'integer', 'minimum' => 0],
                        'visible_sales_orders_total' => ['type' => 'integer', 'minimum' => 0],
                        'visible_purchase_orders_total' => ['type' => 'integer', 'minimum' => 0],
                        'visible_inventory_movements_total' => ['type' => 'integer', 'minimum' => 0],
                        'visible_active_parties_total' => ['type' => 'integer', 'minimum' => 0],
                    ],
                ],
                'can_manage' => ['type' => 'boolean'],
                'can_manage_inventory' => ['type' => 'boolean'],
                'can_view_financials' => ['type' => 'boolean'],
                'recent_sales' => ['type' => 'array', 'maxItems' => 5, 'items' => $order],
                'recent_sales_truncated' => ['type' => 'boolean'],
                'recent_purchases' => ['type' => 'array', 'maxItems' => 5, 'items' => $order],
                'recent_purchases_truncated' => ['type' => 'boolean'],
                'recent_movements' => ['type' => 'array', 'maxItems' => 6, 'items' => $movement],
                'recent_movements_truncated' => ['type' => 'boolean'],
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

        $inventory = $this->sharedOperations->pageData((int) $workspace->getKey(), $actor, 'inventory');
        $purchasing = $this->sharedOperations->pageData((int) $workspace->getKey(), $actor, 'purchasing');
        $records = $inventory['records'];
        $sales = $records['orders'];
        $purchases = $purchasing['records']['orders'];
        $warehouses = $records['warehouses'];
        $movements = $records['movements'];

        $mapOrders = static fn (array $orders): array => array_map(
            static fn (object $order): array => [
                'order_number' => mb_substr((string) $order->number, 0, 64, 'UTF-8'),
                'status' => (string) $order->status,
                'created_at' => (string) $order->created_at,
                'posted_at' => (string) ($order->posted_at ?? ''),
            ],
            array_slice($orders, 0, 5),
        );
        $recentMovements = array_map(
            static fn (object $movement): array => [
                'movement_type' => (string) $movement->type,
                'product_name' => mb_substr((string) $movement->product_name, 0, 180, 'UTF-8'),
                'quantity' => (string) ($movement->entered_quantity ?? $movement->quantity),
                'unit' => mb_substr((string) ($movement->entered_unit_name ?: $movement->stock_unit_name ?: $movement->product_unit ?: ''), 0, 40, 'UTF-8'),
                'warehouse_name' => mb_substr((string) $movement->warehouse_name, 0, 150, 'UTF-8'),
                'created_at' => (string) $movement->created_at,
            ],
            array_slice($movements->items(), 0, 6),
        );
        $salesItems = $sales->items();
        $purchaseItems = $purchases->items();
        $guideCounts = $inventory['guideCounts'] ?? [];

        return [
            'workspace_name' => (string) $inventory['workspace']['name'],
            'currency' => strtoupper((string) $inventory['workspace']['currency']),
            'scope_note' => 'سفارش‌ها، انبارها و گردش موجودی فقط در شعب قابل مشاهده محاسبه شده‌اند؛ شمار کاتالوگ کالا در سطح فضای کاری است.',
            'metrics' => [
                'catalog_products_total' => (int) $records['products']->total(),
                'active_catalog_items' => (int) ($guideCounts['activeCatalogItems'] ?? 0),
                'active_inventory_products' => (int) ($guideCounts['activeInventoryProducts'] ?? 0),
                'visible_warehouses_total' => (int) $warehouses->count(),
                'visible_active_warehouses_total' => (int) $warehouses->where('status', 'active')->count(),
                'visible_stock_lines_total' => (int) $records['balances']->total(),
                'visible_sales_orders_total' => (int) $sales->total(),
                'visible_purchase_orders_total' => (int) $purchases->total(),
                'visible_inventory_movements_total' => (int) $movements->total(),
                'visible_active_parties_total' => (int) ($guideCounts['activeParties'] ?? 0),
            ],
            'can_manage' => (bool) $inventory['canManage'],
            'can_manage_inventory' => (bool) $inventory['canManageInventory'],
            'can_view_financials' => (bool) $inventory['canViewFinancials'],
            'recent_sales' => $mapOrders($salesItems),
            'recent_sales_truncated' => $sales->total() > min(5, count($salesItems)),
            'recent_purchases' => $mapOrders($purchaseItems),
            'recent_purchases_truncated' => $purchases->total() > min(5, count($purchaseItems)),
            'recent_movements' => $recentMovements,
            'recent_movements_truncated' => $movements->total() > count($recentMovements),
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
    private function partyDirectoryPermission(Workspace $workspace): ?string
    {
        try {
            $profile = $this->profileAccess->profile($workspace);
        } catch (AuthorizationException) {
            return null;
        }

        if (($profile['family'] ?? null) === 'contracting') {
            return 'projects.view';
        }

        $businessType = $profile['business_type'] ?? null;
        if (in_array($businessType, ['retail', 'store', 'shop', 'market'], true)) {
            return 'store.view';
        }

        $modules = $profile['modules'] ?? [];
        if (is_array($modules) && array_intersect(['operations', 'inventory'], $modules) !== []) {
            return 'operations.view';
        }

        return null;
    }

    private function previewOperationsPartyDirectory(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $partyKind = $arguments['party_kind'] ?? 'all';
        if (! in_array($partyKind, ['all', 'customer', 'supplier'], true)) {
            throw ValidationException::withMessages([
                'party_kind' => 'نوع طرف تجاری معتبر نیست.',
            ]);
        }

        $status = $arguments['status'] ?? null;
        if ($status !== null && ! in_array($status, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages([
                'status' => 'وضعیت طرف تجاری معتبر نیست.',
            ]);
        }

        $directory = $this->sharedOperations->partyDirectoryData(
            (int) $workspace->getKey(),
            $actor,
            [
                'search' => is_string($arguments['search'] ?? null)
                    ? mb_substr(trim($arguments['search']), 0, 100, 'UTF-8')
                    : '',
                'status' => $status,
                'party_kind' => $partyKind === 'all' ? null : $partyKind,
                'page' => max(1, min(1000, (int) ($arguments['page'] ?? 1))),
            ],
        );

        $paginator = data_get($directory, 'records.parties');
        if (! $paginator instanceof LengthAwarePaginator) {
            throw new \LogicException('The party directory returned an invalid pagination result.');
        }

        $parties = $paginator->getCollection()
            ->map(static fn (object $party): array => [
                'party_id' => (int) $party->id,
                'revision' => max(1, (int) ($party->revision ?? 1)),
                'name' => mb_substr((string) $party->name, 0, 180, 'UTF-8'),
                'code' => mb_substr((string) ($party->code ?? ''), 0, 64, 'UTF-8'),
                'type' => (string) $party->type,
                'status' => (string) $party->status,
            ])
            ->values()
            ->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'party_kind' => $partyKind,
            'status' => $status ?? 'all',
            'page' => (int) $paginator->currentPage(),
            'last_page' => max(1, (int) $paginator->lastPage()),
            'per_page' => max(1, min(20, (int) $paginator->perPage())),
            'total' => (int) $paginator->total(),
            'truncated' => $paginator->hasMorePages(),
            'parties' => $parties,
        ];
    }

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
    private function previewWorkspacePayrollTimeEntries(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $data = $this->payrollTimeEntries->pageData($workspace, $actor);
        $entries = collect($data['entries'] ?? []);
        $byType = $entries
            ->groupBy(static fn (array $entry): string => (string) ($entry['type'] ?? 'unknown'))
            ->map(static fn ($group, string $type): array => [
                'type' => mb_substr($type, 0, 24, 'UTF-8'),
                'count' => $group->count(),
                'total_minutes' => (int) $group->sum(static fn (array $entry): int => max(0, (int) ($entry['minutes'] ?? 0))),
            ])
            ->values()
            ->all();
        $byStatus = $entries
            ->groupBy(static fn (array $entry): string => (string) ($entry['status'] ?? 'unknown'))
            ->map(static fn ($group, string $status): array => [
                'status' => mb_substr($status, 0, 24, 'UTF-8'),
                'count' => $group->count(),
            ])
            ->values()
            ->all();

        return [
            'workspace_name' => (string) $workspace->name,
            'sampled_entries' => $entries->count(),
            'truncated' => $entries->count() >= 250,
            'by_type' => $byType,
            'by_status' => $byStatus,
            'draft_periods_available' => min(12, count($data['periods'] ?? [])),
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewFinanceChequeSummary(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $data = $this->chequeManagement->pageData(
            (int) $workspace->getKey(),
            $actor,
            ['page' => 1, 'per_page' => 25],
        );
        $cheques = collect($data['cheques'] ?? []);
        $today = today()->toDateString();
        $nextWeek = today()->addDays(7)->toDateString();

        return [
            'workspace_name' => (string) $workspace->name,
            'total_records' => (int) data_get($data, 'pagination.total', 0),
            'sampled_records' => $cheques->count(),
            'truncated' => (int) data_get($data, 'pagination.total', 0) > $cheques->count(),
            'by_direction' => $cheques
                ->groupBy(static fn (array $cheque): string => (string) ($cheque['direction'] ?? 'unknown'))
                ->map(static fn ($group, string $direction): array => [
                    'direction' => mb_substr($direction, 0, 24, 'UTF-8'),
                    'count' => $group->count(),
                ])
                ->values()
                ->all(),
            'by_status' => $cheques
                ->groupBy(static fn (array $cheque): string => (string) ($cheque['status'] ?? 'unknown'))
                ->map(static fn ($group, string $status): array => [
                    'status' => mb_substr($status, 0, 32, 'UTF-8'),
                    'count' => $group->count(),
                ])
                ->values()
                ->all(),
            'due_buckets' => [
                'past_due_date' => $cheques->filter(static fn (array $cheque): bool => (string) ($cheque['due_date'] ?? '') !== ''
                    && (string) $cheque['due_date'] < $today)->count(),
                'due_within_7_days' => $cheques->filter(static fn (array $cheque): bool => (string) ($cheque['due_date'] ?? '') >= $today
                    && (string) ($cheque['due_date'] ?? '') <= $nextWeek)->count(),
                'later' => $cheques->filter(static fn (array $cheque): bool => (string) ($cheque['due_date'] ?? '') > $nextWeek)->count(),
            ],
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
                'runs.branch_id',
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
                'branch_id' => $run->branch_id === null ? null : (int) $run->branch_id,
                'created_at' => (string) $run->created_at,
            ])
            ->all();

        // Run-level amounts are a separate field group. Recheck compensation
        // access and filter again by its own branch scope before selecting totals.
        $compensationByRun = collect();
        try {
            $compensationScope = $this->payrollAuthorization->branchScope(
                $workspace,
                $actor,
                'payroll.compensation.view',
            );
            $runIds = array_column($recentRuns, 'id');
            if ($runIds !== []) {
                $compensationByRun = DB::table('payroll_runs')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereIn('id', $runIds)
                    ->when($compensationScope !== null, fn ($runs) => $runs->whereIn('branch_id', $compensationScope))
                    ->get([
                        'id', 'gross_total', 'deduction_total', 'tax_total',
                        'employee_insurance_total', 'employer_insurance_total', 'net_total',
                    ])
                    ->keyBy('id');
            }
        } catch (AuthorizationException) {
            // payroll.view remains enough for operational run status, not amounts.
        }

        $recentRuns = collect($recentRuns)->map(static function (array $run) use ($compensationByRun): array {
            $totals = $compensationByRun->get($run['id']);
            unset($run['branch_id']);
            if ($totals !== null) {
                $run['financial_totals'] = [
                    'gross_total' => (string) $totals->gross_total,
                    'deduction_total' => (string) $totals->deduction_total,
                    'tax_total' => (string) $totals->tax_total,
                    'employee_insurance_total' => (string) $totals->employee_insurance_total,
                    'employer_insurance_total' => (string) $totals->employer_insurance_total,
                    'net_total' => (string) $totals->net_total,
                ];
            }

            return $run;
        })->all();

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
    private function previewOperationsCashShifts(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        return $this->sharedOperations->cashShiftDirectoryData(
            (int) $workspace->getKey(),
            $actor,
        );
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
            'operation' => 'projects.project.create',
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

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeStoreVariantCreation(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $variantId = $this->storeCatalogExtension->createVariant(
            (int) $workspace->getKey(),
            (int) $arguments['parent_product_id'],
            $actor,
            [
                'name' => trim((string) $arguments['name']),
                'barcode' => trim((string) ($arguments['barcode'] ?? '')),
                'attributes' => $this->validatedStoreVariantAttributes($arguments['attributes'] ?? []),
                'idempotency_key' => $this->actionIdempotencyKey($trustedContext),
            ],
        );

        return $this->storeVariantResult((int) $workspace->getKey(), $variantId, (int) $arguments['parent_product_id'], $actor);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeStoreVariantUpdate(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $variantId = (int) $arguments['variant_id'];
        $detail = $this->storeCatalogExtension->productDetail(
            (int) $workspace->getKey(),
            $variantId,
            $actor,
        );
        $variant = is_array($detail['product'] ?? null) ? $detail['product'] : [];
        $parentProductId = (int) ($variant['parentProductId'] ?? 0);
        if ($parentProductId < 1) {
            throw ValidationException::withMessages([
                'variant_id' => 'ویرایش فقط برای تنوع کالا مجاز است.',
            ]);
        }

        $this->storeCatalogExtension->updateVariant(
            (int) $workspace->getKey(),
            $variantId,
            $actor,
            (int) $arguments['expected_revision'],
            [
                'name' => trim((string) $arguments['name']),
                'barcode' => trim((string) $arguments['barcode']),
                'attributes' => $this->validatedStoreVariantAttributes($arguments['attributes']),
                'idempotency_key' => $this->actionIdempotencyKey($trustedContext),
            ],
        );

        return $this->storeVariantResult((int) $workspace->getKey(), $variantId, $parentProductId, $actor);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    private function executeStoreVariantStatus(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $this->profileAccess->assertSupportsModule($workspace, 'store');

        $variantId = (int) $arguments['variant_id'];
        $detail = $this->storeCatalogExtension->productDetail(
            (int) $workspace->getKey(),
            $variantId,
            $actor,
        );
        $variant = is_array($detail['product'] ?? null) ? $detail['product'] : [];
        $parentProductId = (int) ($variant['parentProductId'] ?? 0);
        if ($parentProductId < 1) {
            throw ValidationException::withMessages([
                'variant_id' => 'تغییر وضعیت فقط برای تنوع کالا مجاز است.',
            ]);
        }

        $this->storeCatalogExtension->setVariantStatus(
            (int) $workspace->getKey(),
            $variantId,
            $actor,
            (int) $arguments['expected_revision'],
            (string) $arguments['status'],
            $this->actionIdempotencyKey($trustedContext),
        );

        return $this->storeVariantResult((int) $workspace->getKey(), $variantId, $parentProductId, $actor);
    }

    /**
     * @return array<string, mixed>
     */
    private function storeVariantResult(int $workspaceId, int $variantId, int $parentProductId, User $actor): array
    {
        $detail = $this->storeCatalogExtension->productDetail($workspaceId, $variantId, $actor);
        $variant = is_array($detail['product'] ?? null) ? $detail['product'] : [];

        if ($variant === [] || (int) ($variant['parentProductId'] ?? 0) !== $parentProductId) {
            throw new AuthorizationException('The variant is outside the authorized parent product.');
        }

        return [
            'variant_id' => (int) $variant['id'],
            'parent_product_id' => $parentProductId,
            'name' => mb_substr((string) ($variant['name'] ?? ''), 0, 180, 'UTF-8'),
            'sku' => mb_substr((string) ($variant['sku'] ?? ''), 0, 80, 'UTF-8'),
            'barcode' => mb_substr((string) ($variant['barcode'] ?? ''), 0, 100, 'UTF-8'),
            'attributes' => $this->safeStoreVariantAttributes($variant['attributes'] ?? []),
            'status' => in_array(($variant['status'] ?? null), ['active', 'inactive'], true)
                ? (string) $variant['status']
                : 'inactive',
            'revision' => max(1, (int) ($variant['revision'] ?? 1)),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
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
    /** @param array<string, mixed> $trustedContext
     * @return array<string, mixed>
     */
    private function previewProjectDashboardSummary(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        return $this->projects->dashboardSummary((int) $workspace->getKey(), $actor);
    }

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

    /**
     * Load one project using the same scoped domain service used by the project page.
     *
     * @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array{workspace: Workspace, details: array<string, mixed>, project: object}
     */
    private function projectReadContext(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $projectId = (int) ($arguments['project_id'] ?? 0);
        if ($projectId < 1) {
            throw ValidationException::withMessages([
                'project_id' => 'یک پروژه معتبر را از فهرست پروژه‌های مجاز انتخاب کنید.',
            ]);
        }

        $details = $this->projects->dashboard(
            (int) $workspace->getKey(),
            $projectId,
            $actor,
        );
        $project = $details['project'] ?? null;
        if (! is_object($project)) {
            throw (new ModelNotFoundException)->setModel(Workspace::class, [$workspace->getKey()]);
        }

        return ['workspace' => $workspace, 'details' => $details, 'project' => $project];
    }

    /** @param  array<string, mixed>  $1 */
    private function projectReadLimit(array $arguments): int
    {
        $limit = (int) ($arguments['limit'] ?? 50);
        if ($limit < 1 || $limit > 50) {
            throw ValidationException::withMessages([
                'limit' => 'تعداد رکوردهای درخواستی باید بین ۱ تا ۵۰ باشد.',
            ]);
        }

        return $limit;
    }

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    private function previewProjectProgressReportDetails(array $arguments, array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);
        $limit = $this->projectReadLimit($arguments);
        $details = $this->projects->assistantProgressReportDetails(
            (int) $workspace->getKey(),
            (int) ($arguments['project_id'] ?? 0),
            (int) ($arguments['report_id'] ?? 0),
            $actor,
            $limit,
        );
        $projectTitle = (string) ($details['project_title'] ?? '');

        $report = [
            'report_number' => (string) ($details['report_number'] ?? ''),
            'period_start' => (string) ($details['period_start'] ?? ''),
            'period_end' => (string) ($details['period_end'] ?? ''),
            'status' => (string) ($details['status'] ?? ''),
            'summary' => (string) ($details['summary'] ?? ''),
            'physical_progress_percent' => (string) ($details['physical_progress_percent'] ?? '0.0000'),
        ];

        foreach ([
            'financial_progress_percent',
            'correction_of_report_number',
            'submitted_at',
            'approved_at',
            'rejected_at',
            'rejection_reason',
        ] as $optionalField) {
            if (array_key_exists($optionalField, $details) && $details[$optionalField] !== null) {
                $report[$optionalField] = $details[$optionalField];
            }
        }

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'project_title' => mb_substr($projectTitle, 0, 180, 'UTF-8'),
            'report' => $report,
            'item_total' => max(0, (int) ($details['items_total'] ?? 0)),
            'items_truncated' => (bool) ($details['items_truncated'] ?? false),
            'items' => array_values(is_array($details['items'] ?? null) ? $details['items'] : []),
        ];
    }

    private function previewProjectDailyLogs(array $arguments, array $trustedContext): array
    {
        ['workspace' => $workspace, 'details' => $details, 'project' => $project] = $this->projectReadContext($arguments, $trustedContext);
        $limit = $this->projectReadLimit($arguments);
        $rows = collect($details['dailyLogs'] ?? []);
        $items = $rows->take($limit)->map(static fn (object $log): array => [
            'log_date' => mb_substr((string) ($log->log_date ?? ''), 0, 10, 'UTF-8'),
            'work_description' => mb_substr((string) ($log->work_description ?? ''), 0, 1200, 'UTF-8'),
            'issues' => mb_substr((string) ($log->issues ?? ''), 0, 800, 'UTF-8'),
            'weather' => mb_substr((string) ($log->weather ?? ''), 0, 120, 'UTF-8'),
            'workforce_count' => isset($log->workforce_count) ? max(0, (int) $log->workforce_count) : 0,
        ])->values()->all();
        $sampleCount = $rows->count();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'project_title' => mb_substr((string) ($project->title ?? ''), 0, 180, 'UTF-8'),
            'total' => $sampleCount,
            'truncated' => $sampleCount > count($items) || $sampleCount >= 100,
            'logs' => $items,
        ];
    }

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    private function previewProjectProgressReports(array $arguments, array $trustedContext): array
    {
        ['workspace' => $workspace, 'details' => $details, 'project' => $project] = $this->projectReadContext($arguments, $trustedContext);
        $limit = $this->projectReadLimit($arguments);
        $rows = collect($details['progressReports'] ?? []);
        $items = $rows->take($limit)->map(function (object $report): array {
            $item = [
                'report_id' => (int) $report->id,
                'report_number' => mb_substr((string) ($report->report_number ?? ''), 0, 64, 'UTF-8'),
                'period_start' => mb_substr((string) ($report->period_start ?? ''), 0, 10, 'UTF-8'),
                'period_end' => mb_substr((string) ($report->period_end ?? ''), 0, 10, 'UTF-8'),
                'status' => mb_substr((string) ($report->status ?? ''), 0, 24, 'UTF-8'),
                'summary' => mb_substr((string) ($report->summary ?? ''), 0, 1200, 'UTF-8'),
                'physical_progress_percent' => $this->fixedDecimal($report->weighted_physical_progress ?? '0'),
            ];
            if (($report->weighted_financial_progress ?? null) !== null) {
                $item['financial_progress_percent'] = $this->fixedDecimal($report->weighted_financial_progress);
            }
            if (($report->correction_of_report_number ?? null) !== null) {
                $item['correction_of_report_number'] = mb_substr((string) $report->correction_of_report_number, 0, 64, 'UTF-8');
            }
            foreach (['submitted_at', 'approved_at', 'rejected_at'] as $dateField) {
                if (($report->{$dateField} ?? null) !== null) {
                    $item[$dateField] = mb_substr((string) $report->{$dateField}, 0, 40, 'UTF-8');
                }
            }
            if (($report->rejection_reason ?? null) !== null && $report->rejection_reason !== '') {
                $item['rejection_reason'] = mb_substr((string) $report->rejection_reason, 0, 1000, 'UTF-8');
            }

            return $item;
        })->values()->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'project_title' => mb_substr((string) ($project->title ?? ''), 0, 180, 'UTF-8'),
            'total' => $rows->count(),
            'truncated' => $rows->count() > count($items),
            'reports' => $items,
        ];
    }

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    private function previewProjectContracts(array $arguments, array $trustedContext): array
    {
        ['workspace' => $workspace, 'details' => $details, 'project' => $project] = $this->projectReadContext($arguments, $trustedContext);
        if (($details['canViewFinance'] ?? false) !== true) {
            throw new AuthorizationException('برای مشاهده قراردادهای پروژه مجوز مشاهده مالی لازم است.');
        }

        $limit = $this->projectReadLimit($arguments);
        $rows = collect($details['contracts'] ?? []);
        $revisions = collect($details['contractRevisions'] ?? []);
        $items = $rows->take($limit)->map(static function (object $contract) use ($revisions): array {
            $item = [
                'contract_id' => (int) $contract->id,
                'contract_number' => mb_substr((string) ($contract->contract_number ?? ''), 0, 80, 'UTF-8'),
                'contract_type' => mb_substr((string) ($contract->contract_type ?? ''), 0, 24, 'UTF-8'),
                'status' => mb_substr((string) ($contract->status ?? ''), 0, 24, 'UTF-8'),
            ];
            $revision = $revisions->first(
                static fn (object $candidate): bool => (int) ($candidate->contract_id ?? 0) === (int) $contract->id,
            );
            if ($revision !== null) {
                $item['latest_revision'] = [
                    'revision_number' => max(1, (int) ($revision->revision_number ?? 1)),
                    'status' => mb_substr((string) ($revision->status ?? ''), 0, 24, 'UTF-8'),
                    'contract_amount' => Decimal::add((string) ($revision->contract_amount ?? '0'), '0'),
                    'currency' => strtoupper(mb_substr((string) ($revision->currency ?? ''), 0, 3, 'UTF-8')),
                    'advance_percent' => Decimal::add((string) ($revision->advance_percent ?? '0'), '0'),
                    'retention_percent' => Decimal::add((string) ($revision->retention_percent ?? '0'), '0'),
                    'starts_on' => mb_substr((string) ($revision->starts_on ?? ''), 0, 10, 'UTF-8'),
                    'ends_on' => mb_substr((string) ($revision->ends_on ?? ''), 0, 10, 'UTF-8'),
                ];
            }

            return $item;
        })->values()->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'project_title' => mb_substr((string) ($project->title ?? ''), 0, 180, 'UTF-8'),
            'total' => $rows->count(),
            'truncated' => $rows->count() > count($items),
            'contracts' => $items,
        ];
    }

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    private function previewProjectValuations(array $arguments, array $trustedContext): array
    {
        ['workspace' => $workspace, 'details' => $details, 'project' => $project] = $this->projectReadContext($arguments, $trustedContext);
        if (($details['canViewFinance'] ?? false) !== true) {
            throw new AuthorizationException('برای مشاهده صورت‌وضعیت‌های پروژه مجوز مشاهده مالی لازم است.');
        }

        $limit = $this->projectReadLimit($arguments);
        $rows = collect($details['valuations'] ?? []);
        $items = $rows->take($limit)->map(static fn (object $valuation): array => [
            'valuation_id' => (int) $valuation->id,
            'contract_id' => (int) $valuation->contract_id,
            'valuation_number' => mb_substr((string) ($valuation->valuation_number ?? ''), 0, 64, 'UTF-8'),
            'valuation_type' => mb_substr((string) ($valuation->valuation_type ?? ''), 0, 24, 'UTF-8'),
            'period_start' => mb_substr((string) ($valuation->period_start ?? ''), 0, 10, 'UTF-8'),
            'period_end' => mb_substr((string) ($valuation->period_end ?? ''), 0, 10, 'UTF-8'),
            'due_on' => mb_substr((string) ($valuation->due_on ?? ''), 0, 10, 'UTF-8'),
            'status' => mb_substr((string) ($valuation->status ?? ''), 0, 24, 'UTF-8'),
            'gross_amount' => Decimal::add((string) ($valuation->gross_amount ?? '0'), '0'),
            'net_amount' => Decimal::add((string) ($valuation->net_amount ?? '0'), '0'),
            'received_amount' => Decimal::add((string) ($valuation->received_amount ?? '0'), '0'),
            'retention_amount' => Decimal::add((string) ($valuation->retention_amount ?? '0'), '0'),
            'remaining_payable_amount' => Decimal::add((string) ($valuation->remaining_payable_amount ?? '0'), '0'),
            'has_active_correction' => (bool) ($valuation->has_active_correction ?? false),
        ])->values()->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'project_title' => mb_substr((string) ($project->title ?? ''), 0, 180, 'UTF-8'),
            'total' => $rows->count(),
            'truncated' => $rows->count() > count($items),
            'valuations' => $items,
        ];
    }

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    private function previewProjectDocuments(array $arguments, array $trustedContext): array
    {
        ['workspace' => $workspace, 'details' => $details, 'project' => $project] = $this->projectReadContext($arguments, $trustedContext);
        $limit = $this->projectReadLimit($arguments);
        $rows = collect($details['documents'] ?? []);
        $items = $rows->take($limit)->map(static function (object $document): array {
            $item = [
                'document_id' => (int) $document->id,
                'name' => mb_substr((string) ($document->original_name ?? ''), 0, 255, 'UTF-8'),
                'mime_type' => mb_substr((string) ($document->mime_type ?? ''), 0, 120, 'UTF-8'),
                'size_bytes' => max(1, (int) ($document->size_bytes ?? 1)),
                'created_at' => mb_substr((string) ($document->created_at ?? ''), 0, 40, 'UTF-8'),
            ];
            if (($document->progress_report_id ?? null) !== null) {
                $item['progress_report_id'] = (int) $document->progress_report_id;
            }

            return $item;
        })->values()->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'project_title' => mb_substr((string) ($project->title ?? ''), 0, 180, 'UTF-8'),
            'total' => $rows->count(),
            'truncated' => $rows->count() > count($items),
            'documents' => $items,
        ];
    }

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    private function previewProjectWbs(array $arguments, array $trustedContext): array
    {
        ['workspace' => $workspace, 'details' => $details, 'project' => $project] = $this->projectReadContext($arguments, $trustedContext);
        $limit = $this->projectReadLimit($arguments);
        $revisions = collect($details['wbsRevisions'] ?? []);
        $revisionItems = $revisions->take($limit)->map(static function (object $revision): array {
            $item = [
                'revision_number' => max(1, (int) ($revision->revision_number ?? 1)),
                'status' => mb_substr((string) ($revision->status ?? ''), 0, 24, 'UTF-8'),
                'change_reason' => mb_substr((string) ($revision->change_reason ?? ''), 0, 2000, 'UTF-8'),
                'created_at' => mb_substr((string) ($revision->created_at ?? ''), 0, 40, 'UTF-8'),
            ];

            if (($revision->approved_at ?? null) !== null) {
                $item['approved_at'] = mb_substr((string) $revision->approved_at, 0, 40, 'UTF-8');
            }

            return $item;
        })->values()->all();

        $stageRows = collect($details['wbsStages'] ?? []);
        $stagesById = $stageRows->keyBy(static fn (object $stage): int => (int) $stage->id);
        $stageItems = $stageRows->take($limit)->map(function (object $stage) use ($stagesById): array {
            $item = [
                'code' => mb_substr((string) ($stage->code ?? ''), 0, 64, 'UTF-8'),
                'title' => mb_substr((string) ($stage->title ?? ''), 0, 180, 'UTF-8'),
                'status' => mb_substr((string) ($stage->status ?? ''), 0, 24, 'UTF-8'),
                'weight_percent' => $this->fixedDecimal($stage->weight_percent ?? '0'),
            ];

            $parentId = (int) ($stage->parent_stage_id ?? 0);
            $parent = $parentId > 0 ? $stagesById->get($parentId) : null;
            if ($parent !== null) {
                $item['parent_stage_code'] = mb_substr((string) ($parent->code ?? ''), 0, 64, 'UTF-8');
            }

            foreach (['planned_start_on', 'planned_finish_on'] as $dateField) {
                if (($stage->{$dateField} ?? null) !== null) {
                    $item[$dateField] = mb_substr((string) $stage->{$dateField}, 0, 10, 'UTF-8');
                }
            }

            return $item;
        })->values()->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'project_title' => mb_substr((string) ($project->title ?? ''), 0, 180, 'UTF-8'),
            'revision_total' => $revisions->count(),
            'revisions_truncated' => $revisions->count() > count($revisionItems),
            'revisions' => $revisionItems,
            'stage_total' => $stageRows->count(),
            'stages_truncated' => $stageRows->count() > count($stageItems),
            'stages' => $stageItems,
        ];
    }

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $1
     * @return array<string, mixed>
     */
    private function previewManufacturingReferenceData(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        $data = $this->manufacturing->pageData((int) $workspace->getKey(), $actor);
        $limit = 50;
        $products = collect($data['products'] ?? [])
            ->filter(static fn (object $product): bool => (int) ($product->unit_id ?? 0) > 0)
            ->values();
        $warehouses = collect($data['warehouses'] ?? []);
        $centers = collect($data['workCenters'] ?? []);
        $stations = collect($data['workStations'] ?? []);
        $boms = collect($data['boms'] ?? []);

        $toText = static fn (mixed $value, int $max = 180): string => mb_substr(
            trim((string) ($value ?? '')),
            0,
            $max,
            'UTF-8',
        );

        $productRows = $products->take($limit)->map(static fn (object $product): array => [
            'selector_id' => (int) $product->id,
            'sku' => $toText($product->sku ?? '', 100),
            'name' => $toText($product->name ?? ''),
            'unit' => $toText($product->unit ?? '', 40),
            'unit_id' => (int) $product->unit_id,
        ])->values()->all();

        $warehouseRows = $warehouses->take($limit)->map(static fn (object $warehouse): array => [
            'selector_id' => (int) $warehouse->id,
            'code' => $toText($warehouse->code ?? '', 64),
            'name' => $toText($warehouse->name ?? ''),
        ])->values()->all();

        $centerRows = $centers->take($limit)->map(static fn (object $center): array => [
            'selector_id' => (int) $center->id,
            'code' => $toText($center->code ?? '', 64),
            'name' => $toText($center->name ?? '', 160),
            'minutes_per_shift' => max(1, min(1440, (int) ($center->minutes_per_shift ?? 480))),
            'shifts_per_day' => max(1, min(4, (int) ($center->shifts_per_day ?? 1))),
        ])->values()->all();

        $stationRows = $stations->take($limit)->map(static fn (object $station): array => [
            'selector_id' => (int) $station->id,
            'work_center_id' => (int) $station->work_center_id,
            'code' => $toText($station->code ?? '', 64),
            'name' => $toText($station->name ?? '', 160),
        ])->values()->all();

        $bomRows = $boms->take($limit)->map(function (object $bom) use ($toText): array {
            $row = [
                'selector_id' => (int) $bom->id,
                'product_selector_id' => (int) $bom->product_id,
                'product_name' => $toText($bom->product_name ?? ''),
                'sku' => $toText($bom->sku ?? '', 100),
                'version' => max(1, (int) ($bom->version ?? 1)),
                'status' => $toText($bom->status ?? '', 24),
                'output_quantity' => $this->fixedDecimal($bom->output_quantity ?? '0'),
                'yield_percent' => $this->fixedDecimal($bom->yield_percent ?? '0'),
                'allowed_scrap_percent' => $this->fixedDecimal($bom->allowed_scrap_percent ?? '0'),
            ];
            foreach (['valid_from', 'valid_until'] as $dateField) {
                if (($bom->{$dateField} ?? null) !== null) {
                    $row[$dateField] = $toText($bom->{$dateField}, 10);
                }
            }

            return $row;
        })->values()->all();

        return [
            'workspace_name' => $toText($data['workspace']['name'] ?? ''),
            'products_total' => $products->count(),
            'products_truncated' => $products->count() > count($productRows),
            'products' => $productRows,
            'warehouses_total' => $warehouses->count(),
            'warehouses_truncated' => $warehouses->count() > count($warehouseRows),
            'warehouses' => $warehouseRows,
            'work_centers_total' => $centers->count(),
            'work_centers_truncated' => $centers->count() > count($centerRows),
            'work_centers' => $centerRows,
            'work_stations_total' => $stations->count(),
            'work_stations_truncated' => $stations->count() > count($stationRows),
            'work_stations' => $stationRows,
            'boms_total' => $boms->count(),
            'boms_truncated' => $boms->count() > count($bomRows) || $boms->count() >= 100,
            'boms' => $bomRows,
        ];
    }

    private function previewManufacturingDashboardSummary(array $trustedContext): array
    {
        [$actor, , $workspace] = $this->trustedModels($trustedContext);
        $this->assertCurrentWorkspace($workspace);

        // ManufacturingService is the authority for branch-limited data and
        // independently removes financial fields when finance.view is absent.
        $data = $this->manufacturing->pageData((int) $workspace->getKey(), $actor);
        $schedule = (array) ($data['scheduleSummary'] ?? []);
        $allCenters = collect($data['workCenters'] ?? []);
        $centerRows = $allCenters->take(20)->map(static fn (object $center): array => [
            'name' => mb_substr(trim((string) ($center->name ?? '')), 0, 160, 'UTF-8'),
            'planned_backlog_minutes' => (string) ($center->planned_backlog_minutes ?? '0.0000'),
            'weekly_capacity_minutes' => max(0, (int) ($center->weekly_capacity_minutes ?? 0)),
            'daily_capacity_minutes' => max(0, (int) ($center->daily_capacity_minutes ?? 0)),
        ])->values()->all();

        $dailyForecast = $allCenters
            ->flatMap(static fn (object $center): array => is_array($center->capacity_forecast ?? null)
                ? $center->capacity_forecast
                : [])
            ->groupBy('date')
            ->sortKeys()
            ->take(14)
            ->map(static function ($rows, string $date): array {
                $capacity = $rows->reduce(
                    static fn (string $total, array $row): string => Decimal::add(
                        $total,
                        (string) ($row['capacity_minutes'] ?? '0'),
                    ),
                    '0.0000',
                );
                $used = $rows->reduce(
                    static fn (string $total, array $row): string => Decimal::add(
                        $total,
                        (string) ($row['used_minutes'] ?? '0'),
                    ),
                    '0.0000',
                );
                $remaining = $rows->reduce(
                    static fn (string $total, array $row): string => Decimal::add(
                        $total,
                        (string) ($row['remaining_minutes'] ?? '0'),
                    ),
                    '0.0000',
                );

                return [
                    'date' => (string) $date,
                    'working_centers' => $rows->filter(static fn (array $row): bool => ($row['is_working_day'] ?? false) === true
                        && (int) ($row['capacity_minutes'] ?? 0) > 0)->count(),
                    'capacity_minutes' => $capacity,
                    'used_minutes' => $used,
                    'remaining_minutes' => $remaining,
                    'overloaded_centers' => $rows->filter(static fn (array $row): bool => ($row['is_over_capacity'] ?? false) === true)->count(),
                ];
            })
            ->values()
            ->all();

        $policy = (string) data_get($data, 'costingPolicy.inventory_valuation_method', 'unselected');
        if (! in_array($policy, ['unselected', 'moving_weighted_average'], true)) {
            $policy = 'unselected';
        }

        $result = [
            'workspace_name' => mb_substr((string) data_get($data, 'workspace.name', ''), 0, 180, 'UTF-8'),
            'as_of_date' => (string) ($data['asOfDate'] ?? today()->toDateString()),
            'schedule' => [
                'active' => max(0, (int) ($schedule['active'] ?? 0)),
                'overdue' => max(0, (int) ($schedule['overdue'] ?? 0)),
                'due_soon' => max(0, (int) ($schedule['due_soon'] ?? 0)),
                'completed_late' => max(0, (int) ($schedule['completed_late'] ?? 0)),
                'completed_on_time' => max(0, (int) ($schedule['completed_on_time'] ?? 0)),
            ],
            'work_centers_total' => $allCenters->count(),
            'work_centers_truncated' => $allCenters->count() > count($centerRows),
            'work_centers' => $centerRows,
            'capacity_forecast' => $dailyForecast,
            'costing_policy' => $policy,
        ];

        $conversionCosts = $data['conversionCostSummary'] ?? null;
        if (is_array($conversionCosts)) {
            $result['conversion_cost_summary'] = [
                'currency' => strtoupper(mb_substr((string) ($conversionCosts['currency'] ?? ''), 0, 3, 'UTF-8')),
                'planned_labor' => $this->fixedDecimal($conversionCosts['planned_labor'] ?? '0'),
                'planned_overhead' => $this->fixedDecimal($conversionCosts['planned_overhead'] ?? '0'),
                'planned_total' => $this->fixedDecimal($conversionCosts['planned_total'] ?? '0'),
                'actual_labor' => $this->fixedDecimal($conversionCosts['actual_labor'] ?? '0'),
                'actual_overhead' => $this->fixedDecimal($conversionCosts['actual_overhead'] ?? '0'),
                'actual_operation' => $this->fixedDecimal($conversionCosts['actual_operation'] ?? '0'),
                'actual_total' => $this->fixedDecimal($conversionCosts['actual_total'] ?? '0'),
                'variance' => $this->fixedDecimal($conversionCosts['variance'] ?? '0'),
            ];
        }

        return $result;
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

    /** @param  array<string, mixed>  $1
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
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

        $result = [
            'order' => [
                'order_number' => $label($order->order_number ?? ''),
                'product_name' => $label($order->product_name ?? ''),
                'planned_quantity' => $this->fixedDecimal($order->planned_quantity ?? '0'),
                'produced_quantity' => $this->fixedDecimal($order->produced_quantity ?? '0'),
                'status' => $label($order->status ?? '', 32),
                'schedule_status' => in_array(
                    $order->schedule_status ?? null,
                    ['not_scheduled', 'late', 'early', 'on_time', 'past_due_date', 'on_track'],
                    true,
                ) ? $order->schedule_status : 'not_scheduled',
                'planned_finish_on' => $label($order->planned_finish_on ?? '', 10),
            ],
            'materials' => collect($details['materials'] ?? [])
                ->take(50)
                ->map(fn (object $material): array => [
                    'selector_id' => (int) ($material->id ?? 0),
                    'product_name' => $label($material->product_name ?? ''),
                    'sku' => $label($material->sku ?? '', 100),
                    'required_quantity' => $this->fixedDecimal($material->required_quantity ?? '0'),
                    'reserved_quantity' => $this->fixedDecimal($material->reserved_quantity ?? '0'),
                    'consumed_quantity' => $this->fixedDecimal($material->consumed_quantity ?? '0'),
                    'scrap_quantity' => $this->fixedDecimal($material->scrap_quantity ?? '0'),
                    'remaining_required_quantity' => $this->fixedDecimal($material->remaining_required_quantity ?? '0'),
                ])
                ->values()
                ->all(),
            'operations' => collect($details['operations'] ?? [])
                ->take(50)
                ->map(fn (object $operation): array => [
                    'selector_id' => (int) ($operation->id ?? 0),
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

        try {
            $this->payrollAuthorization->assertBranchAccess(
                $workspace,
                $actor,
                'payroll.view',
                isset($order->branch_id) ? (int) $order->branch_id : null,
            );
            $eligibleOperators = collect($details['operators'] ?? [])
                ->map(fn (object $operator): string => $label($operator->name ?? ''))
                ->filter(static fn (string $name): bool => $name !== '')
                ->unique()
                ->values();
            $timeLogs = collect($details['timeLogs'] ?? []);
            $operationNames = collect($details['operations'] ?? [])
                ->mapWithKeys(fn (object $operation): array => [
                    (int) ($operation->id ?? 0) => $label($operation->name ?? ''),
                ]);
            $result['employees'] = [
                'eligible_operators_total' => $eligibleOperators->count(),
                'eligible_operators_truncated' => $eligibleOperators->count() > 100,
                'eligible_operators' => $eligibleOperators->take(100)->all(),
                'time_logs_total' => $timeLogs->count(),
                'time_logs_truncated' => $timeLogs->count() > 100,
                'time_logs' => $timeLogs->take(100)->map(fn (object $log): array => [
                    'employee_name' => $label($log->operator_name ?? ''),
                    'operation_name' => $operationNames->get((int) ($log->operation_id ?? 0), ''),
                    'started_at' => $label($log->started_at ?? '', 40),
                    'ended_at' => $label($log->ended_at ?? '', 40),
                    'minutes' => $this->fixedDecimal($log->minutes ?? '0'),
                ])->values()->all(),
            ];
        } catch (AuthorizationException) {
            // Omit staff details when payroll permission or branch scope is absent.
        }

        if (($details['canViewFinance'] ?? false) === true) {
            $costEntries = collect($details['costs'] ?? []);
            $wipEntries = collect($details['wipEntries'] ?? []);
            $result['financial'] = [
                'currency' => strtoupper($label($details['currency'] ?? '', 3)),
                'direct_cost_total' => $this->fixedDecimal($details['directCostTotal'] ?? '0'),
                'direct_cost_by_type' => collect($details['directCostByType'] ?? [])
                    ->map(fn (mixed $amount, string $type): array => [
                        'cost_type' => $label($type, 24),
                        'amount' => $this->fixedDecimal($amount),
                    ])->values()->all(),
                'planned_labor_cost' => $this->fixedDecimal($details['plannedLaborCost'] ?? '0'),
                'planned_overhead_cost' => $this->fixedDecimal($details['plannedOverheadCost'] ?? '0'),
                'planned_conversion_cost' => $this->fixedDecimal($details['plannedConversionCost'] ?? '0'),
                'actual_conversion_cost' => $this->fixedDecimal($details['actualConversionCost'] ?? '0'),
                'conversion_cost_variance' => $this->fixedDecimal($details['conversionCostVariance'] ?? '0'),
                'wip_debit_total' => $this->fixedDecimal($details['wipDebitTotal'] ?? '0'),
                'wip_credit_total' => $this->fixedDecimal($details['wipCreditTotal'] ?? '0'),
                'wip_balance' => $this->fixedDecimal($details['wipBalance'] ?? '0'),
                'cost_entries_total' => $costEntries->count(),
                'cost_entries_truncated' => $costEntries->count() > 100,
                'cost_entries' => $costEntries->take(100)->map(fn (object $entry): array => [
                    'cost_type' => $label($entry->cost_type ?? '', 24),
                    'amount' => $this->fixedDecimal($entry->amount ?? '0'),
                    'currency' => strtoupper($label($entry->currency ?? $details['currency'] ?? '', 3)),
                ])->values()->all(),
                'wip_entries_total' => $wipEntries->count(),
                'wip_entries_truncated' => $wipEntries->count() > 100,
                'wip_entries' => $wipEntries->take(100)->map(fn (object $entry): array => [
                    'entry_type' => $label($entry->entry_type ?? '', 24),
                    'quantity' => $this->fixedDecimal($entry->quantity ?? '0'),
                    'unit_cost' => $this->fixedDecimal($entry->unit_cost ?? '0'),
                    'amount' => $this->fixedDecimal($entry->amount ?? '0'),
                    'currency' => strtoupper($label($entry->currency ?? '', 3)),
                    'occurred_at' => $label($entry->occurred_at ?? $entry->created_at ?? '', 40),
                    'reversed_quantity' => $this->fixedDecimal($entry->reversed_quantity ?? '0'),
                    'reversed_amount' => $this->fixedDecimal($entry->reversed_amount ?? '0'),
                    'remaining_reversible_quantity' => $this->fixedDecimal($entry->remaining_reversible_quantity ?? '0'),
                    'remaining_reversible_amount' => $this->fixedDecimal($entry->remaining_reversible_amount ?? '0'),
                ])->values()->all(),
            ];
        }

        return $result;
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

    /** @param  array<string, mixed>  $1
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

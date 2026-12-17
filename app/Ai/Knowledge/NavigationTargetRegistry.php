<?php

namespace App\Ai\Knowledge;

use App\Models\User;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Facades\Route;

final class NavigationTargetRegistry
{
    /** @var list<array{key: string, label: string, route: string, permission: string, business_only: bool, workspace_parameter: bool, route_parameters?: array<string, string>}> */
    private const TARGETS = [
        ['key' => 'dashboard', 'label' => 'داشبورد', 'route' => 'dashboard', 'permission' => 'workspace.view', 'business_only' => false, 'workspace_parameter' => false],
        ['key' => 'workspace.settings', 'label' => 'تنظیمات فضای کاری', 'route' => 'workspaces.settings.edit', 'permission' => 'workspace.manage', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.organization', 'label' => 'اطلاعات سازمان', 'route' => 'workspaces.organization.edit', 'permission' => 'workspace.manage', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.branches', 'label' => 'شعب', 'route' => 'workspaces.branches.index', 'permission' => 'branches.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.branch_reports', 'label' => 'گزارش شعب', 'route' => 'workspaces.branch-reports.index', 'permission' => 'reports.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.members', 'label' => 'اعضای فضای کاری', 'route' => 'workspaces.members.index', 'permission' => 'members.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.financial_accounts', 'label' => 'حساب‌های مالی', 'route' => 'workspaces.financial-accounts.index', 'permission' => 'finance.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.financial_reports', 'label' => 'گزارش‌های مالی', 'route' => 'workspaces.financial-reports.index', 'permission' => 'finance.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.ledger', 'label' => 'دفتر حساب', 'route' => 'workspaces.ledger.index', 'permission' => 'finance.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.budgets', 'label' => 'بودجه‌ها', 'route' => 'workspaces.budgets.index', 'permission' => 'finance.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.financial_balances', 'label' => 'مانده‌های مالی', 'route' => 'workspaces.financial-balances.index', 'permission' => 'finance.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.financial_analytics', 'label' => 'تحلیل‌های مالی', 'route' => 'workspaces.financial-analytics.index', 'permission' => 'reports.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.payables', 'label' => 'بدهی‌ها و پرداختنی‌ها', 'route' => 'workspaces.financial-payables.index', 'permission' => 'finance.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.receivables', 'label' => 'مطالبات و دریافتنی‌ها', 'route' => 'workspaces.financial-receivables.index', 'permission' => 'finance.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.bank_reconciliation', 'label' => 'مغایرت‌گیری بانکی', 'route' => 'workspaces.bank-reconciliation.index', 'permission' => 'finance.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.cheques', 'label' => 'چک‌ها و عملیات بانکی', 'route' => 'workspaces.cheques.index', 'permission' => 'cheques.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.tax_invoices', 'label' => 'صورتحساب‌های مالیاتی', 'route' => 'workspaces.tax-invoices.index', 'permission' => 'tax_invoices.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.tax_fiscal_memories', 'label' => 'حافظه‌های مالیاتی', 'route' => 'workspaces.tax-invoices.fiscal-memories.index', 'permission' => 'tax_invoices.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.payroll', 'label' => 'حقوق و دستمزد', 'route' => 'workspaces.payroll.index', 'permission' => 'payroll.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.payroll_reports', 'label' => 'گزارش حقوق و دستمزد', 'route' => 'workspaces.payroll.reports.index', 'permission' => 'payroll.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.store', 'label' => 'فروشگاه', 'route' => 'workspaces.store.vertical', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.store_inventory', 'label' => 'موجودی فروشگاه', 'route' => 'workspaces.store.vertical', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['page' => 'inventory']],
        ['key' => 'workspace.store_products', 'label' => 'کالاهای فروشگاه', 'route' => 'workspaces.store.vertical', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['page' => 'products']],
        ['key' => 'workspace.store_sales', 'label' => 'فروش فروشگاه', 'route' => 'workspaces.store.vertical', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['page' => 'sales']],
        ['key' => 'workspace.store_purchases', 'label' => 'خرید فروشگاه', 'route' => 'workspaces.store.vertical', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['page' => 'purchases']],
        ['key' => 'workspace.store_catalog', 'label' => 'کاتالوگ کالا', 'route' => 'workspaces.store-catalog.index', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.operations', 'label' => 'عملیات و انبار', 'route' => 'workspaces.operations.dashboard', 'permission' => 'operations.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.operations_inventory', 'label' => 'موجودی و انبار', 'route' => 'workspaces.operations.index', 'permission' => 'operations.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['section' => 'inventory']],
        ['key' => 'workspace.operations_sales', 'label' => 'فروش عملیاتی', 'route' => 'workspaces.operations.index', 'permission' => 'operations.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['section' => 'sales']],
        ['key' => 'workspace.operations_purchasing', 'label' => 'خرید عملیاتی', 'route' => 'workspaces.operations.index', 'permission' => 'operations.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['section' => 'purchasing']],
        ['key' => 'workspace.manufacturing', 'label' => 'تولید و کارخانه', 'route' => 'workspaces.manufacturing.index', 'permission' => 'manufacturing.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.projects', 'label' => 'پروژه‌ها', 'route' => 'workspaces.projects.index', 'permission' => 'projects.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.projects_reports', 'label' => 'گزارش دوره‌ای پروژه‌ها', 'route' => 'workspaces.projects.reports.period', 'permission' => 'projects.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.restaurant', 'label' => 'رستوران', 'route' => 'workspaces.restaurant.entry', 'permission' => 'restaurant.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.gaming', 'label' => 'مرکز بازی', 'route' => 'workspaces.gaming.entry', 'permission' => 'gaming.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.hospitality', 'label' => 'هتل و اقامتگاه', 'route' => 'workspaces.hospitality.entry', 'permission' => 'hospitality.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.api_tokens', 'label' => 'توکن‌های API', 'route' => 'workspaces.api-tokens.index', 'permission' => 'workspace.manage', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.webhooks', 'label' => 'وب‌هوک‌ها', 'route' => 'workspaces.webhooks.index', 'permission' => 'workspace.manage', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.data_exchange', 'label' => 'ورود و خروج داده', 'route' => 'workspaces.data-exchange.index', 'permission' => 'workspace.manage', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.sms', 'label' => 'پیامک‌ها', 'route' => 'workspaces.sms.index', 'permission' => 'workspace.manage', 'business_only' => true, 'workspace_parameter' => true],
    ];

    /** @var list<array{key: string, label: string, route: string}> */
    private const PRIVATE_TARGETS = [
        ['key' => 'personal.dashboard', 'label' => 'داشبورد شخصی', 'route' => 'dashboard'],
        ['key' => 'personal.finance', 'label' => 'مدیریت مالی شخصی', 'route' => 'personal-finance.index'],
        ['key' => 'personal.finance.accounts', 'label' => 'حساب‌های شخصی', 'route' => 'personal-finance.accounts.index'],
        ['key' => 'personal.finance.transactions', 'label' => 'تراکنش‌های شخصی', 'route' => 'personal-finance.transactions.index'],
        ['key' => 'personal.finance.budgets', 'label' => 'بودجه‌های شخصی', 'route' => 'personal-finance.budgets.index'],
        ['key' => 'personal.finance.goals', 'label' => 'هدف‌های پس‌انداز', 'route' => 'personal-finance.goals.index'],
        ['key' => 'personal.finance.calendar', 'label' => 'تقویم مالی شخصی', 'route' => 'personal-finance.calendar.index'],
        ['key' => 'personal.finance.reports', 'label' => 'گزارش‌های مالی شخصی', 'route' => 'personal-finance.reports.index'],
        ['key' => 'personal.plans', 'label' => 'طرح‌ها و اشتراک‌ها', 'route' => 'plans.index'],
        ['key' => 'personal.subscription', 'label' => 'اشتراک من', 'route' => 'subscription.current'],
    ];

    public function __construct(
        private readonly AiWorkspaceAccess $access,
        private readonly WorkspacePermission $permissions,
    ) {}

    /** @return array{workspace_id: int, targets: list<array<string, mixed>>} */
    public function forUser(User $user): array
    {
        $workspace = $this->access->assertCanView($user);
        $role = $this->access->roleFor($user);
        $targets = [];

        foreach (self::TARGETS as $target) {
            if (
                ($target['business_only'] && ! $workspace->isBusiness())
                || ! $this->permissions->allows($role, $target['permission'], (int) $workspace->getKey())
                || ! Route::has($target['route'])
            ) {
                continue;
            }

            $parameters = $target['workspace_parameter']
                ? ['workspace' => $workspace->getKey(), ...($target['route_parameters'] ?? [])]
                : ($target['route_parameters'] ?? []);

            try {
                $url = route($target['route'], $parameters, false);
            } catch (UrlGenerationException) {
                continue;
            }

            if (! $this->isInternalPath($url)) {
                continue;
            }

            $targets[] = [
                'key' => $target['key'],
                'label' => $target['label'],
                'route_name' => $target['route'],
                'url' => $url,
                'scope' => 'workspace',
                'required_permission' => $target['permission'],
                'parameters' => [],
            ];
        }

        return [
            'workspace_id' => (int) $workspace->getKey(),
            'targets' => $targets,
        ];
    }

    /**
     * Private navigation is limited to authenticated account-owned routes.
     * Each destination still executes its own middleware and ownership checks.
     *
     * @return array{workspace_id: null, targets: list<array<string, mixed>>}
     */
    public function forPrivateUser(User $user): array
    {
        $targets = [];

        foreach (self::PRIVATE_TARGETS as $target) {
            if (! Route::has($target['route'])) {
                continue;
            }

            try {
                $url = route($target['route'], [], false);
            } catch (UrlGenerationException) {
                continue;
            }

            if (! $this->isInternalPath($url)) {
                continue;
            }

            $targets[] = [
                'key' => $target['key'],
                'label' => $target['label'],
                'route_name' => $target['route'],
                'url' => $url,
                'scope' => 'private',
                'required_permission' => null,
                'parameters' => [],
            ];
        }

        return [
            'workspace_id' => null,
            'targets' => $targets,
        ];
    }

    private function isInternalPath(mixed $url): bool
    {
        return is_string($url)
            && str_starts_with($url, '/')
            && ! str_starts_with($url, '//');
    }
}

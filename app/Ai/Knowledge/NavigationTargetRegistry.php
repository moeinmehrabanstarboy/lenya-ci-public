<?php

namespace App\Ai\Knowledge;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Gaming\GamingCenterService;
use App\Services\Hospitality\HospitalityService;
use App\Services\Restaurant\RestaurantService;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class NavigationTargetRegistry
{
    /** @var list<array{key: string, label: string, route: string, permission: string, business_only: bool, workspace_parameter: bool, route_parameters?: array<string, string>, branch_module?: string, profile_module?: string, profile_modules?: list<string>}> */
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
        ['key' => 'workspace.payroll_components', 'label' => 'اجزای حقوق و دستمزد', 'route' => 'workspaces.payroll.components.index', 'permission' => 'payroll.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.payroll_time_entries', 'label' => 'کارکرد و ورود زمان', 'route' => 'workspaces.payroll.time-entries.index', 'permission' => 'payroll.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.payroll_corrections', 'label' => 'اصلاحات حقوق و دستمزد', 'route' => 'workspaces.payroll.corrections.index', 'permission' => 'payroll.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.payroll_contract_revisions', 'label' => 'بازنگری قراردادهای پرسنلی', 'route' => 'workspaces.payroll.contract-revisions.index', 'permission' => 'payroll.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.store_orders', 'label' => 'سفارش‌های فروشگاه', 'route' => 'workspaces.store.vertical', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['page' => 'orders'], 'profile_module' => 'store'],
        ['key' => 'workspace.store_customers', 'label' => 'مشتریان فروشگاه', 'route' => 'workspaces.store.vertical', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['page' => 'customers'], 'profile_module' => 'store'],
        ['key' => 'workspace.store_suppliers', 'label' => 'تأمین‌کنندگان فروشگاه', 'route' => 'workspaces.store.vertical', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['page' => 'suppliers'], 'profile_module' => 'store'],
        ['key' => 'workspace.store_reports', 'label' => 'گزارش‌های فروشگاه', 'route' => 'workspaces.store.reports', 'permission' => 'reports.view', 'business_only' => true, 'workspace_parameter' => true, 'profile_module' => 'store'],
        ['key' => 'workspace.store_purchase_payments', 'label' => 'پرداخت‌های خرید فروشگاه', 'route' => 'workspaces.store.purchase-payments.index', 'permission' => 'finance.view', 'business_only' => true, 'workspace_parameter' => true, 'profile_module' => 'store'],
        ['key' => 'workspace.loyalty', 'label' => 'باشگاه مشتریان و وفاداری', 'route' => 'workspaces.loyalty.index', 'permission' => 'operations.view', 'business_only' => true, 'workspace_parameter' => true, 'profile_module' => 'operations'],
        ['key' => 'workspace.operations_catalog', 'label' => 'کاتالوگ عملیات', 'route' => 'workspaces.operations.index', 'permission' => 'operations.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['section' => 'catalog'], 'profile_modules' => ['operations', 'inventory']],
        ['key' => 'workspace.operations_parties', 'label' => 'اشخاص و طرف‌های حساب', 'route' => 'workspaces.operations.parties.index', 'permission' => 'operations.view', 'business_only' => true, 'workspace_parameter' => true, 'profile_modules' => ['projects', 'operations', 'inventory']],
        ['key' => 'workspace.operations_cash_register', 'label' => 'صندوق و شیفت‌ها', 'route' => 'workspaces.operations.index', 'permission' => 'operations.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['section' => 'cash-register'], 'profile_module' => 'operations'],
        ['key' => 'workspace.operations_pos', 'label' => 'فروش نقطه‌ای', 'route' => 'workspaces.operations.index', 'permission' => 'operations.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['section' => 'pos'], 'profile_module' => 'operations'],
        ['key' => 'workspace.hospitality_reports', 'label' => 'گزارش‌های اقامتگاه', 'route' => 'workspaces.hospitality.reports', 'permission' => 'hospitality.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'hospitality'],
        ['key' => 'workspace.restaurant_reports', 'label' => 'گزارش‌های رستوران', 'route' => 'workspaces.restaurant.reports', 'permission' => 'restaurant.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'restaurant'],
        ['key' => 'workspace.gaming_reports', 'label' => 'گزارش‌های مرکز بازی', 'route' => 'workspaces.gaming.reports', 'permission' => 'gaming.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'gaming'],
        ['key' => 'workspace.store', 'label' => 'فروشگاه', 'route' => 'workspaces.store.vertical', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true, 'profile_module' => 'store'],
        ['key' => 'workspace.store_inventory', 'label' => 'موجودی فروشگاه', 'route' => 'workspaces.store.vertical', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['page' => 'inventory'], 'profile_module' => 'store'],
        ['key' => 'workspace.store_products', 'label' => 'کالاهای فروشگاه', 'route' => 'workspaces.store.vertical', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['page' => 'products'], 'profile_module' => 'store'],
        ['key' => 'workspace.store_sales', 'label' => 'فروش فروشگاه', 'route' => 'workspaces.store.vertical', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['page' => 'sales'], 'profile_module' => 'store'],
        ['key' => 'workspace.store_purchases', 'label' => 'خرید فروشگاه', 'route' => 'workspaces.store.vertical', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['page' => 'purchases'], 'profile_module' => 'store'],
        ['key' => 'workspace.store_catalog', 'label' => 'کاتالوگ کالا', 'route' => 'workspaces.store-catalog.index', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true, 'profile_module' => 'store'],
        ['key' => 'workspace.operations', 'label' => 'عملیات و انبار', 'route' => 'workspaces.operations.dashboard', 'permission' => 'operations.view', 'business_only' => true, 'workspace_parameter' => true, 'profile_module' => 'operations'],
        ['key' => 'workspace.operations_inventory', 'label' => 'موجودی و انبار', 'route' => 'workspaces.operations.index', 'permission' => 'operations.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['section' => 'inventory'], 'profile_module' => 'operations'],
        ['key' => 'workspace.operations_sales', 'label' => 'فروش عملیاتی', 'route' => 'workspaces.operations.index', 'permission' => 'operations.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['section' => 'sales'], 'profile_module' => 'operations'],
        ['key' => 'workspace.operations_purchasing', 'label' => 'خرید عملیاتی', 'route' => 'workspaces.operations.index', 'permission' => 'operations.view', 'business_only' => true, 'workspace_parameter' => true, 'route_parameters' => ['section' => 'purchasing'], 'profile_module' => 'operations'],
        ['key' => 'workspace.manufacturing', 'label' => 'تولید و کارخانه', 'route' => 'workspaces.manufacturing.index', 'permission' => 'manufacturing.view', 'business_only' => true, 'workspace_parameter' => true, 'profile_module' => 'manufacturing'],
        ['key' => 'workspace.projects', 'label' => 'پروژه‌ها', 'route' => 'workspaces.projects.index', 'permission' => 'projects.view', 'business_only' => true, 'workspace_parameter' => true, 'profile_module' => 'projects'],
        ['key' => 'workspace.projects_reports', 'label' => 'گزارش دوره‌ای پروژه‌ها', 'route' => 'workspaces.projects.reports.period', 'permission' => 'projects.view', 'business_only' => true, 'workspace_parameter' => true, 'profile_module' => 'projects'],
        ['key' => 'workspace.restaurant', 'label' => 'رستوران', 'route' => 'workspaces.restaurant.entry', 'permission' => 'restaurant.view', 'business_only' => true, 'workspace_parameter' => true, 'profile_module' => 'restaurant'],
        ['key' => 'workspace.gaming', 'label' => 'مرکز بازی', 'route' => 'workspaces.gaming.entry', 'permission' => 'gaming.view', 'business_only' => true, 'workspace_parameter' => true, 'profile_module' => 'gaming'],
        ['key' => 'workspace.hospitality', 'label' => 'هتل و اقامتگاه', 'route' => 'workspaces.hospitality.entry', 'permission' => 'hospitality.view', 'business_only' => true, 'workspace_parameter' => true, 'profile_module' => 'hospitality'],
        ['key' => 'workspace.hospitality.reservations', 'label' => 'رزروهای اقامتگاه', 'route' => 'workspaces.hospitality.reservations', 'permission' => 'hospitality.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'hospitality'],
        ['key' => 'workspace.hospitality.folio', 'label' => 'صورتحساب اقامت', 'route' => 'workspaces.hospitality.folio', 'permission' => 'hospitality.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'hospitality'],
        ['key' => 'workspace.hospitality.housekeeping', 'label' => 'خانه‌داری اقامتگاه', 'route' => 'workspaces.hospitality.housekeeping', 'permission' => 'hospitality.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'hospitality'],
        ['key' => 'workspace.hospitality.rooms', 'label' => 'اتاق‌های اقامتگاه', 'route' => 'workspaces.hospitality.rooms', 'permission' => 'hospitality.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'hospitality'],
        ['key' => 'workspace.hospitality.room_types', 'label' => 'انواع اتاق', 'route' => 'workspaces.hospitality.room-types', 'permission' => 'hospitality.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'hospitality'],
        ['key' => 'workspace.hospitality.rates', 'label' => 'نرخ‌های اقامت', 'route' => 'workspaces.hospitality.rates', 'permission' => 'hospitality.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'hospitality'],
        ['key' => 'workspace.hospitality.check_in', 'label' => 'پذیرش و ورود مهمان', 'route' => 'workspaces.hospitality.check-in', 'permission' => 'hospitality.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'hospitality'],
        ['key' => 'workspace.restaurant.menu', 'label' => 'منوی رستوران', 'route' => 'workspaces.restaurant.menu', 'permission' => 'restaurant.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'restaurant'],
        ['key' => 'workspace.restaurant.floor', 'label' => 'سالن و میزها', 'route' => 'workspaces.restaurant.floor', 'permission' => 'restaurant.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'restaurant'],
        ['key' => 'workspace.restaurant.billing', 'label' => 'صندوق رستوران', 'route' => 'workspaces.restaurant.billing', 'permission' => 'restaurant.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'restaurant'],
        ['key' => 'workspace.restaurant.orders', 'label' => 'سفارش‌های رستوران', 'route' => 'workspaces.restaurant.orders.page', 'permission' => 'restaurant.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'restaurant'],
        ['key' => 'workspace.restaurant.kitchen', 'label' => 'صف آشپزخانه', 'route' => 'workspaces.restaurant.kitchen.queue', 'permission' => 'restaurant.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'restaurant'],
        ['key' => 'workspace.restaurant.reservations', 'label' => 'رزروهای رستوران', 'route' => 'workspaces.restaurant.reservations.page', 'permission' => 'restaurant.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'restaurant'],
        ['key' => 'workspace.gaming.sessions', 'label' => 'جلسات مرکز بازی', 'route' => 'workspaces.gaming.sessions', 'permission' => 'gaming.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'gaming'],
        ['key' => 'workspace.gaming.stations', 'label' => 'ایستگاه‌های بازی', 'route' => 'workspaces.gaming.stations', 'permission' => 'gaming.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'gaming'],
        ['key' => 'workspace.gaming.tariffs', 'label' => 'تعرفه‌های مرکز بازی', 'route' => 'workspaces.gaming.tariffs', 'permission' => 'gaming.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'gaming'],
        ['key' => 'workspace.gaming.reservations', 'label' => 'رزروهای مرکز بازی', 'route' => 'workspaces.gaming.reservations.page', 'permission' => 'gaming.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'gaming'],
        ['key' => 'workspace.gaming.waitlist', 'label' => 'فهرست انتظار مرکز بازی', 'route' => 'workspaces.gaming.waitlist.page', 'permission' => 'gaming.view', 'business_only' => true, 'workspace_parameter' => true, 'branch_module' => 'gaming'],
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
        ['key' => 'personal.finance.recurring', 'label' => 'تراکنش‌های دوره‌ای شخصی', 'route' => 'personal-finance.recurring.index'],
        ['key' => 'personal.plans', 'label' => 'طرح‌ها و اشتراک‌ها', 'route' => 'plans.index'],
        ['key' => 'personal.subscription', 'label' => 'اشتراک من', 'route' => 'subscription.current'],
        ['key' => 'personal.profile', 'label' => 'پروفایل کاربری', 'route' => 'profile.edit'],
        ['key' => 'personal.appearance', 'label' => 'تنظیمات ظاهر', 'route' => 'appearance.edit'],
        ['key' => 'personal.security', 'label' => 'امنیت حساب', 'route' => 'security.edit'],
    ];

    public function __construct(
        private readonly AiWorkspaceAccess $access,
        private readonly WorkspacePermission $permissions,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly HospitalityService $hospitality,
        private readonly RestaurantService $restaurant,
        private readonly GamingCenterService $gaming,
    ) {}

    /** @return array{workspace_id: int, targets: list<array<string, mixed>>} */
    public function forUser(User $user): array
    {
        $workspace = $this->access->assertCanView($user);
        $role = $this->access->roleFor($user);
        $targets = [];
        $branchIds = [];

        foreach (self::TARGETS as $target) {
            if (
                (isset($target['profile_module'])
                    && ! $this->supportsProfile($workspace, $target['profile_module']))
                || (isset($target['profile_modules'])
                    && ! $this->supportsAnyProfile($workspace, $target['profile_modules']))
            ) {
                continue;
            }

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

            if (isset($target['branch_module'])) {
                $module = $target['branch_module'];

                if (! array_key_exists($module, $branchIds)) {
                    try {
                        $this->profileAccess->assertSupportsModule($workspace, $module);
                        $branchIds[$module] = match ($module) {
                            'hospitality' => $this->hospitality->workspaceEntryBranchId((int) $workspace->getKey(), $user),
                            'restaurant' => $this->restaurant->workspaceEntryBranchId((int) $workspace->getKey(), $user),
                            'gaming' => $this->gaming->workspaceEntryBranchId((int) $workspace->getKey(), $user),
                            default => null,
                        };
                    } catch (AuthorizationException|HttpExceptionInterface) {
                        $branchIds[$module] = null;
                    }
                }

                $branchId = $branchIds[$module];

                if (! is_int($branchId) || $branchId < 1) {
                    continue;
                }

                $parameters['branch'] = $branchId;
            }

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

    /** @param list<string> $modules */
    private function supportsAnyProfile(Workspace $workspace, array $modules): bool
    {
        foreach ($modules as $module) {
            if (is_string($module) && $this->supportsProfile($workspace, $module)) {
                return true;
            }
        }

        return false;
    }

    private function supportsProfile(Workspace $workspace, string $module): bool
    {
        try {
            $this->profileAccess->assertSupportsModule($workspace, $module);

            return true;
        } catch (AuthorizationException|HttpExceptionInterface) {
            return false;
        }
    }

    /**
     * Private navigation is limited to authenticated account-owned routes.
     * Each destination still executes its own middleware and ownership checks.
     *
     * @return array{workspace_id: null, targets: list<array<string, mixed>>}
     */
    public function privateDestinationFor(User $user, string $targetKey): ?string
    {
        if (! $this->ownsPersonalWorkspace($user)) {
            return null;
        }

        foreach (self::PRIVATE_TARGETS as $target) {
            if ($target['key'] === $targetKey && Route::has($target['route'])) {
                return $target['route'];
            }
        }

        return null;
    }

    private function ownsPersonalWorkspace(User $user): bool
    {
        $tenant = $user->personalTenant()->first();

        if (
            ! $tenant
            || (int) $tenant->personal_owner_id !== (int) $user->getKey()
        ) {
            return false;
        }

        // Private conversations have no active Tenant, so the global
        // Workspace scope would hide the owner’s own personal Workspace.
        // Remove that scope only while pinning both ownership foreign keys.
        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('personal_tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->whereNull('archived_at')
            ->first();

        return $workspace !== null
            && $workspace->isPersonal()
            && (int) $workspace->tenant_id === (int) $tenant->getKey()
            && (int) $workspace->personal_tenant_id === (int) $tenant->getKey();
    }

    /**
     * Private navigation is limited to authenticated account-owned routes.
     * A short-lived relative signature protects the account-switch endpoint.
     * The browser changes Tenant only after the user follows this link.
     *
     * @return array{workspace_id: null, targets: list<array<string, mixed>>}
     */
    public function forPrivateUser(User $user): array
    {
        if (! $this->ownsPersonalWorkspace($user)) {
            return [
                'workspace_id' => null,
                'targets' => [],
            ];
        }

        $targets = [];

        foreach (self::PRIVATE_TARGETS as $target) {
            if (! Route::has($target['route'])) {
                continue;
            }

            try {
                $url = URL::temporarySignedRoute(
                    'personal-account.open',
                    now()->addMinutes(5),
                    ['target' => $target['key']],
                    false,
                );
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

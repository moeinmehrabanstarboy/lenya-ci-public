<?php

namespace App\Ai\Knowledge;

use App\Models\User;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Facades\Route;

final class NavigationTargetRegistry
{
    private const TARGETS = [
        ['key' => 'dashboard', 'label' => 'داشبورد', 'route' => 'dashboard', 'permission' => 'workspace.view', 'business_only' => false, 'workspace_parameter' => false],
        ['key' => 'workspace.settings', 'label' => 'تنظیمات فضای کاری', 'route' => 'workspaces.settings.edit', 'permission' => 'workspace.manage', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.branches', 'label' => 'شعب', 'route' => 'workspaces.branches.index', 'permission' => 'branches.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.members', 'label' => 'اعضای فضای کاری', 'route' => 'workspaces.members.index', 'permission' => 'members.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.financial_reports', 'label' => 'گزارش‌های مالی', 'route' => 'workspaces.financial-reports.index', 'permission' => 'finance.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.ledger', 'label' => 'دفتر حساب', 'route' => 'workspaces.ledger.index', 'permission' => 'finance.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.budgets', 'label' => 'بودجه‌ها', 'route' => 'workspaces.budgets.index', 'permission' => 'finance.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.store', 'label' => 'فروشگاه', 'route' => 'workspaces.store.vertical', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.store_catalog', 'label' => 'کاتالوگ کالا', 'route' => 'workspaces.store-catalog.index', 'permission' => 'store.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.operations', 'label' => 'عملیات و انبار', 'route' => 'workspaces.operations.dashboard', 'permission' => 'operations.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.restaurant', 'label' => 'رستوران', 'route' => 'workspaces.restaurant.entry', 'permission' => 'restaurant.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.gaming', 'label' => 'مرکز بازی', 'route' => 'workspaces.gaming.entry', 'permission' => 'gaming.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.hospitality', 'label' => 'هتل و اقامتگاه', 'route' => 'workspaces.hospitality.entry', 'permission' => 'hospitality.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.manufacturing', 'label' => 'تولید و کارخانه', 'route' => 'workspaces.manufacturing.index', 'permission' => 'manufacturing.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.projects', 'label' => 'پروژه‌ها', 'route' => 'workspaces.projects.index', 'permission' => 'projects.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.cheques', 'label' => 'چک‌ها و عملیات بانکی', 'route' => 'workspaces.cheques.index', 'permission' => 'cheques.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.tax_invoices', 'label' => 'صورتحساب‌های مالیاتی', 'route' => 'workspaces.tax-invoices.index', 'permission' => 'tax_invoices.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.payables', 'label' => 'بدهی‌ها و پرداختنی‌ها', 'route' => 'workspaces.financial-payables.index', 'permission' => 'finance.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.receivables', 'label' => 'مطالبات و دریافتنی‌ها', 'route' => 'workspaces.financial-receivables.index', 'permission' => 'finance.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.bank_reconciliation', 'label' => 'مغایرت‌گیری بانکی', 'route' => 'workspaces.bank-reconciliation.index', 'permission' => 'finance.view', 'business_only' => true, 'workspace_parameter' => true],
        ['key' => 'workspace.financial_analytics', 'label' => 'تحلیل‌های مالی', 'route' => 'workspaces.financial-analytics.index', 'permission' => 'reports.view', 'business_only' => true, 'workspace_parameter' => true],
    ];

    public function __construct(
        private readonly AiWorkspaceAccess $access,
        private readonly WorkspacePermission $permissions,
    ) {}

    /** @return array{workspace_id: int, targets: array<int, array<string, mixed>>} */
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
                ? ['workspace' => $workspace->getKey()]
                : [];

            try {
                $url = route($target['route'], $parameters, false);
            } catch (UrlGenerationException) {
                continue;
            }

            if (! is_string($url) || ! str_starts_with($url, '/') || str_starts_with($url, '//')) {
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
}

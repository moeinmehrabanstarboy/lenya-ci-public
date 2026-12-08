<?php

namespace App\Ai\Knowledge;

use App\Models\User;
use App\Support\Workspaces\WorkspacePermission;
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

            $url = route($target['route'], $parameters, false);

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

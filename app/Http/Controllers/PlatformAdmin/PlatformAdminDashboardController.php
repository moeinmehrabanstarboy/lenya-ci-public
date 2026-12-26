<?php

namespace App\Http\Controllers\PlatformAdmin;

use App\Http\Controllers\Controller;
use App\Services\PlatformAdmin\PlatformAdminCapacityMetrics;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformAdminDashboardController extends Controller
{
    public function __construct(private readonly PlatformAdminCapacityMetrics $capacityMetrics) {}

    public function __invoke(): Response
    {
        $capacity = $this->capacityMetrics->overview();

        $usersTotal = User::query()->count();
        $newUsersThisWeek = User::query()
            ->where('created_at', '>=', now()->startOfWeek())
            ->count();

        $tenantsTotal = Schema::hasTable('tenants')
            ? DB::table('tenants')->count()
            : 0;

        $hasWorkspaces = Schema::hasTable('workspaces');
        $workspacesTotal = $hasWorkspaces ? DB::table('workspaces')->count() : 0;
        $activeWorkspaces = $hasWorkspaces && Schema::hasColumn('workspaces', 'archived_at')
            ? DB::table('workspaces')->whereNull('archived_at')->count()
            : $workspacesTotal;
        $businessWorkspaces = $hasWorkspaces
            ? DB::table('workspaces')->where('type', 'business')->count()
            : 0;
        $personalWorkspaces = $hasWorkspaces
            ? DB::table('workspaces')->where('type', 'personal')->count()
            : 0;

        $hasBranches = Schema::hasTable('branches');
        $branchesTotal = $hasBranches ? DB::table('branches')->count() : 0;
        $activeBranches = $hasBranches && Schema::hasColumn('branches', 'status')
            ? DB::table('branches')->where('status', 'active')->count()
            : $branchesTotal;

        $recentUsers = User::query()
            ->latest('created_at')
            ->limit(7)
            ->get(['id', 'name', 'email', 'created_at'])
            ->map(static fn (User $user): array => [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'created_at' => $user->created_at?->toIso8601String(),
            ])
            ->values();

        $recentWorkspaces = collect();

        if ($hasWorkspaces) {
            $workspaceQuery = DB::table('workspaces as workspace')
                ->select('workspace.id', 'workspace.name', 'workspace.type', 'workspace.created_at')
                ->orderByDesc('workspace.created_at')
                ->limit(6);

            if (Schema::hasTable('tenants') && Schema::hasColumn('workspaces', 'tenant_id')) {
                $workspaceQuery
                    ->leftJoin('tenants as tenant', 'tenant.id', '=', 'workspace.tenant_id')
                    ->addSelect('tenant.name as tenant_name');
            }

            $recentWorkspaces = $workspaceQuery->get()->map(static fn (object $workspace): array => [
                'id' => (int) $workspace->id,
                'name' => (string) $workspace->name,
                'type' => (string) $workspace->type,
                'tenant_name' => $workspace->tenant_name ?? null,
                'created_at' => $workspace->created_at,
            ])->values();
        }

        return Inertia::render('admin/dashboard', [
            'overview' => [
                'users' => [
                    'total' => $usersTotal,
                    'new_this_week' => $newUsersThisWeek,
                ],
                'tenants' => $tenantsTotal,
                'workspaces' => [
                    'total' => $workspacesTotal,
                    'active' => $activeWorkspaces,
                    'archived' => max(0, $workspacesTotal - $activeWorkspaces),
                    'business' => $businessWorkspaces,
                    'personal' => $personalWorkspaces,
                ],
                'branches' => [
                    'total' => $branchesTotal,
                    'active' => $activeBranches,
                ],
                'platform_admins' => count(config('growth.platform_admin_ids', [])),
                'subscriptions' => $capacity['subscriptions'],
                'payments' => $capacity['payments'],
                'queue' => $capacity['queue'],
                'storage' => $capacity['storage'],
                'workspace_memberships' => $capacity['workspace_memberships'],
                'workspace_capacity' => $capacity['workspace_capacity'],
                'growth_retention' => $capacity['growth_retention'],
                'retention_runs' => $capacity['retention_runs'],
            ],
            'recentUsers' => $recentUsers,
            'recentWorkspaces' => $recentWorkspaces,
            'environment' => app()->environment(),
            'generatedAt' => now()->toIso8601String(),
        ]);
    }
}

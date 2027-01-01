<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserMissionProgress;
use App\Models\Workspace;
use App\Support\Backgrounds\DashboardBackgroundConfiguration;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceProfileAccess;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        CurrentTenant $currentTenant,
        WorkspacePermission $permissions,
        WorkspaceProfileAccess $profileAccess,
    ): Response {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $timezone = $this->timezone(
            Schema::hasColumn('users', 'activity_timezone')
                ? $user->activity_timezone
                : null,
        );
        $tenantId = $currentTenant->id();
        $membershipRows = collect();

        if (
            $tenantId !== null
            && Schema::hasTable('workspaces')
            && Schema::hasTable('workspace_user')
            && Schema::hasTable('tenant_user')
        ) {
            $membershipRows = DB::table('workspaces as w')
                ->join('workspace_user as wu', function ($join) use ($user): void {
                    $join->on('wu.workspace_id', '=', 'w.id')
                        ->on('wu.tenant_id', '=', 'w.tenant_id')
                        ->where('wu.user_id', '=', $user->getKey())
                        ->where('wu.status', '=', 'active');
                })
                ->join('tenant_user as tu', function ($join) use ($user): void {
                    $join->on('tu.tenant_id', '=', 'w.tenant_id')
                        ->where('tu.user_id', '=', $user->getKey())
                        ->where('tu.status', '=', 'active');
                })
                ->leftJoin('organizations as organization', 'organization.workspace_id', '=', 'w.id')
                ->where('w.tenant_id', $tenantId)
                ->whereNull('w.archived_at')
                ->select([
                    'w.id',
                    'w.tenant_id',
                    'w.type',
                    'w.name',
                    'w.workspace_profile',
                    'organization.business_type',
                    'wu.role',
                ])
                ->orderBy('w.name')
                ->get();
        }

        $accessibleWorkspaceIds = $membershipRows
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();
        $businessRows = $membershipRows->where('type', 'business')->values();
        $businessIds = $businessRows
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        $workspaceModels = $businessIds === [] || $tenantId === null
            ? collect()
            : Workspace::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $businessIds)
                ->get()
                ->keyBy(static fn (Workspace $workspace): int => (int) $workspace->getKey());

        $activeBranchCounts = [];

        if (
            $businessIds !== []
            && Schema::hasTable('branches')
        ) {
            $activeBranchCounts = DB::table('branches')
                ->where('tenant_id', $tenantId)
                ->whereIn('workspace_id', $businessIds)
                ->where('status', 'active')
                ->select('workspace_id')
                ->selectRaw('COUNT(*) AS active_branches_count')
                ->groupBy('workspace_id')
                ->pluck('active_branches_count', 'workspace_id')
                ->map(static fn ($count): int => (int) $count)
                ->all();
        }

        $visibleWorkspaces = [];

        foreach ($businessRows as $row) {
            $workspaceId = (int) $row->id;
            $workspaceModel = $workspaceModels->get($workspaceId);

            if (! $workspaceModel instanceof Workspace) {
                continue;
            }

            $profileId = is_string($row->workspace_profile) && $row->workspace_profile !== ''
                ? $row->workspace_profile
                : WorkspaceProfileCatalog::profileForBusinessType(
                    is_string($row->business_type) ? $row->business_type : null,
                );
            $profile = WorkspaceProfileCatalog::find($profileId);

            if (! is_array($profile)) {
                continue;
            }

            $primaryModule = is_string($profile['primary_module'] ?? null)
                ? $profile['primary_module']
                : null;
            $activeBranches = $activeBranchCounts[$workspaceId] ?? 0;
            $href = null;

            if ($activeBranches === 0) {
                if ($permissions->allows((string) $row->role, 'branches.view', $workspaceId)) {
                    $href = '/workspaces/'.$workspaceId.'/branches';
                }
            } else {
                $permission = $this->viewPermissionForModule($primaryModule);

                if (
                    $primaryModule === null
                    || $permission === null
                    || ! $permissions->allows((string) $row->role, $permission, $workspaceId)
                ) {
                    continue;
                }

                try {
                    $profileAccess->assertSupportsModule($workspaceModel, $primaryModule);
                } catch (AuthorizationException) {
                    continue;
                }

                $dashboardPath = $profile['dashboard_path'] ?? null;

                if (is_string($dashboardPath) && str_starts_with($dashboardPath, '/workspaces/')) {
                    $href = str_replace('{workspace}', (string) $workspaceId, $dashboardPath);
                }
            }

            if ($href === null) {
                continue;
            }

            $visibleWorkspaces[$workspaceId] = [
                'id' => $workspaceId,
                'name' => (string) $row->name,
                'family' => (string) ($profile['family'] ?? ''),
                'profileName' => (string) ($profile['name'] ?? 'کسب‌وکار'),
                'icon' => (string) ($profile['icon'] ?? 'building-2'),
                'href' => $href,
            ];
        }

        $recentActivityCount = 0;
        $recentActiveDays = 0;
        $mostActiveWorkspaces = [];

        if (
            $tenantId !== null
            && $accessibleWorkspaceIds !== []
            && Schema::hasTable('user_activity_events')
            && Schema::hasTable('audit_events')
        ) {
            $now = CarbonImmutable::now($timezone);
            $fromUtc = $now->startOfDay()->subDays(29)->utc()->toDateTimeString();
            $toUtc = $now->utc()->toDateTimeString();

            $activityQuery = DB::table('user_activity_events as activity')
                ->join('audit_events as audit', function ($join) use ($user): void {
                    $join->on('audit.id', '=', 'activity.source_audit_event_id')
                        ->on('audit.tenant_id', '=', 'activity.tenant_id')
                        ->on('audit.event_key', '=', 'activity.event_key')
                        ->where('audit.actor_user_id', '=', $user->getKey());
                })
                ->where('activity.user_id', $user->getKey())
                ->where('activity.tenant_id', $tenantId)
                ->whereIn('audit.workspace_id', $accessibleWorkspaceIds)
                ->whereBetween('activity.occurred_at', [$fromUtc, $toUtc]);

            $recentActivityCount = (clone $activityQuery)->count('activity.id');
            $recentActiveDays = (clone $activityQuery)
                ->distinct()
                ->count('activity.activity_date');

            $rankedWorkspaceIds = array_keys($visibleWorkspaces);

            if ($rankedWorkspaceIds !== []) {
                $activityRows = (clone $activityQuery)
                    ->whereIn('audit.workspace_id', $rankedWorkspaceIds)
                    ->select('audit.workspace_id')
                    ->selectRaw(
                        'COUNT(*) AS activity_count, COUNT(DISTINCT activity.activity_date) AS active_days, MAX(activity.occurred_at) AS last_activity_at',
                    )
                    ->groupBy('audit.workspace_id')
                    ->orderByDesc('activity_count')
                    ->orderByDesc('last_activity_at')
                    ->limit(4)
                    ->get();

                $mostActiveWorkspaces = $activityRows
                    ->map(function (object $activity) use ($visibleWorkspaces, $timezone): array {
                        $workspace = $visibleWorkspaces[(int) $activity->workspace_id];

                        return [
                            ...$workspace,
                            'activityCount' => (int) $activity->activity_count,
                            'activeDays' => (int) $activity->active_days,
                            'lastActivityAt' => CarbonImmutable::parse(
                                (string) $activity->last_activity_at,
                                'UTC',
                            )->setTimezone($timezone)->toIso8601String(),
                        ];
                    })
                    ->values()
                    ->all();
            }
        }

        $completedMissionCount = 0;
        $achievements = [];

        if (
            Schema::hasTable('user_mission_progress')
            && Schema::hasTable('platform_missions')
        ) {
            $completedProgress = UserMissionProgress::query()
                ->where('user_id', $user->getKey())
                ->where('status', 'completed')
                ->whereNotNull('completed_at');

            $completedMissionCount = (clone $completedProgress)->count();

            $achievements = $completedProgress
                ->with('mission:id,title,description,category,points_reward')
                ->orderByDesc('completed_at')
                ->limit(6)
                ->get()
                ->filter(static fn (UserMissionProgress $progress): bool => $progress->mission !== null)
                ->map(static fn (UserMissionProgress $progress): array => [
                    'id' => (int) $progress->getKey(),
                    'title' => (string) $progress->mission->title,
                    'description' => (string) ($progress->mission->description ?? ''),
                    'category' => (string) $progress->mission->category,
                    'points' => (int) $progress->mission->points_reward,
                    'completedAt' => $progress->completed_at?->toIso8601String(),
                ])
                ->values()
                ->all();
        }

        return Inertia::render('dashboard', [
            'mostActiveWorkspaces' => $mostActiveWorkspaces,
            'achievements' => $achievements,
            'dashboardBackground' => DashboardBackgroundConfiguration::current(),
            'dashboardInsights' => [
                'businessWorkspaces' => count($visibleWorkspaces),
                'recentActivities' => $recentActivityCount,
                'activeDays' => $recentActiveDays,
                'completedMissions' => $completedMissionCount,
            ],
        ]);
    }

    private function viewPermissionForModule(?string $module): ?string
    {
        return match ($module) {
            'operations' => 'operations.view',
            'manufacturing' => 'manufacturing.view',
            'projects' => 'projects.view',
            'store' => 'store.view',
            'restaurant' => 'restaurant.view',
            'gaming' => 'gaming.view',
            'hospitality' => 'hospitality.view',
            'industry_workflows' => 'industry_workflows.view',
            'finance' => 'finance.view',
            default => null,
        };
    }

    private function timezone(?string $timezone): string
    {
        foreach ([$timezone, (string) config('app.timezone', 'UTC'), 'UTC'] as $candidate) {
            if (! is_string($candidate) || trim($candidate) === '') {
                continue;
            }

            try {
                return (new DateTimeZone($candidate))->getName();
            } catch (Exception) {
                // Use the next safe IANA timezone candidate.
            }
        }

        return 'UTC';
    }
}

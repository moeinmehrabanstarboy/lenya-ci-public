<?php

namespace App\Http\Controllers;

use App\Models\PlatformMission;
use App\Models\User;
use App\Services\LenyaClub\LenyaClubExperienceService;
use App\Services\LenyaClub\LenyaClubAchievementService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class LenyaClubController extends Controller
{
    public function __invoke(Request $request, LenyaClubExperienceService $experience, LenyaClubAchievementService $achievements): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $achievements->sync($user);
        $missions = PlatformMission::query()
            ->where('xp_reward', '>', 0)
            ->where('status', PlatformMission::STATUS_ACTIVE)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->where(fn ($query) => $query->whereNull('target_user_ids')->orWhereJsonLength('target_user_ids', 0)->orWhereJsonContains('target_user_ids', $user->getKey()))
            ->with(['progress' => fn ($query) => $query->where('user_id', $user->getKey())])
            ->orderByRaw("CASE recurrence WHEN 'daily' THEN 0 WHEN 'weekly' THEN 1 WHEN 'monthly' THEN 2 ELSE 3 END")
            ->orderBy('category')
            ->orderBy('points_reward')
            ->limit(8)
            ->get()
            ->map(function (PlatformMission $mission): array {
                $progress = $mission->progress->firstWhere('period_key', $this->periodKey($mission));
                $progressValue = max(0, (int) ($progress?->progress_value ?? 0));
                $targetValue = max(1, (int) ($progress?->target_value ?? 1));

                return [
                    'id' => (int) $mission->getKey(),
                    'title' => $mission->title,
                    'description' => $mission->description,
                    'xpReward' => (int) $mission->xp_reward,
                    'status' => $progress?->status ?? 'available',
                    'recurrence' => $mission->recurrence,
                    'progressValue' => $progressValue,
                    'targetValue' => $targetValue,
                    'progressPercent' => $progress?->status === 'completed'
                        ? 100
                        : min(100, (int) floor(($progressValue / $targetValue) * 100)),
                ];
            })->values()->all();

        return Inertia::render('club/index', [
            'enabled' => $experience->isEnabled(),
            'profile' => $experience->profile($user),
            'history' => $experience->recentHistory($user),
            'badges' => $achievements->catalog($user),
            'missions' => $missions,
            'stats' => [
                'completedMissions' => $user->missionProgress()->where('status', 'completed')->count(),
                'totalMissions' => $user->missionProgress()->count(),
            ],
            'personalSpace' => ['exists' => $user->personalTenant()->exists()],
        ]);
    }

    private function periodKey(PlatformMission $mission): string
    {
        $now = now(config('platform_missions.timezone', 'Asia/Tehran'));
        return match ($mission->recurrence) {
            'daily' => $now->format('Y-m-d'), 'weekly' => $now->format('o-W'),
            'monthly' => $now->format('Y-m'), default => 'once',
        };
    }
}

<?php

namespace App\\Http\\Controllers;

use App\\Models\\PlatformMission;
use App\\Models\\PlatformReward;
use App\\Models\\UserMissionProgress;
use App\\Services\\PlatformMissions\\MissionSubmissionService;
use App\\Services\\PlatformMissions\\PointsLedgerService;
use App\\Services\\PlatformMissions\\RewardRedemptionService;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Storage;
use Illuminate\\Validation\\ValidationException;
use Inertia\\Inertia;
use Inertia\\Response;

final class PlatformMissionsController extends Controller
{
    public function index(Request $request, PointsLedgerService $points): Response
    {
        $user = $request->user();
        $missions = PlatformMission::query()
            ->where('status', PlatformMission::STATUS_ACTIVE)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->where(fn ($query) => $query->whereNull('target_user_ids')->orWhereJsonLength('target_user_ids', 0)->orWhereJsonContains('target_user_ids', $user->getKey()))
            ->with(['progress' => fn ($query) => $query->where('user_id', $user->getKey())->latest()->limit(1)])
            ->orderBy('category')
            ->orderBy('points_reward')
            ->get()
            ->map(fn (PlatformMission $mission) => [
                'id' => $mission->id,
                'title' => $mission->title,
                'description' => $mission->description,
                'category' => $mission->category,
                'points_reward' => $mission->points_reward,
                'recurrence' => $mission->recurrence,
                'evidence_required' => $mission->evidence_required,
                'ends_at' => $mission->ends_at?->toIso8601String(),
                'status' => $mission->progress->first()?->status ?? 'available',
                'review_note' => $mission->progress->first()?->review_note,
            ]);

        $rewards = PlatformReward::query()
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->with('targetPlan:id,name,code')
            ->orderBy('points_cost')
            ->get()
            ->map(fn (PlatformReward $reward) => [
                'id' => $reward->id,
                'title' => $reward->title,
                'description' => $reward->description,
                'points_cost' => $reward->points_cost,
                'duration_days' => $reward->duration_days,
                'plan_name' => $reward->targetPlan?->name,
                'remaining_points' => max(0, $reward->points_cost - $points->balance($user)),
            ]);

        return Inertia::render('missions/index', [
            'wallet' => [
                'balance' => $points->balance($user),
                'earned' => (int) $user->pointsLedger()->where('points_delta', '>', 0)->sum('points_delta'),
                'spent' => abs((int) $user->pointsLedger()->where('points_delta', '<', 0)->sum('points_delta')),
                'expiring' => $user->pointsLedger()->where('points_delta', '>', 0)->whereNotNull('expires_at')->whereBetween('expires_at', [now(), now()->addDays(30)])->sum('points_delta'),
            ],
            'missions' => $missions,
            'rewards' => $rewards,
            'ledger' => $points->history($user, 30)->map(fn ($entry) => $entry->only([
                'id', 'entry_type', 'points_delta', 'balance_after', 'reason', 'expires_at', 'occurred_at',
            ])),
            'redemptions' => $user->rewardRedemptions()->with('reward:id,title')->latest()->limit(30)->get()
                ->map(fn ($redemption) => [
                    'id' => $redemption->id,
                    'title' => $redemption->reward?->title,
                    'points_cost' => $redemption->points_cost_snapshot,
                    'status' => $redemption->status,
                    'starts_at' => $redemption->starts_at?->toIso8601String(),
                    'ends_at' => $redemption->ends_at?->toIso8601String(),
                ]),
        ]);
    }

    public function submit(Request $request, PlatformMission $mission, MissionSubmissionService $service): RedirectResponse
    {
        $data = $request->validate([
            'evidence_text' => ['nullable', 'string', 'max:5000'],
            'evidence_file' => [
                'nullable',
                'file',
                'max:'.(int) config('platform_missions.evidence_max_kilobytes', 5120),
                'mimes:'.implode(',', config('platform_missions.evidence_allowed_mimes', ['pdf', 'jpg', 'jpeg', 'png'])),
            ],
            'evidence_consent' => ['nullable', 'accepted'],
        ]);

        $file = $request->file('evidence_file');
        $evidence = null;
        if ($file) {
            if (! ($data['evidence_consent'] ?? false)) {
                throw ValidationException::withMessages(['evidence_consent' => 'برای ارسال مدرک باید با سیاست نگهداری موافقت کنید.']);
            }

            $path = $file->store('platform-missions/evidence', 'local');
            if (! $path) {
                throw ValidationException::withMessages(['evidence_file' => 'ذخیره امن مدرک انجام نشد؛ دوباره تلاش کنید.']);
            }
            $evidence = [
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'size_bytes' => $file->getSize(),
            ];
        }

        try {
            $service->submit($request->user(), $mission, $data['evidence_text'] ?? null, $evidence, (bool) ($data['evidence_consent'] ?? false));
        } catch (\\Throwable $exception) {
            if ($evidence !== null) {
                Storage::disk('local')->delete($evidence['path']);
            }
            throw $exception;
        }

        return back()->with('success', 'درخواست مأموریت برای بررسی ارسال شد.');
    }

    public function redeem(Request $request, PlatformReward $reward, RewardRedemptionService $service): RedirectResponse
    {
        $service->redeem($request->user(), $reward, (string) str()->uuid());

        return back()->with('success', 'پاداش با موفقیت فعال شد.');
    }
}

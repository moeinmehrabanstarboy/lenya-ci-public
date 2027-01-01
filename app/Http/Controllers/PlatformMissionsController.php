<?php

namespace App\Http\Controllers;

use App\Models\PlatformMission;
use App\Models\PlatformReward;
use App\Models\RewardRedemption;
use App\Models\UserPointsLedger;
use App\Services\PlatformMissions\MissionSubmissionService;
use App\Services\PlatformMissions\PointsLedgerService;
use App\Services\PlatformMissions\RewardRedemptionService;
use App\Services\Storage\TenantStorageQuotaService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformMissionsController extends Controller
{
    public function index(Request $request, PointsLedgerService $points): Response
    {
        $user = $request->user();
        $balance = $points->balance($user);

        $expiringLots = UserPointsLedger::query()
            ->where('user_id', $user->getKey())
            ->where('points_delta', '>', 0)
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now())
            ->where('expires_at', '<=', now()->addDays(30))
            ->withSum('allocations', 'points_delta')
            ->get();

        $missions = PlatformMission::query()
            ->where('points_reward', '>', 0)
            ->where('status', PlatformMission::STATUS_ACTIVE)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->where(fn ($query) => $query->whereNull('target_user_ids')
                ->orWhereJsonLength('target_user_ids', 0)
                ->orWhereJsonContains('target_user_ids', $user->getKey()))
            ->with(['progress' => fn ($query) => $query->where('user_id', $user->getKey())])
            ->orderBy('category')
            ->get()
            ->sortBy(fn (PlatformMission $mission): int => (int) data_get($mission->requirements, 'sort_order', 999))
            ->values()
            ->map(fn (PlatformMission $mission) => [
                'id' => $mission->getKey(),
                'title' => $mission->title,
                'description' => $mission->description,
                'category' => $mission->category,
                'points_reward' => (int) $mission->points_reward,
                'xp_reward' => (int) $mission->xp_reward,
                'recurrence' => $mission->recurrence,
                'mission_type' => $mission->mission_type,
                'verification_method' => $mission->verification_method,
                'evidence_required' => (bool) $mission->evidence_required,
                'evidence_retention_days' => (int) $mission->evidence_retention_days,
                'requirements' => [
                    'instructions' => data_get($mission->requirements, 'instructions'),
                    'campaign' => data_get($mission->requirements, 'campaign'),
                    'optional' => (bool) data_get($mission->requirements, 'optional', false),
                    'campaign_sort_order' => (int) data_get($mission->requirements, 'sort_order', 999),
                    'campaign_goal_points' => (int) data_get($mission->requirements, 'required_points', 0),
                    'campaign_max_points' => (int) data_get($mission->requirements, 'maximum_points', 0),
                    'evidence_title' => data_get($mission->requirements, 'evidence_title', 'مدرک انجام مأموریت'),
                    'evidence_hint' => data_get($mission->requirements, 'evidence_hint'),
                    'evidence_types' => data_get($mission->requirements, 'evidence_types', ['image', 'video', 'document', 'text']),
                ],
                'ends_at' => $mission->ends_at?->toIso8601String(),
                'status' => $mission->progress->firstWhere('period_key', $this->periodKey($mission))?->status ?? 'available',
                'review_note' => $mission->progress->firstWhere('period_key', $this->periodKey($mission))?->review_note,
            ]);

        $rewards = PlatformReward::query()
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->with('targetPlan:id,name,code')
            ->orderBy('points_cost')
            ->get()
            ->map(fn (PlatformReward $reward) => [
                'id' => $reward->getKey(),
                'title' => $reward->title,
                'description' => $reward->description,
                'points_cost' => (int) $reward->points_cost,
                'duration_days' => (int) $reward->duration_days,
                'plan_name' => $reward->targetPlan?->name,
                'remaining_points' => max(0, (int) $reward->points_cost - $balance),
                'idempotency_key' => (string) Str::uuid(),
            ]);

        return Inertia::render('missions/index', [
            'wallet' => [
                'balance' => $balance,
                'earned' => (int) $user->pointsLedger()->where('points_delta', '>', 0)->sum('points_delta'),
                'spent' => abs((int) $user->pointsLedger()->whereIn('entry_type', ['reward_redemption', 'manual_debit', 'dashboard_theme_unlock'])->sum('points_delta')),
                'expired' => abs((int) $user->pointsLedger()->where('entry_type', 'expiry')->sum('points_delta')),
                'expiring' => (int) $expiringLots->sum(
                    static fn (UserPointsLedger $lot): int => max(
                        0,
                        (int) $lot->points_delta + (int) ($lot->allocations_sum_points_delta ?? 0),
                    ),
                ),
                'next_expiry' => $expiringLots->sortBy('expires_at')->first()?->expires_at?->toIso8601String(),
            ],
            'missions' => $missions,
            'missionHistory' => $user->missionProgress()
                ->whereHas('mission', fn ($query) => $query->where('points_reward', '>', 0))
                ->with('mission:id,title,points_reward')
                ->latest('updated_at')
                ->limit(30)
                ->get()
                ->map(fn ($progress) => [
                    'id' => $progress->getKey(),
                    'title' => $progress->mission?->title,
                    'points_reward' => (int) ($progress->mission?->points_reward ?? 0),
                    'status' => $progress->status,
                    'review_note' => $progress->review_note,
                    'updated_at' => $progress->updated_at?->toIso8601String(),
                ]),

            'rewards' => $rewards,
            'ledger' => $points->history($user, 50)->map(fn ($entry) => $entry->only([
                'id', 'entry_type', 'points_delta', 'balance_after', 'reason', 'expires_at', 'occurred_at',
            ])),
            'redemptions' => $user->rewardRedemptions()
                ->with(['reward:id,title', 'grant:id,source_redemption_id,starts_at,ends_at,status,activated_at'])
                ->latest()
                ->limit(30)
                ->get()
                ->map(fn ($redemption) => [
                    'id' => $redemption->getKey(),
                    'title' => $redemption->reward?->title,
                    'points_cost' => (int) $redemption->points_cost_snapshot,
                    'status' => $redemption->status,
                    'starts_at' => $redemption->starts_at?->toIso8601String(),
                    'ends_at' => $redemption->ends_at?->toIso8601String(),
                    'grant_status' => $redemption->grant?->status,
                    'activated_at' => $redemption->grant?->activated_at?->toIso8601String(),
                    'can_activate' => $redemption->status === 'voucher',
                ]),
            'redemptionKey' => (string) Str::uuid(),
        ]);
    }

    private function periodKey(PlatformMission $mission): string
    {
        $now = Carbon::now(config('platform_missions.timezone', 'Asia/Tehran'));

        return match ($mission->recurrence) {
            'daily' => $now->format('Y-m-d'),
            'weekly' => $now->format('o-W'),
            'monthly' => $now->format('Y-m'),
            default => 'once',
        };
    }

    public function submit(
        Request $request,
        PlatformMission $mission,
        MissionSubmissionService $service,
        TenantStorageQuotaService $storageQuota,
        ProvisionPersonalTenant $personalTenants,
    ): RedirectResponse {
        $file = $request->file('evidence_file');
        $acceptedEvidenceTypes = data_get($mission->requirements, 'evidence_types', ['image', 'video', 'document', 'text']);
        $acceptedEvidenceTypes = is_array($acceptedEvidenceTypes) && $acceptedEvidenceTypes !== []
            ? $acceptedEvidenceTypes
            : ['image', 'video', 'document', 'text'];
        $mimeType = strtolower((string) $file?->getMimeType());
        $evidenceType = $file === null
            ? null
            : (str_starts_with($mimeType, 'image/')
                ? 'image'
                : (str_starts_with($mimeType, 'video/') ? 'video' : 'document'));

        if ($file !== null && ! in_array($evidenceType, $acceptedEvidenceTypes, true)) {
            throw ValidationException::withMessages(['evidence_file' => 'نوع فایل انتخاب‌شده برای این مأموریت پذیرفته نمی‌شود.']);
        }

        if (filled($request->input('evidence_text')) && ! in_array('text', $acceptedEvidenceTypes, true)) {
            throw ValidationException::withMessages(['evidence_text' => 'ارسال توضیح متنی برای این مأموریت فعال نیست؛ مدرک موردنیاز را بارگذاری کنید.']);
        }

        $isVideoEvidence = $evidenceType === 'video';
        $maxKilobytes = (int) config(
            $isVideoEvidence ? 'platform_missions.evidence_video_max_kilobytes' : 'platform_missions.evidence_max_kilobytes',
            $isVideoEvidence ? 20480 : 5120,
        );

        $data = $request->validate([
            'evidence_text' => ['nullable', 'string', 'max:5000'],
            'evidence_file' => [
                'nullable',
                'file',
                'max:'.max(1, $maxKilobytes),
                'mimes:'.implode(',', config('platform_missions.evidence_allowed_mimes', ['pdf', 'jpg', 'jpeg', 'png'])),
            ],
            'evidence_consent' => ['sometimes', 'accepted'],
        ]);
        $tenant = $personalTenants->execute($request->user());
        $personalWorkspace = $tenant->personalWorkspace()->firstOrFail();
        $reservationId = null;
        $encryptedSize = null;
        $evidence = null;
        $hasEvidence = $file !== null || filled($data['evidence_text'] ?? null);
        if ($hasEvidence && ! ($data['evidence_consent'] ?? false)) {
            throw ValidationException::withMessages(['evidence_consent' => 'برای نگهداری امن توضیح یا فایل ارسالی باید با سیاست نگهداری موافقت کنید.']);
        }

        if ($file) {
            $path = 'platform-missions/evidence/'.$tenant->getKey().'/'.$personalWorkspace->getKey().'/'.Str::uuid().'.enc';
            $temporaryPath = $file->getRealPath();
            if (! is_string($temporaryPath) || ! is_file($temporaryPath) || ! is_readable($temporaryPath)) {
                throw ValidationException::withMessages([
                    'evidence_file' => 'فایل مدرک بارگذاری‌شده قابل خواندن نیست.',
                ]);
            }

            $rawEvidence = file_get_contents($temporaryPath);
            if (! is_string($rawEvidence) || $rawEvidence === '') {
                throw ValidationException::withMessages([
                    'evidence_file' => 'خواندن محتوای فایل مدرک ناموفق بود.',
                ]);
            }

            $encryptedContent = Crypt::encryptString($rawEvidence);
            $encryptedSize = strlen($encryptedContent);
            unset($rawEvidence);
            $reservationId = $storageQuota->reserve(
                (int) $tenant->getKey(),
                (int) $personalWorkspace->getKey(),
                (int) $request->user()->getKey(),
                'local',
                $path,
                $encryptedSize,
            );

            if (! Storage::disk('local')->put($path, $encryptedContent)) {
                $storageQuota->releaseReservation($reservationId);
                throw ValidationException::withMessages(['evidence_file' => 'ذخیره امن مدرک انجام نشد؛ دوباره تلاش کنید.']);
            }

            try {
                $storedSize = (int) Storage::disk('local')->size($path);
                if ($storedSize < 1 || $storedSize !== $encryptedSize) {
                    throw ValidationException::withMessages(['evidence_file' => 'اندازه مدرک ذخیره‌شده قابل تأیید نیست.']);
                }
            } catch (\Throwable $exception) {
                Storage::disk('local')->delete($path);
                $storageQuota->releaseReservation($reservationId);
                throw $exception;
            }

            $evidence = [
                'path' => $path,
                'original_name' => Str::limit($file->getClientOriginalName(), 255, ''),
                'mime_type' => $file->getMimeType(),
                'size_bytes' => $file->getSize(),
            ];
        }

        try {
            $service->submit(
                $request->user(),
                $mission,
                $data['evidence_text'] ?? null,
                $evidence,
                (bool) ($data['evidence_consent'] ?? false),
                (int) $tenant->getKey(),
                $reservationId,
                $encryptedSize,
            );
        } catch (\Throwable $exception) {
            if ($evidence !== null) {
                Storage::disk('local')->delete($evidence['path']);
            }
            if ($reservationId !== null) {
                $storageQuota->releaseReservation($reservationId);
            }
            throw $exception;
        }

        return back()->with('success', 'درخواست مأموریت برای بررسی ارسال شد.');
    }

    public function redeem(Request $request, PlatformReward $reward, RewardRedemptionService $service): RedirectResponse
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'min:12', 'max:120', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $redemption = $service->redeem($request->user(), $reward, $data['idempotency_key']);
        $message = match ($redemption->status) {
            'scheduled' => 'پاداش شما پس از پایان دوره فعلی پلن شخصی زمان‌بندی شد.',
            'voucher' => 'اعتبار پاداش ذخیره شد؛ هر زمان واجدشرایط بودید می‌توانید آن را فعال کنید.',
            default => 'پاداش با موفقیت فعال شد.',
        };

        return back()->with('success', $message);
    }

    public function activate(Request $request, RewardRedemption $redemption, RewardRedemptionService $service): RedirectResponse
    {
        $activated = $service->activate($request->user(), $redemption);

        return back()->with(
            'success',
            $activated->status === 'scheduled'
                ? 'پاداش پس از پایان دوره فعلی پلن شخصی زمان‌بندی شد.'
                : 'اعتبار پاداش با موفقیت فعال شد.',
        );
    }
}

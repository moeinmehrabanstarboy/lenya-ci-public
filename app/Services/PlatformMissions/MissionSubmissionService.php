<?php

namespace App\Services\PlatformMissions;

use App\Models\PlatformMission;
use App\Models\PlatformMissionAuditEvent;
use App\Models\User;
use App\Models\UserMissionProgress;
use App\Services\LenyaClub\LenyaClubExperienceService;
use App\Services\Storage\TenantStorageQuotaService;
use Illuminate\Support\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class MissionSubmissionService
{
    public function __construct(
        private readonly PointsLedgerService $points,
        private readonly TenantStorageQuotaService $storageQuota,
        private readonly LenyaClubExperienceService $experience,
    ) {}

    public function submit(
        User $user,
        PlatformMission $mission,
        ?string $evidenceText,
        ?array $evidence,
        bool $consent,
        ?int $storageTenantId = null,
        ?int $storageReservationId = null,
        ?int $storageSizeBytes = null,
    ): UserMissionProgress {
        $previousEvidencePath = null;

        $submitted = DB::transaction(function () use (
            $user,
            $mission,
            $evidenceText,
            $evidence,
            $consent,
            $storageReservationId,
            $storageSizeBytes,
            &$previousEvidencePath,
        ): UserMissionProgress {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot submit platform missions.');
            }

            $lockedMission = PlatformMission::query()->whereKey($mission->getKey())->lockForUpdate()->firstOrFail();

            if (! $lockedMission->isAvailableAt() || $lockedMission->mission_type === 'event'
                || $lockedMission->verification_method === 'automatic') {
                throw ValidationException::withMessages(['mission' => 'این مأموریت در حال حاضر قابل ارسال نیست.']);
            }

            $targets = $lockedMission->target_user_ids;
            if (is_array($targets) && $targets !== [] && ! in_array((int) $lockedUser->getKey(), array_map('intval', $targets), true)) {
                throw ValidationException::withMessages(['mission' => 'این مأموریت برای حساب شما تعریف نشده است.']);
            }

            if ($lockedMission->evidence_required && ! filled($evidenceText) && $evidence === null) {
                throw ValidationException::withMessages(['evidence' => 'برای این مأموریت ارسال مدرک یا توضیح الزامی است.']);
            }
            $hasEvidence = $evidence !== null || filled($evidenceText);
            if ($hasEvidence && ! $consent) {
                throw ValidationException::withMessages(['evidence_consent' => 'برای نگهداری امن توضیح یا فایل ارسالی باید با سیاست نگهداری موافقت کنید.']);
            }

            $periodKey = $this->periodKey($lockedMission);
            $progress = UserMissionProgress::query()
                ->where('user_id', $lockedUser->getKey())
                ->where('platform_mission_id', $lockedMission->getKey())
                ->where('period_key', $periodKey)
                ->lockForUpdate()
                ->first();

            if ($lockedMission->max_completions !== null) {
                $globalCompletions = UserMissionProgress::query()
                    ->where('platform_mission_id', $lockedMission->getKey())
                    ->where('status', 'completed')
                    ->count();
                if ($globalCompletions >= $lockedMission->max_completions) {
                    throw ValidationException::withMessages(['mission' => 'ظرفیت کلی این مأموریت تکمیل شده است.']);
                }
            }

            if ($progress?->status === 'completed' || $progress?->status === 'submitted') {
                throw ValidationException::withMessages(['mission' => 'برای این دوره، درخواست مأموریت قبلاً ثبت شده است.']);
            }

            if ($lockedMission->per_user_limit > 0) {
                $completedByUser = UserMissionProgress::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->where('platform_mission_id', $lockedMission->getKey())
                    ->where('status', 'completed')
                    ->count();
                if ($completedByUser >= $lockedMission->per_user_limit) {
                    throw ValidationException::withMessages(['mission' => 'سقف تکمیل این مأموریت برای شما به پایان رسیده است.']);
                }
            }

            if ($lockedMission->cooldown_hours > 0) {
                $recentCompletion = UserMissionProgress::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->where('platform_mission_id', $lockedMission->getKey())
                    ->where('status', 'completed')
                    ->where('completed_at', '>', now()->subHours($lockedMission->cooldown_hours))
                    ->exists();
                if ($recentCompletion) {
                    throw ValidationException::withMessages(['mission' => 'هنوز زمان مجاز برای تکرار این مأموریت فرا نرسیده است.']);
                }
            }

            if ($progress === null) {
                $progress = new UserMissionProgress([
                    'user_id' => $lockedUser->getKey(),
                    'platform_mission_id' => $lockedMission->getKey(),
                    'period_key' => $periodKey,
                ]);
            }

            $previousEvidencePath = $progress->evidence_path;

            $progress->forceFill([
                'progress_value' => 0,
                'target_value' => 1,
                'status' => 'submitted',
                'evidence_text' => $evidenceText,
                'evidence_path' => $evidence['path'] ?? null,
                'evidence_original_name' => $evidence['original_name'] ?? null,
                'evidence_mime_type' => $evidence['mime_type'] ?? null,
                'evidence_size_bytes' => $evidence['size_bytes'] ?? null,
                'evidence_consent_at' => $hasEvidence ? now() : null,
                'evidence_consent_version' => $hasEvidence ? config('platform_missions.evidence_consent_version') : null,
                // Retention starts after a decision; pending evidence must remain reviewable.
                'evidence_retention_until' => null,
                'evidence_purged_at' => null,
                'reviewer_id' => null,
                'review_note' => null,
                'submitted_at' => now(),
                'reviewed_at' => null,
                'completed_at' => null,
            ])->save();

            if ($storageReservationId !== null) {
                $this->storageQuota->commitReservation(
                    $storageReservationId,
                    'mission_evidence',
                    (int) $progress->getKey(),
                    $storageSizeBytes,
                );
            }

            PlatformMissionAuditEvent::query()->create([
                'subject_user_id' => $lockedUser->getKey(),
                'event_key' => 'mission.submitted',
                'subject_type' => PlatformMission::class,
                'subject_id' => $lockedMission->getKey(),
                'metadata' => ['progress_id' => $progress->getKey(), 'has_evidence' => $hasEvidence, 'has_evidence_file' => $evidence !== null],
                'occurred_at' => now(),
            ]);

            return $progress->fresh();
        }, 3);

        if ($previousEvidencePath !== null && $previousEvidencePath !== ($evidence['path'] ?? null)) {
            $previousEvidenceDeleted = $this->deleteReplacedEvidence($previousEvidencePath);

            if ($previousEvidenceDeleted && $storageTenantId !== null) {
                $this->storageQuota->releaseStoredFile(
                    $storageTenantId,
                    'mission_evidence',
                    (int) $submitted->getKey(),
                    $previousEvidencePath,
                );
            }
        }

        return $submitted;
    }

    private function deleteReplacedEvidence(string $path): bool
    {
        if (! str_starts_with($path, 'platform-missions/evidence/') || str_contains($path, '..')) {
            return false;
        }

        $disk = Storage::disk('local');

        return ! $disk->exists($path) || $disk->delete($path);
    }

    public function review(
        UserMissionProgress $progress,
        User $reviewer,
        string $decision,
        ?string $reason = null,
    ): UserMissionProgress {
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw ValidationException::withMessages(['decision' => 'تصمیم بررسی معتبر نیست.']);
        }
        if ($decision === 'reject' && ! filled($reason)) {
            throw ValidationException::withMessages(['reason' => 'برای رد مأموریت، ثبت علت الزامی است.']);
        }

        $candidate = UserMissionProgress::query()
            ->select(['id', 'user_id', 'platform_mission_id'])
            ->whereKey($progress->getKey())
            ->firstOrFail();

        return DB::transaction(function () use ($candidate, $reviewer, $decision, $reason): UserMissionProgress {
            // Lock subject and reviewer in deterministic order before the mission/progress rows.
            $accounts = User::query()
                ->whereIn('id', [$candidate->user_id, $reviewer->getKey()])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $lockedUser = $accounts->get($candidate->user_id);
            $lockedReviewer = $accounts->get($reviewer->getKey());

            if (! $lockedUser || ! $lockedReviewer || $lockedReviewer->disabled_at !== null) {
                throw new AuthorizationException('An enabled reviewer account is required to review platform missions.');
            }

            $mission = PlatformMission::query()->whereKey($candidate->platform_mission_id)->lockForUpdate()->firstOrFail();
            $lockedProgress = UserMissionProgress::query()
                ->whereKey($candidate->getKey())
                ->where('user_id', $lockedUser->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedProgress->status !== 'submitted') {
                throw ValidationException::withMessages(['submission' => 'این درخواست قبلاً بررسی شده یا قابل بررسی نیست.']);
            }
            if ($decision === 'approve' && $lockedUser->disabled_at !== null) {
                throw ValidationException::withMessages([
                    'submission' => 'حساب کاربر غیرفعال است و پاداش مأموریت قابل تأیید نیست.',
                ]);
            }

            if ($decision === 'approve' && $mission->max_completions !== null) {
                $globalCompletions = UserMissionProgress::query()
                    ->where('platform_mission_id', $mission->getKey())
                    ->where('status', 'completed')
                    ->count();
                if ($globalCompletions >= $mission->max_completions) {
                    throw ValidationException::withMessages(['submission' => 'ظرفیت کلی مأموریت پیش از بررسی این درخواست تکمیل شده است.']);
                }
            }
            if ($decision === 'approve' && $mission->per_user_limit > 0) {
                $completedByUser = UserMissionProgress::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->where('platform_mission_id', $mission->getKey())
                    ->where('status', 'completed')
                    ->count();
                if ($completedByUser >= $mission->per_user_limit) {
                    throw ValidationException::withMessages(['submission' => 'سقف تکمیل این مأموریت برای کاربر پیش از بررسی این درخواست تکمیل شده است.']);
                }
            }

            if ($decision === 'approve' && $mission->cooldown_hours > 0) {
                $recentCompletion = UserMissionProgress::query()
                    ->where('user_id', $lockedUser->getKey())
                    ->where('platform_mission_id', $mission->getKey())
                    ->where('status', 'completed')
                    ->where('completed_at', '>', now()->subHours($mission->cooldown_hours))
                    ->exists();
                if ($recentCompletion) {
                    throw ValidationException::withMessages(['submission' => 'فاصله زمانی مجاز برای دریافت دوباره این پاداش رعایت نشده است.']);
                }
            }

            $status = $decision === 'approve' ? 'completed' : 'rejected';
            $reviewedAt = Carbon::now(config('platform_missions.timezone', 'Asia/Tehran'));
            $hasEvidence = $lockedProgress->evidence_path !== null || filled($lockedProgress->evidence_text);
            $retentionUntil = $hasEvidence
                ? $reviewedAt->copy()->addDays((int) $mission->evidence_retention_days)->utc()
                : null;
            $reviewedAtUtc = $reviewedAt->copy()->utc();

            $lockedProgress->forceFill([
                'status' => $status,
                'reviewer_id' => $reviewer->getKey(),
                'review_note' => $reason,
                'reviewed_at' => $reviewedAtUtc,
                'completed_at' => $decision === 'approve' ? $reviewedAtUtc : null,
                'evidence_retention_until' => $retentionUntil,
            ])->save();

            if ($decision === 'approve') {
                $days = $mission->points_expire_days
                    ?? (int) config('platform_missions.points_expire_days', 365);
                $expiresAt = $days > 0
                    ? Carbon::now(config('platform_missions.timezone', 'Asia/Tehran'))->addDays($days)->utc()
                    : null;

                if ((int) $mission->points_reward > 0) {
                    $this->points->credit(
                        $lockedUser,
                        (int) $mission->points_reward,
                        'تأیید مدیر برای مأموریت: '.$mission->title,
                        'mission:'.$mission->getKey().':user:'.$lockedUser->getKey().':period:'.$lockedProgress->period_key,
                        'platform_mission',
                        (int) $mission->getKey(),
                        $reviewer,
                        $expiresAt,
                        'mission_award',
                        ['progress_id' => $lockedProgress->getKey()],
                    );
                }

                $this->experience->awardMissionCompletion(
                    $lockedUser,
                    $mission,
                    $lockedProgress->period_key,
                    $reviewer,
                    ['progress_id' => $lockedProgress->getKey()],
                );

                app(\App\Services\LenyaClub\LenyaClubAchievementService::class)->sync($lockedUser);
            }

            PlatformMissionAuditEvent::query()->create([
                'actor_user_id' => $reviewer->getKey(),
                'subject_user_id' => $lockedUser->getKey(),
                'event_key' => $decision === 'approve' ? 'mission.approved' : 'mission.rejected',
                'subject_type' => UserMissionProgress::class,
                'subject_id' => $lockedProgress->getKey(),
                'metadata' => ['mission_id' => $mission->getKey(), 'reason' => $reason],
                'occurred_at' => now(),
            ]);

            return $lockedProgress->fresh();
        }, 3);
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
}

<?php

namespace App\Services\Identity;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class ReviewAccountDeletionRequest
{
    public function execute(
        AccountDeletionRequest $request,
        User $reviewer,
        string $decision,
        ?string $note = null,
    ): AccountDeletionRequest {
        if (! in_array($decision, ['in_review', 'rejected', 'approved_for_manual_processing'], true)) {
            throw ValidationException::withMessages([
                'decision' => 'وضعیت بررسی درخواست معتبر نیست.',
            ]);
        }

        $note = $note === null ? null : trim($note);

        if ($note !== null && mb_strlen($note) > 2000) {
            throw ValidationException::withMessages([
                'review_note' => 'توضیح بررسی نمی‌تواند بیش از ۲۰۰۰ نویسه باشد.',
            ]);
        }

        if ($decision !== 'in_review' && ($note === null || $note === '')) {
            throw ValidationException::withMessages([
                'review_note' => 'برای تصمیم نهایی ثبت توضیح بررسی الزامی است.',
            ]);
        }

        return DB::transaction(function () use ($request, $reviewer, $decision, $note): AccountDeletionRequest {
            $lockedReviewer = User::query()
                ->whereKey($reviewer->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedReviewer->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot review deletion requests.');
            }

            $platformAdminIds = config('growth.platform_admin_ids', []);

            if (
                ! is_array($platformAdminIds)
                || ! in_array((int) $lockedReviewer->getKey(), $platformAdminIds, true)
            ) {
                throw new AuthorizationException('Only an allowlisted platform administrator can review account-deletion requests.');
            }

            $locked = AccountDeletionRequest::query()
                ->whereKey($request->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, ['pending', 'in_review'], true)) {
                throw ValidationException::withMessages([
                    'request' => 'این درخواست قبلاً تعیین تکلیف شده است.',
                ]);
            }

            if ($decision === 'approved_for_manual_processing' && $locked->status !== 'in_review') {
                throw ValidationException::withMessages([
                    'decision' => 'پیش از تأیید برای فرایند دستی، درخواست باید وارد مرحله بررسی شود.',
                ]);
            }

            if ($decision === 'in_review' && $locked->status !== 'pending') {
                throw ValidationException::withMessages([
                    'decision' => 'این درخواست در حال حاضر در مرحله بررسی است.',
                ]);
            }

            $previousStatus = (string) $locked->status;
            $now = now();
            $locked->forceFill([
                'status' => $decision,
                'review_started_at' => $decision === 'in_review'
                    ? ($locked->review_started_at ?? $now)
                    : $locked->review_started_at,
                'reviewed_by' => $reviewer->getKey(),
                'reviewed_at' => $decision === 'in_review' ? null : $now,
                'review_note' => $note,
            ])->save();

            $locked->events()->create([
                'actor_user_id' => $lockedReviewer->getKey(),
                'event_key' => $decision,
                'from_status' => $previousStatus,
                'to_status' => $decision,
                'note' => $note,
            ]);

            Log::notice('security.identity.account_deletion_request_reviewed', [
                'request_id' => (string) $locked->getKey(),
                'subject_user_id' => $locked->user_id === null ? null : (string) $locked->user_id,
                'reviewer_user_id' => (string) $reviewer->getKey(),
                'decision' => $decision,
            ]);

            return $locked;
        }, 3);
    }
}

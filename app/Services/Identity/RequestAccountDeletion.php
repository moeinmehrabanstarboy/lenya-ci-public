<?php

namespace App\Services\Identity;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class RequestAccountDeletion
{
    public function __construct(
        private readonly AccountDeletionEligibility $eligibility,
    ) {}

    public function execute(User $actor): AccountDeletionRequest
    {
        return DB::transaction(function () use ($actor): AccountDeletionRequest {
            $user = User::query()
                ->whereKey($actor->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($user->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot create account-deletion requests.');
            }

            if ($this->eligibility->canPhysicallyDelete($user)) {
                throw ValidationException::withMessages([
                    'account' => 'این حساب سابقه یا مالکیت مشترکی ندارد؛ از مسیر حذف معمول حساب استفاده کنید.',
                ]);
            }

            $openRequest = AccountDeletionRequest::query()
                ->where('user_id', $user->getKey())
                ->whereIn('status', ['pending', 'in_review', 'approved_for_manual_processing'])
                ->lockForUpdate()
                ->exists();

            if ($openRequest) {
                throw ValidationException::withMessages([
                    'account' => 'درخواست بررسی حذف حساب از قبل ثبت شده است.',
                ]);
            }

            $deletionRequest = AccountDeletionRequest::query()->create([
                'user_id' => $user->getKey(),
                'status' => 'pending',
                'requested_at' => now(),
            ]);

            $deletionRequest->events()->create([
                'actor_user_id' => $user->getKey(),
                'event_key' => 'requested',
                'from_status' => null,
                'to_status' => 'pending',
            ]);

            Log::notice('security.identity.account_deletion_requested', [
                'user_id' => (string) $user->getKey(),
                'request_id' => (string) $deletionRequest->getKey(),
            ]);

            return $deletionRequest;
        }, 3);
    }
}

<?php

namespace App\Services\Identity;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class CancelAccountDeletionRequest
{
    public function execute(User $actor): AccountDeletionRequest
    {
        return DB::transaction(function () use ($actor): AccountDeletionRequest {
            $user = User::query()
                ->whereKey($actor->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($user->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot cancel account-deletion requests.');
            }

            $deletionRequest = AccountDeletionRequest::query()
                ->where('user_id', $user->getKey())
                ->where('status', 'pending')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (! $deletionRequest) {
                throw ValidationException::withMessages([
                    'account' => 'درخواست در انتظار بررسی برای لغو پیدا نشد.',
                ]);
            }

            $deletionRequest->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ])->save();

            $deletionRequest->events()->create([
                'actor_user_id' => $user->getKey(),
                'event_key' => 'cancelled',
                'from_status' => 'pending',
                'to_status' => 'cancelled',
            ]);

            Log::notice('security.identity.account_deletion_request_cancelled', [
                'user_id' => (string) $user->getKey(),
                'request_id' => (string) $deletionRequest->getKey(),
            ]);

            return $deletionRequest;
        }, 3);
    }
}

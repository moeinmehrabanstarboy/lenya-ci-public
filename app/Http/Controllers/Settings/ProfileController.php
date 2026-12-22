<?php

namespace App\Http\Controllers\Settings;

use App\Ai\Flame\FlameAvatarCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\FlameAvatarPreferenceRequest;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\AccountDeletionRequest;
use App\Models\User;
use App\Services\Identity\AccountDeletionEligibility;
use App\Services\LenyaClub\LenyaClubExperienceService;
use App\Services\PlatformMissions\MissionEvaluator;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => config('auth.email_verification_required', true)
                && $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'canDeleteAccount' => $this->canDeleteAccount($request->user()),
            'pendingDeletionRequest' => AccountDeletionRequest::query()
                ->where('user_id', $request->user()->getAuthIdentifier())
                ->whereIn('status', AccountDeletionRequest::ownerVisibleStatuses())
                ->latest('requested_at')
                ->first(['public_id', 'status', 'requested_at'])
                ?->only(['public_id', 'status', 'requested_at']),
        ]);
    }

    public function editAvatar(Request $request, LenyaClubExperienceService $experience): Response
    {
        $user = $request->user();
        $selectedAvatar = $user->flame_avatar_figure ?: 'flame';
        $profile = $experience->profile($user);
        $currentXp = (int) $profile['totalXp'];

        $avatarOptions = array_map(
            static fn (array $option): array => [
                ...$option,
                'unlocked' => $currentXp >= $option['requiredXp'] || $option['key'] === $selectedAvatar,
            ],
            FlameAvatarCatalog::options($profile['levels']),
        );

        return Inertia::render('settings/avatar', [
            'selectedAvatar' => $selectedAvatar,
            'currentXp' => $currentXp,
            'avatarOptions' => $avatarOptions,
        ]);
    }

    public function updateAvatar(
        FlameAvatarPreferenceRequest $request,
        LenyaClubExperienceService $experience,
    ): RedirectResponse {
        $userId = (int) $request->user()->getAuthIdentifier();
        $avatar = $request->validated('flame_avatar_figure');

        DB::transaction(function () use ($userId, $avatar, $experience): void {
            $user = User::query()
                ->whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($user->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot change profile preferences.');
            }

            $profile = $experience->profile($user);
            $requiredXp = FlameAvatarCatalog::requiredXp($avatar, $profile['levels']);
            $currentXp = (int) $profile['totalXp'];

            if ($currentXp < $requiredXp && $user->flame_avatar_figure !== $avatar) {
                throw ValidationException::withMessages([
                    'flame_avatar_figure' => 'برای باز کردن این شخصیت به '.$requiredXp.' امتیاز تجربه نیاز داری.',
                ]);
            }

            $user->forceFill([
                'flame_avatar_figure' => $avatar,
            ])->save();
        }, 3);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'آواتار دستیار شما ذخیره شد.',
        ]);

        return to_route('profile.avatar.edit');
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $userId = (int) $request->user()->getAuthIdentifier();
        $validated = $request->safe()->except(['current_password']);

        $user = DB::transaction(function () use ($userId, $validated): User {
            $lockedUser = User::query()
                ->whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot update their profile.');
            }

            $lockedUser->fill($validated);
            if ($lockedUser->isDirty('email')) {
                $lockedUser->email_verified_at = null;
            }

            $lockedUser->save();

            return $lockedUser;
        }, 3);

        $emailChanged = $user->wasChanged('email');

        app(MissionEvaluator::class)->evaluate($user, 'user.profile_completed');

        if ($emailChanged) {
            Log::notice('security.identity.email_changed', [
                'user_id' => (string) $user->getKey(),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent() ? Str::limit((string) $request->userAgent(), 240) : null,
            ]);
        }

        if ($emailChanged && config('auth.email_verification_required', true)) {
            $user->sendEmailVerificationNotification();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    public function requestDeletion(ProfileDeleteRequest $request): RedirectResponse
    {
        $userId = (int) $request->user()->getAuthIdentifier();

        $deletionRequest = DB::transaction(function () use ($userId): AccountDeletionRequest {
            $lockedUser = User::query()
                ->whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot request account deletion.');
            }

            if ($this->canDeleteAccount($lockedUser)) {
                throw ValidationException::withMessages([
                    'account' => 'این حساب امکان حذف مستقیم دارد و نیازی به ثبت درخواست بررسی نیست.',
                ]);
            }

            $existing = AccountDeletionRequest::query()
                ->where('user_id', $userId)
                ->whereIn('status', AccountDeletionRequest::ownerVisibleStatuses())
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            return AccountDeletionRequest::query()->create([
                'public_id' => (string) Str::uuid(),
                'user_id' => $userId,
                'status' => AccountDeletionRequest::STATUS_PENDING_REVIEW,
                'reason_code' => 'workspace_data_preservation',
                'requested_at' => now(),
            ]);
        }, 3);

        Log::notice('security.identity.account_deletion_requested', [
            'user_id' => (string) $userId,
            'request_id' => $deletionRequest->public_id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent() ? Str::limit((string) $request->userAgent(), 240) : null,
        ]);

        return to_route('profile.edit');
    }

    public function cancelDeletionRequest(Request $request, string $publicId): RedirectResponse
    {
        $userId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($userId, $publicId): void {
            $lockedUser = User::query()
                ->whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot change account deletion requests.');
            }

            $deletionRequest = AccountDeletionRequest::query()
                ->where('user_id', $userId)
                ->where('public_id', $publicId)
                ->whereIn('status', AccountDeletionRequest::withdrawableStatuses())
                ->lockForUpdate()
                ->firstOrFail();

            $deletionRequest->forceFill([
                'status' => AccountDeletionRequest::STATUS_WITHDRAWN,
                'withdrawn_at' => now(),
            ])->save();
        }, 3);

        Log::notice('security.identity.account_deletion_request_withdrawn', [
            'user_id' => (string) $userId,
            'request_id' => $publicId,
            'ip_address' => $request->ip(),
        ]);

        return to_route('profile.edit');
    }

    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        // Recheck dependencies under the user-row lock so a concurrent
        // membership/ownership insert cannot race the physical deletion.
        DB::transaction(function () use ($user): void {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedUser->disabled_at !== null) {
                throw new AuthorizationException('Disabled accounts cannot delete their account through an authenticated session.');
            }

            $activeDeletionRequest = AccountDeletionRequest::query()
                ->where('user_id', $lockedUser->getKey())
                ->whereIn('status', AccountDeletionRequest::deletionGateStatuses())
                ->lockForUpdate()
                ->latest('requested_at')
                ->first();

            if (
                $activeDeletionRequest !== null
                && $activeDeletionRequest->status !== AccountDeletionRequest::STATUS_APPROVED_FOR_DELETION
            ) {
                throw ValidationException::withMessages([
                    'account' => 'درخواست حذف حساب شما هنوز تأیید نهایی نشده است. تا زمان بررسی، حساب و دسترسی‌های شما فعال می‌مانند.',
                ]);
            }

            if (! $this->canDeleteAccount($lockedUser)) {
                throw ValidationException::withMessages([
                    'account' => 'برای حفظ اطلاعات فضاهای کاری، ابتدا مالکیت و عضویت‌های حساب باید تعیین تکلیف شوند. حذف فیزیکی حساب در حالی که به Tenant متصل است امکان‌پذیر نیست.',
                ]);
            }

            if ($activeDeletionRequest?->status === AccountDeletionRequest::STATUS_APPROVED_FOR_DELETION) {
                $activeDeletionRequest->forceFill([
                    'status' => AccountDeletionRequest::STATUS_COMPLETED,
                    'completed_at' => now(),
                ])->save();
            }



            $lockedUser->delete();
        });

        Log::notice('security.identity.account_deleted', [
            'user_id' => (string) $user->getKey(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent() ? Str::limit((string) $request->userAgent(), 240) : null,
        ]);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    private function canDeleteAccount(User $user): bool
    {
        return app(AccountDeletionEligibility::class)->isEligible($user);
    }
}

<?php

namespace App\Http\Controllers\Settings;

use App\Ai\Flame\FlameAvatarCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\FlameAvatarPreferenceRequest;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\AccountDeletionRequest;
use App\Models\User;
use App\Services\Identity\CancelAccountDeletionRequest;
use App\Services\Identity\RequestAccountDeletion;\nuse App\Services\LenyaClub\LenyaClubExperienceService;
use App\Services\PlatformMissions\MissionEvaluator;
use Illuminate\Contracts\Auth\MustVerifyEmail;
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
        $user = $request->user();
        $deletionRequest = AccountDeletionRequest::query()
            ->where('user_id', $user->getKey())
            ->whereIn('status', ['pending', 'in_review', 'approved_for_manual_processing'])
            ->orderByDesc('id')
            ->first();

        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => config('auth.email_verification_required', true)
                && $user instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'canDeleteAccount' => $deletionRequest === null,
            'deletionRequiresReview' => ! $this->canPhysicallyDeleteAccount($user),
            'accountDeletionRequest' => $deletionRequest ? [
                'id' => (int) $deletionRequest->getKey(),
                'status' => (string) $deletionRequest->status,
                'requestedAt' => $deletionRequest->requested_at?->toIso8601String(),
            ] : null,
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
        $user = $request->user();
        $avatar = $request->validated('flame_avatar_figure');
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

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'آواتار دستیار شما ذخیره شد.',
        ]);

        return to_route('profile.avatar.edit');
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->safe()->except(['current_password']));

        $emailChanged = $user->isDirty('email');

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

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

    public function destroy(
        ProfileDeleteRequest $request,
        RequestAccountDeletion $deletionRequests,
    ): RedirectResponse {
        $userId = (int) $request->user()->getKey();

        $deleted = DB::transaction(function () use ($userId): bool {
            $user = User::query()
                ->whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            $hasOpenRequest = AccountDeletionRequest::query()
                ->where('user_id', $user->getKey())
                ->whereIn('status', ['pending', 'in_review', 'approved_for_manual_processing'])
                ->lockForUpdate()
                ->exists();

            if ($hasOpenRequest) {
                throw ValidationException::withMessages([
                    'account' => 'یک درخواست بررسی حذف حساب هنوز باز است.',
                ]);
            }

            if (! $this->canPhysicallyDeleteAccount($user)) {
                return false;
            }

            $user->delete();

            return true;
        }, 3);

        if (! $deleted) {
            $deletionRequests->execute(User::query()->findOrFail($userId));

            return to_route('profile.edit')->with('status', 'account-deletion-requested');
        }

        Auth::logout();

        Log::notice('security.identity.account_deleted', [
            'user_id' => (string) $userId,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent() ? Str::limit((string) $request->userAgent(), 240) : null,
        ]);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    public function cancelDeletionRequest(
        Request $request,
        CancelAccountDeletionRequest $cancel,
    ): RedirectResponse {
        $cancel->execute($request->user());

        return to_route('profile.edit')->with('status', 'account-deletion-request-cancelled');
    }

    private function canPhysicallyDeleteAccount(User $user): bool
    {
        $userId = (int) $user->getKey();

        $hasTenantMembershipHistory = DB::table('tenant_user')
            ->where('user_id', $userId)
            ->exists();
        $hasWorkspaceMembershipHistory = DB::table('workspace_user')
            ->where('user_id', $userId)
            ->exists();
        $hasBranchMembershipHistory = DB::table('branch_memberships')
            ->where('user_id', $userId)
            ->exists();
        $ownsOrCreatedTenant = DB::table('tenants')
            ->where(static function ($query) use ($userId): void {
                $query->where('created_by', $userId)
                    ->orWhere('personal_owner_id', $userId);
            })
            ->exists();

        return ! $hasTenantMembershipHistory
            && ! $hasWorkspaceMembershipHistory
            && ! $hasBranchMembershipHistory
            && ! $ownsOrCreatedTenant;
    }
}

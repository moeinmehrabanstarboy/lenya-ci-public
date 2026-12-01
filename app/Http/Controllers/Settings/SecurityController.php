<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Http\Requests\Settings\TwoFactorAuthenticationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

class SecurityController extends Controller
{
    /**
     * Show the user's security settings page.
     */
    public function edit(TwoFactorAuthenticationRequest $request): Response
    {
        $sessionManagementAvailable = config('session.driver') === 'database';

        $props = [
            /* @chisel-2fa */
            'canManageTwoFactor' => Features::canManageTwoFactorAuthentication(),
            /* @end-chisel-2fa */
            /* @chisel-passkeys */
            'canManagePasskeys' => Features::canManagePasskeys(),
            'passkeys' => Features::canManagePasskeys()
                ? $request->user()
                    ->passkeys()
                    ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
                    ->latest()
                    ->get()
                    ->map(fn ($passkey) => [
                        'id' => $passkey->id,
                        'name' => $passkey->name,
                        'authenticator' => $passkey->authenticator,
                        'created_at_diff' => $passkey->created_at->diffForHumans(),
                        'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
                    ])
                    ->values()
                    ->all()
                : [],
            /* @end-chisel-passkeys */
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'sessionManagementAvailable' => $sessionManagementAvailable,
            'activeSessions' => $sessionManagementAvailable
                ? $this->activeSessions($request)
                : [],
        ];

        /* @chisel-2fa */
        if (Features::canManageTwoFactorAuthentication()) {
            $request->ensureStateIsValid();

            $props['twoFactorEnabled'] = $request->user()->hasEnabledTwoFactorAuthentication();
            $props['requiresConfirmation'] = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }
        /* @end-chisel-2fa */

        return Inertia::render('settings/security', $props);
    }

    /**
     * Update the user's password and immediately revoke other database sessions.
     */
    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $currentSessionId = $request->session()->getId();

        Auth::logoutOtherDevices($request->validated('current_password'));

        $user->update([
            'password' => $request->password,
        ]);

        // Keep this session authenticated after the password hash changes.
        $request->session()->put('password_hash_web', $user->getAuthPassword());

        if (config('session.driver') === 'database') {
            $this->sessionQuery()
                ->where('user_id', $user->getKey())
                ->where('id', '!=', $currentSessionId)
                ->delete();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

        return back();
    }

    /**
     * Revoke one of the authenticated user's other database-backed sessions.
     */
    public function destroySession(Request $request, string $reference): RedirectResponse
    {
        abort_unless(config('session.driver') === 'database', 404);

        $userId = $request->user()->getKey();
        $session = $this->sessionQuery()
            ->where('user_id', $userId)
            ->get(['id'])
            ->first(fn ($item) => hash_equals(
                $reference,
                hash_hmac('sha256', (string) $item->id, (string) config('app.key')),
            ));

        abort_if($session === null, 404);

        if (hash_equals($request->session()->getId(), (string) $session->id)) {
            throw ValidationException::withMessages([
                'session' => 'نشست فعلی را نمی‌توان از این بخش باطل کرد.',
            ]);
        }

        $this->sessionQuery()
            ->where('user_id', $userId)
            ->where('id', $session->id)
            ->delete();

        return back();
    }

    /**
     * Revoke every database-backed session, including the current session.
     */
    public function destroyAllSessions(Request $request): RedirectResponse
    {
        abort_unless(config('session.driver') === 'database', 404);

        $this->sessionQuery()
            ->where('user_id', $request->user()->getKey())
            ->delete();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Return safe session metadata without exposing bearer session identifiers.
     *
     * @return array<int, array{reference: string, isCurrent: bool, ipAddress: ?string, userAgent: ?string, lastActiveAt: string}>
     */
    private function activeSessions(Request $request): array
    {
        $currentSessionId = $request->session()->getId();

        return $this->sessionQuery()
            ->where('user_id', $request->user()->getKey())
            ->orderByDesc('last_activity')
            ->limit(50)
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($session): array => [
                'reference' => hash_hmac(
                    'sha256',
                    (string) $session->id,
                    (string) config('app.key'),
                ),
                'isCurrent' => hash_equals($currentSessionId, (string) $session->id),
                'ipAddress' => $session->ip_address,
                'userAgent' => $session->user_agent
                    ? Str::limit((string) $session->user_agent, 240)
                    : null,
                'lastActiveAt' => now()->setTimestamp((int) $session->last_activity)->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    private function sessionQuery()
    {
        return DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'));
    }
}

<?php

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Fortify;

final class PlatformAdminLoginResponse implements LoginResponse
{
    public function toResponse($request): RedirectResponse
    {
        $user = $request->user();
        $isPlatformAdmin = $user !== null
            && in_array(
                (int) $user->getAuthIdentifier(),
                config('growth.platform_admin_ids', []),
                true,
            );

        if ($isPlatformAdmin) {
            // Platform admins must always enter the global control panel.
            // Discard stale intended URLs such as /dashboard or /dashbord.
            $request->session()->forget('url.intended');

            return redirect()->route('admin.dashboard');
        }

        return redirect()->intended(Fortify::redirects('login'));
    }
}

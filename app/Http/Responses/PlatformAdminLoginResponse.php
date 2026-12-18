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

        $defaultRedirect = $isPlatformAdmin
            ? route('admin.dashboard')
            : Fortify::redirects('login');

        return redirect()->intended($defaultRedirect);
    }
}

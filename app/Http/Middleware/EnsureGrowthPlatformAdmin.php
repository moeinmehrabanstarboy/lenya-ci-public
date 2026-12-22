<?php

namespace App\Http\Middleware;

use App\Services\Growth\PlatformAdminAuthorization;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureGrowthPlatformAdmin
{
    public function __construct(
        private readonly PlatformAdminAuthorization $platformAdmins,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        try {
            abort_unless($user, 403);
            $this->platformAdmins->assertEnabled((int) $user->getAuthIdentifier());
        } catch (AuthorizationException) {
            Log::warning('growth.platform_admin.access_denied', [
                'user_id' => $user?->getAuthIdentifier(),
                'path' => $request->path(),
                'ip_address' => $request->ip(),
            ]);

            abort(403);
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureGrowthPlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $allowedIds = config('growth.platform_admin_ids', []);
        $accountIsEnabled = $user !== null && DB::table('users')
            ->where('id', $user->getAuthIdentifier())
            ->whereNull('disabled_at')
            ->exists();

        if (! $accountIsEnabled || ! in_array((int) $user->getAuthIdentifier(), $allowedIds, true)) {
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

<?php

namespace App\Ai\Core\Http\Middleware;

use App\Ai\Core\Http\AiApiResponse;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AiApiSessionAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return AiApiResponse::failure(
                $request,
                'authentication_required',
                'برای استفاده از Lenya AI باید وارد حساب کاربری شوید.',
                401,
            );
        }

        $accountIsEnabled = DB::table('users')
            ->where('id', $user->getAuthIdentifier())
            ->whereNull('disabled_at')
            ->exists();

        if (! $accountIsEnabled) {
            return AiApiResponse::failure(
                $request,
                'account_disabled',
                'این حساب کاربری برای استفاده از Lenya AI فعال نیست.',
                401,
            );
        }

        return $next($request);
    }
}

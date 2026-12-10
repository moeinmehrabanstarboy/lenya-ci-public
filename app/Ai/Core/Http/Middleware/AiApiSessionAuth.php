<?php

namespace App\Ai\Core\Http\Middleware;

use App\Ai\Core\Http\AiApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AiApiSessionAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()) {
            return AiApiResponse::failure(
                $request,
                'authentication_required',
                'برای استفاده از Lenya AI باید وارد حساب کاربری شوید.',
                401,
            );
        }

        return $next($request);
    }
}

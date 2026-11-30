<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class ThrottleFortifySensitiveRoutes
{
    private const LIMITS = [
        'register.store' => 5,
        'password.email' => 5,
        'password.update' => 10,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $routeName = $request->route()?->getName();
        $maxAttempts = self::LIMITS[$routeName] ?? null;

        if ($maxAttempts === null) {
            return $next($request);
        }

        $key = 'fortify:'.$routeName.':'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $retryAfter = RateLimiter::availableIn($key);

            throw new ThrottleRequestsException(
                'Too many authentication requests. Please retry later.',
                null,
                [
                    'Retry-After' => (string) $retryAfter,
                    'X-RateLimit-Limit' => (string) $maxAttempts,
                    'X-RateLimit-Remaining' => '0',
                ],
            );
        }

        RateLimiter::hit($key, 60);

        return $next($request);
    }
}

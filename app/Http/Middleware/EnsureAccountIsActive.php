<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $accountIsDisabled = $user !== null && DB::table('users')
            ->where('id', $user->getAuthIdentifier())
            ->whereNotNull('disabled_at')
            ->exists();

        if ($accountIsDisabled) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], Response::HTTP_UNAUTHORIZED);
            }

            return redirect()->route('login')->withErrors([
                'email' => 'This account is no longer active.',
            ]);
        }

        return $next($request);
    }
}

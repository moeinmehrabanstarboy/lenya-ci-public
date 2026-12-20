<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\UserPreferences\UserPreferenceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

final class SetUserLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = (string) config('app.locale', 'fa');
        $user = $request->user();

        if ($user instanceof User) {
            $preferences = app(UserPreferenceService::class)->forUser($user);
            $candidate = $preferences['locale'] ?? $locale;

            if (in_array($candidate, UserPreferenceService::LOCALES, true)) {
                $locale = $candidate;
            }
        }

        App::setLocale($locale);

        return $next($request);
    }
}

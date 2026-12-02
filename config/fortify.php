<?php

use App\Http\Middleware\ThrottleFortifySensitiveRoutes;
use Laravel\Fortify\Features;

$features = [
    Features::registration(),
    Features::resetPasswords(),
    Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
    Features::passkeys(['confirmPassword' => true]),
];

if (config('auth.email_verification_required', true)) {
    $features[] = Features::emailVerification();
}

return [
    'guard' => 'web',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,
    'home' => '/dashboard',
    'prefix' => '',
    'domain' => null,
    'middleware' => ['web', ThrottleFortifySensitiveRoutes::class],
    'limiters' => [
        'login' => 'login',
        /* @chisel-2fa */
        'two-factor' => 'two-factor',
        /* @end-chisel-2fa */
        /* @chisel-passkeys */
        'passkeys' => 'passkeys',
        /* @end-chisel-passkeys */
    ],
    'views' => true,
    /* @chisel-passkeys */
    'passkeys' => [
        'relying_party_id' => parse_url(config('app.url'), PHP_URL_HOST),
        'allowed_origins' => [config('app.url')],
        'user_handle_secret' => env('PASSKEYS_USER_HANDLE_SECRET', config('app.key')),
        'timeout' => 60000,
    ],
    /* @end-chisel-passkeys */
    'features' => $features,
];

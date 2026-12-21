<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsurePersonalFinanceEntitlement;
use App\Http\Middleware\EnsureWorkspaceProfileFamily;
use App\Http\Middleware\EnsureWorkspaceModuleAccess;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireApiScope;
use App\Http\Middleware\SetCurrentTenant;
use App\Http\Middleware\SetCurrentWorkspace;
use App\Http\Middleware\SetUserLocale;
use App\Http\Middleware\VerifySmsDeliveryReportSignature;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->authenticateSessions();

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->alias([
            'tenant.current' => SetCurrentTenant::class,
            'entitlement.personal-finance' => EnsurePersonalFinanceEntitlement::class,
            'workspace.profile' => EnsureWorkspaceProfileFamily::class,
            'workspace.module' => EnsureWorkspaceModuleAccess::class,
            'api.token' => AuthenticateApiToken::class,
            'api.scope' => RequireApiScope::class,
            'sms.delivery-signature' => VerifySmsDeliveryReportSignature::class,
        ]);
        $middleware->appendToPriorityList(
            AuthenticatesRequests::class,
            SetCurrentTenant::class,
        );

        $middleware->web(append: [
            EnsureAccountIsActive::class,
            SetUserLocale::class,
            SetCurrentTenant::class,
            SetCurrentWorkspace::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

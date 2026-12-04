<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\OtherDeviceLogout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Passkeys\Events\PasskeyDeleted;
use Laravel\Passkeys\Events\PasskeyRegistered;
use Laravel\Passkeys\Events\PasskeyVerified;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            \App\Services\Integrations\SmsProvider::class,
            \App\Services\Integrations\HttpSmsProvider::class,
        );

        $this->app->singleton(
            \App\Services\DataExchange\ImportAdapterRegistry::class,
            fn ($app) => new \App\Services\DataExchange\ImportAdapterRegistry([
                $app->make(\App\Services\DataExchange\PartyImportAdapter::class),
                $app->make(\App\Services\DataExchange\ProductImportAdapter::class),
            ]),
        );

        $this->app->singleton(
            \App\Services\DataExchange\ExportAdapterRegistry::class,
            fn ($app) => new \App\Services\DataExchange\ExportAdapterRegistry([
                $app->make(\App\Services\DataExchange\PartyExportAdapter::class),
                $app->make(\App\Services\DataExchange\ProductExportAdapter::class),
                $app->make(\App\Services\DataExchange\InventoryExportAdapter::class),
                $app->make(\App\Services\DataExchange\SalesExportAdapter::class),
                $app->make(\App\Services\DataExchange\PurchaseExportAdapter::class),
                $app->make(\App\Services\DataExchange\LedgerExportAdapter::class),
            ]),
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureSecurityEventLogging();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Record authentication lifecycle events without logging credentials or tokens.
     */
    protected function configureSecurityEventLogging(): void
    {
        Event::listen(Login::class, fn (Login $event) => $this->writeSecurityEvent(
            'security.auth.login_succeeded',
            (string) $event->user->getAuthIdentifier(),
            $event->guard,
        ));

        Event::listen(Failed::class, fn (Failed $event) => $this->writeSecurityEvent(
            'security.auth.login_failed',
            $event->user ? (string) $event->user->getAuthIdentifier() : null,
            $event->guard,
        ));

        Event::listen(Logout::class, fn (Logout $event) => $this->writeSecurityEvent(
            'security.auth.logout',
            $event->user ? (string) $event->user->getAuthIdentifier() : null,
            $event->guard,
        ));

        Event::listen(Registered::class, fn (Registered $event) => $this->writeSecurityEvent(
            'security.auth.registered',
            (string) $event->user->getAuthIdentifier(),
        ));

        Event::listen(PasswordReset::class, fn (PasswordReset $event) => $this->writeSecurityEvent(
            'security.auth.password_reset',
            (string) $event->user->getAuthIdentifier(),
        ));

        Event::listen(Verified::class, fn (Verified $event) => $this->writeSecurityEvent(
            'security.auth.email_verified',
            (string) $event->user->getAuthIdentifier(),
        ));

        Event::listen(OtherDeviceLogout::class, fn (OtherDeviceLogout $event) => $this->writeSecurityEvent(
            'security.auth.other_devices_logged_out',
            (string) $event->user->getAuthIdentifier(),
        ));

        Event::listen(TwoFactorAuthenticationEnabled::class, fn (TwoFactorAuthenticationEnabled $event) => $this->writeSecurityEvent(
            'security.auth.two_factor_enabled',
            (string) $event->user->getAuthIdentifier(),
        ));

        Event::listen(TwoFactorAuthenticationConfirmed::class, fn (TwoFactorAuthenticationConfirmed $event) => $this->writeSecurityEvent(
            'security.auth.two_factor_confirmed',
            (string) $event->user->getAuthIdentifier(),
        ));

        Event::listen(TwoFactorAuthenticationDisabled::class, fn (TwoFactorAuthenticationDisabled $event) => $this->writeSecurityEvent(
            'security.auth.two_factor_disabled',
            (string) $event->user->getAuthIdentifier(),
        ));

        Event::listen(TwoFactorAuthenticationChallenged::class, fn (TwoFactorAuthenticationChallenged $event) => $this->writeSecurityEvent(
            'security.auth.two_factor_challenged',
            (string) $event->user->getAuthIdentifier(),
        ));

        Event::listen(TwoFactorAuthenticationFailed::class, fn (TwoFactorAuthenticationFailed $event) => $this->writeSecurityEvent(
            'security.auth.two_factor_failed',
            (string) $event->user->getAuthIdentifier(),
        ));

        Event::listen(ValidTwoFactorAuthenticationCodeProvided::class, fn (ValidTwoFactorAuthenticationCodeProvided $event) => $this->writeSecurityEvent(
            'security.auth.two_factor_code_accepted',
            (string) $event->user->getAuthIdentifier(),
        ));

        Event::listen(RecoveryCodeReplaced::class, fn (RecoveryCodeReplaced $event) => $this->writeSecurityEvent(
            'security.auth.recovery_code_replaced',
            (string) $event->user->getAuthIdentifier(),
        ));

        Event::listen(PasskeyRegistered::class, fn (PasskeyRegistered $event) => $this->writeSecurityEvent(
            'security.auth.passkey_registered',
            (string) $event->user->getAuthIdentifier(),
        ));

        Event::listen(PasskeyVerified::class, fn (PasskeyVerified $event) => $this->writeSecurityEvent(
            'security.auth.passkey_verified',
            (string) $event->user->getAuthIdentifier(),
        ));

        Event::listen(PasskeyDeleted::class, fn (PasskeyDeleted $event) => $this->writeSecurityEvent(
            'security.auth.passkey_deleted',
            (string) $event->user->getAuthIdentifier(),
        ));
    }

    /**
     * @param array<string, scalar|null> $metadata
     */
    private function writeSecurityEvent(
        string $event,
        ?string $userId,
        ?string $guard = null,
        array $metadata = [],
    ): void {
        $request = request();

        Log::notice($event, [
            'user_id' => $userId,
            'guard' => $guard,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent()
                ? Str::limit((string) $request->userAgent(), 240)
                : null,
            ...$metadata,
        ]);
    }
}

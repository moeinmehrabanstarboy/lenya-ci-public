<?php

namespace App\Providers;

use App\Services\DataExchange\ExportAdapterRegistry;
use App\Services\DataExchange\FinancialCategoryImportAdapter;
use App\Services\DataExchange\FinancialCategoriesExportAdapter;
use App\Services\DataExchange\FinancialAccountingPeriodsExportAdapter;
use App\Services\DataExchange\FinancialBudgetsExportAdapter;
use App\Services\DataExchange\FinancialBudgetImportAdapter;
use App\Services\DataExchange\CostCenterImportAdapter;
use App\Services\DataExchange\CostCentersExportAdapter;
use App\Services\DataExchange\FinancialPayablesExportAdapter;
use App\Services\DataExchange\FinancialAccountsExportAdapter;
use App\Services\DataExchange\FinancialReceivablesExportAdapter;
use App\Services\DataExchange\FinancialExchangeRatesExportAdapter;
use App\Services\DataExchange\FinancialChequesExportAdapter;
use App\Services\DataExchange\FinancialBankTransactionsExportAdapter;
use App\Services\DataExchange\FinancialAccountImportAdapter;
use App\Services\DataExchange\FinancialBankReconciliationRunsExportAdapter;
use App\Services\DataExchange\FixedAssetsExportAdapter;
use App\Services\DataExchange\FinancialBalanceItemsExportAdapter;
use App\Services\DataExchange\FixedAssetImportAdapter;
use App\Services\DataExchange\FinancialBalanceItemImportAdapter;
use App\Services\DataExchange\FinancialExchangeRateImportAdapter;
use App\Services\DataExchange\ImportAdapterRegistry;
use App\Services\DataExchange\InventoryExportAdapter;
use App\Services\DataExchange\LedgerExportAdapter;
use App\Services\DataExchange\LoyaltyMemberExportAdapter;
use App\Services\DataExchange\LoyaltyMemberImportAdapter;
use App\Services\DataExchange\LoyaltyPointsLedgerExportAdapter;
use App\Services\DataExchange\PartyExportAdapter;
use App\Services\DataExchange\PartyImportAdapter;
use App\Services\DataExchange\PriceListImportAdapter;
use App\Services\DataExchange\PurchaseOrderDraftImportAdapter;
use App\Services\DataExchange\SalesOrderDraftImportAdapter;
use App\Services\DataExchange\ProductExportAdapter;
use App\Services\DataExchange\PriceListsExportAdapter;
use App\Services\DataExchange\ProductImportAdapter;
use App\Services\DataExchange\PurchaseExportAdapter;
use App\Services\DataExchange\SalesExportAdapter;
use App\Services\DataExchange\WarehousesExportAdapter;
use App\Services\DataExchange\WarehouseImportAdapter;
use App\Services\Integrations\HttpSmsProvider;
use App\Services\Integrations\SmsProvider;
use App\Services\Integrations\UnconfiguredSmsProvider;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Services\PlatformMissions\MissionEvaluator;
use App\Services\Tax\Credentials\TaxCredentialKeyProvider;
use App\Services\Tax\Credentials\UnconfiguredTaxCredentialKeyProvider;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\OtherDeviceLogout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Passkeys\Events\PasskeyDeleted;
use Laravel\Passkeys\Events\PasskeyRegistered;
use Laravel\Passkeys\Events\PasskeyVerified;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TaxCredentialKeyProvider::class, function ($app): TaxCredentialKeyProvider {
            $providerClass = config('tax.self_tsp.credentials.provider_class')
                ?: UnconfiguredTaxCredentialKeyProvider::class;

            if (! is_string($providerClass)
                || ! class_exists($providerClass)
                || ! is_subclass_of($providerClass, TaxCredentialKeyProvider::class)) {
                throw new RuntimeException('The configured tax credential provider must implement TaxCredentialKeyProvider.');
            }

            return $app->make($providerClass);
        });

        $this->app->bind(SmsProvider::class, function ($app): SmsProvider {
            $driver = (string) config('services.sms.provider', 'generic_http');

            return match ($driver) {
                'generic_http' => $app->make(HttpSmsProvider::class),
                default => $app->make(UnconfiguredSmsProvider::class, ['driver' => $driver]),
            };
        });

        $this->app->singleton(
            ImportAdapterRegistry::class,
            fn ($app) => new ImportAdapterRegistry([
                $app->make(PartyImportAdapter::class),
                $app->make(FinancialCategoryImportAdapter::class),
                $app->make(FinancialAccountImportAdapter::class),
                $app->make(FixedAssetImportAdapter::class),
                $app->make(FinancialBalanceItemImportAdapter::class),
                $app->make(FinancialBudgetImportAdapter::class),
                $app->make(FinancialExchangeRateImportAdapter::class),
                $app->make(CostCenterImportAdapter::class),
                $app->make(ProductImportAdapter::class),
                $app->make(LoyaltyMemberImportAdapter::class),
                $app->make(SalesOrderDraftImportAdapter::class),
                $app->make(PurchaseOrderDraftImportAdapter::class),
                $app->make(WarehouseImportAdapter::class),
                $app->make(PriceListImportAdapter::class),
            ]),
        );

        $this->app->singleton(
            ExportAdapterRegistry::class,
            fn ($app) => new ExportAdapterRegistry([
                $app->make(FinancialAccountingPeriodsExportAdapter::class),
                $app->make(FinancialCategoriesExportAdapter::class),
                $app->make(FinancialBudgetsExportAdapter::class),
                $app->make(FinancialExchangeRatesExportAdapter::class),
                $app->make(FinancialChequesExportAdapter::class),
                $app->make(FinancialBankTransactionsExportAdapter::class),
                $app->make(FinancialBankReconciliationRunsExportAdapter::class),
                $app->make(FixedAssetsExportAdapter::class),
                $app->make(FinancialBalanceItemsExportAdapter::class),
                $app->make(CostCentersExportAdapter::class),
                $app->make(PartyExportAdapter::class),
                $app->make(ProductExportAdapter::class),
                $app->make(InventoryExportAdapter::class),
                $app->make(WarehousesExportAdapter::class),
                $app->make(PriceListsExportAdapter::class),
                $app->make(SalesExportAdapter::class),
                $app->make(PurchaseExportAdapter::class),
                $app->make(LedgerExportAdapter::class),
                $app->make(FinancialPayablesExportAdapter::class),
                $app->make(FinancialAccountsExportAdapter::class),
                $app->make(FinancialReceivablesExportAdapter::class),
                $app->make(LoyaltyMemberExportAdapter::class),
                $app->make(LoyaltyPointsLedgerExportAdapter::class),
            ]),
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGrowthRateLimiting();
        $this->configureHospitalityRateLimiting();
        $this->configureSecurityEventLogging();
        $this->configurePlatformMissionEvents();
        $this->configurePlatformIntelligenceEvents();
    }

    /**
     * Award event missions only from trusted Laravel lifecycle events.
     */
    protected function configurePlatformMissionEvents(): void
    {
        Event::listen(Registered::class, static function (Registered $event): void {
            app(MissionEvaluator::class)->evaluate($event->user, 'auth.user_registered');
        });

        Event::listen(Verified::class, static function (Verified $event): void {
            app(MissionEvaluator::class)->evaluate($event->user, 'auth.email_verified');
        });
    }

    /**
     * Record trusted registration signals without collecting personal content.
     */
    protected function configurePlatformIntelligenceEvents(): void
    {
        Event::listen(Registered::class, static function (Registered $event): void {
            app(RecordPlatformIntelligenceEvent::class)->record(
                eventName: 'user.registered',
                userId: (int) $event->user->getAuthIdentifier(),
                tenantId: null,
                workspaceId: null,
                module: 'auth',
            );
        });
    }

    /**
     * Keep Growth admin traffic and content review mutations in isolated rate-limit buckets.
     *
     * Numeric throttle middleware shares a cache key for the same authenticated user.
     * Named limiters prevent the admin group limit from consuming the per-action allowance.
     */
    protected function configureGrowthRateLimiting(): void
    {
        $userKey = static fn (Request $request): string => $request->user()
            ? 'user:'.$request->user()->getAuthIdentifier()
            : 'ip:'.$request->ip();

        RateLimiter::for('growth-admin', fn (Request $request) => Limit::perMinute(120)
            ->by('growth-admin:'.$userKey($request)));

        RateLimiter::for('growth-content-submit', fn (Request $request) => Limit::perMinute(20)
            ->by('growth-content-submit:'.$userKey($request)));

        RateLimiter::for('growth-content-review', fn (Request $request) => Limit::perMinute(30)
            ->by('growth-content-review:'.$userKey($request)));

        RateLimiter::for('growth-conversion-record', fn (Request $request) => Limit::perMinute(20)
            ->by('growth-conversion-record:'.$userKey($request)));

        RateLimiter::for('growth-conversion-reversal', fn (Request $request) => Limit::perMinute(20)
            ->by('growth-conversion-reversal:'.$userKey($request)));
    }

    /**
     * Keep each Hospitality action's quota independent. Numeric throttle middleware
     * shares one user/IP bucket across every route, which can block a legitimate
     * check-in, payment and checkout workflow even when no individual action is abusive.
     */
    protected function configureHospitalityRateLimiting(): void
    {
        $routeKey = static fn (Request $request): string => implode('|', [
            $request->user()
                ? 'user:'.$request->user()->getAuthIdentifier()
                : 'ip:'.$request->ip(),
            (string) ($request->route()?->getName() ?? $request->path()),
        ]);

        RateLimiter::for('hospitality-write', fn (Request $request) => Limit::perMinute(20)
            ->by('hospitality-write:'.$routeKey($request)));

        RateLimiter::for('hospitality-critical', fn (Request $request) => Limit::perMinute(10)
            ->by('hospitality-critical:'.$routeKey($request)));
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
     * @param  array<string, scalar|null>  $metadata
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

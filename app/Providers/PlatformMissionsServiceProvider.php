<?php

namespace App\\Providers;

use App\\Services\\PlatformMissions\\MissionEvaluator;
use Illuminate\\Auth\\Events\\Login;
use Illuminate\\Auth\\Events\\Registered;
use Illuminate\\Auth\\Events\\Verified;
use Illuminate\\Support\\Facades\\Event;
use Illuminate\\Support\\Facades\\Schedule;
use Illuminate\\Support\\ServiceProvider;

final class PlatformMissionsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(Registered::class, static function (Registered $event): void {
            app(MissionEvaluator::class)->evaluate($event->user, 'auth.user_registered');
        });

        Event::listen(Verified::class, static function (Verified $event): void {
            app(MissionEvaluator::class)->evaluate($event->user, 'auth.email_verified');
        });

        // Reconcile durable user state at sign-in so missions remain recoverable
        // if a lifecycle event was emitted before the missions schema was deployed.
        Event::listen(Login::class, static function (Login $event): void {
            app(MissionEvaluator::class)->syncUserState($event->user);
        });

        Schedule::command('platform-missions:expire-points --limit=500')
            ->dailyAt('00:10')
            ->withoutOverlapping();

        Schedule::command('platform-missions:expire-reward-grants --limit=500')
            ->everyMinute()
            ->withoutOverlapping();
    }
}

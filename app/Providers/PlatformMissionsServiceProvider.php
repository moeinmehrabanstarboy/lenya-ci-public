<?php

namespace App\Providers;

use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;

final class PlatformMissionsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Schedule::command('platform-missions:expire-points --limit=500')
            ->everyMinute()
            ->withoutOverlapping(2);

        Schedule::command('platform-missions:notify-expiring-points --limit=1000')
            ->dailyAt('08:00')
            ->timezone(config('platform_missions.timezone', 'Asia/Tehran'))
            ->withoutOverlapping(60);

        Schedule::command('platform-missions:expire-reward-grants --limit=500')
            ->everyMinute()
            ->withoutOverlapping(2);

        Schedule::command('platform-missions:purge-expired-evidence --limit=500')
            ->dailyAt('01:10')
            ->withoutOverlapping(10);
    }
}

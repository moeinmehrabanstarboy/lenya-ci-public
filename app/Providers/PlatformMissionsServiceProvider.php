<?php

namespace App\\Providers;

use Illuminate\\Support\\Facades\\Schedule;
use Illuminate\\Support\\ServiceProvider;

final class PlatformMissionsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Schedule::command('platform-missions:expire-points --limit=500')
            ->dailyAt('00:10')
            ->withoutOverlapping();

        Schedule::command('platform-missions:expire-reward-grants --limit=500')
            ->everyMinute()
            ->withoutOverlapping();
    }
}

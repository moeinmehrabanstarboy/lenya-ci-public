<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('subscriptions:expire')
    ->hourly()
    ->withoutOverlapping(90);

Schedule::command('payments:vandar-reconcile')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

Schedule::command('cheques:deliver-reminders')
    ->everyThirtyMinutes()
    ->withoutOverlapping(10);

Schedule::command('payroll:finalize-contract-terminations')
    ->dailyAt('01:15')
    ->withoutOverlapping(120);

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

Schedule::command('loyalty:expire-points')
    ->dailyAt('02:15')
    ->withoutOverlapping(120);

Schedule::command('financial:send-due-reminders')
    ->hourlyAt(15)
    ->withoutOverlapping(55);

Schedule::command('data-exchange:recover-stuck-exports')
    ->everyFifteenMinutes()
    ->withoutOverlapping(20);

Schedule::command('data-exchange:prune-expired-exports')
    ->dailyAt('03:30')
    ->withoutOverlapping(60);

Schedule::command('integrations:recover-stuck-deliveries')
    ->everyFifteenMinutes()
    ->withoutOverlapping(20);

Schedule::command('sms:prune-delivery-reports')
    ->dailyAt('04:15')
    ->withoutOverlapping(60);

Schedule::command('api:prune-expired-idempotency-keys')
    ->dailyAt('04:45')
    ->withoutOverlapping(60);

Schedule::command('data-exchange:prune-expired-imports --days=90')
    ->dailyAt('05:15')
    ->withoutOverlapping(120);


Schedule::command('ai:knowledge-prune-expired')
    ->dailyAt('05:45')
    ->withoutOverlapping(120);

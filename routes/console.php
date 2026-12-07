<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('tax-invoices:recover-dispatch-leases', function (): void {
    $recovered = 0;

    DB::table('tax_invoice_outbox')
        ->whereNotNull('dispatch_lease_token')
        ->whereNotNull('dispatch_locked_until')
        ->where('dispatch_locked_until', '<=', now())
        ->orderBy('id')
        ->chunkById(100, function ($rows) use (&$recovered): void {
            foreach ($rows as $candidate) {
                DB::transaction(function () use ($candidate, &$recovered): void {
                    $submission = DB::table('tax_invoice_outbox')
                        ->where('tenant_id', $candidate->tenant_id)
                        ->where('workspace_id', $candidate->workspace_id)
                        ->where('id', $candidate->id)
                        ->lockForUpdate()
                        ->first();

                    if (! $submission || $submission->dispatch_lease_token === null
                        || $submission->dispatch_locked_until === null
                        || now()->lt($submission->dispatch_locked_until)
                        || ! in_array((string) $submission->status, ['awaiting_provider', 'retry_scheduled'], true)) {
                        return;
                    }

                    $attempt = DB::table('tax_invoice_submission_attempts')
                        ->where('tenant_id', $submission->tenant_id)
                        ->where('workspace_id', $submission->workspace_id)
                        ->where('submission_id', $submission->id)
                        ->where('lease_token', $submission->dispatch_lease_token)
                        ->lockForUpdate()
                        ->first();

                    if (! $attempt || ! in_array((string) $attempt->status, ['claimed', 'dispatching'], true)) {
                        return;
                    }

                    $uncertain = $attempt->status === 'dispatching';
                    $dead = ! $uncertain && (int) $attempt->attempt_number >= (int) $submission->max_attempts;
                    $target = $uncertain
                        ? 'reconciliation_required'
                        : ($dead ? 'dead_letter' : 'retry_scheduled');
                    $delay = min(21600, 30 * (2 ** min(10, (int) $attempt->attempt_number - 1)));
                    $retryAt = $target === 'retry_scheduled' ? now()->addSeconds($delay) : null;

                    DB::table('tax_invoice_submission_attempts')
                        ->where('id', $attempt->id)
                        ->update([
                            'status' => $uncertain ? 'reconciliation_required' : 'lease_expired',
                            'error_code' => $uncertain ? 'dispatch_outcome_unknown' : 'lease_expired',
                            'error_message' => $uncertain
                                ? 'The worker lease expired after dispatch began; automatic resend is blocked.'
                                : 'Worker lease expired before dispatch began.',
                            'completed_at' => now(),
                            'next_retry_at' => $retryAt,
                            'updated_at' => now(),
                        ]);

                    DB::table('tax_invoice_outbox')
                        ->where('tenant_id', $submission->tenant_id)
                        ->where('workspace_id', $submission->workspace_id)
                        ->where('id', $submission->id)
                        ->update([
                            'status' => $target,
                            'next_attempt_at' => $retryAt,
                            'dead_lettered_at' => $dead ? now() : null,
                            'dispatch_lease_token' => null,
                            'dispatch_locked_until' => null,
                            'last_error_code' => $uncertain ? 'dispatch_outcome_unknown' : 'lease_expired',
                            'last_error_message' => $uncertain
                                ? 'ارسال آغاز شده اما نتیجه آن نامشخص است؛ ارسال مجدد خودکار مسدود شد.'
                                : 'قفل پیش از شروع ارسال منقضی شد؛ تلاش مجدد با تأخیر افزایشی زمان‌بندی شد.',
                            'updated_at' => now(),
                        ]);

                    DB::table('tax_invoice_outbox_events')->insert([
                        'tenant_id' => $submission->tenant_id,
                        'workspace_id' => $submission->workspace_id,
                        'submission_id' => $submission->id,
                        'event_key' => $uncertain
                            ? 'dispatch_reconciliation_required'
                            : ($dead ? 'dispatch_dead_lettered' : 'dispatch_retry_scheduled'),
                        'from_status' => (string) $submission->status,
                        'to_status' => $target,
                        'response_code' => $uncertain ? 'dispatch_outcome_unknown' : 'lease_expired',
                        'response_summary' => $uncertain
                            ? 'نتیجه ارسال نامشخص است؛ برای جلوگیری از صورتحساب تکراری، تلاش خودکار متوقف شد.'
                            : ($dead
                                ? 'قفل منقضی شد و حداکثر تلاش‌ها به پایان رسیده است.'
                                : 'قفل پیش از ارسال منقضی شد؛ تلاش مجدد با تأخیر افزایشی زمان‌بندی شد.'),
                        'actor_user_id' => null,
                        'occurred_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $recovered++;
                }, 3);
            }
        });

    $this->info("Recovered {$recovered} expired tax dispatch leases.");
})->purpose('Recover expired tax invoice dispatch leases without sending invoices');

Schedule::command('tax-invoices:recover-dispatch-leases')
    ->everyMinute()
    ->withoutOverlapping(2);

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

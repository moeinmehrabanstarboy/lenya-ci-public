<?php

use App\Jobs\Tax\DispatchTaxInvoiceSubmission;
use App\Jobs\Tax\ReconcileTaxInvoiceSubmission;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Financial\PersonalFinanceRecurringService;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Throwable;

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

Artisan::command('tax-invoices:dispatch-ready {--limit=50}', function (): void {
    if (! (bool) config('tax.self_tsp.enabled', false)
        || ! (bool) config('tax.self_tsp.protocol_approved', false)
        || ! filled(config('tax.self_tsp.username'))) {
        $this->comment('Self-TSP dispatch is disabled or not fully configured; no jobs were queued.');

        return;
    }

    $limit = max(1, min(250, (int) $this->option('limit')));
    $rows = DB::table('tax_invoice_outbox as outbox')
        ->join('tax_invoice_profiles as profiles', function ($join): void {
            $join->on('profiles.id', '=', 'outbox.tax_profile_id')
                ->on('profiles.tenant_id', '=', 'outbox.tenant_id')
                ->on('profiles.workspace_id', '=', 'outbox.workspace_id');
        })
        ->join('tax_invoice_outbox_fiscal_assignments as assignments', function ($join): void {
            $join->on('assignments.tenant_id', '=', 'outbox.tenant_id')
                ->on('assignments.workspace_id', '=', 'outbox.workspace_id')
                ->on('assignments.submission_id', '=', 'outbox.id');
        })
        ->join('tax_fiscal_memories as memories', function ($join): void {
            $join->on('memories.id', '=', 'assignments.tax_fiscal_memory_id')
                ->on('memories.tenant_id', '=', 'assignments.tenant_id')
                ->on('memories.workspace_id', '=', 'assignments.workspace_id');
        })
        ->join('tax_credentials as credentials', function ($join): void {
            $join->on('credentials.id', '=', 'assignments.tax_credential_id')
                ->on('credentials.tenant_id', '=', 'assignments.tenant_id')
                ->on('credentials.workspace_id', '=', 'assignments.workspace_id')
                ->on('credentials.tax_fiscal_memory_id', '=', 'assignments.tax_fiscal_memory_id');
        })
        ->whereIn('outbox.status', ['awaiting_provider', 'retry_scheduled'])
        ->where('outbox.provider_key', 'unconfigured')
        ->where('profiles.status', 'ready_for_sandbox')
        ->where('profiles.environment', config('tax.self_tsp.environment', 'sandbox'))
        ->where('profiles.provider_key', 'unconfigured')
        ->whereNotNull('profiles.taxpayer_identifier')
        ->whereNotNull('outbox.provider_schema_verified_at')
        ->whereNull('outbox.dispatch_lease_token')
        ->where(function ($query): void {
            $query->whereNull('outbox.next_attempt_at')
                ->orWhere('outbox.next_attempt_at', '<=', now());
        })
        ->where('memories.status', 'verified')
        ->where('memories.environment', config('tax.self_tsp.environment', 'sandbox'))
        ->where('credentials.status', 'active')
        ->where('credentials.certificate_valid_from', '<=', now())
        ->where('credentials.certificate_valid_until', '>', now())
        ->orderBy('outbox.id')
        ->limit($limit)
        ->get(['outbox.tenant_id', 'outbox.workspace_id', 'outbox.id']);

    foreach ($rows as $row) {
        DispatchTaxInvoiceSubmission::dispatch(
            (int) $row->tenant_id,
            (int) $row->workspace_id,
            (int) $row->id,
        )->onQueue('tax-moadian');
    }

    $this->info('Queued '.count($rows).' tax invoice dispatch job(s).');
})->purpose('Queue eligible, assigned tax invoices for controlled Self-TSP dispatch');

Schedule::command('tax-invoices:dispatch-ready --limit=50')
    ->everyMinute()
    ->withoutOverlapping(2);

Artisan::command('tax-invoices:inquire-pending {--limit=50}', function (): void {
    if (! (bool) config('tax.self_tsp.enabled', false)
        || ! (bool) config('tax.self_tsp.protocol_approved', false)
        || ! filled(config('tax.self_tsp.username'))) {
        $this->comment('Self-TSP inquiry is disabled or not fully configured; no jobs were queued.');

        return;
    }

    $limit = max(1, min(250, (int) $this->option('limit')));
    $rows = DB::table('tax_invoice_outbox as outbox')
        ->join('tax_invoice_submission_attempts as attempts', function ($join): void {
            $join->on('attempts.tenant_id', '=', 'outbox.tenant_id')
                ->on('attempts.workspace_id', '=', 'outbox.workspace_id')
                ->on('attempts.submission_id', '=', 'outbox.id');
        })
        ->join('tax_invoice_outbox_fiscal_assignments as assignments', function ($join): void {
            $join->on('assignments.tenant_id', '=', 'outbox.tenant_id')
                ->on('assignments.workspace_id', '=', 'outbox.workspace_id')
                ->on('assignments.submission_id', '=', 'outbox.id');
        })
        ->join('tax_fiscal_memories as memories', function ($join): void {
            $join->on('memories.id', '=', 'assignments.tax_fiscal_memory_id')
                ->on('memories.tenant_id', '=', 'assignments.tenant_id')
                ->on('memories.workspace_id', '=', 'assignments.workspace_id');
        })
        ->join('tax_credentials as credentials', function ($join): void {
            $join->on('credentials.id', '=', 'assignments.tax_credential_id')
                ->on('credentials.tenant_id', '=', 'assignments.tenant_id')
                ->on('credentials.workspace_id', '=', 'assignments.workspace_id')
                ->on('credentials.tax_fiscal_memory_id', '=', 'assignments.tax_fiscal_memory_id');
        })
        ->whereIn('outbox.status', ['reconciliation_required', 'queued', 'submitted'])
        ->whereIn('attempts.status', ['reconciliation_required', 'succeeded'])
        ->whereNotNull('attempts.request_trace_id')
        ->whereNotNull('attempts.dispatched_at')
        ->where(function ($query): void {
            $query->whereNull('attempts.next_inquiry_at')
                ->orWhere('attempts.next_inquiry_at', '<=', now());
        })
        ->where('memories.status', 'verified')
        ->where('memories.environment', config('tax.self_tsp.environment', 'sandbox'))
        ->where('credentials.status', 'active')
        ->where('credentials.certificate_valid_from', '<=', now())
        ->where('credentials.certificate_valid_until', '>', now())
        ->orderBy('attempts.updated_at')
        ->limit($limit)
        ->get([
            'outbox.tenant_id',
            'outbox.workspace_id',
            'outbox.id as submission_id',
            'attempts.attempt_uuid',
        ]);

    foreach ($rows as $row) {
        ReconcileTaxInvoiceSubmission::dispatch(
            (int) $row->tenant_id,
            (int) $row->workspace_id,
            (int) $row->submission_id,
            (string) $row->attempt_uuid,
        )->onQueue('tax-moadian');
    }

    $this->info('Queued '.count($rows).' provider inquiry job(s).');
})->purpose('Queue rate-limited provider inquiries for submitted tax invoices');

Schedule::command('tax-invoices:inquire-pending --limit=50')
    ->everyFiveMinutes()
    ->withoutOverlapping(4);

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
    ->withoutOverlapping(40);

Schedule::command('payroll:finalize-contract-terminations')
    ->dailyAt('01:15')
    ->withoutOverlapping(120);

Schedule::command('loyalty:expire-points')
    ->dailyAt('02:15')
    ->withoutOverlapping(120);

Schedule::command('financial:send-due-reminders')
    ->everyFifteenMinutes()
    ->withoutOverlapping(14);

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

Artisan::command('personal-finance:process-recurring {--limit=100}', function (): int {
    if (! (bool) config('personal-finance.automatic_posting_enabled', false)) {
        $this->comment('Automatic personal recurring posting is disabled; no ledger entries were created.');

        return 0;
    }

    $limit = max(1, min(1000, (int) $this->option('limit')));
    $currentTenant = app(CurrentTenant::class);
    $recurring = app(PersonalFinanceRecurringService::class);
    $processed = 0;
    $posted = 0;
    $retrying = 0;
    $needsReview = 0;

    DB::table('personal_finance_recurring_rules')
        ->where('automatic_posting_enabled', true)
        ->where('status', 'active')
        ->orderBy('id')
        ->chunkById(100, function ($rules) use (
            $limit,
            $currentTenant,
            $recurring,
            &$processed,
            &$posted,
            &$retrying,
            &$needsReview,
        ): bool {
            foreach ($rules as $candidate) {
                if ($processed >= $limit) {
                    return false;
                }

                // Select candidates by their local due date only. Parsing a local wall
                // clock here would silently normalize DST gaps and choose one side of
                // repeated hours before the exact-time resolver can fail closed.
                $localToday = CarbonImmutable::now((string) $candidate->timezone)->toDateString();
                if ((string) $candidate->next_due_date > $localToday) {
                    continue;
                }

                $tenant = Tenant::query()->find((int) $candidate->tenant_id);
                $actor = User::query()->find((int) $candidate->automatic_posting_consented_by);
                if (! $tenant || ! $actor) {
                    Log::warning('Personal recurring posting skipped because its consenting owner is unavailable.', [
                        'tenant_id' => (int) $candidate->tenant_id,
                        'workspace_id' => (int) $candidate->workspace_id,
                        'rule_id' => (int) $candidate->id,
                    ]);

                    continue;
                }

                $currentTenant->set($tenant);
                try {
                    $result = $recurring->processDueAutomaticOccurrence($actor, (int) $candidate->id);
                    $processed++;
                    if ($result['status'] === 'posted') {
                        $posted++;
                    } elseif (in_array($result['status'], ['retry_scheduled', 'needs_review'], true)) {
                        $retrying++;
                        if ($result['status'] === 'needs_review') {
                            $needsReview++;
                        }
                    }
                } catch (Throwable $exception) {
                    Log::warning('Personal recurring posting worker failed; stable idempotency protects retries.', [
                        'tenant_id' => (int) $candidate->tenant_id,
                        'workspace_id' => (int) $candidate->workspace_id,
                        'rule_id' => (int) $candidate->id,
                        'exception' => get_class($exception),
                    ]);
                } finally {
                    $currentTenant->set(null);
                }
            }

            return true;
        });

    $this->info("Processed {$processed}; posted {$posted}; retry/review {$retrying}; needs review {$needsReview}.");

    return 0;
})->purpose('Post explicitly consented personal recurring transactions to the ledger');

Schedule::command('personal-finance:process-recurring --limit=100')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->when(fn (): bool => (bool) config('personal-finance.automatic_posting_enabled', false));

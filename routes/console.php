<?php

use App\Jobs\Tax\DispatchTaxInvoiceSubmission;
use App\Jobs\Tax\ReconcileTaxInvoiceSubmission;
use App\Jobs\ProcessCommerceChannelOperation;
use App\Models\User;
use App\Notifications\HospitalityCheckoutDueNotification;
use App\Support\Operations\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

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

                    if ($submission === null || $submission->dispatch_lease_token === null
                        || $submission->dispatch_locked_until === null
                        || now()->lt($submission->dispatch_locked_until)
                        || in_array((string) $submission->status, ['awaiting_provider', 'retry_scheduled'], true) === false) {
                        return;
                    }

                    $attempt = DB::table('tax_invoice_submission_attempts')
                        ->where('tenant_id', $submission->tenant_id)
                        ->where('workspace_id', $submission->workspace_id)
                        ->where('submission_id', $submission->id)
                        ->where('lease_token', $submission->dispatch_lease_token)
                        ->lockForUpdate()
                        ->first();

                    if ($attempt === null || in_array((string) $attempt->status, ['claimed', 'dispatching'], true) === false) {
                        return;
                    }

                    $uncertain = $attempt->status === 'dispatching';
                    $dead = $uncertain === false && (int) $attempt->attempt_number >= (int) $submission->max_attempts;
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
    if ((bool) config('tax.self_tsp.enabled', false) === false
        || (bool) config('tax.self_tsp.protocol_approved', false) === false
        || filled(config('tax.self_tsp.username')) === false) {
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
    if ((bool) config('tax.self_tsp.enabled', false) === false
        || (bool) config('tax.self_tsp.protocol_approved', false) === false
        || filled(config('tax.self_tsp.username')) === false) {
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

Artisan::command('hospitality:advance-stay-statuses {--limit=250}', function (): void {
    $limit = max(1, min(1000, (int) $this->option('limit')));
    $expiredReservations = 0;
    $unacceptedReservations = DB::table('hospitality_reservations as reservations')
        ->join('branches as branches', function ($join): void {
            $join->on('branches.id', '=', 'reservations.branch_id')
                ->on('branches.tenant_id', '=', 'reservations.tenant_id')
                ->on('branches.workspace_id', '=', 'reservations.workspace_id');
        })
        ->join('organizations as organizations', function ($join): void {
            $join->on('organizations.id', '=', 'branches.organization_id')
                ->on('organizations.tenant_id', '=', 'reservations.tenant_id')
                ->on('organizations.workspace_id', '=', 'reservations.workspace_id');
        })
        ->where('reservations.status', 'confirmed')
        ->whereDate('reservations.departure_date', '<=', CarbonImmutable::now('UTC')->addDay()->toDateString())
        ->whereNotExists(function ($query): void {
            $query->selectRaw('1')
                ->from('hospitality_stays as stays')
                ->whereColumn('stays.reservation_id', 'reservations.id')
                ->whereColumn('stays.tenant_id', 'reservations.tenant_id')
                ->whereColumn('stays.workspace_id', 'reservations.workspace_id')
                ->whereColumn('stays.branch_id', 'reservations.branch_id');
        })
        ->orderBy('reservations.departure_date')
        ->orderBy('reservations.id')
        ->limit($limit)
        ->get([
            'reservations.id as reservation_id',
            'reservations.tenant_id',
            'reservations.workspace_id',
            'reservations.branch_id',
            'organizations.timezone',
        ]);

    foreach ($unacceptedReservations as $candidate) {
        $expired = DB::transaction(function () use ($candidate): bool {
            $reservation = DB::table('hospitality_reservations')
                ->where('tenant_id', $candidate->tenant_id)
                ->where('workspace_id', $candidate->workspace_id)
                ->where('branch_id', $candidate->branch_id)
                ->where('id', $candidate->reservation_id)
                ->lockForUpdate()
                ->first();

            if ($reservation === null || $reservation->status !== 'confirmed') {
                return false;
            }

            // Check again under the reservation lock; a successful check-in wins the race.
            if (DB::table('hospitality_stays')
                ->where('tenant_id', $candidate->tenant_id)
                ->where('workspace_id', $candidate->workspace_id)
                ->where('branch_id', $candidate->branch_id)
                ->where('reservation_id', $reservation->id)
                ->exists()) {
                return false;
            }

            $timezone = filled($candidate->timezone) ? (string) $candidate->timezone : 'UTC';
            $localNow = CarbonImmutable::now($timezone);
            $departureTime = ($reservation->departure_time ?? null) ?: '00:00:00';
            $departureAt = CarbonImmutable::parse(
                (string) $reservation->departure_date.' '.$departureTime,
                $timezone,
            );

            if ($localNow->lessThan($departureAt)) {
                return false;
            }

            $occurredAt = now();
            $idempotencyKey = hash(
                'sha256',
                'hospitality.reservation.expired:'.$candidate->tenant_id.':'.$candidate->workspace_id.':'.$candidate->branch_id.':'.$reservation->id.':'.$reservation->departure_date.':'.$departureTime,
            );
            // The collected deposit is fully refundable when the guest was never checked in.
            // Only make it refundable when its original receipt exists in the ledger.
            $refundableAmount = $reservation->deposit_ledger_entry_id !== null
                ? (string) $reservation->deposit_amount
                : '0.0000';

            $payloadHash = hash('sha256', json_encode([
                'reservation_id' => (int) $reservation->id,
                'departure_date' => (string) $reservation->departure_date,
                'departure_time' => $departureTime,
                'from_status' => 'confirmed',
                'to_status' => 'expired',
                'deposit_refundable_amount' => $refundableAmount,
            ], JSON_THROW_ON_ERROR));

            DB::table('hospitality_reservations')
                ->where('tenant_id', $candidate->tenant_id)
                ->where('workspace_id', $candidate->workspace_id)
                ->where('branch_id', $candidate->branch_id)
                ->where('id', $reservation->id)
                ->where('status', 'confirmed')
                ->update([
                    'status' => 'expired',
                    'deposit_refundable_amount' => $refundableAmount,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => $occurredAt,
                ]);

            DB::table('hospitality_reservation_events')->insert([
                'tenant_id' => $candidate->tenant_id,
                'workspace_id' => $candidate->workspace_id,
                'branch_id' => $candidate->branch_id,
                'reservation_id' => $reservation->id,
                'from_status' => 'confirmed',
                'to_status' => 'expired',
                'reason' => 'بازه رزرو پایان یافت و پذیرش مهمان تا زمان خروج برنامه‌ریزی‌شده ثبت نشد.',
                'actor_user_id' => null,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'occurred_at' => $occurredAt,
                'created_at' => $occurredAt,
                'updated_at' => $occurredAt,
            ]);

            return true;
        }, 3);

        if ($expired) {
            $expiredReservations++;
        }
    }

    $candidates = DB::table('hospitality_stays as stays')
        ->join('hospitality_reservations as reservations', function ($join): void {
            $join->on('reservations.id', '=', 'stays.reservation_id')
                ->on('reservations.tenant_id', '=', 'stays.tenant_id')
                ->on('reservations.workspace_id', '=', 'stays.workspace_id')
                ->on('reservations.branch_id', '=', 'stays.branch_id');
        })
        ->join('branches as branches', function ($join): void {
            $join->on('branches.id', '=', 'stays.branch_id')
                ->on('branches.tenant_id', '=', 'stays.tenant_id')
                ->on('branches.workspace_id', '=', 'stays.workspace_id');
        })
        ->join('organizations as organizations', function ($join): void {
            $join->on('organizations.id', '=', 'branches.organization_id')
                ->on('organizations.tenant_id', '=', 'stays.tenant_id')
                ->on('organizations.workspace_id', '=', 'stays.workspace_id');
        })
        ->whereIn('stays.status', ['active', 'checkout_due', 'awaiting_settlement'])
        // Include tomorrow UTC because a workspace can be up to 14 hours ahead of UTC.
        ->whereDate('reservations.departure_date', '<=', CarbonImmutable::now('UTC')->addDay()->toDateString())
        ->orderBy('reservations.departure_date')
        ->orderBy('stays.id')
        ->limit($limit)
        ->get([
            'stays.id as stay_id',
            'stays.tenant_id',
            'stays.workspace_id',
            'stays.branch_id',
            'reservations.id as reservation_id',
            'organizations.timezone',
        ]);

    $updated = 0;

    foreach ($candidates as $candidate) {
        $changed = DB::transaction(function () use ($candidate): bool {
            $reservation = DB::table('hospitality_reservations')
                ->where('tenant_id', $candidate->tenant_id)
                ->where('workspace_id', $candidate->workspace_id)
                ->where('branch_id', $candidate->branch_id)
                ->where('id', $candidate->reservation_id)
                ->lockForUpdate()
                ->first();

            if ($reservation === null || $reservation->status !== 'checked_in') {
                return false;
            }

            $stay = DB::table('hospitality_stays')
                ->where('tenant_id', $candidate->tenant_id)
                ->where('workspace_id', $candidate->workspace_id)
                ->where('branch_id', $candidate->branch_id)
                ->where('id', $candidate->stay_id)
                ->lockForUpdate()
                ->first();

            if ($stay === null || in_array($stay->status, ['active', 'checkout_due', 'awaiting_settlement'], true) === false) {
                return false;
            }

            // Keep the reservation -> stay -> room -> folio lock sequence used by all lifecycle writes.
            $room = DB::table('hospitality_rooms')
                ->where('tenant_id', $candidate->tenant_id)
                ->where('workspace_id', $candidate->workspace_id)
                ->where('branch_id', $candidate->branch_id)
                ->where('id', $stay->room_id)
                ->lockForUpdate()
                ->first();

            if ($room === null) {
                return false;
            }

            $folio = DB::table('hospitality_folios')
                ->where('tenant_id', $candidate->tenant_id)
                ->where('workspace_id', $candidate->workspace_id)
                ->where('branch_id', $candidate->branch_id)
                ->where('stay_id', $stay->id)
                ->lockForUpdate()
                ->first();

            if ($folio === null) {
                return false;
            }

            $timezone = filled($candidate->timezone) ? (string) $candidate->timezone : 'UTC';
            $localNow = CarbonImmutable::now($timezone);
            $departureAt = CarbonImmutable::parse(
                (string) $reservation->departure_date.' '.(($reservation->departure_time ?? null) ?: '00:00:00'),
                $timezone,
            );

            if ($localNow->lessThan($departureAt)) {
                return false;
            }

            $paidAmount = (string) $folio->paid_amount;
            if ($folio->recognized_at === null) {
                $depositApplied = Decimal::compare((string) $reservation->deposit_amount, (string) $folio->total_amount) > 0
                    ? (string) $folio->total_amount
                    : (string) $reservation->deposit_amount;
                $paidAmount = Decimal::add($paidAmount, $depositApplied);
            }

            $remaining = Decimal::subtract((string) $folio->total_amount, $paidAmount);
            $targetStatus = Decimal::compare($remaining, '0') <= 0
                ? 'checkout_due'
                : 'awaiting_settlement';

            if ($stay->status === $targetStatus) {
                return false;
            }

            $occurredAt = now();
            $departureTime = ($reservation->departure_time ?? null) ?: '00:00:00';
            $idempotencyKey = hash(
                'sha256',
                'hospitality.stay.departure-due:'.$candidate->tenant_id.':'.$candidate->workspace_id.':'.$stay->id.':'.$reservation->departure_date.':'.$departureTime.':'.$targetStatus,
            );
            $payloadHash = hash('sha256', json_encode([
                'stay_id' => (int) $stay->id,
                'reservation_id' => (int) $reservation->id,
                'departure_date' => (string) $reservation->departure_date,
                'departure_time' => $departureTime,
                'from_status' => (string) $stay->status,
                'to_status' => $targetStatus,
                'remaining_amount' => $remaining,
                'currency' => (string) $folio->currency,
            ], JSON_THROW_ON_ERROR));

            DB::table('hospitality_stays')
                ->where('tenant_id', $candidate->tenant_id)
                ->where('workspace_id', $candidate->workspace_id)
                ->where('branch_id', $candidate->branch_id)
                ->where('id', $stay->id)
                ->update([
                    'status' => $targetStatus,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => $occurredAt,
                ]);

            DB::table('hospitality_stay_events')->insert([
                'tenant_id' => $candidate->tenant_id,
                'workspace_id' => $candidate->workspace_id,
                'branch_id' => $candidate->branch_id,
                'stay_id' => $stay->id,
                'event_key' => 'departure_due',
                'from_status' => (string) $stay->status,
                'to_status' => $targetStatus,
                'reason' => $targetStatus === 'awaiting_settlement'
                    ? 'زمان برنامه‌ریزی‌شده خروج فرارسیده و مانده فاکتور هنوز تسویه نشده است.'
                    : 'زمان برنامه‌ریزی‌شده خروج فرارسیده؛ ثبت خروج واقعی همچنان نیازمند اقدام مسئول پذیرش است.',
                'actor_user_id' => null,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'occurred_at' => $occurredAt,
                'created_at' => $occurredAt,
                'updated_at' => $occurredAt,
            ]);

            // Notify active branch reception/operations staff and workspace administrators.
            // These notifications are committed with the one-time status transition.
            $branchStaffIds = DB::table('branch_memberships as memberships')
                ->join('workspace_user as workspace_memberships', function ($join): void {
                    $join->on('workspace_memberships.user_id', '=', 'memberships.user_id')
                        ->on('workspace_memberships.tenant_id', '=', 'memberships.tenant_id')
                        ->on('workspace_memberships.workspace_id', '=', 'memberships.workspace_id');
                })
                ->where('memberships.tenant_id', $candidate->tenant_id)
                ->where('memberships.workspace_id', $candidate->workspace_id)
                ->where('memberships.branch_id', $candidate->branch_id)
                ->where('memberships.status', 'active')
                ->whereIn('memberships.role', ['organization_manager', 'branch_manager', 'supervisor', 'employee'])
                ->where('workspace_memberships.status', 'active')
                ->pluck('memberships.user_id');

            $workspaceManagerIds = DB::table('workspace_user')
                ->where('tenant_id', $candidate->tenant_id)
                ->where('workspace_id', $candidate->workspace_id)
                ->where('status', 'active')
                ->whereIn('role', ['owner', 'admin', 'manager'])
                ->pluck('user_id');

            $recipientIds = $branchStaffIds->merge($workspaceManagerIds)->unique()->values();
            $recipients = User::query()->whereIn('id', $recipientIds)->get();

            if ($recipients->isNotEmpty()) {
                Notification::send($recipients, new HospitalityCheckoutDueNotification(
                    (int) $candidate->workspace_id,
                    (int) $candidate->branch_id,
                    (int) $stay->id,
                    (int) $reservation->id,
                    (string) $stay->guest_name,
                    (string) $room->room_number,
                    $departureAt->toIso8601String(),
                    $targetStatus,
                ));
            }

            return true;
        }, 3);

        if ($changed) {
            $updated++;
        }
    }

    $this->info("Expired {$expiredReservations} unaccepted reservation(s) and advanced {$updated} due stay(s); no guest checkout was completed automatically.");
})->purpose('Advance due hospitality stays to checkout or settlement states without registering actual departure');

Schedule::command('hospitality:advance-stay-statuses --limit=250')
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

Artisan::command('commerce-channels:recover-operations {--limit=100}', function (): void {
    if (! Schema::hasTable('commerce_channel_operations')) {
        $this->comment('Commerce channel operation storage is not installed.');

        return;
    }

    $limit = max(1, min(250, (int) $this->option('limit')));
    $staleBefore = now()->subMinutes(15);
    $now = now();

    $ids = DB::table('commerce_channel_operations')
        ->where(function ($query) use ($staleBefore, $now): void {
            $query->where(function ($queued) use ($now): void {
                $queued->where('status', 'queued')
                    ->where(function ($due) use ($now): void {
                        $due->whereNull('available_at')->orWhere('available_at', '<=', $now);
                    });
            })->orWhere(function ($retrying) use ($now): void {
                $retrying->where('status', 'retrying')
                    ->where(function ($due) use ($now): void {
                        $due->whereNull('available_at')->orWhere('available_at', '<=', $now);
                    });
            })->orWhere(function ($processing) use ($staleBefore): void {
                $processing->where('status', 'processing')
                    ->where(function ($stale) use ($staleBefore): void {
                        $stale->whereNull('processing_at')->orWhere('processing_at', '<=', $staleBefore);
                    });
            });
        })
        ->orderBy('id')
        ->limit($limit)
        ->pluck('id');

    $dispatched = 0;
    foreach ($ids as $id) {
        $ready = DB::transaction(function () use ($id, $staleBefore): bool {
            $operation = DB::table('commerce_channel_operations')
                ->where('id', $id)
                ->lockForUpdate()
                ->first(['status', 'available_at', 'processing_at']);

            if ($operation === null) {
                return false;
            }

            $now = now();
            if (in_array($operation->status, ['queued', 'retrying'], true)) {
                return $operation->available_at === null
                    || CarbonImmutable::parse($operation->available_at)->lessThanOrEqualTo($now);
            }

            return $operation->status === 'processing'
                && ($operation->processing_at === null
                    || CarbonImmutable::parse($operation->processing_at)->lessThanOrEqualTo($staleBefore));
        }, 3);

        if ($ready) {
            ProcessCommerceChannelOperation::dispatch((int) $id);
            $dispatched++;
        }
    }

    $this->info("Queued {$dispatched} commerce channel operation recovery job(s).");
})->purpose('Recover due commerce channel operations and stale processing leases');

Schedule::command('commerce-channels:recover-operations --limit=100')
    ->everyFiveMinutes()
    ->withoutOverlapping(4);

Schedule::command('reservation-channels:recover-operations --limit=100')
    ->everyFiveMinutes()
    ->withoutOverlapping(4);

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

Schedule::command('growth:send-follow-up-reminders --limit=250')
    ->everyFiveMinutes()
    ->withoutOverlapping(4);

Schedule::command('growth:media-prune --limit=100')
    ->dailyAt('03:20')
    ->withoutOverlapping(60);

Artisan::command('articles:publish-scheduled', function (): void {
    if (Schema::hasTable('platform_articles') === false) {
        $this->info('Platform article storage is not installed.');

        return;
    }

    $published = DB::table('platform_articles')
        ->where('status', 'scheduled')
        ->whereNotNull('scheduled_at')
        ->where('scheduled_at', '<=', now())
        ->update([
            'status' => 'published',
            'published_at' => DB::raw('scheduled_at'),
            'scheduled_at' => null,
            'updated_at' => now(),
        ]);

    $this->info("Published {$published} scheduled article(s).");
})->purpose('Publish platform articles whose scheduled publication time has arrived');

Schedule::command('articles:publish-scheduled')
    ->everyMinute()
    ->withoutOverlapping(2);

Schedule::command('ai:knowledge-recover-stale --limit=100')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

Schedule::command('intelligence:prune-events')
    ->dailyAt('03:20')
    ->withoutOverlapping();

Schedule::command('growth:tracking-prune-events')
    ->dailyAt('03:25')
    ->withoutOverlapping(60);


Schedule::command('platform-missions:activate-scheduled-reward-grants --limit=200')
    ->everyMinute()
    ->withoutOverlapping(2);

Schedule::command('platform-missions:expire-reward-grants --limit=500')
    ->hourly()
    ->withoutOverlapping(10);

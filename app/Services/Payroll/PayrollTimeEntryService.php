<?php

namespace App\Services\Payroll;

use App\Models\PayrollEmployee;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PayrollTimeEntryService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PayrollAuthorization $authorization,
    ) {}

    public function pageData(Workspace $workspace, User $actor): array
    {
        $tenant = $this->currentTenant->require();
        $branchScope = $this->authorization->branchScope($workspace, $actor, 'payroll.view');
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['timezone']);
        abort_unless($organization, 404);

        $timezone = filled($organization->timezone)
            ? (string) $organization->timezone
            : (string) config('app.timezone', 'UTC');
        $today = now($timezone)->toDateString();
        $canManage = false;

        try {
            $manageBranchScope = $this->authorization->branchScope($workspace, $actor, 'payroll.manage');
            $canManage = $manageBranchScope === null || $manageBranchScope !== [];
        } catch (AuthorizationException) {
            // Read-only payroll members can inspect approved time entries.
        }

        $entries = DB::table('payroll_time_entries as entries')
            ->join('payroll_employees as employees', function ($join): void {
                $join->on('employees.id', '=', 'entries.employee_id')
                    ->on('employees.tenant_id', '=', 'entries.tenant_id')
                    ->on('employees.workspace_id', '=', 'entries.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'entries.branch_id')
                    ->on('branches.tenant_id', '=', 'entries.tenant_id')
                    ->on('branches.workspace_id', '=', 'entries.workspace_id');
            })
            ->where('entries.tenant_id', $tenant->getKey())
            ->where('entries.workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('entries.branch_id', $branchScope))
            ->orderByDesc('entries.entry_date')
            ->orderByDesc('entries.id')
            ->limit(250)
            ->get([
                'entries.id', 'entries.period_id', 'entries.employee_id', 'entries.branch_id',
                'entries.entry_type', 'entries.entry_date', 'entries.minutes', 'entries.leave_type',
                'entries.is_paid', 'entries.status', 'entries.source', 'entries.note',
                'entries.reviewed_at', 'entries.review_note', 'employees.employee_code',
                'branches.name as branch_name',
            ]);

        $entryEmployeeNames = PayrollEmployee::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('id', $entries->pluck('employee_id')->unique()->all())
            ->get(['id', 'full_name'])
            ->keyBy('id');

        $employees = PayrollEmployee::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('employment_status', ['active', 'termination_scheduled', 'terminated'])
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
            ->orderBy('employee_code')
            ->get(['id', 'employee_code', 'full_name', 'branch_id']);

        $periods = PayrollPeriod::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'draft')
            ->orderByDesc('starts_on')
            ->limit(12)
            ->get(['id', 'period_code', 'title', 'starts_on', 'ends_on']);

        return [
            'workspace' => ['id' => (int) $workspace->getKey(), 'name' => (string) $workspace->name],
            'today' => $today,
            'canManage' => $canManage,
            'entries' => $entries->map(fn (object $entry): array => [
                'id' => (int) $entry->id,
                'periodId' => (int) $entry->period_id,
                'employeeId' => (int) $entry->employee_id,
                'employeeCode' => (string) $entry->employee_code,
                'employeeName' => (string) ($entryEmployeeNames->get((int) $entry->employee_id)?->full_name ?? ''),
                'branchId' => $entry->branch_id === null ? null : (int) $entry->branch_id,
                'branchName' => $entry->branch_name,
                'type' => (string) $entry->entry_type,
                'date' => (string) $entry->entry_date,
                'minutes' => (int) $entry->minutes,
                'leaveType' => $entry->leave_type,
                'isPaid' => $entry->is_paid === null ? null : (bool) $entry->is_paid,
                'status' => (string) $entry->status,
                'source' => (string) $entry->source,
                'note' => $entry->note,
                'reviewedAt' => $entry->reviewed_at,
                'reviewNote' => $entry->review_note,
            ])->all(),
            'employees' => $employees->map(static fn (object $employee): array => [
                'id' => (int) $employee->id,
                'code' => (string) $employee->employee_code,
                'name' => (string) $employee->full_name,
                'branchId' => $employee->branch_id === null ? null : (int) $employee->branch_id,
            ])->all(),
            'periods' => $periods->map(static fn (PayrollPeriod $period): array => [
                'id' => (int) $period->getKey(),
                'code' => (string) $period->period_code,
                'title' => (string) $period->title,
                'startsOn' => $period->starts_on->toDateString(),
                'endsOn' => $period->ends_on->toDateString(),
            ])->all(),
        ];
    }

    public function create(Workspace $workspace, User $actor, array $data): int
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $data, $tenant): int {
            // Authorize the workspace before looking up caller-supplied record IDs.
            $this->authorization->branchScope($workspace, $actor, 'payroll.manage', true);

            $period = PayrollPeriod::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey((int) $data['period_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($period->status !== 'draft') {
                throw ValidationException::withMessages([
                    'period_id' => 'ثبت کارکرد فقط در دوره حقوق پیش‌نویس مجاز است.',
                ]);
            }

            $employee = DB::table('payroll_employees')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) $data['employee_id'])
                ->whereIn('employment_status', ['active', 'termination_scheduled', 'terminated'])
                ->lockForUpdate()
                ->first(['id', 'branch_id', 'hired_at', 'terminated_at']);

            if (! $employee) {
                throw ValidationException::withMessages([
                    'employee_id' => 'پرسنل فعال در این فضای کاری یافت نشد.',
                ]);
            }

            $branchId = $employee->branch_id === null ? null : (int) $employee->branch_id;
            $this->authorization->assertBranchAccess(
                $workspace,
                $actor,
                'payroll.manage',
                $branchId,
                true,
            );

            $entryDate = (string) $data['entry_date'];
            if ($entryDate < $period->starts_on->toDateString() || $entryDate > $period->ends_on->toDateString()) {
                throw ValidationException::withMessages([
                    'entry_date' => 'تاریخ کارکرد باید داخل بازه دوره حقوق باشد.',
                ]);
            }

            if ($employee->terminated_at !== null && $entryDate > (string) $employee->terminated_at) {
                throw ValidationException::withMessages([
                    'entry_date' => 'پس از آخرین روز همکاری، ثبت کارکرد برای این پرسنل مجاز نیست.',
                ]);
            }

            if ($entryDate < (string) $employee->hired_at) {
                throw ValidationException::withMessages([
                    'entry_date' => 'ثبت کارکرد پیش از تاریخ شروع همکاری پرسنل مجاز نیست.',
                ]);
            }

            $this->assertNoCalculatedRun(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $period->getKey(),
                $branchId,
            );

            $type = (string) $data['entry_type'];
            $minutes = (int) $data['minutes'];
            if (! in_array($type, ['attendance', 'leave', 'absence', 'overtime'], true)
                || $minutes < 1
                || $minutes > 1440) {
                throw ValidationException::withMessages([
                    'minutes' => 'نوع ورودی یا مدت ثبت‌شده معتبر نیست.',
                ]);
            }

            $leaveType = $type === 'leave' ? (string) ($data['leave_type'] ?? '') : null;
            $isPaid = $type === 'leave' ? (bool) ($data['is_paid'] ?? false) : null;
            if ($type === 'leave' && ! in_array($leaveType, ['annual', 'sick', 'unpaid', 'other'], true)) {
                throw ValidationException::withMessages([
                    'leave_type' => 'نوع مرخصی باید مشخص باشد.',
                ]);
            }

            if ($type === 'leave' && $leaveType === 'unpaid' && $isPaid) {
                throw ValidationException::withMessages([
                    'is_paid' => 'مرخصی بدون حقوق نمی‌تواند به‌عنوان مرخصی با حقوق ثبت شود.',
                ]);
            }

            $payload = [
                'period_id' => (int) $period->getKey(),
                'employee_id' => (int) $employee->id,
                'branch_id' => $branchId,
                'entry_type' => $type,
                'entry_date' => $entryDate,
                'minutes' => $minutes,
                'leave_type' => $leaveType,
                'is_paid' => $isPaid,
                'note' => $data['note'] ?? null,
            ];
            $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
            $idempotencyKey = trim((string) $data['idempotency_key']);

            $existing = DB::table('payroll_time_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first(['id', 'payload_hash']);
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه قبلاً برای ورودی کارکرد دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            // Rejected records remain as history and may be corrected by
            // submitting a new attempt. Only an active submitted/approved
            // record blocks a second entry for the same day and type. The
            // employee row is already locked, so concurrent submissions are
            // serialized even though the schema preserves multiple attempts.
            $duplicate = DB::table('payroll_time_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('employee_id', $employee->id)
                ->where('entry_date', $entryDate)
                ->where('entry_type', $type)
                ->whereIn('status', ['submitted', 'approved'])
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'entry_date' => 'برای این پرسنل در این روز، ورودی فعال هم‌نوعی در انتظار بررسی یا تأییدشده وجود دارد.',
                ]);
            }

            $id = (int) DB::table('payroll_time_entries')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                ...$payload,
                'status' => 'submitted',
                'source' => 'manual',
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'payroll.time_entry.created', $id, [
                'entry_type' => $type,
                'branch_id' => $branchId,
                'minutes' => $minutes,
            ]);

            return $id;
        });
    }

    public function approve(Workspace $workspace, User $actor, int $entryId): void
    {
        $tenant = $this->currentTenant->require();

        DB::transaction(function () use ($workspace, $actor, $entryId, $tenant): void {
            // Reject unauthorized callers before probing whether an entry ID exists.
            $this->authorization->branchScope($workspace, $actor, 'payroll.manage', true);

            $entry = DB::table('payroll_time_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $entryId)
                ->lockForUpdate()
                ->first();
            abort_unless($entry, 404);

            $branchId = $entry->branch_id === null ? null : (int) $entry->branch_id;
            $this->authorization->assertBranchAccess($workspace, $actor, 'payroll.manage', $branchId, true);

            $period = PayrollPeriod::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($entry->period_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($period->status !== 'draft' || $entry->status !== 'submitted') {
                throw ValidationException::withMessages(['entry' => 'فقط ورودی ارسال‌شده در دوره پیش‌نویس قابل تأیید است.']);
            }

            $this->assertNoCalculatedRun(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $period->getKey(),
                $branchId,
            );

            DB::table('payroll_time_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $entryId)
                ->update([
                    'status' => 'approved',
                    'reviewed_by' => $actor->getKey(),
                    'reviewed_at' => now(),
                    'review_note' => null,
                    'updated_at' => now(),
                ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'payroll.time_entry.approved', $entryId, [
                'entry_type' => (string) $entry->entry_type,
                'branch_id' => $branchId,
                'minutes' => (int) $entry->minutes,
            ]);
        });
    }

    public function reject(Workspace $workspace, User $actor, int $entryId, string $reason): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages([
                'reason' => 'دلیل رد ورودی باید بین ۵ تا ۵۰۰ نویسه باشد.',
            ]);
        }

        $tenant = $this->currentTenant->require();

        DB::transaction(function () use ($workspace, $actor, $entryId, $reason, $tenant): void {
            // Reject unauthorized callers before probing whether an entry ID exists.
            $this->authorization->branchScope($workspace, $actor, 'payroll.manage', true);

            $entry = DB::table('payroll_time_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $entryId)
                ->lockForUpdate()
                ->first();

            abort_unless($entry, 404);

            $branchId = $entry->branch_id === null ? null : (int) $entry->branch_id;
            $this->authorization->assertBranchAccess($workspace, $actor, 'payroll.manage', $branchId, true);

            $period = PayrollPeriod::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereKey($entry->period_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($period->status !== 'draft' || $entry->status !== 'submitted') {
                throw ValidationException::withMessages([
                    'entry' => 'فقط ورودی ارسال‌شده در دوره پیش‌نویس قابل رد است.',
                ]);
            }

            $this->assertNoCalculatedRun(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $period->getKey(),
                $branchId,
            );

            DB::table('payroll_time_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $entryId)
                ->update([
                    'status' => 'rejected',
                    'reviewed_by' => $actor->getKey(),
                    'reviewed_at' => now(),
                    'review_note' => $reason,
                    'updated_at' => now(),
                ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'payroll.time_entry.rejected', $entryId, [
                'entry_type' => (string) $entry->entry_type,
                'branch_id' => $branchId,
                'minutes' => (int) $entry->minutes,
                'reason_length' => mb_strlen($reason),
            ]);
        });
    }

    private function assertNoCalculatedRun(
        int $tenantId,
        int $workspaceId,
        int $periodId,
        ?int $branchId,
    ): void {
        $runs = DB::table('payroll_runs')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('period_id', $periodId)
            ->whereIn('status', ['calculated', 'approved', 'posted', 'locked'])
            ->where(function ($query) use ($branchId): void {
                $query->whereNull('branch_id');
                if ($branchId !== null) {
                    $query->orWhere('branch_id', $branchId);
                }
            })
            ->exists();

        if ($runs) {
            throw ValidationException::withMessages([
                'period_id' => 'پس از محاسبه یا نهایی‌شدن اجرای حقوق، ثبت یا تأیید کارکرد جدید در همان محدوده مجاز نیست؛ ابتدا اجرای بازنگری‌شده مستقل ایجاد کنید.',
            ]);
        }
    }

    private function audit(int $tenantId, int $workspaceId, int $actorId, string $event, int $subjectId, array $metadata): void
    {
        DB::table('audit_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actorId,
            'event_key' => $event,
            'subject_type' => 'payroll_time_entry',
            'subject_id' => $subjectId,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

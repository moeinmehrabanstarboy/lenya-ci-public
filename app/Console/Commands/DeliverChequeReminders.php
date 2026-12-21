<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class DeliverChequeReminders extends Command
{
    protected $signature = 'cheques:deliver-reminders {--limit=500 : Maximum reminders to deliver in one run}';

    protected $description = 'Create in-app inbox notifications for due cheque reminders';

    public function handle(CurrentTenant $currentTenant, WorkspacePermission $permissions): int
    {
        $limit = max(1, min(2000, (int) $this->option('limit')));
        $reminders = DB::table('financial_cheque_reminders as reminders')
            ->join('financial_cheques as cheques', function ($join): void {
                $join->on('cheques.id', '=', 'reminders.cheque_id')
                    ->on('cheques.tenant_id', '=', 'reminders.tenant_id')
                    ->on('cheques.workspace_id', '=', 'reminders.workspace_id');
            })
            ->join('workspaces', function ($join): void {
                $join->on('workspaces.id', '=', 'reminders.workspace_id')
                    ->on('workspaces.tenant_id', '=', 'reminders.tenant_id');
            })
            ->join('organizations', function ($join): void {
                $join->on('organizations.tenant_id', '=', 'reminders.tenant_id')
                    ->on('organizations.workspace_id', '=', 'reminders.workspace_id');
            })
            ->where('reminders.status', 'pending')
            ->whereNull('reminders.notified_at')
            // A workspace in UTC+14 can already be on the next local date.
            // Fetch that one-day UTC candidate window, then apply each
            // organization's exact local date below before processing.
            ->whereDate('reminders.remind_on', '<=', Carbon::now('UTC')->addDay()->toDateString())
            ->whereNull('workspaces.archived_at')
            ->orderBy('reminders.remind_on')
            ->orderBy('reminders.id')
            ->select([
                'reminders.id',
                'reminders.cheque_id',
                'reminders.tenant_id',
                'reminders.workspace_id',
                'reminders.branch_id',
                'reminders.remind_on',
                'organizations.timezone as organization_timezone',
                'cheques.cheque_number',
                'cheques.direction',
                'cheques.amount',
                'cheques.currency',
                'cheques.due_date',
                'cheques.status as cheque_status',
            ])
            ->cursor();

        $delivered = 0;
        $processed = 0;

        foreach ($reminders as $reminder) {
            $timezone = filled($reminder->organization_timezone)
                ? (string) $reminder->organization_timezone
                : (string) config('app.timezone', 'UTC');
            if ((string) $reminder->remind_on > Carbon::now($timezone)->toDateString()) {
                continue;
            }

            if ($processed >= $limit) {
                break;
            }
            $processed++;

            $tenant = Tenant::query()->find((int) $reminder->tenant_id);
            if (! $tenant) {
                continue;
            }

            try {
                $currentTenant->set($tenant);

                DB::transaction(function () use (
                    $reminder,
                    $permissions,
                    &$delivered,
                ): void {
                    $locked = DB::table('financial_cheque_reminders')
                        ->where('tenant_id', $reminder->tenant_id)
                        ->where('workspace_id', $reminder->workspace_id)
                        ->where('id', $reminder->id)
                        ->lockForUpdate()
                        ->first(['id', 'status', 'notified_at', 'branch_id']);

                    if (! $locked || $locked->status !== 'pending' || $locked->notified_at !== null) {
                        return;
                    }

                    $workspace = DB::table('workspaces')
                        ->where('tenant_id', $reminder->tenant_id)
                        ->where('id', $reminder->workspace_id)
                        ->whereNull('archived_at')
                        ->lockForUpdate()
                        ->first(['id', 'type']);

                    if (! $workspace || $workspace->type !== 'business') {
                        return;
                    }

                    $cheque = DB::table('financial_cheques')
                        ->where('tenant_id', $reminder->tenant_id)
                        ->where('workspace_id', $reminder->workspace_id)
                        ->where('id', $reminder->cheque_id)
                        ->lockForUpdate()
                        ->first(['status', 'branch_id', 'payable_id']);

                    $reminderBranchId = $locked->branch_id === null ? null : (int) $locked->branch_id;
                    $chequeBranchId = $cheque?->branch_id === null
                        ? null
                        : (int) $cheque->branch_id;

                    if (! $cheque || $reminderBranchId !== $chequeBranchId) {
                        DB::table('financial_cheque_reminders')
                            ->where('tenant_id', $reminder->tenant_id)
                            ->where('workspace_id', $reminder->workspace_id)
                            ->where('id', $reminder->id)
                            ->update(['status' => 'cancelled', 'updated_at' => now()]);

                        DB::table('financial_cheque_reminder_events')->insert([
                            'tenant_id' => $reminder->tenant_id,
                            'workspace_id' => $reminder->workspace_id,
                            'reminder_id' => $reminder->id,
                            'event_key' => 'cancelled',
                            'from_status' => 'pending',
                            'to_status' => 'cancelled',
                            'summary' => 'cheque_branch_scope_mismatch',
                            'actor_user_id' => null,
                            'occurred_at' => now(),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);

                        return;
                    }

                    $chequeStatus = (string) $cheque->status;

                    if (! in_array($chequeStatus, ['registered', 'deposited', 'issued', 'returned'], true)) {
                        DB::table('financial_cheque_reminders')
                            ->where('tenant_id', $reminder->tenant_id)
                            ->where('workspace_id', $reminder->workspace_id)
                            ->where('id', $reminder->id)
                            ->update(['status' => 'cancelled', 'updated_at' => now()]);

                        DB::table('financial_cheque_reminder_events')->insert([
                            'tenant_id' => $reminder->tenant_id,
                            'workspace_id' => $reminder->workspace_id,
                            'reminder_id' => $reminder->id,
                            'event_key' => 'cancelled',
                            'from_status' => 'pending',
                            'to_status' => 'cancelled',
                            'summary' => 'cheque_no_longer_open',
                            'actor_user_id' => null,
                            'occurred_at' => now(),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);

                        return;
                    }

                    $salaryPayablesQuery = DB::table('financial_payables')
                        ->where('tenant_id', $reminder->tenant_id)
                        ->where('workspace_id', $reminder->workspace_id)
                        ->whereNotNull('payroll_slip_id')
                        ->where(function ($query) use ($reminder, $cheque): void {
                            if ($cheque->payable_id !== null) {
                                $query->where('id', $cheque->payable_id);
                            }

                            $query->orWhereIn('id', function ($allocations) use ($reminder): void {
                                $allocations->select('payable_id')
                                    ->from('financial_cheque_settlement_allocations')
                                    ->where('tenant_id', $reminder->tenant_id)
                                    ->where('workspace_id', $reminder->workspace_id)
                                    ->where('cheque_id', $reminder->cheque_id)
                                    ->where('document_type', 'payable')
                                    ->whereNotNull('payable_id');
                            });
                        });
                    $salaryPayableBranches = $salaryPayablesQuery
                        ->get(['branch_id'])
                        ->map(static fn (object $payable): ?int => $payable->branch_id === null
                            ? null
                            : (int) $payable->branch_id);

                    $members = DB::table('workspace_user')
                        ->join('tenant_user', function ($join) use ($reminder): void {
                            $join->on('tenant_user.user_id', '=', 'workspace_user.user_id')
                                ->where('tenant_user.tenant_id', '=', $reminder->tenant_id)
                                ->where('tenant_user.status', '=', 'active');
                        })
                        ->join('users', 'users.id', '=', 'workspace_user.user_id')
                        ->whereNull('users.disabled_at')
                        ->where('workspace_user.tenant_id', $reminder->tenant_id)
                        ->where('workspace_user.workspace_id', $reminder->workspace_id)
                        ->where('workspace_user.status', 'active')
                        ->get(['workspace_user.user_id', 'workspace_user.role']);

                    $recipientCount = 0;

                    foreach ($members as $member) {
                        // Candidate selection is only a snapshot. Re-read and lock
                        // every identity/membership row before creating an inbox item
                        // so suspension or account disablement cannot race delivery.
                        $account = DB::table('users')
                            ->where('id', $member->user_id)
                            ->lockForUpdate()
                            ->first(['id', 'disabled_at']);

                        if (! $account || $account->disabled_at !== null) {
                            continue;
                        }

                        $tenantMembership = DB::table('tenant_user')
                            ->where('tenant_id', $reminder->tenant_id)
                            ->where('user_id', $member->user_id)
                            ->where('status', 'active')
                            ->lockForUpdate()
                            ->first(['user_id']);

                        if (! $tenantMembership) {
                            continue;
                        }

                        $workspaceMembership = DB::table('workspace_user')
                            ->where('tenant_id', $reminder->tenant_id)
                            ->where('workspace_id', $reminder->workspace_id)
                            ->where('user_id', $member->user_id)
                            ->where('status', 'active')
                            ->lockForUpdate()
                            ->first(['role']);

                        if (! $workspaceMembership) {
                            continue;
                        }

                        $role = (string) $workspaceMembership->role;
                        if (! $permissions->allows($role, 'cheques.view', (int) $reminder->workspace_id)) {
                            continue;
                        }

                        $isWorkspaceAdministrator = in_array($role, ['owner', 'admin'], true);
                        $memberBranchIds = $isWorkspaceAdministrator
                            ? []
                            : DB::table('branch_memberships')
                                ->where('tenant_id', $reminder->tenant_id)
                                ->where('workspace_id', $reminder->workspace_id)
                                ->where('user_id', $member->user_id)
                                ->where('status', 'active')
                                ->lockForUpdate()
                                ->pluck('branch_id')
                                ->map(static fn ($id): int => (int) $id)
                                ->all();

                        if ($locked->branch_id === null) {
                            if (! $isWorkspaceAdministrator) {
                                continue;
                            }
                        } elseif (! $isWorkspaceAdministrator
                            && ! in_array((int) $locked->branch_id, $memberBranchIds, true)) {
                            continue;
                        }

                        if ($salaryPayableBranches->isNotEmpty()) {
                            $canViewPayrollCompensation = $permissions->allows(
                                $role,
                                'payroll.view',
                                (int) $reminder->workspace_id,
                            ) && $permissions->allows(
                                $role,
                                'payroll.compensation.view',
                                (int) $reminder->workspace_id,
                            );

                            if (! $canViewPayrollCompensation) {
                                continue;
                            }

                            if (! $isWorkspaceAdministrator) {
                                $canAccessEverySalaryBranch = $salaryPayableBranches->every(
                                    static fn (?int $branchId): bool => $branchId !== null
                                        && in_array($branchId, $memberBranchIds, true),
                                );

                                if (! $canAccessEverySalaryBranch) {
                                    continue;
                                }
                            }
                        }

                        $title = 'یادآوری سررسید چک';
                        $direction = $reminder->direction === 'incoming' ? 'دریافتی' : 'صادره';
                        $body = 'چک '.$reminder->cheque_number.' ('.$direction.') به مبلغ '
                            .$reminder->amount.' '.$reminder->currency
                            .'؛ سررسید '.$reminder->due_date;

                        $inserted = DB::table('financial_cheque_reminder_inbox')->insertOrIgnore([
                            'tenant_id' => $reminder->tenant_id,
                            'workspace_id' => $reminder->workspace_id,
                            'reminder_id' => $reminder->id,
                            'recipient_user_id' => $member->user_id,
                            'title' => $title,
                            'body' => $body,
                            'read_at' => null,
                            'created_at' => now(),
                        ]);

                        $recipientCount += $inserted > 0 ? 1 : 0;
                    }

                    DB::table('financial_cheque_reminders')
                        ->where('tenant_id', $reminder->tenant_id)
                        ->where('workspace_id', $reminder->workspace_id)
                        ->where('id', $reminder->id)
                        ->update([
                            'notified_at' => now(),
                            'updated_at' => now(),
                        ]);

                    DB::table('financial_cheque_reminder_events')->insert([
                        'tenant_id' => $reminder->tenant_id,
                        'workspace_id' => $reminder->workspace_id,
                        'reminder_id' => $reminder->id,
                        'event_key' => 'notified',
                        'from_status' => 'pending',
                        'to_status' => 'pending',
                        'summary' => 'inbox_recipients:'.$recipientCount,
                        'actor_user_id' => null,
                        'occurred_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $delivered++;
                });
            } finally {
                $currentTenant->set(null);
            }
        }
        $this->info("Delivered {$delivered} cheque reminder(s) to the in-app inbox.");

        return self::SUCCESS;
    }
}

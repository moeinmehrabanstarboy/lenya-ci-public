<?php

namespace App\Console\Commands;

use App\Models\PayrollContractTermination;
use App\Models\PayrollEmployee;
use App\Models\Tenant;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class FinalizePayrollEmployeeTerminations extends Command
{
    protected $signature = 'payroll:finalize-employee-terminations {--limit=500 : Maximum scheduled employee terminations to process}';

    protected $description = 'Finalize employee termination status when the recorded last working day is reached';

    public function handle(RecordAuditEvent $auditEvents): int
    {
        $limit = max(1, min(2000, (int) $this->option('limit')));
        $today = now()->toDateString();
        $candidates = DB::table('payroll_employees')
            ->where('employment_status', 'termination_scheduled')
            ->whereNotNull('terminated_at')
            ->whereDate('terminated_at', '<=', $today)
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'tenant_id', 'workspace_id']);

        $finalized = 0;
        $reactivated = 0;
        $deferred = 0;

        foreach ($candidates as $candidate) {
            $tenant = Tenant::query()->find((int) $candidate->tenant_id);
            $workspace = Workspace::withoutGlobalScopes()
                ->where('tenant_id', $candidate->tenant_id)
                ->whereKey($candidate->workspace_id)
                ->first();

            if (! $tenant || ! $workspace || $workspace->isArchived()) {
                continue;
            }

            $result = DB::transaction(function () use (
                $candidate,
                $tenant,
                $workspace,
                $auditEvents,
                $today,
            ): string {
                $employee = PayrollEmployee::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereKey($candidate->id)
                    ->lockForUpdate()
                    ->first();

                if (! $employee
                    || $employee->employment_status !== 'termination_scheduled'
                    || $employee->terminated_at === null
                    || $employee->terminated_at->toDateString() > $today) {
                    return 'skipped';
                }

                $hasCurrentContract = DB::table('payroll_contracts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('employee_id', $employee->getKey())
                    ->where('status', 'active')
                    ->whereDate('starts_on', '<=', $today)
                    ->where(function ($query) use ($today): void {
                        $query->whereNull('ends_on')
                            ->orWhereDate('ends_on', '>=', $today);
                    })
                    ->exists();

                if ($hasCurrentContract) {
                    $employee->forceFill([
                        'employment_status' => 'active',
                        'terminated_at' => null,
                    ])->save();

                    return 'reactivated';
                }

                $hasFutureContract = DB::table('payroll_contracts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('employee_id', $employee->getKey())
                    ->where('status', 'active')
                    ->whereDate('starts_on', '>', $today)
                    ->exists();

                if ($hasFutureContract) {
                    return 'deferred';
                }

                $termination = PayrollContractTermination::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('employee_id', $employee->getKey())
                    ->whereDate('last_working_day', $employee->terminated_at->toDateString())
                    ->orderByDesc('id')
                    ->first();

                if (! $termination) {
                    // Fail closed: never mark an employee terminated without
                    // the immutable termination record that explains why.
                    return 'skipped';
                }

                $employee->forceFill([
                    'employment_status' => 'terminated',
                ])->save();

                $auditEvents->execute(
                    $tenant,
                    $workspace,
                    null,
                    'payroll.employee.terminated',
                    (int) $employee->getKey(),
                    [
                        'employee_code' => (string) $employee->employee_code,
                        'last_working_day' => $employee->terminated_at->toDateString(),
                        'termination_id' => (int) $termination->getKey(),
                    ],
                );

                return 'finalized';
            });

            match ($result) {
                'finalized' => $finalized++,
                'reactivated' => $reactivated++,
                'deferred' => $deferred++,
                default => null,
            };
        }

        $this->info(
            "Finalized {$finalized}, reactivated {$reactivated}, deferred {$deferred} scheduled employee termination(s).",
        );

        return self::SUCCESS;
    }
}

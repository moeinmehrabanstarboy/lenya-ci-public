<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class FinalizePayrollContractTerminations extends Command
{
    protected $signature = 'payroll:finalize-contract-terminations {--limit=500 : Maximum termination records to process}';

    protected $description = 'Mark employees terminated after their final working day when no active contract remains';

    public function handle(CurrentTenant $currentTenant, RecordAuditEvent $audit): int
    {
        $limit = max(1, min(2000, (int) $this->option('limit')));
        // Workspace-local dates may be one calendar day ahead of UTC. Fetch
        // a bounded candidate window, then decide eligibility per Workspace.
        $candidateCutoff = now('UTC')->addDay()->toDateString();

        $candidates = DB::table('payroll_contract_terminations as terminations')
            ->join('payroll_employees as employees', function ($join): void {
                $join->on('employees.id', '=', 'terminations.employee_id')
                    ->on('employees.tenant_id', '=', 'terminations.tenant_id')
                    ->on('employees.workspace_id', '=', 'terminations.workspace_id');
            })
            ->whereIn('employees.employment_status', ['active', 'termination_scheduled'])
            ->whereDate('terminations.last_working_day', '<=', $candidateCutoff)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('payroll_contract_terminations as newer')
                    ->whereColumn('newer.tenant_id', 'terminations.tenant_id')
                    ->whereColumn('newer.workspace_id', 'terminations.workspace_id')
                    ->whereColumn('newer.employee_id', 'terminations.employee_id')
                    ->where(function ($nested): void {
                        $nested->whereColumn('newer.last_working_day', '>', 'terminations.last_working_day')
                            ->orWhere(function ($tie): void {
                                $tie->whereColumn('newer.last_working_day', '=', 'terminations.last_working_day')
                                    ->whereColumn('newer.id', '>', 'terminations.id');
                            });
                    });
            })
            ->orderBy('terminations.last_working_day')
            ->orderBy('terminations.id')
            ->limit($limit)
            ->get([
                'terminations.id as termination_id',
                'terminations.tenant_id',
                'terminations.workspace_id',
                'terminations.employee_id',
                'terminations.last_working_day',
            ]);

        $finalized = 0;

        foreach ($candidates as $candidate) {
            $tenant = Tenant::query()->find((int) $candidate->tenant_id);
            if (! $tenant) {
                continue;
            }

            try {
                $currentTenant->set($tenant);

                DB::transaction(function () use ($candidate, $currentTenant, $audit, &$finalized): void {
                    $organization = DB::table('organizations')
                        ->where('tenant_id', $candidate->tenant_id)
                        ->where('workspace_id', $candidate->workspace_id)
                        ->first(['timezone']);

                    if (! $organization) {
                        return;
                    }

                    $timezone = filled($organization->timezone)
                        ? (string) $organization->timezone
                        : (string) config('app.timezone', 'UTC');
                    $localToday = now($timezone)->toDateString();

                    $termination = DB::table('payroll_contract_terminations as terminations')
                        ->where('terminations.tenant_id', $candidate->tenant_id)
                        ->where('terminations.workspace_id', $candidate->workspace_id)
                        ->where('terminations.id', $candidate->termination_id)
                        ->whereNotExists(function ($query): void {
                            $query->selectRaw('1')
                                ->from('payroll_contract_terminations as newer')
                                ->whereColumn('newer.tenant_id', 'terminations.tenant_id')
                                ->whereColumn('newer.workspace_id', 'terminations.workspace_id')
                                ->whereColumn('newer.employee_id', 'terminations.employee_id')
                                ->where(function ($nested): void {
                                    $nested->whereColumn('newer.last_working_day', '>', 'terminations.last_working_day')
                                        ->orWhere(function ($tie): void {
                                            $tie->whereColumn('newer.last_working_day', '=', 'terminations.last_working_day')
                                                ->whereColumn('newer.id', '>', 'terminations.id');
                                        });
                                });
                        })
                        ->lockForUpdate()
                        ->first();

                    if (! $termination || $termination->last_working_day >= $localToday) {
                        return;
                    }

                    $employee = DB::table('payroll_employees')
                        ->where('tenant_id', $candidate->tenant_id)
                        ->where('workspace_id', $candidate->workspace_id)
                        ->where('id', $candidate->employee_id)
                        ->lockForUpdate()
                        ->first();

                    if (! $employee || ! in_array((string) $employee->employment_status, ['active', 'termination_scheduled'], true)) {
                        return;
                    }

                    $hasCurrentContract = DB::table('payroll_contracts')
                        ->where('tenant_id', $candidate->tenant_id)
                        ->where('workspace_id', $candidate->workspace_id)
                        ->where('employee_id', $candidate->employee_id)
                        ->where('status', 'active')
                        ->whereDate('starts_on', '<=', $localToday)
                        ->where(function ($query) use ($localToday): void {
                            $query->whereNull('ends_on')
                                ->orWhereDate('ends_on', '>=', $localToday);
                        })
                        ->exists();

                    if ($hasCurrentContract) {
                        DB::table('payroll_employees')
                            ->where('tenant_id', $candidate->tenant_id)
                            ->where('workspace_id', $candidate->workspace_id)
                            ->where('id', $candidate->employee_id)
                            ->where('employment_status', 'termination_scheduled')
                            ->update([
                                'employment_status' => 'active',
                                'terminated_at' => null,
                                'updated_at' => now(),
                            ]);

                        return;
                    }

                    $hasFutureContract = DB::table('payroll_contracts')
                        ->where('tenant_id', $candidate->tenant_id)
                        ->where('workspace_id', $candidate->workspace_id)
                        ->where('employee_id', $candidate->employee_id)
                        ->where('status', 'active')
                        ->whereDate('starts_on', '>', $localToday)
                        ->exists();

                    if ($hasFutureContract) {
                        return;
                    }

                    $updated = DB::table('payroll_employees')
                        ->where('tenant_id', $candidate->tenant_id)
                        ->where('workspace_id', $candidate->workspace_id)
                        ->where('id', $candidate->employee_id)
                        ->whereIn('employment_status', ['active', 'termination_scheduled'])
                        ->update([
                            'employment_status' => 'terminated',
                            'terminated_at' => $termination->last_working_day,
                            'updated_at' => now(),
                        ]);

                    if ($updated !== 1) {
                        return;
                    }

                    $workspace = Workspace::query()
                        ->where('tenant_id', $candidate->tenant_id)
                        ->whereKey($candidate->workspace_id)
                        ->first();

                    if (! $workspace) {
                        return;
                    }

                    $audit->execute(
                        $currentTenant->require(),
                        $workspace,
                        null,
                        'payroll.employee.terminated',
                        (int) $employee->id,
                        [
                            'employee_code' => (string) $employee->employee_code,
                            'last_working_day' => (string) $termination->last_working_day,
                            'termination_id' => (int) $termination->id,
                        ],
                    );

                    $finalized++;
                });
            } finally {
                $currentTenant->set(null);
            }
        }

        $this->info("Finalized {$finalized} employee termination(s).");

        return self::SUCCESS;
    }
}

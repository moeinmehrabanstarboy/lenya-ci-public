<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\PayrollEmployee;
use App\Models\Workspace;
use App\Services\Payroll\PayrollAuthorization;
use App\Services\Payroll\PayrollRunCorrectionService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class WorkspacePayrollCorrectionController extends Controller
{
    public function index(
        Workspace $workspace,
        Request $request,
        CurrentTenant $currentTenant,
        PayrollAuthorization $authorization,
        WorkspacePermission $permissions,
    ): Response {
        $tenant = $currentTenant->require();
        $branchScope = $authorization->branchScope(
            $workspace,
            $request->user(),
            'payroll.compensation.view',
        );

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $request->user()->getKey())
            ->where('status', 'active')
            ->first(['role']);

        abort_unless($membership, 403);
        $role = (string) $membership->role;
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['currency', 'currency_precision', 'timezone']);
        abort_unless($organization, 404);

        $timezone = filled($organization->timezone)
            ? (string) $organization->timezone
            : (string) config('app.timezone', 'UTC');
        $canManage = $permissions->allows($role, 'payroll.manage', (int) $workspace->getKey());
        $canPostLedger = $permissions->allows($role, 'finance.manage', (int) $workspace->getKey());

        $runs = DB::table('payroll_runs as runs')
            ->join('payroll_periods as periods', function ($join): void {
                $join->on('periods.id', '=', 'runs.period_id')
                    ->on('periods.tenant_id', '=', 'runs.tenant_id')
                    ->on('periods.workspace_id', '=', 'runs.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'runs.branch_id')
                    ->on('branches.tenant_id', '=', 'runs.tenant_id')
                    ->on('branches.workspace_id', '=', 'runs.workspace_id');
            })
            ->where('runs.tenant_id', $tenant->getKey())
            ->where('runs.workspace_id', $workspace->getKey())
            ->whereIn('runs.status', ['posted', 'locked'])
            ->whereNotNull('runs.journal_entry_id')
            ->when($branchScope !== null, fn ($query) => $query->whereIn('runs.branch_id', $branchScope))
            ->orderByDesc('periods.ends_on')
            ->orderByDesc('runs.revision')
            ->limit(40)
            ->get([
                'runs.id',
                'runs.period_id',
                'runs.branch_id',
                'runs.revision',
                'runs.status',
                'runs.currency',
                'runs.employee_count',
                'runs.gross_total',
                'runs.net_total',
                'runs.journal_entry_id',
                'periods.period_code',
                'periods.title as period_title',
                'periods.ends_on',
                'branches.name as branch_name',
            ])
            ->map(static fn (object $run): array => [
                'id' => (int) $run->id,
                'periodId' => (int) $run->period_id,
                'periodCode' => (string) $run->period_code,
                'periodTitle' => (string) $run->period_title,
                'periodEndsOn' => (string) $run->ends_on,
                'branchId' => $run->branch_id === null ? null : (int) $run->branch_id,
                'branchName' => $run->branch_name,
                'revision' => (int) $run->revision,
                'status' => (string) $run->status,
                'currency' => (string) $run->currency,
                'employeeCount' => (int) $run->employee_count,
                'grossTotal' => (string) $run->gross_total,
                'netTotal' => (string) $run->net_total,
                'journalEntryId' => (int) $run->journal_entry_id,
            ]);

        $selectedRunId = $request->integer('run_id');
        $selectedRun = $selectedRunId > 0
            ? $runs->firstWhere('id', $selectedRunId)
            : null;

        $slips = [];
        $accounts = [];
        $effectiveJournalId = null;

        if ($selectedRun !== null) {
            $latestCorrection = DB::table('payroll_run_corrections')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('original_run_id', $selectedRunId)
                ->where('status', 'posted')
                ->orderByDesc('id')
                ->first(['journal_entry_id']);

            $effectiveJournalId = (int) ($latestCorrection?->journal_entry_id ?? $selectedRun['journalEntryId']);

            $slipRows = DB::table('payroll_slips as slips')
                ->join('payroll_employees as employees', function ($join): void {
                    $join->on('employees.id', '=', 'slips.employee_id')
                        ->on('employees.tenant_id', '=', 'slips.tenant_id')
                        ->on('employees.workspace_id', '=', 'slips.workspace_id');
                })
                ->where('slips.tenant_id', $tenant->getKey())
                ->where('slips.workspace_id', $workspace->getKey())
                ->where('slips.run_id', $selectedRunId)
                ->when($branchScope !== null, fn ($query) => $query->whereIn('slips.branch_id', $branchScope))
                ->orderBy('employees.employee_code')
                ->get([
                    'slips.id',
                    'slips.employee_id',
                    'slips.branch_id',
                    'slips.currency',
                    'slips.gross_amount',
                    'slips.net_amount',
                    'employees.employee_code',
                ]);

            $slipEmployeeNames = PayrollEmployee::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $slipRows->pluck('employee_id')->unique()->all())
                ->get(['id', 'full_name'])
                ->keyBy('id');

            $slips = $slipRows
                ->map(fn (object $slip): array => [
                    'id' => (int) $slip->id,
                    'employeeId' => (int) $slip->employee_id,
                    'employeeCode' => (string) $slip->employee_code,
                    'employeeName' => (string) ($slipEmployeeNames->get((int) $slip->employee_id)?->full_name ?? ''),
                    'branchId' => $slip->branch_id === null ? null : (int) $slip->branch_id,
                    'currency' => (string) $slip->currency,
                    'grossAmount' => (string) $slip->gross_amount,
                    'netAmount' => (string) $slip->net_amount,
                ])
                ->all();

            $accounts = DB::table('ledger_lines as lines')
                ->join('financial_chart_accounts as accounts', function ($join): void {
                    $join->on('accounts.id', '=', 'lines.chart_account_id')
                        ->on('accounts.tenant_id', '=', 'lines.tenant_id')
                        ->on('accounts.workspace_id', '=', 'lines.workspace_id');
                })
                ->where('lines.tenant_id', $tenant->getKey())
                ->where('lines.workspace_id', $workspace->getKey())
                ->where('lines.ledger_entry_id', $effectiveJournalId)
                ->whereNotNull('lines.chart_account_id')
                ->where('accounts.is_active', true)
                ->orderBy('accounts.code')
                ->get([
                    'accounts.id',
                    'accounts.code',
                    'accounts.name',
                    'accounts.account_type',
                    'lines.side',
                ])
                ->unique('id')
                ->values()
                ->map(static fn (object $account): array => [
                    'id' => (int) $account->id,
                    'code' => (string) $account->code,
                    'name' => (string) $account->name,
                    'side' => (string) $account->side,
                    'accountType' => (string) $account->account_type,
                ])
                ->all();
        }

        $corrections = DB::table('payroll_run_corrections as corrections')
            ->join('payroll_runs as runs', function ($join): void {
                $join->on('runs.id', '=', 'corrections.original_run_id')
                    ->on('runs.tenant_id', '=', 'corrections.tenant_id')
                    ->on('runs.workspace_id', '=', 'corrections.workspace_id');
            })
            ->join('payroll_periods as periods', function ($join): void {
                $join->on('periods.id', '=', 'runs.period_id')
                    ->on('periods.tenant_id', '=', 'runs.tenant_id')
                    ->on('periods.workspace_id', '=', 'runs.workspace_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.id', '=', 'runs.branch_id')
                    ->on('branches.tenant_id', '=', 'runs.tenant_id')
                    ->on('branches.workspace_id', '=', 'runs.workspace_id');
            })
            ->leftJoin('users as creators', 'creators.id', '=', 'corrections.created_by')
            ->leftJoin('users as reviewers', 'reviewers.id', '=', 'corrections.reviewed_by')
            ->leftJoin('users as cancellers', 'cancellers.id', '=', 'corrections.cancelled_by')
            ->where('corrections.tenant_id', $tenant->getKey())
            ->where('corrections.workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('runs.branch_id', $branchScope))
            ->orderByDesc('corrections.id')
            ->limit(50)
            ->get([
                'corrections.id',
                'corrections.original_run_id',
                'corrections.status',
                'corrections.reason',
                'corrections.created_by',
                'corrections.submitted_by',
                'corrections.reviewed_by',
                'corrections.journal_entry_id',
                'corrections.reversal_journal_entry_id',
                'corrections.created_at',
                'corrections.submitted_at',
                'corrections.reviewed_at',
                'corrections.posted_at',
                'corrections.cancelled_at',
                'corrections.cancelled_by',
                'corrections.cancel_reason',
                'corrections.before_snapshot',
                'corrections.after_snapshot',
                'periods.period_code',
                'runs.revision',
                'runs.currency',
                'branches.name as branch_name',
                'creators.name as creator_name',
                'reviewers.name as reviewer_name',
                'cancellers.name as canceller_name',
            ])
            ->map(static fn (object $correction): array => [
                'id' => (int) $correction->id,
                'runId' => (int) $correction->original_run_id,
                'periodCode' => (string) $correction->period_code,
                'revision' => (int) $correction->revision,
                'branchName' => $correction->branch_name,
                'currency' => (string) $correction->currency,
                'status' => (string) $correction->status,
                'reason' => (string) $correction->reason,
                'createdBy' => (int) $correction->created_by,
                'submittedBy' => $correction->submitted_by === null ? null : (int) $correction->submitted_by,
                'reviewedBy' => $correction->reviewed_by === null ? null : (int) $correction->reviewed_by,
                'creatorName' => $correction->creator_name,
                'reviewerName' => $correction->reviewer_name,
                'cancelledBy' => $correction->cancelled_by === null ? null : (int) $correction->cancelled_by,
                'cancellerName' => $correction->canceller_name,
                'cancelReason' => $correction->cancel_reason,
                'cancelledAt' => $correction->cancelled_at === null ? null : Carbon::parse((string) $correction->cancelled_at, (string) config('app.timezone', 'UTC'))->toIso8601String(),
                'replacementJournalEntryId' => $correction->journal_entry_id === null ? null : (int) $correction->journal_entry_id,
                'reversalJournalEntryId' => $correction->reversal_journal_entry_id === null ? null : (int) $correction->reversal_journal_entry_id,
                'createdAt' => Carbon::parse((string) $correction->created_at, (string) config('app.timezone', 'UTC'))->toIso8601String(),
                'submittedAt' => $correction->submitted_at === null ? null : Carbon::parse((string) $correction->submitted_at, (string) config('app.timezone', 'UTC'))->toIso8601String(),
                'reviewedAt' => $correction->reviewed_at === null ? null : Carbon::parse((string) $correction->reviewed_at, (string) config('app.timezone', 'UTC'))->toIso8601String(),
                'postedAt' => $correction->posted_at === null ? null : Carbon::parse((string) $correction->posted_at, (string) config('app.timezone', 'UTC'))->toIso8601String(),
                'beforeSnapshotCiphertext' => $correction->before_snapshot,
                'afterSnapshotCiphertext' => $correction->after_snapshot,
            ])
            ->all();

        $correctionIds = array_column($corrections, 'id');
        $correctionLineRows = $correctionIds === []
            ? collect()
            : DB::table('payroll_run_correction_lines as lines')
                ->join('payroll_slips as original_slips', function ($join): void {
                    $join->on('original_slips.id', '=', 'lines.original_slip_id')
                        ->on('original_slips.tenant_id', '=', 'lines.tenant_id')
                        ->on('original_slips.workspace_id', '=', 'lines.workspace_id')
                        ->on('original_slips.employee_id', '=', 'lines.employee_id');
                })
                ->join('payroll_employees as employees', function ($join): void {
                    $join->on('employees.id', '=', 'original_slips.employee_id')
                        ->on('employees.tenant_id', '=', 'original_slips.tenant_id')
                        ->on('employees.workspace_id', '=', 'original_slips.workspace_id');
                })
                ->where('lines.tenant_id', $tenant->getKey())
                ->where('lines.workspace_id', $workspace->getKey())
                ->whereIn('lines.correction_id', $correctionIds)
                ->when($branchScope !== null, fn ($query) => $query->whereIn('original_slips.branch_id', $branchScope))
                ->orderBy('lines.id')
                ->get([
                    'lines.id',
                    'lines.employee_id',
                    'lines.correction_id',
                    'lines.original_slip_id',
                    'lines.correction_type',
                    'lines.component_code',
                    'lines.description',
                    'lines.amount_delta',
                    'employees.employee_code',
                ]);

        $correctionLineEmployeeNames = PayrollEmployee::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('id', $correctionLineRows->pluck('employee_id')->unique()->all())
            ->get(['id', 'full_name'])
            ->keyBy('id');

        $correctionLines = $correctionLineRows
            ->map(fn (object $line): array => [
                'id' => (int) $line->id,
                'correctionId' => (int) $line->correction_id,
                'originalSlipId' => (int) $line->original_slip_id,
                'type' => (string) $line->correction_type,
                'componentCode' => (string) $line->component_code,
                'description' => (string) $line->description,
                'amountDelta' => (string) $line->amount_delta,
                'employeeCode' => (string) $line->employee_code,
                'employeeName' => (string) ($correctionLineEmployeeNames->get((int) $line->employee_id)?->full_name ?? ''),
            ])
            ->all();

        $events = $correctionIds === []
            ? []
            : DB::table('payroll_run_correction_events as events')
                ->leftJoin('users', 'users.id', '=', 'events.actor_user_id')
                ->where('events.tenant_id', $tenant->getKey())
                ->where('events.workspace_id', $workspace->getKey())
                ->whereIn('events.correction_id', $correctionIds)
                ->orderBy('events.occurred_at')
                ->orderBy('events.id')
                ->get([
                    'events.id',
                    'events.correction_id',
                    'events.event_key',
                    'events.from_status',
                    'events.to_status',
                    'events.summary',
                    'events.metadata',
                    'events.occurred_at',
                    'users.name as actor_name',
                ])
                ->map(static fn (object $event): array => [
                    'id' => (int) $event->id,
                    'correctionId' => (int) $event->correction_id,
                    'eventKey' => (string) $event->event_key,
                    'fromStatus' => $event->from_status,
                    'toStatus' => (string) $event->to_status,
                    'summary' => (string) $event->summary,
                    'metadata' => is_string($event->metadata) ? json_decode($event->metadata, true) : [],
                    'actorName' => $event->actor_name,
                    'occurredAt' => Carbon::parse((string) $event->occurred_at, (string) config('app.timezone', 'UTC'))->toIso8601String(),
                ])
                ->all();

        foreach ($corrections as &$correction) {
            $affectedSlipIds = [];
            foreach ($correctionLines as $line) {
                if ($line['correctionId'] === $correction['id']) {
                    $affectedSlipIds[$line['originalSlipId']] = true;
                }
            }

            $beforeSnapshot = $this->decryptSnapshot($correction['beforeSnapshotCiphertext'] ?? null);
            $afterSnapshot = $this->decryptSnapshot($correction['afterSnapshotCiphertext'] ?? null);

            $filterSlipTotals = static function (array $totals, string $key) use ($affectedSlipIds): array {
                return array_values(array_filter(
                    is_array($totals[$key] ?? null) ? $totals[$key] : [],
                    static fn (mixed $slip): bool => is_array($slip)
                        && isset($affectedSlipIds[(int) ($slip['slip_id'] ?? 0)]),
                ));
            };

            $correction['slipTotals'] = [
                'before' => $filterSlipTotals($beforeSnapshot ?? [], 'effective_slips_before'),
                'preview' => $filterSlipTotals($beforeSnapshot ?? [], 'effective_slips_after_preview'),
                'posted' => $filterSlipTotals($afterSnapshot ?? [], 'effective_slips_after'),
            ];

            unset($correction['beforeSnapshotCiphertext'], $correction['afterSnapshotCiphertext']);
        }
        unset($correction);

        return Inertia::render('workspaces/payroll/corrections/index', [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => (string) $workspace->name,
                'currency' => $organization->currency,
                'currencyPrecision' => (int) ($organization->currency_precision ?? 2),
                'timezone' => $timezone,
            ],
            'currentUserId' => (int) $request->user()->getKey(),
            'canManage' => $canManage,
            'canPostLedger' => $canPostLedger,
            'runs' => $runs,
            'selectedRunId' => $selectedRun === null ? null : (int) $selectedRun['id'],
            'selectedRun' => $selectedRun,
            'effectiveJournalId' => $effectiveJournalId,
            'slips' => $slips,
            'accounts' => $accounts,
            'corrections' => $corrections,
            'correctionLines' => $correctionLines,
            'events' => $events,
        ]);
    }

    public function store(
        Workspace $workspace,
        Request $request,
        PayrollRunCorrectionService $corrections,
    ): RedirectResponse {
        $correction = $corrections->create($workspace, $request->user(), $request->all());

        return back()->with('success', 'پیش‌نویس اصلاحیه حقوق ایجاد شد؛ اجرای اصلی و فیش‌های صادرشده دست‌نخورده باقی ماندند. شناسه اصلاحیه #'.$correction->getKey());
    }

    public function cancel(
        Workspace $workspace,
        int $correction,
        Request $request,
        PayrollRunCorrectionService $service,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $service->cancelDraft($workspace, $request->user(), $correction, $data['reason']);

        return back()->with('success', 'پیش‌نویس اصلاحیه با حفظ ردیف‌ها و دلیل لغو در تاریخچه لغو شد.');
    }

    public function submit(
        Workspace $workspace,
        int $correction,
        Request $request,
        PayrollRunCorrectionService $service,
    ): RedirectResponse {
        $service->submit($workspace, $request->user(), $correction);

        return back()->with('success', 'اصلاحیه برای بررسی مستقل ارسال شد.');
    }

    public function approve(
        Workspace $workspace,
        int $correction,
        Request $request,
        PayrollRunCorrectionService $service,
    ): RedirectResponse {
        $service->approve($workspace, $request->user(), $correction);

        return back()->with('success', 'اصلاحیه توسط بررسی‌کننده مستقل تأیید شد.');
    }

    public function reject(
        Workspace $workspace,
        int $correction,
        Request $request,
        PayrollRunCorrectionService $service,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $service->reject($workspace, $request->user(), $correction, $data['reason']);

        return back()->with('success', 'اصلاحیه رد شد و دلیل در تاریخچه نگهداری شد.');
    }

    public function post(
        Workspace $workspace,
        int $correction,
        Request $request,
        PayrollRunCorrectionService $service,
    ): RedirectResponse {
        $service->post($workspace, $request->user(), $correction);

        return back()->with('success', 'ثبت قبلی به‌صورت معکوس برگشت و سند جایگزین متوازن در دفترکل ثبت شد.');
    }

    /**
     * Decrypt a stored correction snapshot without exposing its ciphertext to
     * Inertia. Invalid legacy snapshots are omitted rather than breaking review.
     *
     * @return array<string, mixed>|null
     */
    private function decryptSnapshot(mixed $stored): ?array
    {
        if (is_string($stored)) {
            try {
                $stored = json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                return null;
            }
        }

        if (! is_array($stored) || ! is_string($stored['ciphertext'] ?? null)) {
            return null;
        }

        try {
            $decoded = json_decode(
                Crypt::decryptString($stored['ciphertext']),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );

            return is_array($decoded) ? $decoded : null;
        } catch (\Throwable) {
            return null;
        }
    }
}

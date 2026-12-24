<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Projects\ProjectAccountingService;
use App\Support\Operations\Decimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ProjectAccountingController extends Controller
{
    public function __construct(private readonly ProjectAccountingService $projects) {}

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    public function index(Request $request, int $workspace): Response
    {
        return Inertia::render('workspaces/projects/index', $this->projects->pageData($workspace, $this->actor($request)));
    }

    public function exportSelected(Request $request, int $workspace): StreamedResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        $projects = $this->projects->exportSelectedProjects(
            $workspace,
            $this->actor($request),
            array_map('intval', $data['ids']),
        );

        $labels = [
            'fa' => ['کد', 'عنوان پروژه', 'کارفرما', 'پیمانکار', 'محل', 'تاریخ شروع', 'تاریخ پایان', 'بودجه', 'ارز', 'وضعیت'],
            'en' => ['Code', 'Project title', 'Client', 'Contractor', 'Location', 'Start date', 'End date', 'Budget', 'Currency', 'Status'],
            'zh' => ['编号', '项目名称', '客户', '承包商', '地点', '开始日期', '结束日期', '预算', '货币', '状态'],
            'fr' => ['Code', 'Nom du projet', 'Client', 'Entrepreneur', 'Lieu', 'Date de début', 'Date de fin', 'Budget', 'Devise', 'Statut'],
            'ru' => ['Код', 'Название проекта', 'Заказчик', 'Подрядчик', 'Местоположение', 'Дата начала', 'Дата окончания', 'Бюджет', 'Валюта', 'Статус'],
        ];
        $headers = $labels[app()->getLocale()] ?? $labels['fa'];

        return response()->streamDownload(
            static function () use ($projects, $headers): void {
                echo "\xEF\xBB\xBF";
                $output = fopen('php://output', 'wb');

                if ($output === false) {
                    return;
                }

                $safeCell = static function (mixed $value): mixed {
                    if (! is_string($value)) {
                        return $value;
                    }

                    return preg_match('/^[\s]*[=+\-@]/u', $value) === 1
                        ? "'".$value
                        : $value;
                };

                fputcsv($output, $headers, ',', '"', '');
                foreach ($projects as $project) {
                    $budgetAmount = $project->budget_amount === null
                        ? null
                        : Decimal::add((string) $project->budget_amount, '0');

                    fputcsv($output, array_map($safeCell, [
                        $project->code,
                        $project->title,
                        $project->client_name,
                        $project->contractor_name,
                        $project->location,
                        $project->starts_on,
                        $project->ends_on,
                        $budgetAmount,
                        $project->currency,
                        $project->status,
                    ]), ',', '"', '');
                }

                fclose($output);
            },
            'lenya-projects-'.now()->format('Ymd-His').'.csv',
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'private, no-store',
            ],
        );
    }

    public function dashboard(Request $request, int $workspace, int $project): Response
    {
        return Inertia::render('workspaces/projects/show', [
            'workspaceId' => $workspace,
            ...$this->projects->dashboard($workspace, $project, $this->actor($request)),
        ]);
    }

    public function createProject(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'client_party_id' => ['nullable', 'integer', 'min:1'],
            'contractor_party_id' => ['nullable', 'integer', 'min:1'],
            'cost_center_id' => ['nullable', 'integer', 'min:1'],
            'location' => ['nullable', 'string', 'max:255'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'budget_amount' => ['required', 'numeric', 'gte:0'],
            'currency' => ['required', 'string', 'size:3'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $id = $this->projects->createProject($workspace, $this->actor($request), $data);

        return back()->with('success', 'پروژه ثبت شد.')->with('createdProjectId', $id);
    }

    public function createContract(Request $request, int $workspace, int $project): RedirectResponse
    {
        $data = $request->validate([
            'contract_number' => ['required', 'string', 'max:80'],
            'contract_type' => ['required', 'in:main,subcontract'],
            'counterparty_party_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $id = $this->projects->createContract($workspace, $project, $this->actor($request), $data);

        return back()->with('success', 'قرارداد ثبت شد.')->with('createdContractId', $id);
    }

    public function createContractRevision(Request $request, int $workspace, int $contract): RedirectResponse
    {
        $data = $request->validate([
            'contract_amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['required', 'string', 'size:3'],
            'advance_percent' => ['nullable', 'numeric', 'between:0,100'],
            'retention_percent' => ['nullable', 'numeric', 'between:0,100'],
            'guarantee_amount' => ['nullable', 'numeric', 'gte:0'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'terms' => ['nullable', 'string', 'max:10000'],
            'change_summary' => ['nullable', 'string', 'max:500'],
            'milestones' => ['nullable', 'array', 'max:100'],
            'milestones.*.title' => ['required_with:milestones', 'string', 'max:180'],
            'milestones.*.amount' => ['required_with:milestones', 'numeric', 'gt:0'],
            'milestones.*.planned_on' => ['nullable', 'date'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $id = $this->projects->createContractRevision($workspace, $contract, $this->actor($request), $data);

        return back()->with('success', 'نسخه قرارداد ثبت شد.')->with('createdRevisionId', $id);
    }

    public function approveContractRevision(Request $request, int $workspace, int $revision): RedirectResponse
    {
        $this->projects->approveContractRevision($workspace, $revision, $this->actor($request));

        return back()->with('success', 'نسخه قرارداد تأیید شد.');
    }

    public function cancelContractRevision(Request $request, int $workspace, int $revision): RedirectResponse
    {
        $this->projects->cancelContractRevision($workspace, $revision, $this->actor($request));

        return back()->with('success', 'پیش‌نویس نسخه قرارداد لغو شد و در تاریخچه باقی ماند.');
    }

    public function issueContractGuarantee(Request $request, int $workspace, int $contract): RedirectResponse
    {
        $data = $request->validate([
            'contract_revision_id' => ['required', 'integer', 'min:1'],
            'guarantee_type' => ['required', 'in:advance,performance,retention,other'],
            'instrument_type' => ['required', 'in:bank_guarantee,cash,check,promissory_note,other'],
            'reference_number' => ['required', 'string', 'max:100'],
            'issuer_name' => ['required', 'string', 'max:180'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'document_id' => ['nullable', 'integer', 'min:1'],
            'contract_milestone_id' => ['nullable', 'integer', 'min:1'],
            'issued_on' => ['required', 'date'],
            'expires_on' => ['required', 'date', 'after_or_equal:issued_on'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);

        $id = $this->projects->issueContractGuarantee($workspace, $contract, $this->actor($request), $data);

        return back()->with('success', 'ضمانت قرارداد ثبت شد.')->with('createdGuaranteeId', $id);
    }

    public function releaseContractGuarantee(Request $request, int $workspace, int $guarantee): RedirectResponse
    {
        $data = $request->validate([
            'release_note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->projects->releaseContractGuarantee(
            $workspace,
            $guarantee,
            $this->actor($request),
            $data['release_note'] ?? null,
        );

        return back()->with('success', 'ضمانت قرارداد آزاد شد.');
    }

    public function createWbsRevision(Request $request, int $workspace, int $project): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $id = $this->projects->createWbsRevision($workspace, $project, $this->actor($request), $data);

        return back()->with('success', 'نسخه جدید ساختار شکست به‌صورت پیش‌نویس ایجاد شد.')->with('createdWbsRevisionId', $id);
    }

    public function cancelWbsRevision(Request $request, int $workspace, int $revision): RedirectResponse
    {
        $this->projects->cancelWbsRevision($workspace, $revision, $this->actor($request));

        return back()->with('success', 'پیش‌نویس ساختار شکست لغو شد و مراحل و تاریخچه آن حفظ شدند.');
    }

    public function createStage(Request $request, int $workspace, int $project): RedirectResponse
    {
        $data = $request->validate([
            'wbs_revision_id' => ['nullable', 'integer', 'min:1'],
            'parent_stage_id' => ['nullable', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:180'],
            'weight_percent' => ['required', 'numeric', 'between:0,100'],
            'budget_amount' => ['required', 'numeric', 'gte:0'],
            'planned_start_on' => ['nullable', 'date'],
            'planned_finish_on' => ['nullable', 'date', 'after_or_equal:planned_start_on'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $id = $this->projects->createStage($workspace, $project, $this->actor($request), $data);

        return back()->with('success', 'مرحله پروژه ثبت شد.')->with('createdStageId', $id);
    }

    public function updateStage(Request $request, int $workspace, int $project, int $stage): RedirectResponse
    {
        $data = $request->validate([
            'parent_stage_id' => ['nullable', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:180'],
            'weight_percent' => ['required', 'numeric', 'between:0,100'],
            'budget_amount' => ['required', 'numeric', 'gte:0'],
            'planned_start_on' => ['nullable', 'date'],
            'planned_finish_on' => ['nullable', 'date', 'after_or_equal:planned_start_on'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $this->projects->updateStage($workspace, $project, $stage, $this->actor($request), $data);

        return back()->with('success', 'تغییرات مرحله در نسخه پیش‌نویس ثبت شد.');
    }

    public function assignStage(Request $request, int $workspace, int $project, int $stage): RedirectResponse
    {
        $data = $request->validate([
            'assignee_user_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $this->projects->assignStage(
            $workspace,
            $project,
            $stage,
            $this->actor($request),
            isset($data['assignee_user_id']) ? (int) $data['assignee_user_id'] : null,
        );

        return back()->with('success', 'مسئول مرحله به‌روزرسانی شد.');
    }

    public function approveStageWeights(Request $request, int $workspace, int $project): RedirectResponse
    {
        $data = $request->validate([
            'wbs_revision_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $this->projects->approveStageWeights(
            $workspace,
            $project,
            $this->actor($request),
            isset($data['wbs_revision_id']) ? (int) $data['wbs_revision_id'] : null,
        );

        return back()->with('success', 'نسخه ساختار شکست و وزن مراحل نهایی تأیید شد.');
    }

    public function submitProgress(Request $request, int $workspace, int $project): RedirectResponse
    {
        $data = $request->validate([
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'correction_of_id' => ['nullable', 'integer', 'min:1'],
            'summary' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.stage_id' => ['required', 'integer', 'min:1'],
            'items.*.physical_progress_percent' => ['required', 'numeric', 'between:0,100'],
            'items.*.financial_progress_percent' => ['required', 'numeric', 'between:0,100'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $id = $this->projects->submitProgressReport($workspace, $project, $this->actor($request), $data);

        return back()->with('success', 'گزارش پیشرفت ارسال شد.')->with('createdProgressReportId', $id);
    }

    public function rejectProgress(Request $request, int $workspace, int $report): RedirectResponse
    {
        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $this->projects->rejectProgressReport(
            $workspace,
            $report,
            $this->actor($request),
            $data['rejection_reason'],
        );

        return back()->with('success', 'گزارش پیشرفت با حفظ سابقه برای اصلاح برگشت داده شد.');
    }

    public function approveProgress(Request $request, int $workspace, int $report): RedirectResponse
    {
        $this->projects->approveProgressReport($workspace, $report, $this->actor($request));

        return back()->with('success', 'گزارش پیشرفت با محاسبه وزنی تأیید شد.');
    }

    public function createDailyLog(Request $request, int $workspace, int $project): RedirectResponse
    {
        $data = $request->validate([
            'stage_id' => ['nullable', 'integer', 'min:1'],
            'log_date' => ['required', 'date'],
            'work_description' => ['required', 'string', 'max:10000'],
            'issues' => ['nullable', 'string', 'max:3000'],
            'weather' => ['nullable', 'string', 'max:255'],
            'workforce_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $this->projects->createDailyLog($workspace, $project, $this->actor($request), $data);

        return back()->with('success', 'گزارش روزانه پروژه ثبت شد.');
    }

    public function recordTransaction(Request $request, int $workspace, int $project): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:income,expense'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['required', 'string', 'size:3'],
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'category_id' => ['required', 'integer', 'min:1'],
            'description' => ['required', 'string', 'max:500'],
            'occurred_at' => ['required', 'date'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $this->projects->recordProjectTransaction($workspace, $project, $this->actor($request), $data);

        return back()->with('success', 'سند مالی پروژه در دفترکل مشترک ثبت شد.');
    }

    public function createValuation(Request $request, int $workspace, int $project, int $contract): RedirectResponse
    {
        $data = $request->validate([
            'contract_revision_id' => ['nullable', 'integer', 'min:1'],
            'valuation_type' => ['required', 'in:interim,final'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'due_on' => ['nullable', 'date'],
            'correction_of_id' => ['nullable', 'integer', 'min:1'],
            'advance_recovery' => ['nullable', 'numeric', 'gte:0'],
            'retention_amount' => ['nullable', 'numeric', 'gte:0'],
            'deductions_amount' => ['nullable', 'numeric', 'gte:0'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.stage_id' => ['nullable', 'integer', 'min:1'],
            'items.*.contract_milestone_id' => ['nullable', 'integer', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_rate' => ['required', 'numeric', 'gte:0'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $id = $this->projects->createValuation($workspace, $project, $contract, $this->actor($request), $data);

        return back()->with('success', 'صورت‌وضعیت پیش‌نویس ثبت شد.')->with('createdValuationId', $id);
    }

    public function cancelValuationDraft(Request $request, int $workspace, int $valuation): RedirectResponse
    {
        $this->projects->cancelValuationDraft($workspace, $valuation, $this->actor($request));

        return back()->with('success', 'پیش‌نویس صورت‌وضعیت لغو شد؛ سابقه آن حفظ و ظرفیت اصلاحیه آزاد شد.');
    }

    public function approveValuation(Request $request, int $workspace, int $valuation): RedirectResponse
    {
        $this->projects->approveValuation($workspace, $valuation, $this->actor($request));

        return back()->with('success', 'صورت‌وضعیت تأیید و سند حسابداری در دفترکل مشترک ثبت شد.');
    }

    public function settleValuation(Request $request, int $workspace, int $valuation): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'received_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $this->projects->recordValuationSettlement($workspace, $valuation, $this->actor($request), $data);

        return back()->with('success', 'تسویه صورت‌وضعیت در دفترکل مشترک ثبت شد.');
    }

    public function releaseValuationRetention(Request $request, int $workspace, int $valuation): RedirectResponse
    {
        $data = $request->validate([
            'release_note' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $this->projects->releaseValuationRetention(
            $workspace,
            $valuation,
            $this->actor($request),
            $data['release_note'],
        );

        return back()->with('success', 'آزادسازی سپرده با سابقه حسابرسی ثبت شد.');
    }

    public function allocateLedgerEntry(Request $request, int $workspace, int $project, int $entry): RedirectResponse
    {
        $data = $request->validate([
            'allocation_type' => ['required', 'in:income,expense'],
            'allocated_amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['required', 'string', 'size:3'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $this->projects->allocateLedgerEntry($workspace, $project, $entry, $this->actor($request), $data);

        return back()->with('success', 'سند دفترکل به پروژه تخصیص یافت.');
    }

    public function uploadDocument(Request $request, int $workspace, int $project): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:pdf,jpg,jpeg,png,docx,xlsx'],
            'progress_report_id' => ['nullable', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100'],
        ]);
        $this->projects->attachDocument(
            $workspace,
            $project,
            $this->actor($request),
            $data['file'],
            $data['idempotency_key'],
            isset($data['progress_report_id']) ? (int) $data['progress_report_id'] : null,
        );

        return back()->with('success', 'مدرک به پرونده پروژه اضافه شد.');
    }

    public function downloadDocument(Request $request, int $workspace, int $document): StreamedResponse
    {
        $row = $this->projects->documentDownload($workspace, $document, $this->actor($request));
        $stream = $row['verified_stream'] ?? null;
        abort_unless(is_resource($stream), 404);

        return response()->streamDownload(
            static function () use ($stream): void {
                try {
                    fpassthru($stream);
                } finally {
                    fclose($stream);
                }
            },
            (string) $row['original_name'],
            [
                'Content-Type' => (string) $row['mime_type'],
                'Content-Length' => (string) $row['size_bytes'],
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        );
    }

    public function periodReport(Request $request, int $workspace): Response
    {
        $data = $request->validate([
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
        ]);

        return Inertia::render('workspaces/projects/report', [
            'workspaceId' => $workspace,
            'filters' => $data,
            'rows' => $this->projects->periodReport($workspace, $this->actor($request), $data['starts_on'], $data['ends_on']),
        ]);
    }
}

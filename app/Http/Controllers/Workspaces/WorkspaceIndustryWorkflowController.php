<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\IndustryWorkflowItem;
use App\Models\Workspace;
use App\Services\IndustryWorkflows\WorkspaceIndustryWorkflowService;
use App\Support\IndustryWorkflows\IndustryWorkflowCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class WorkspaceIndustryWorkflowController extends Controller
{
    public function workspaceEntry(
        Request $request,
        Workspace $workspace,
        WorkspaceIndustryWorkflowService $service,
    ): RedirectResponse {
        $branchId = $service->workspaceEntryBranchId((int) $workspace->getKey(), $request->user());

        abort_unless($branchId !== null, 404);

        return to_route('workspaces.industry-workflows.show', [
            'workspace' => $workspace->getKey(),
            'branch' => $branchId,
        ]);
    }

    public function show(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): InertiaResponse {
        $definition = $service->definition($workspace, $branch, $request->user());
        $recordTypes = array_keys($definition['record_types']);
        $statuses = array_values(array_unique(array_merge(
            ...array_map(
                static fn (array $record): array => array_keys($record['statuses']),
                array_values($definition['record_types']),
            ),
        )));
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'record_type' => ['nullable', 'string', Rule::in($recordTypes)],
            'status' => ['nullable', 'string', Rule::in($statuses)],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        return Inertia::render(
            'workspaces/industry-workflows/index',
            $service->pageData($workspace, $branch, $request->user(), $filters),
        );
    }

    public function report(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): InertiaResponse {
        return Inertia::render(
            'workspaces/industry-workflows/reports',
            $service->reportData($workspace, $branch, $request->user()),
        );
    }

    public function exportDistributionFulfilment(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): StreamedResponse {
        $report = $service->reportData($workspace, $branch, $request->user());

        if (($report['definition']['key'] ?? null) !== 'distribution'
            || ! is_array($report['distributionFulfilment'] ?? null)) {
            abort(404);
        }

        $rows = $report['distributionFulfilment']['recentRuns'] ?? [];

        return response()->streamDownload(function () use ($rows): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            $safe = static function (mixed $value): string {
                $text = (string) ($value ?? '');

                return preg_match('/^[\\t\\r\\n ]*[=+\\-@]/u', $text) === 1
                    ? "'".$text
                    : $text;
            };
            $flag = static fn (?bool $value): string => match ($value) {
                true => 'بله',
                false => 'خیر',
                null => 'نامشخص',
            };

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, [
                'مرجع سری ارسال',
                'مسیر',
                'وضعیت سری ارسال',
                'توقف مورد انتظار',
                'توقف ثبت‌شده',
                'سفارش‌های متصل',
                'توقف بدون پیوند معتبر',
                'توقف باز',
                'تحویل کامل',
                'تحویل جزئی',
                'برگشت به مبدأ',
                'مانیفست تعریف شده',
                'مانیفست معتبر',
                'مانیفست کامل',
                'سفارش مفقود در توقف‌ها',
                'توالی توقف کامل',
                'محدودیت snapshot',
                'آخرین تغییر',
            ]);

            foreach ($rows as $row) {
                $manifestConfigured = $row['manifestConfigured'] ?? null;
                $manifestStatus = $manifestConfigured === null
                    ? 'نامشخص'
                    : (! $manifestConfigured
                        ? 'ثبت نشده'
                        : (($row['manifestValid'] ?? false) !== true
                            ? 'نامعتبر'
                            : match ($row['manifestComplete'] ?? null) {
                                true => 'کامل',
                                false => 'ناقص',
                                null => 'نامشخص',
                            }));

                fputcsv($stream, [
                    $safe($row['reference'] ?? ''),
                    $safe($row['routeName'] ?? ''),
                    $safe($row['statusLabel'] ?? ''),
                    (int) ($row['expectedStopCount'] ?? 0),
                    (int) ($row['registeredStopCount'] ?? 0),
                    $row['linkedOrderCount'] === null ? '' : (int) $row['linkedOrderCount'],
                    $row['unlinkedStopCount'] === null ? '' : (int) $row['unlinkedStopCount'],
                    (int) ($row['openStopCount'] ?? 0),
                    (int) ($row['deliveredStopCount'] ?? 0),
                    (int) ($row['partiallyDeliveredStopCount'] ?? 0),
                    (int) ($row['returnedStopCount'] ?? 0),
                    $flag($manifestConfigured),
                    $flag($row['manifestValid'] ?? null),
                    $safe($manifestStatus),
                    $row['missingManifestOrders'] === null ? '' : (int) $row['missingManifestOrders'],
                    $flag((bool) ($row['stopSetComplete'] ?? false)),
                    $flag((bool) ($row['snapshotTruncated'] ?? false)),
                    $safe($row['updatedAt'] ?? ''),
                ]);
            }

            fclose($stream);
        }, 'distribution-fulfilment-report.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportReport(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): StreamedResponse {
        $export = $service->reportExportData($workspace, $branch, $request->user());

        if ($export['count'] > 5000) {
            throw ValidationException::withMessages([
                'export' => 'تعداد پرونده‌ها بیش از سقف ۵۰۰۰ ردیف است؛ از فهرست و فیلترهای محدودتر استفاده کنید.',
            ]);
        }

        $recordTypes = $export['recordTypes'];
        $detailFieldsByType = [];
        foreach ($recordTypes as $recordType => $recordDefinition) {
            $allowlistedFields = IndustryWorkflowCatalog::reportExportFields(
                (string) $export['domainKey'],
                (string) $recordType,
            );

            // Apply the service's permission-filtered schema after consulting
            // the central allowlist. Re-loading the full schema here would
            // reintroduce fields that reportExportData intentionally removed.
            $detailFieldsByType[$recordType] = array_intersect_key(
                $allowlistedFields,
                $recordDefinition['fields'] ?? [],
            );
        }

        return response()->streamDownload(function () use ($export, $recordTypes, $detailFieldsByType): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            $safe = static function (mixed $value): string {
                $text = (string) ($value ?? '');

                return preg_match('/^[\\t\\r\\n ]*[=+\\-@]/u', $text) === 1
                    ? "'".$text
                    : $text;
            };

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, [
                'نوع پرونده',
                'کد مرجع',
                'عنوان',
                'وضعیت',
                'زمان برنامه‌ریزی',
                'سررسید',
                'تعداد',
                'واحد',
                'جزئیات تخصصی مجاز',
                'زمان ثبت',
                'آخرین تغییر',
            ]);

            foreach ($export['query']->cursor() as $item) {
                $type = $recordTypes[$item->record_type] ?? [];
                $status = $type['statuses'][$item->status] ?? $item->status;

                $details = is_array($item->details) ? $item->details : [];
                $detailParts = [];
                foreach ($detailFieldsByType[$item->record_type] ?? [] as $fieldKey => $fieldLabel) {
                    $value = $details[$fieldKey] ?? null;
                    if (! is_scalar($value)) {
                        continue;
                    }

                    $value = trim((string) $value);
                    if ($value !== '') {
                        $detailParts[] = $fieldLabel.': '.$value;
                    }
                }

                fputcsv($stream, [
                    $safe($type['label'] ?? $item->record_type),
                    $safe($item->reference),
                    $safe($item->title),
                    $safe($status),
                    $safe($item->scheduled_at),
                    $safe($item->due_on),
                    $safe($item->quantity),
                    $safe($item->unit),
                    $safe(implode(' | ', $detailParts)),
                    $safe($item->created_at),
                    $safe($item->updated_at),
                ]);
            }

            fclose($stream);
        }, 'industry-workflow-report.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): RedirectResponse {
        $definition = $service->definition($workspace, $branch, $request->user());
        $recordType = $request->input('record_type');

        if (! is_string($recordType) || ! isset($definition['record_types'][$recordType])) {
            throw ValidationException::withMessages([
                'record_type' => 'نوع پرونده برای این شغل معتبر نیست.',
            ]);
        }

        $validated = $request->validate([
            'record_type' => ['required', 'string'],
            ...IndustryWorkflowCatalog::createRules($definition['key'], $recordType),
        ]);

        $service->create($workspace, $branch, $request->user(), $validated);

        return back()->with('status', 'industry-workflow-created');
    }

    public function updateDetails(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        WorkspaceIndustryWorkflowService $service,
    ): RedirectResponse {
        $validated = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:20', 'max:100'],
            'details' => ['required', 'array'],
        ]);

        $service->updateDetails(
            $workspace,
            $branch,
            $item,
            $request->user(),
            $validated['details'],
            (int) $validated['revision'],
            $validated['idempotency_key'],
        );

        return back()->with('status', 'industry-workflow-updated');
    }

    public function updateDeliveryLines(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        WorkspaceIndustryWorkflowService $service,
    ): RedirectResponse {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:20', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.order_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity_delivered' => ['required', 'numeric', 'gte:0', 'decimal:0,4', 'max:100000000'],
        ]);

        $service->updateDistributionDeliveryLines(
            $workspace,
            $branch,
            $item,
            $request->user(),
            $data,
        );

        return back()->with('status', 'distribution-delivery-lines-updated');
    }

    public function transition(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        WorkspaceIndustryWorkflowService $service,
    ): RedirectResponse {
        $definition = $service->definition($workspace, $branch, $request->user());
        $validated = $request->validate([
            'to_status' => ['required', 'string', 'max:32'],
            'revision' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:20', 'max:100'],
            'reason' => $definition['key'] === 'medical_practice'
                ? ['prohibited']
                : ['nullable', 'string', 'max:1000'],
        ]);

        $service->transition(
            $workspace,
            $branch,
            $item,
            $request->user(),
            $validated['to_status'],
            (int) $validated['revision'],
            $validated['idempotency_key'],
            $validated['reason'] ?? null,
        );

        return back()->with('status', 'industry-workflow-transitioned');
    }
}

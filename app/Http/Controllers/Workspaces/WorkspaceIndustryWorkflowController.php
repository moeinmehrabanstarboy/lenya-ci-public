<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\IndustryWorkflowItem;
use App\Models\Workspace;
use App\Support\Operations\Decimal;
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

    public function exportDistributionDeliveryLines(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): StreamedResponse {
        $export = $service->distributionDeliveryLinesExportData(
            $workspace,
            $branch,
            $request->user(),
        );

        if ($export['count'] > 5000) {
            throw ValidationException::withMessages([
                'export' => 'تعداد ردیف‌های تحویل از سقف ۵۰۰۰ مورد بیشتر است؛ گزارش را در محدوده شعبه‌ای کوچک‌تر دریافت کنید.',
            ]);
        }

        return response()->streamDownload(function () use ($export): void {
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
            $statusLabel = static fn (string $status): string => match ($status) {
                'arrived' => 'رسیده به مقصد',
                'partially_delivered' => 'تحویل جزئی',
                'delivered' => 'تحویل کامل',
                'returned' => 'برگشت به مبدأ',
                'failed' => 'ناموفق',
                'cancelled' => 'لغوشده',
                default => $status,
            };

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, [
                'مرجع سری ارسال',
                'مرجع توقف',
                'ترتیب توقف',
                'وضعیت توقف',
                'شماره سفارش فروش',
                'SKU',
                'کالا',
                'مقدار سفارش',
                'تحویل این توقف',
                'مجموع تحویل همه توقف‌ها',
                'مرجوعی ثبت‌شده در فروش',
                'مانده قابل تعیین تکلیف',
                'واحد پایه کالا',
            ]);

            foreach ($export['query']->cursor() as $row) {
                $ordered = Decimal::add((string) $row->ordered_quantity, '0');
                $delivered = Decimal::add((string) $row->total_delivered_quantity, '0');
                $returned = Decimal::add((string) $row->returned_quantity, '0');
                $resolved = Decimal::add($delivered, $returned);
                $remaining = Decimal::compare($ordered, $resolved) > 0
                    ? Decimal::subtract($ordered, $resolved)
                    : '0.0000';

                fputcsv($stream, [
                    $safe($row->run_reference),
                    $safe($row->stop_reference),
                    $safe($row->stop_sequence),
                    $safe($statusLabel((string) $row->stop_status)),
                    $safe($row->order_number),
                    $safe($row->sku),
                    $safe($row->product_name),
                    $ordered,
                    Decimal::add((string) $row->stop_delivered_quantity, '0'),
                    $delivered,
                    $returned,
                    $remaining,
                    $safe($row->base_unit_symbol ?: $row->base_unit_name),
                ]);
            }

            fclose($stream);
        }, 'distribution-delivery-lines.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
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

    public function exportInsuranceOperationalEvidence(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): StreamedResponse {
        $report = $service->reportData($workspace, $branch, $request->user());

        if (
            ($report['definition']['key'] ?? null) !== 'insurance_agency'
            || ! is_array($report['insuranceAnalytics'] ?? null)
        ) {
            abort(404);
        }

        $analytics = $report['insuranceAnalytics'];

        return response()->streamDownload(function () use ($analytics): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['بخش', 'شاخص', 'تعداد']);
            $metrics = [
                'totalPolicies' => 'کل بیمه‌نامه‌ها',
                'activePolicies' => 'بیمه‌نامه فعال',
                'renewalDuePolicies' => 'در انتظار تمدید',
                'expiredPolicies' => 'منقضی در وضعیت ثبت‌شده',
                'expiringWithin30Days' => 'پایان اعتبار تا ۳۰ روز',
                'pastExpiryDate' => 'گذشته از تاریخ اعتبار',
                'invalidPolicyDates' => 'تاریخ اعتبار نامعتبر',
                'missingPolicyReference' => 'بدون مرجع بیمه‌نامه',
                'missingInsurerQuoteReference' => 'بدون مرجع پیشنهاد بیمه‌گر',
                'totalClaims' => 'کل پرونده‌های خسارت',
                'openClaims' => 'پرونده‌های خسارت باز',
                'submittedClaims' => 'ارسال‌شده به بیمه‌گر',
                'underReviewClaims' => 'در حال بررسی بیمه‌گر',
                'decisionRecordedClaims' => 'نتیجه ثبت‌شده',
                'missingDocumentationReference' => 'فاقد مرجع مستندات',
                'missingInsurerCaseReference' => 'فاقد مرجع پرونده بیمه‌گر',
                'missingInsurerDecisionReference' => 'فاقد مرجع تصمیم بیمه‌گر',
            ];

            foreach ($metrics as $key => $label) {
                fputcsv($stream, ['خلاصه', $label, (int) ($analytics[$key] ?? 0)]);
            }

            fclose($stream);
        }, 'insurance-operational-evidence.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportSportsOperationalEvidence(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): StreamedResponse {
        $report = $service->reportData($workspace, $branch, $request->user());

        if (
            ($report['definition']['key'] ?? null) !== 'sports_facility'
            || ! is_array($report['sportsAnalytics'] ?? null)
        ) {
            abort(404);
        }

        $analytics = $report['sportsAnalytics'];

        return response()->streamDownload(function () use ($analytics): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['بخش', 'شاخص', 'تعداد']);
            $metrics = [
                'totalMemberships' => 'کل عضویت‌ها',
                'activeMemberships' => 'عضویت فعال',
                'suspendedMemberships' => 'عضویت متوقف',
                'expiredMemberships' => 'عضویت منقضی',
                'expiringWithin30Days' => 'پایان عضویت تا ۳۰ روز',
                'missingMemberReference' => 'عضویت فعال بدون شناسه',
                'totalBookings' => 'کل رزروها',
                'confirmedBookings' => 'رزرو تأییدشده',
                'checkedInBookings' => 'حضور ثبت‌شده در رزرو',
                'completedBookings' => 'رزرو تکمیل‌شده',
                'cancelledBookings' => 'رزرو لغوشده',
                'overdueBookings' => 'رزرو عقب‌افتاده',
                'upcoming7Days' => 'رزرو تا ۷ روز آینده',
                'missingAttendanceReference' => 'رزرو بدون مرجع حضور',
                'totalAttendanceEntries' => 'کل ثبت‌های حضور',
                'presentEntries' => 'حاضر',
                'lateEntries' => 'با تأخیر',
            ];

            foreach ($metrics as $key => $label) {
                fputcsv($stream, ['خلاصه', $label, (int) ($analytics[$key] ?? 0)]);
            }

            fclose($stream);
        }, 'sports-operational-evidence.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportAutoServiceOperationalEvidence(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): StreamedResponse {
        $report = $service->reportData($workspace, $branch, $request->user());

        if (
            ($report['definition']['key'] ?? null) !== 'auto_service'
            || ! is_array($report['autoServiceAnalytics'] ?? null)
        ) {
            abort(404);
        }

        $analytics = $report['autoServiceAnalytics'];

        return response()->streamDownload(function () use ($analytics): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['بخش', 'شاخص', 'مقدار']);
            $metrics = [
                'totalOrders' => 'کل سفارش‌های سرویس',
                'openOrders' => 'سفارش‌های باز',
                'inService' => 'در حال خدمت',
                'qualityCheck' => 'کنترل کیفیت',
                'readyForDelivery' => 'آماده تحویل',
                'deliveredOrders' => 'تحویل‌شده',
                'missingInspectionEvidence' => 'فاقد مدرک بازبینی',
                'missingEstimateReference' => 'فاقد مرجع برآورد',
                'missingCustomerApprovalReference' => 'فاقد مرجع تأیید مشتری',
                'missingTechnicianReference' => 'فاقد مسئول فنی',
                'missingQualityCheckReference' => 'فاقد مرجع کنترل کیفیت',
                'missingDeliveryEvidence' => 'فاقد مدرک تحویل',
                'overduePromisedOrders' => 'موعد تحویل گذشته',
                'missingPromisedDate' => 'بدون تاریخ وعده تحویل',
                'invalidPromisedDate' => 'تاریخ وعده تحویل نامعتبر',
                'submittedLaborEntries' => 'ثبت زمان در انتظار تأیید',
                'approvedLaborEntries' => 'ثبت زمان تأییدشده',
                'invalidApprovedLaborEntries' => 'ثبت تأییدشده با زمان نامعتبر',
                'approvedLaborMinutes' => 'کل دقایق کار تأییدشده',
            ];

            foreach ($metrics as $key => $label) {
                fputcsv($stream, ['خلاصه', $label, (int) ($analytics[$key] ?? 0)]);
            }

            foreach (($analytics['approvedLaborByWorkType'] ?? []) as $workType) {
                fputcsv($stream, [
                    'نیروی کار',
                    (string) ($workType['label'] ?? 'فعالیت نامشخص').' — ثبت تأییدشده',
                    (int) ($workType['approvedEntries'] ?? 0),
                ]);
                fputcsv($stream, [
                    'نیروی کار',
                    (string) ($workType['label'] ?? 'فعالیت نامشخص').' — دقایق تأییدشده',
                    (int) ($workType['approvedMinutes'] ?? 0),
                ]);
            }

            fclose($stream);
        }, 'auto-service-operational-evidence.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportAfterSalesOperationalEvidence(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): StreamedResponse {
        $report = $service->reportData($workspace, $branch, $request->user());

        if (
            ($report['definition']['key'] ?? null) !== 'after_sales'
            || ! is_array($report['afterSalesAnalytics'] ?? null)
        ) {
            abort(404);
        }

        $analytics = $report['afterSalesAnalytics'];

        return response()->streamDownload(function () use ($analytics): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['بخش', 'شاخص', 'تعداد']);
            $metrics = [
                'totalCases' => 'کل درخواست‌ها',
                'openCases' => 'پرونده‌های باز',
                'awaitingParts' => 'در انتظار قطعه',
                'inService' => 'در حال خدمت',
                'readyForDelivery' => 'آماده تحویل',
                'missingWarrantyReference' => 'پرونده باز بدون مرجع ضمانت',
                'missingPurchaseReference' => 'پرونده باز بدون مرجع خرید',
                'replacementCases' => 'پرونده تعویض باز',
                'replacementMissingRmaReference' => 'تعویض باز بدون مرجع RMA',
            ];

            foreach ($metrics as $key => $label) {
                fputcsv($stream, ['خلاصه', $label, (int) ($analytics[$key] ?? 0)]);
            }

            fclose($stream);
        }, 'after-sales-operational-evidence.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportRecyclingOperationalEvidence(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): StreamedResponse {
        $report = $service->reportData($workspace, $branch, $request->user());

        if (
            ($report['definition']['key'] ?? null) !== 'recycling'
            || ! is_array($report['recyclingAnalytics'] ?? null)
        ) {
            abort(404);
        }

        $analytics = $report['recyclingAnalytics'];

        return response()->streamDownload(function () use ($analytics): void {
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
            fputcsv($stream, ['بخش', 'شاخص یا گروه', 'تعداد', 'وزن خالص ثبت‌شده', 'واحد']);

            $metrics = [
                'totalLots' => 'کل محموله‌ها',
                'receivedLots' => 'دریافت‌شده',
                'weighedLots' => 'وزن‌کشی ثبت‌شده',
                'gradedLots' => 'درجه‌بندی‌شده',
                'pricedLots' => 'قیمت توافق‌شده',
                'settledLots' => 'تسویه ثبت‌شده',
                'rejectedLots' => 'ردشده',
                'sourceReferenceMissing' => 'مرجع تأمین ناقص',
                'weighTicketReferenceMissing' => 'قبض باسکول ناقص',
                'qualityGradeMissing' => 'درجه کیفیت ناقص',
                'settlementEvidenceMissing' => 'مدرک تسویه ناقص',
                'invalidWeightRecords' => 'وزن نامعتبر',
            ];

            foreach ($metrics as $key => $label) {
                fputcsv($stream, [
                    'خلاصه',
                    $safe($label),
                    (int) ($analytics[$key] ?? 0),
                    '',
                    '',
                ]);
            }

            foreach (($analytics['qualityGradeCounts'] ?? []) as $grade => $count) {
                fputcsv($stream, [
                    'کیفیت',
                    $safe($grade === 'unspecified' ? 'بدون درجه' : 'درجه '.$grade),
                    (int) $count,
                    '',
                    '',
                ]);
            }

            foreach (($analytics['weightTotals'] ?? []) as $row) {
                fputcsv($stream, [
                    'وزن ثبت‌شده',
                    $safe($row['materialGroupLabel'] ?? ''),
                    (int) ($row['records'] ?? 0),
                    $safe($row['totalWeight'] ?? '0.0000'),
                    $safe($row['unit'] ?? ''),
                ]);
            }

            fclose($stream);
        }, 'recycling-operational-evidence.csv', [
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
        fwrite(STDERR, "INDUSTRY_DIAG_EXPORT_SERVICE_BEFORE\n");
        $export = $service->reportExportData($workspace, $branch, $request->user());
        fwrite(STDERR, "INDUSTRY_DIAG_EXPORT_SERVICE_AFTER\n");

        if ($export['count'] > 5000) {
            throw ValidationException::withMessages([
                'export' => 'تعداد پرونده‌ها بیش از سقف ۵۰۰۰ ردیف است؛ از فهرست و فیلترهای محدودتر استفاده کنید.',
            ]);
        }

        $recordTypes = $export['recordTypes'];
        $detailFieldsByType = $export['detailFieldsByType'];

        fwrite(STDERR, "INDUSTRY_DIAG_STREAM_RESPONSE_BEFORE\n");
        return response()->streamDownload(function () use ($export, $recordTypes, $detailFieldsByType): void {
            fwrite(STDERR, "INDUSTRY_DIAG_STREAM_CALLBACK_START\n");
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
                'وضعیت',
                'زمان برنامه‌ریزی',
                'سررسید',
                'تعداد',
                'واحد',
                'جزئیات تخصصی مجاز',
                'زمان ثبت',
                'آخرین تغییر',
            ]);

            fwrite(STDERR, "INDUSTRY_DIAG_STREAM_ROWS_START\n");
            foreach ($export['rows'] as $item) {
                $type = $recordTypes[$item->record_type] ?? [];
                $status = $type['statuses'][$item->status] ?? $item->status;

                $detailParts = [];
                foreach ($detailFieldsByType[$item->record_type] ?? [] as $fieldKey => $fieldLabel) {
                    $value = $item->{'detail_'.$fieldKey} ?? null;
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
            fwrite(STDERR, "INDUSTRY_DIAG_STREAM_CALLBACK_END\n");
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

    public function collectDeliveryStopPayment(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        IndustryWorkflowItem $item,
        WorkspaceIndustryWorkflowService $service,
    ): RedirectResponse {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'decimal:0,4'],
            'note' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $service->collectDistributionStopPayment(
            $workspace,
            $branch,
            $item,
            $request->user(),
            $validated,
        );

        return back()->with('success', 'دریافت وجه در مقصد و سند مالی سفارش ثبت شد.');
    }

    public function storeAutoServiceResource(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): RedirectResponse {
        $validated = $request->validate([
            'resource_type' => ['required', 'in:service_bay,technician'],
            'code' => ['required', 'string', 'min:2', 'max:64', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'capacity_units' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $service->createAutoServiceResource($workspace, $branch, $request->user(), $validated);

        return back()->with('success', 'منبع ظرفیت کارگاه ثبت شد؛ پیش از رزرو باید تقویم هفتگی آن را تنظیم کنید.');
    }

    public function updateAutoServiceResourceCalendar(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        int $resource,
        WorkspaceIndustryWorkflowService $service,
    ): RedirectResponse {
        $validated = $request->validate([
            'days' => ['required', 'array', 'size:7'],
            'days.*.weekday' => ['required', 'integer', 'between:1,7', 'distinct'],
            'days.*.is_working_day' => ['required', 'boolean'],
            'days.*.capacity_minutes' => ['required', 'integer', 'between:0,1440'],
            'days.*.shift_windows' => ['present', 'array', 'max:4'],
            'days.*.shift_windows.*.start_time' => ['required', 'regex:/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/'],
            'days.*.shift_windows.*.end_time' => ['required', 'regex:/^(?:(?:[01][0-9]|2[0-3]):[0-5][0-9]|24:00)$/'],
        ]);

        $service->configureAutoServiceResourceCalendar(
            $workspace,
            $branch,
            $resource,
            $request->user(),
            $validated,
        );

        return back()->with('success', 'تقویم هفتگی منبع ظرفیت به‌روزرسانی شد.');
    }

    public function exportBakeryOperationalEvidence(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): StreamedResponse {
        $report = $service->reportData($workspace, $branch, $request->user());

        if (($report['definition']['key'] ?? null) !== 'bakery_grains'
            || ! is_array($report['bakeryAnalytics'] ?? null)) {
            abort(404);
        }

        $analytics = $report['bakeryAnalytics'];
        $labels = [
            'totalBatches' => 'کل بچ‌های تولید',
            'plannedBatches' => 'برنامه‌ریزی‌شده',
            'preparingBatches' => 'در حال آماده‌سازی',
            'producedBatches' => 'تولیدشده',
            'qualityHoldBatches' => 'در انتظار کنترل کیفیت',
            'releasedBatches' => 'آزاد برای فروش',
            'soldBatches' => 'فروخته‌شده',
            'cancelledBatches' => 'لغوشده',
            'missingActualQuantity' => 'فاقد مقدار تولید واقعی',
            'missingQualityCheckReference' => 'فاقد مرجع کنترل کیفیت',
            'missingBestBefore' => 'فاقد تاریخ بهترین زمان مصرف',
            'expiredBatches' => 'گذشته از بهترین زمان مصرف',
            'expiresWithin7Days' => 'بهترین زمان مصرف تا ۷ روز',
            'expiresWithin8To30Days' => 'بهترین زمان مصرف از ۸ تا ۳۰ روز',
            'invalidBestBeforeDates' => 'تاریخ بهترین زمان مصرف نامعتبر',
        ];
        $rows = [];
        foreach ($labels as $key => $label) {
            $rows[] = ['خلاصه', $label, (string) ($analytics[$key] ?? 0), ''];
        }

        foreach ($analytics['totalsByUnit'] ?? [] as $unitTotals) {
            $unit = (string) ($unitTotals['unit'] ?? '');
            foreach ([
                'plannedQuantity' => 'مقدار برنامه‌ریزی‌شده',
                'actualQuantity' => 'مقدار تولید واقعی',
                'wasteQuantity' => 'مقدار ضایعات',
            ] as $key => $label) {
                $rows[] = ['جمع مقدار به تفکیک واحد', $label, (string) ($unitTotals[$key] ?? '0.0000'), $unit];
            }
        }

        return $this->aggregateEvidenceCsv($rows, 'bakery-operational-evidence.csv');
    }

    public function exportWoodMdfOperationalEvidence(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): StreamedResponse {
        $report = $service->reportData($workspace, $branch, $request->user());

        if (($report['definition']['key'] ?? null) !== 'wood_mdf'
            || ! is_array($report['woodMdfAnalytics'] ?? null)) {
            abort(404);
        }

        $analytics = $report['woodMdfAnalytics'];
        $labels = [
            'totalJobs' => 'کل سفارش‌های ساخت',
            'draftJobs' => 'پیش‌نویس',
            'measuredJobs' => 'اندازه‌گیری‌شده',
            'plannedJobs' => 'برنامه‌ریزی‌شده',
            'quotedJobs' => 'پیش‌فاکتور ثبت‌شده',
            'approvedJobs' => 'تأییدشده',
            'inProductionJobs' => 'در حال ساخت',
            'assembledJobs' => 'مونتاژشده',
            'deliveredJobs' => 'تحویل‌شده',
            'cancelledJobs' => 'لغوشده',
            'totalSheets' => 'مجموع ورق‌های ثبت‌شده',
            'missingQuotationReference' => 'فاقد مرجع پیش‌فاکتور',
            'missingCustomerApprovalReference' => 'فاقد مرجع تأیید مشتری',
            'missingMaterialIssueReference' => 'فاقد مرجع حواله مواد',
            'missingQualityCheckReference' => 'فاقد مرجع کنترل کیفیت',
            'missingDeliveryEvidence' => 'فاقد مدرک تحویل',
        ];
        $rows = [];
        foreach ($labels as $key => $label) {
            $rows[] = ['خلاصه', $label, (string) ($analytics[$key] ?? 0), ''];
        }

        return $this->aggregateEvidenceCsv($rows, 'wood-mdf-operational-evidence.csv');
    }

    public function exportMedicalAdministrativeEvidence(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): StreamedResponse {
        $report = $service->reportData($workspace, $branch, $request->user());

        if (($report['definition']['key'] ?? null) !== 'medical_practice'
            || ! is_array($report['medicalAnalytics'] ?? null)) {
            abort(404);
        }

        $analytics = $report['medicalAnalytics'];
        $labels = [
            'totalAppointments' => 'کل نوبت‌های اداری',
            'scheduledAppointments' => 'برنامه‌ریزی‌شده',
            'confirmedAppointments' => 'تأییدشده',
            'checkedInAppointments' => 'مراجعه ثبت‌شده',
            'completedAppointments' => 'انجام‌شده',
            'noShowAppointments' => 'عدم حضور',
            'cancelledAppointments' => 'لغوشده',
            'overdueAppointments' => 'موعد گذشته و باز',
            'upcoming7Days' => 'نوبت در ۷ روز آینده',
            'missingConfirmationReference' => 'فاقد مرجع تأیید',
            'missingAttendanceReference' => 'فاقد مرجع حضور اداری',
            'invalidScheduleDates' => 'زمان نوبت نامعتبر',
        ];
        $rows = [];
        foreach ($labels as $key => $label) {
            $rows[] = ['خلاصه اداری', $label, (string) ($analytics[$key] ?? 0), ''];
        }

        return $this->aggregateEvidenceCsv($rows, 'medical-administrative-evidence.csv');
    }

    public function exportBeautyOperationalEvidence(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceIndustryWorkflowService $service,
    ): StreamedResponse {
        $report = $service->reportData($workspace, $branch, $request->user());

        if (($report['definition']['key'] ?? null) !== 'beauty_clinic'
            || ! is_array($report['beautyAnalytics'] ?? null)) {
            abort(404);
        }

        $analytics = $report['beautyAnalytics'];
        $labels = [
            'totalAppointments' => 'کل رزروهای خدمت',
            'scheduledAppointments' => 'برنامه‌ریزی‌شده',
            'confirmedAppointments' => 'تأییدشده',
            'checkedInAppointments' => 'مراجعه ثبت‌شده',
            'inServiceAppointments' => 'در حال ارائه خدمت',
            'completedAppointments' => 'تکمیل‌شده',
            'cancelledAppointments' => 'لغوشده',
            'overdueAppointments' => 'موعد گذشته و باز',
            'upcoming7Days' => 'رزرو در ۷ روز آینده',
            'missingConsentReference' => 'فاقد مرجع رضایت در مرحله خدمت',
            'missingCompletionReference' => 'فاقد مرجع تکمیل خدمت',
            'invalidScheduleDates' => 'زمان رزرو نامعتبر',
            'totalPackages' => 'کل بسته‌های خدمت',
            'activePackages' => 'بسته فعال',
            'pausedPackages' => 'بسته متوقف',
            'consumedPackages' => 'بسته استفاده‌شده',
            'expiredPackages' => 'بسته منقضی',
            'packagesExpiringWithin30Days' => 'بسته با اعتبار تا ۳۰ روز',
            'missingPackageExpiryDate' => 'بسته فعال بدون تاریخ اعتبار',
            'invalidPackageExpiryDates' => 'تاریخ اعتبار نامعتبر',
        ];
        $rows = [];
        foreach ($labels as $key => $label) {
            $rows[] = ['خلاصه اداری', $label, (string) ($analytics[$key] ?? 0), ''];
        }

        return $this->aggregateEvidenceCsv($rows, 'beauty-operational-evidence.csv');
    }

    private function aggregateEvidenceCsv(array $rows, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            $safe = static function (mixed $value): string {
                $text = (string) ($value ?? '');

                return preg_match('/^[\t\r\n ]*[=+\-@]/u', $text) === 1
                    ? "'".$text
                    : $text;
            };

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['بخش', 'شاخص', 'مقدار', 'واحد']);
            foreach ($rows as $row) {
                fputcsv($stream, array_map($safe, array_pad(array_slice($row, 0, 4), 4, '')));
            }

            fclose($stream);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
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

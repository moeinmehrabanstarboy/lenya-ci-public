<?php

namespace App\Http\Controllers\PersonalFinance;

use App\Http\Controllers\Controller;
use App\Services\Financial\BuildFinancialReport;
use App\Services\Financial\BuildPersonalFinanceReport;
use App\Support\Calendar\LocaleCalendar;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Inertia\Inertia;
use Inertia\Response;

class PersonalFinanceReportController extends Controller
{
    public function __invoke(
        Request $request,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
        BuildFinancialReport $buildReport,
        BuildPersonalFinanceReport $personalReport,
        LocaleCalendar $localeCalendar,
    ): Response {
        [, $workspace, $filters] = $this->context($request, $currentTenant, $authorization, $localeCalendar);
        $report = $buildReport->execute($workspace, $request->user(), $filters);
        $trends = $personalReport->execute($workspace, $request->user(), $filters);

        return Inertia::render('verticals/personal-finance/reports/index', [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'filters' => ['from' => $filters['from'], 'to' => $filters['to']],
            ...$report,
            ...$trends,
        ]);
    }

    public function export(
        Request $request,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
        BuildFinancialReport $buildReport,
        PersianCalendar $persianCalendar,
    ): StreamedResponse {
        [, $workspace, $filters] = $this->context($request, $currentTenant, $authorization, $persianCalendar);
        $report = $buildReport->execute($workspace, $request->user(), $filters);
        $filename = 'personal-finance-report-'.$filters['from'].'-'.$filters['to'].'.csv';

        return response()->streamDownload(function () use ($report): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                throw new \RuntimeException('Unable to open CSV output stream.');
            }

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['بخش', 'عنوان', 'نوع', 'واحد پول', 'مبلغ'], ',', '"', '');

            foreach ($report['summary'] as $row) {
                fputcsv($stream, ['خلاصه', 'درآمد', 'income', $row['currency'], $row['incomeTotal']], ',', '"', '');
                fputcsv($stream, ['خلاصه', 'هزینه', 'expense', $row['currency'], $row['expenseTotal']], ',', '"', '');
                fputcsv($stream, ['خلاصه', 'خالص', 'net', $row['currency'], $row['netTotal']], ',', '"', '');
            }

            foreach ($report['categories'] as $row) {
                fputcsv($stream, [
                    'دسته‌بندی',
                    $this->safeCsvText((string) $row['name']),
                    $row['type'],
                    $row['currency'],
                    $row['total'],
                ], ',', '"', '');
            }

            fclose($stream);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function context(
        Request $request,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
        LocaleCalendar $localeCalendar,
    ): array {
        $tenant = $currentTenant->require();
        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $authorization->assertCanManage($workspace, $tenant, $request->user());

        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $timezone = $workspace->organization?->timezone ?: (string) config('app.timezone', 'UTC');
        $today = now($timezone);
        $currentMonth = $localeCalendar->monthBounds(
            CarbonImmutable::instance($today),
            $timezone,
            app()->getLocale(),
        );
        $filters = [
            'from' => $validated['from'] ?? $currentMonth['start']->toDateString(),
            'to' => $validated['to'] ?? $today->toDateString(),
        ];

        if ($filters['from'] > $filters['to']) {
            throw ValidationException::withMessages([
                'to' => 'تاریخ پایان باید بعد از تاریخ شروع باشد.',
            ]);
        }

        return [$tenant, $workspace, $filters];
    }

    private function safeCsvText(string $value): string
    {
        return preg_match('/^[\s\p{Z}]*[=+\-@]/u', $value) === 1
            ? "'".$value
            : $value;
    }
}

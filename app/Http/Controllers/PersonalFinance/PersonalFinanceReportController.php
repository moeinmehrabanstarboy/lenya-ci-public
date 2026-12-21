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
        LocaleCalendar $localeCalendar,
    ): StreamedResponse {
        [, $workspace, $filters] = $this->context($request, $currentTenant, $authorization, $localeCalendar);
        $report = $buildReport->execute($workspace, $request->user(), $filters);
        $filename = 'personal-finance-report-'.$filters['from'].'-'.$filters['to'].'.csv';
        $labels = match (app()->getLocale()) {
            'en' => [
                'section' => 'Section', 'title' => 'Title', 'type' => 'Type',
                'currency' => 'Currency', 'amount' => 'Amount', 'summary' => 'Summary',
                'income' => 'Income', 'expense' => 'Expense', 'net' => 'Net',
                'category' => 'Category',
            ],
            'zh' => [
                'section' => '部分', 'title' => '标题', 'type' => '类型',
                'currency' => '货币', 'amount' => '金额', 'summary' => '汇总',
                'income' => '收入', 'expense' => '支出', 'net' => '净额',
                'category' => '类别',
            ],
            'fr' => [
                'section' => 'Section', 'title' => 'Intitulé', 'type' => 'Type',
                'currency' => 'Devise', 'amount' => 'Montant', 'summary' => 'Résumé',
                'income' => 'Revenus', 'expense' => 'Dépenses', 'net' => 'Net',
                'category' => 'Catégorie',
            ],
            'ru' => [
                'section' => 'Раздел', 'title' => 'Название', 'type' => 'Тип',
                'currency' => 'Валюта', 'amount' => 'Сумма', 'summary' => 'Итог',
                'income' => 'Доход', 'expense' => 'Расход', 'net' => 'Итого',
                'category' => 'Категория',
            ],
            default => [
                'section' => 'بخش', 'title' => 'عنوان', 'type' => 'نوع',
                'currency' => 'واحد پول', 'amount' => 'مبلغ', 'summary' => 'خلاصه',
                'income' => 'درآمد', 'expense' => 'هزینه', 'net' => 'خالص',
                'category' => 'دسته‌بندی',
            ],
        };

        return response()->streamDownload(function () use ($report, $labels): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                throw new \RuntimeException('Unable to open CSV output stream.');
            }

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, [
                $labels['section'],
                $labels['title'],
                $labels['type'],
                $labels['currency'],
                $labels['amount'],
            ], ',', '"', '');

            foreach ($report['summary'] as $row) {
                fputcsv($stream, [$labels['summary'], $labels['income'], 'income', $row['currency'], $row['incomeTotal']], ',', '"', '');
                fputcsv($stream, [$labels['summary'], $labels['expense'], 'expense', $row['currency'], $row['expenseTotal']], ',', '"', '');
                fputcsv($stream, [$labels['summary'], $labels['net'], 'net', $row['currency'], $row['netTotal']], ',', '"', '');
            }

            foreach ($report['categories'] as $row) {
                fputcsv($stream, [
                    $labels['category'],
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
            $message = match (app()->getLocale()) {
                'en' => 'The end date must be on or after the start date.',
                'zh' => '结束日期必须晚于或等于开始日期。',
                'fr' => 'La date de fin doit être postérieure ou égale à la date de début.',
                'ru' => 'Дата окончания должна быть не раньше даты начала.',
                default => 'تاریخ پایان باید بعد از تاریخ شروع باشد.',
            };

            throw ValidationException::withMessages(['to' => $message]);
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

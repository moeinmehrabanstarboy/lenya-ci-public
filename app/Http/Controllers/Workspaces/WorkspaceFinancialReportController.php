<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Workspace;
use App\Services\Financial\BuildFinancialReport;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkspaceFinancialReportController extends Controller
{
    public function __invoke(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
        BuildFinancialReport $buildReport,
    ): Response {
        $tenant = $currentTenant->require();
        $authorization->assertCanView($workspace, $tenant, $request->user(), 'reports.view');
        $branchScope = $authorization->branchScope($workspace, $tenant, $request->user());

        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey()),
            ],
        ]);

        if (
            ! empty($filters['from'])
            && ! empty($filters['to'])
            && $filters['from'] > $filters['to']
        ) {
            throw ValidationException::withMessages([
                'to' => 'تاریخ پایان باید بعد از تاریخ شروع باشد.',
            ]);
        }

        $report = $buildReport->execute(
            $workspace,
            $request->user(),
            $filters,
        );

        return Inertia::render('workspaces/financial-reports/index', [
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'defaultCurrency' => $workspace->organization?->currency,
                'isBusiness' => $workspace->isBusiness(),
            ],
            'filters' => [
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'branchId' => isset($filters['branch_id'])
                    ? (int) $filters['branch_id']
                    : null,
            ],
            'branches' => Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->when($branchScope !== null, function ($query) use ($branchScope): void {
                    if ($branchScope === []) {
                        $query->whereRaw('1 = 0');

                        return;
                    }

                    $query->whereIn('id', $branchScope);
                })
                ->orderBy('name')
                ->get(['id', 'name']),
            ...$report,
        ]);
    }

    public function export(
        Request $request,
        Workspace $workspace,
        CurrentTenant $currentTenant,
        FinancialAccountAuthorization $authorization,
        BuildFinancialReport $buildReport,
    ): StreamedResponse {
        $tenant = $currentTenant->require();
        $authorization->assertCanView($workspace, $tenant, $request->user(), 'reports.view');

        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey()),
            ],
        ]);

        if (
            ! empty($filters['from'])
            && ! empty($filters['to'])
            && $filters['from'] > $filters['to']
        ) {
            throw ValidationException::withMessages([
                'to' => 'تاریخ پایان باید بعد از تاریخ شروع باشد.',
            ]);
        }

        $report = $buildReport->execute($workspace, $request->user(), $filters);
        $period = ($filters['from'] ?? 'all').'-'.($filters['to'] ?? 'all');
        $filename = 'financial-report-'.$workspace->getKey().'-'.$period.'.csv';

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

            foreach ($report['baseSummaries'] as $row) {
                fputcsv($stream, ['خلاصه ارز مبنا', 'درآمد تجمیعی', 'income_base', $row['baseCurrency'], $row['incomeTotal']], ',', '"', '');
                fputcsv($stream, ['خلاصه ارز مبنا', 'هزینه تجمیعی', 'expense_base', $row['baseCurrency'], $row['expenseTotal']], ',', '"', '');
                fputcsv($stream, ['خلاصه ارز مبنا', 'سود / زیان تجمیعی', 'net_base', $row['baseCurrency'], $row['netTotal']], ',', '"', '');
                fputcsv($stream, ['کنترل تبدیل ارز', 'تراکنش ارزی فاقد Snapshot', 'missing_conversion_count', $row['baseCurrency'], $row['missingConversionCount']], ',', '"', '');
                fputcsv($stream, ['کنترل تبدیل ارز', 'ارز مبنا بر اساس تنظیم فعلی Workspace فرض شده', 'assumed_base_currency_count', $row['baseCurrency'], $row['assumedBaseCurrencyCount']], ',', '"', '');
            }

            foreach ($report['chartAccounts'] as $row) {
                fputcsv($stream, [
                    'حساب دفترکل',
                    $this->safeCsvText((string) $row['code'].' - '.$row['name']),
                    $row['type'],
                    $row['currency'],
                    $row['total'],
                ], ',', '"', '');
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

    private function safeCsvText(string $value): string
    {
        return preg_match('/^[\s\p{Z}]*[=+\-@]/u', $value) === 1
            ? "'".$value
            : $value;
    }
}

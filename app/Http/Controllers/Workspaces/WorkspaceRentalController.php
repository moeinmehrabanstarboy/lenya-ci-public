<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\RentalAsset;
use App\Models\RentalBooking;
use App\Models\RentalContract;
use App\Models\RentalMaintenanceRecord;
use App\Models\Workspace;
use App\Services\Rental\WorkspaceRentalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class WorkspaceRentalController extends Controller
{
    public function workspaceEntry(Request $request, Workspace $workspace, WorkspaceRentalService $rental): RedirectResponse
    {
        $branchId = $rental->workspaceEntryBranchId((int) $workspace->getKey(), $request->user());
        if ($branchId === null) {
            return redirect()->route('workspaces.branches.index', ['workspace' => $workspace->getKey()]);
        }

        return redirect()->route('workspaces.rental.show', [
            'workspace' => $workspace->getKey(),
            'branch' => $branchId,
        ]);
    }

    public function show(Request $request, Workspace $workspace, Branch $branch, WorkspaceRentalService $rental): Response
    {
        return $this->renderPage($request, $workspace, $branch, $rental, 'overview');
    }

    public function assets(Request $request, Workspace $workspace, Branch $branch, WorkspaceRentalService $rental): Response
    {
        return $this->renderPage($request, $workspace, $branch, $rental, 'assets');
    }

    public function bookings(Request $request, Workspace $workspace, Branch $branch, WorkspaceRentalService $rental): Response
    {
        return $this->renderPage($request, $workspace, $branch, $rental, 'bookings');
    }

    public function calendar(Request $request, Workspace $workspace, Branch $branch, WorkspaceRentalService $rental): Response
    {
        $month = (string) $request->query('month', now()->format('Y-m'));
        if (preg_match('/^\\d{4}-(0[1-9]|1[0-2])$/D', $month) !== 1) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'month' => 'ماه انتخاب‌شده معتبر نیست.',
            ]);
        }

        return $this->renderPage($request, $workspace, $branch, $rental, 'calendar', $month);
    }

    public function contracts(Request $request, Workspace $workspace, Branch $branch, WorkspaceRentalService $rental): Response
    {
        return $this->renderPage($request, $workspace, $branch, $rental, 'contracts');
    }

    public function maintenance(Request $request, Workspace $workspace, Branch $branch, WorkspaceRentalService $rental): Response
    {
        return $this->renderPage($request, $workspace, $branch, $rental, 'maintenance');
    }

    public function storeMaintenance(Request $request, Workspace $workspace, Branch $branch, WorkspaceRentalService $rental): RedirectResponse
    {
        $data = $request->validate([
            'rental_asset_id' => ['required', 'integer', 'min:1'],
            'maintenance_type' => ['required', 'in:inspection,preventive,repair'],
            'title' => ['required', 'string', 'max:160'],
            'priority' => ['required', 'in:low,normal,high'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'condition_before' => ['required', 'in:good,fair,damaged,maintenance'],
            'external_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $record = $rental->createMaintenanceRecord($workspace, $branch, $request->user(), $data);
        return back()->with('status', 'rental-maintenance-created')->with('created_rental_maintenance_id', $record->getKey());
    }

    public function updateMaintenance(Request $request, Workspace $workspace, Branch $branch, RentalMaintenanceRecord $maintenanceRecord, WorkspaceRentalService $rental): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'title' => ['sometimes', 'required', 'string', 'max:160'],
            'maintenance_type' => ['sometimes', 'required', 'in:inspection,preventive,repair'],
            'priority' => ['sometimes', 'required', 'in:low,normal,high'],
            'starts_on' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'ends_on' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'external_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $updated = $rental->updateMaintenanceRecord($workspace, $branch, $maintenanceRecord, $request->user(), $data);
        return back()->with('status', 'rental-maintenance-updated')->with('updated_rental_maintenance_id', $updated->getKey());
    }

    public function transitionMaintenance(Request $request, Workspace $workspace, Branch $branch, RentalMaintenanceRecord $maintenanceRecord, WorkspaceRentalService $rental): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'in:in_progress,completed,cancelled'],
            'condition_after' => ['nullable', 'in:good,fair,damaged,maintenance'],
            'reason' => ['required', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $updated = $rental->transitionMaintenanceRecord($workspace, $branch, $maintenanceRecord, $request->user(), $data);
        return back()->with('status', 'rental-maintenance-status-updated')->with('updated_rental_maintenance_id', $updated->getKey());
    }

    public function storeAsset(Request $request, Workspace $workspace, Branch $branch, WorkspaceRentalService $rental): RedirectResponse
    {
        $data = $request->validate([
            'asset_code' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'daily_rate' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'late_fee_per_day' => ['sometimes', 'numeric', 'gte:0', 'decimal:0,4'],
            'security_deposit_amount' => ['sometimes', 'numeric', 'gte:0', 'decimal:0,4'],
            'location' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $asset = $rental->createAsset($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'rental-asset-created')->with('created_rental_asset_id', $asset->getKey());
    }

    public function updateAsset(Request $request, Workspace $workspace, Branch $branch, RentalAsset $asset, WorkspaceRentalService $rental): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'category' => ['sometimes', 'required', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'daily_rate' => ['sometimes', 'numeric', 'gt:0', 'decimal:0,4'],
            'late_fee_per_day' => ['sometimes', 'numeric', 'gte:0', 'decimal:0,4'],
            'security_deposit_amount' => ['sometimes', 'numeric', 'gte:0', 'decimal:0,4'],
            'location' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = $rental->updateAsset($workspace, $branch, $asset, $request->user(), $data);

        return back()->with('status', 'rental-asset-updated')->with('updated_rental_asset_id', $updated->getKey());
    }

    public function transitionAsset(Request $request, Workspace $workspace, Branch $branch, RentalAsset $asset, WorkspaceRentalService $rental): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'in:available,maintenance,retired'],
            'asset_condition' => ['sometimes', 'in:good,fair,damaged,maintenance'],
            'reason' => ['required', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $updated = $rental->transitionAsset($workspace, $branch, $asset, $request->user(), $data);

        return back()->with('status', 'rental-asset-status-updated')->with('updated_rental_asset_id', $updated->getKey());
    }

    public function transferAsset(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        RentalAsset $asset,
        WorkspaceRentalService $rental,
    ): RedirectResponse {
        $validated = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'destination_branch_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:2', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $rental->transferAsset($workspace, $branch, $asset, $request->user(), $validated);

        return back()->with('status', 'rental-asset-transferred');
    }

    public function storeBooking(Request $request, Workspace $workspace, Branch $branch, WorkspaceRentalService $rental): RedirectResponse
    {
        $data = $request->validate([
            'rental_asset_id' => ['required', 'integer', 'min:1'],
            'customer_party_id' => ['nullable', 'integer', 'min:1'],
            'customer_name' => ['required', 'string', 'max:180'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'customer_email' => ['nullable', 'email', 'max:190'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'expected_return_date' => ['required', 'date_format:Y-m-d', 'after:start_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $booking = $rental->createBooking($workspace, $branch, $request->user(), $data);

        return back()->with('status', 'rental-booking-created')->with('created_rental_booking_id', $booking->getKey());
    }

    public function cancelBooking(Request $request, Workspace $workspace, Branch $branch, RentalBooking $booking, WorkspaceRentalService $rental): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $cancelled = $rental->cancelBooking($workspace, $branch, $booking, $request->user(), $data);

        return back()->with('status', 'rental-booking-cancelled')->with('updated_rental_booking_id', $cancelled->getKey());
    }

    public function handover(Request $request, Workspace $workspace, Branch $branch, RentalBooking $booking, WorkspaceRentalService $rental): RedirectResponse
    {
        $data = $request->validate([
            'handover_condition' => ['sometimes', 'in:good,fair,damaged'],
            'handover_notes' => ['nullable', 'string', 'max:2000'],
            'deposit_financial_account_id' => ['nullable', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $contract = $rental->handover($workspace, $branch, $booking, $request->user(), $data);

        return back()->with('status', 'rental-contract-handed-over')->with('created_rental_contract_id', $contract->getKey());
    }

    public function returnContract(Request $request, Workspace $workspace, Branch $branch, RentalContract $contract, WorkspaceRentalService $rental): RedirectResponse
    {
        $data = $request->validate([
            'actual_return_date' => ['required', 'date_format:Y-m-d'],
            'return_condition' => ['required', 'in:good,damaged,maintenance'],
            'return_notes' => ['nullable', 'string', 'max:2000'],
            'damage_fee_amount' => ['sometimes', 'numeric', 'gte:0', 'decimal:0,4'],
            'damage_reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $returned = $rental->returnContract($workspace, $branch, $contract, $request->user(), $data);

        return back()->with('status', 'rental-contract-returned')->with('updated_rental_contract_id', $returned->getKey());
    }

    public function refundDeposit(Request $request, Workspace $workspace, Branch $branch, RentalContract $contract, WorkspaceRentalService $rental): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $updated = $rental->refundDeposit($workspace, $branch, $contract, $request->user(), $data);

        return back()->with('status', 'rental-deposit-refunded')->with('updated_rental_contract_id', $updated->getKey());
    }

    public function receiveBalance(Request $request, Workspace $workspace, Branch $branch, RentalContract $contract, WorkspaceRentalService $rental): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,4'],
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $updated = $rental->receiveBalance($workspace, $branch, $contract, $request->user(), $data);

        return back()->with('status', 'rental-balance-received')->with('updated_rental_contract_id', $updated->getKey());
    }


    public function exportMaintenance(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceRentalService $rental,
    ): \Symfony\Component\HttpFoundation\StreamedResponse {
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $report = $rental->maintenanceReportDefinition(
            $workspace,
            $branch,
            $request->user(),
            $validated['from'],
            $validated['to'],
        );

        return response()->streamDownload(function () use ($report): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            $safe = static function (mixed $value): string|int|float {
                if (! is_string($value)) {
                    return is_numeric($value) ? $value + 0 : (string) $value;
                }

                return preg_match('/^[\t\r\n ]*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
            };

            $labels = [
                'inspection' => 'بازرسی',
                'preventive' => 'سرویس پیشگیرانه',
                'repair' => 'تعمیر',
                'low' => 'کم',
                'normal' => 'عادی',
                'high' => 'زیاد',
                'scheduled' => 'برنامه‌ریزی‌شده',
                'in_progress' => 'در حال انجام',
                'completed' => 'تکمیل‌شده',
                'cancelled' => 'لغوشده',
                'good' => 'سالم',
                'fair' => 'کارکرده',
                'damaged' => 'آسیب‌دیده',
                'maintenance' => 'نیازمند تعمیر',
            ];

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, array_column($report['columns'], 'label'));

            foreach ($report['query']->cursor() as $record) {
                $values = [];
                foreach ($report['columns'] as $column) {
                    $value = $record->{$column['key']} ?? '';
                    $value = $labels[(string) $value] ?? $value;
                    $values[] = $safe($value);
                }
                fputcsv($stream, $values);
            }

            fclose($stream);
        }, 'rental-maintenance-'.$validated['from'].'-'.$validated['to'].'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function exportUtilization(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceRentalService $rental,
    ): \Symfony\Component\HttpFoundation\StreamedResponse {
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        if (\Carbon\CarbonImmutable::parse($validated['from'])
            ->diffInDays(\Carbon\CarbonImmutable::parse($validated['to'])) > 366) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'to' => 'بازه گزارش نمی‌تواند بیشتر از ۳۶۶ روز باشد.',
            ]);
        }

        $report = $rental->utilizationReportData($workspace, $branch, $request->user(), $validated['from'], $validated['to']);

        return response()->streamDownload(function () use ($report): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            $safe = static function (mixed $value): string|int|float {
                if (! is_string($value)) {
                    return is_numeric($value) ? $value + 0 : (string) $value;
                }

                return preg_match('/^[\t\r\n ]*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
            };

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['کد دارایی', 'نام دارایی', 'دسته‌بندی', 'وضعیت', 'روزهای دوره', 'روزهای اجاره', 'روزهای تعمیر', 'روزهای آزاد', 'درصد بهره‌برداری']);

            foreach ($report['rows'] as $row) {
                fputcsv($stream, array_map($safe, [
                    $row['assetCode'],
                    $row['name'],
                    $row['category'],
                    match ($row['status']) {
                        'available' => 'آماده اجاره',
                        'rented' => 'در اختیار مشتری',
                        'maintenance' => 'در تعمیر',
                        'retired' => 'خارج از چرخه',
                        default => $row['status'],
                    },
                    $row['periodDays'],
                    $row['rentalDays'],
                    $row['maintenanceDays'],
                    $row['availableDays'],
                    $row['utilizationPercent'],
                ]));
            }

            fputcsv($stream, []);
            fputcsv($stream, ['جمع کل']);
            fputcsv($stream, ['تعداد دارایی', 'ظرفیت روز', 'روزهای اجاره', 'روزهای تعمیر', 'روزهای آزاد', 'درصد بهره‌برداری']);
            fputcsv($stream, array_map($safe, [
                $report['summary']['assets'],
                $report['summary']['capacityDays'],
                $report['summary']['rentalDays'],
                $report['summary']['maintenanceDays'],
                $report['summary']['availableDays'],
                $report['summary']['utilizationPercent'],
            ]));

            fclose($stream);
        }, 'rental-utilization-'.$validated['from'].'-'.$validated['to'].'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function printContract(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        int $contract,
        WorkspaceRentalService $rental,
    ): Response {
        $data = $rental->contractDocumentData($workspace, $branch, $request->user(), $contract);

        return Inertia::render('workspaces/rental/contract-print', [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => (string) $workspace->name,
            ],
            ...$data,
        ]);
    }

    public function exportOverdueContracts(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceRentalService $rental,
    ): \Symfony\Component\HttpFoundation\StreamedResponse {
        $report = $rental->overdueContractsReportDefinition(
            $workspace,
            $branch,
            $request->user(),
        );

        return response()->streamDownload(function () use ($report): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, array_column($report['columns'], 'label'));

            $asOf = Carbon\CarbonImmutable::parse($report['asOf']);

            foreach ($report['query']->cursor() as $record) {
                $values = [];
                foreach ($report['columns'] as $column) {
                    $value = match ($column['key']) {
                        'days_overdue' => (int) Carbon\CarbonImmutable::parse(
                            (string) $record->expected_return_date,
                        )->diffInDays($asOf),
                        'status' => match ((string) $record->status) {
                            'active' => 'فعال',
                            default => (string) $record->status,
                        },
                        default => $record->{$column['key']} ?? '',
                    };

                    if (is_string($value) && preg_match('/^[\t\r\n ]*[=+\-@]/u', $value) === 1) {
                        $value = "'".$value;
                    }

                    $values[] = $value;
                }

                fputcsv($stream, $values);
            }

            fclose($stream);
        }, 'rental-overdue-contracts-'.$report['asOf'].'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportUpcomingContracts(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceRentalService $rental,
    ): \Symfony\Component\HttpFoundation\StreamedResponse {
        $report = $rental->upcomingContractsReportDefinition(
            $workspace,
            $branch,
            $request->user(),
        );

        return response()->streamDownload(function () use ($report): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, array_column($report['columns'], 'label'));

            $asOf = Carbon\CarbonImmutable::parse($report['asOf']);

            foreach ($report['query']->cursor() as $record) {
                $values = [];
                foreach ($report['columns'] as $column) {
                    $value = match ($column['key']) {
                        'days_until_return' => (int) $asOf->diffInDays(
                            Carbon\CarbonImmutable::parse((string) $record->expected_return_date),
                        ),
                        'status' => match ((string) $record->status) {
                            'active' => 'فعال',
                            default => (string) $record->status,
                        },
                        default => $record->{$column['key']} ?? '',
                    };

                    if (is_string($value) && preg_match('/^[\t\r\n ]*[=+\-@]/u', $value) === 1) {
                        $value = "'".$value;
                    }

                    $values[] = $value;
                }

                fputcsv($stream, $values);
            }

            fclose($stream);
        }, 'rental-upcoming-returns-'.$report['asOf'].'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function exportContracts(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceRentalService $rental,
    ): \Symfony\Component\HttpFoundation\StreamedResponse {
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        if (Carbon\CarbonImmutable::parse($validated['from'])
            ->diffInDays(Carbon\CarbonImmutable::parse($validated['to'])) > 366) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'to' => 'بازه گزارش نمی‌تواند بیشتر از ۳۶۶ روز باشد.',
            ]);
        }

        $report = $rental->contractReportDefinition(
            $workspace,
            $branch,
            $request->user(),
            $validated['from'],
            $validated['to'],
        );

        return response()->streamDownload(function () use ($report): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, array_column($report['columns'], 'label'));

            foreach ($report['query']->cursor() as $record) {
                $values = [];
                foreach ($report['columns'] as $column) {
                    $value = $record->{$column['key']} ?? '';
                    if ($column['key'] === 'status') {
                        $value = match ($value) {
                            'active' => 'فعال',
                            'returned' => 'بازگشت‌شده',
                            'confirmed' => 'تأییدشده',
                            'cancelled' => 'لغوشده',
                            'converted' => 'تبدیل‌شده',
                            default => (string) $value,
                        };
                    }

                    if (is_string($value) && preg_match('/^[\t\r\n ]*[=+\-@]/u', $value) === 1) {
                        $value = "'".$value;
                    }

                    $values[] = $value;
                }
                fputcsv($stream, $values);
            }

            fclose($stream);
        }, 'rental-contracts-'.$validated['from'].'-'.$validated['to'].'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function renderPage(
        Request $request,
        Workspace $workspace,
        Branch $branch,
        WorkspaceRentalService $rental,
        string $pageMode,
        ?string $calendarMonth = null,
    ): Response {
        $pageData = $rental->pageData($workspace, $branch, $request->user());
        if ($pageMode === 'calendar' && $calendarMonth !== null) {
            $pageData['calendar'] = $rental->calendarData($workspace, $branch, $request->user(), $calendarMonth);
        }

        return Inertia::render('workspaces/rental/index', [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => (string) $workspace->name,
            ],
            ...$pageData,
            'pageMode' => $pageMode,
        ]);
    }
}

<?php

namespace App\Services\Financial;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AssertFinancialAccountingPeriodOpen
{
    public function assertOpen(
        int $tenantId,
        int $workspaceId,
        string $occurredAtUtc,
        string $timezone,
    ): void {
        $occurredOn = CarbonImmutable::parse($occurredAtUtc, 'UTC')
            ->setTimezone($timezone)
            ->toDateString();

        $isClosed = DB::table('financial_accounting_period_closures')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->whereDate('period_start', '<=', $occurredOn)
            ->whereDate('period_end', '>=', $occurredOn)
            ->exists();

        if ($isClosed) {
            throw ValidationException::withMessages([
                'occurred_at' => 'دوره حسابداری این تاریخ قبلاً بسته شده است. ثبت جدید باید در یک دوره باز انجام شود.',
            ]);
        }
    }
}

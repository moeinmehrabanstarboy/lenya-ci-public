<?php

namespace App\Services\Financial;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AssertBankAccountingPeriodOpen
{
    /**
     * Prevents new ledger entries from changing an immutable bank
     * reconciliation snapshot after its period has been closed.
     *
     * Call only after the referenced financial_accounts rows have been locked.
     *
     * @param  list<int>  $bankAccountIds
     */
    public function assertOpen(
        int $tenantId,
        int $workspaceId,
        array $bankAccountIds,
        string $occurredAtUtc,
        string $timezone,
    ): void {
        $accountIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $bankAccountIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($accountIds === []) {
            return;
        }

        $occurredOn = CarbonImmutable::parse($occurredAtUtc, 'UTC')
            ->setTimezone($timezone)
            ->toDateString();

        $hasClosedPeriod = DB::table('financial_bank_reconciliation_runs')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->whereIn('financial_account_id', $accountIds)
            ->whereDate('period_start', '<=', $occurredOn)
            ->whereDate('period_end', '>=', $occurredOn)
            ->exists();

        if ($hasClosedPeriod) {
            throw ValidationException::withMessages([
                'occurred_at' => 'برای حساب بانکی انتخاب‌شده، دوره حاوی تاریخ سند قبلاً بسته شده است. ثبت با تاریخ داخل دوره بسته مجاز نیست؛ اصلاح باید با سند جدید در یک دوره باز انجام شود.',
            ]);
        }
    }
}

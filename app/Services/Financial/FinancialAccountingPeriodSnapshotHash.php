<?php

namespace App\Services\Financial;

use App\Support\Operations\Decimal;
use InvalidArgumentException;
use JsonException;

final class FinancialAccountingPeriodSnapshotHash
{
    /**
     * Hash the canonical, currency-separated snapshot payload.
     *
     * @param  list<array{currency:string,entry_count:int,line_count:int,debit_total:string,credit_total:string}>  $currencyTotals
     */
    public function make(
        int $tenantId,
        int $workspaceId,
        string $periodStart,
        string $periodEnd,
        int $entryCount,
        int $lineCount,
        array $currencyTotals,
    ): string {
        if ($tenantId < 1 || $workspaceId < 1 || $entryCount < 0 || $lineCount < 0) {
            throw new InvalidArgumentException('Accounting period snapshot identifiers or counts are invalid.');
        }

        $canonicalTotals = $this->canonicalCurrencyTotals($currencyTotals);
        if ($canonicalTotals === null) {
            throw new InvalidArgumentException('Accounting period currency totals are invalid.');
        }

        $snapshot = [
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'entry_count' => $entryCount,
            'line_count' => $lineCount,
            'currency_totals' => $canonicalTotals,
        ];

        return hash(
            'sha256',
            json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );
    }

    /**
     * Verify a persisted period row against its stored snapshot hash.
     */
    public function verify(object|array $period): bool
    {
        $read = static function (object|array $row, string $key): mixed {
            return is_array($row) ? ($row[$key] ?? null) : ($row->{$key} ?? null);
        };

        $tenantId = filter_var($read($period, 'tenant_id'), FILTER_VALIDATE_INT);
        $workspaceId = filter_var($read($period, 'workspace_id'), FILTER_VALIDATE_INT);
        $entryCount = filter_var($read($period, 'entry_count'), FILTER_VALIDATE_INT);
        $lineCount = filter_var($read($period, 'line_count'), FILTER_VALIDATE_INT);
        $periodStart = $read($period, 'period_start');
        $periodEnd = $read($period, 'period_end');
        $snapshotHash = $read($period, 'snapshot_hash');

        if ($tenantId === false || $workspaceId === false || $entryCount === false || $lineCount === false
            || ! is_string($periodStart) || ! is_string($periodEnd)
            || ! is_string($snapshotHash) || preg_match('/^[a-f0-9]{64}$/D', $snapshotHash) !== 1) {
            return false;
        }

        $rawTotals = $read($period, 'currency_totals');
        if (is_string($rawTotals)) {
            try {
                $rawTotals = json_decode($rawTotals, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return false;
            }
        }

        if (! is_array($rawTotals)) {
            return false;
        }

        $canonicalTotals = $this->canonicalCurrencyTotals($rawTotals);
        if ($canonicalTotals === null) {
            return false;
        }

        try {
            $expected = $this->make(
                (int) $tenantId,
                (int) $workspaceId,
                $periodStart,
                $periodEnd,
                (int) $entryCount,
                (int) $lineCount,
                $canonicalTotals,
            );
        } catch (InvalidArgumentException|JsonException) {
            return false;
        }

        return hash_equals($expected, $snapshotHash);
    }

    /**
     * Normalize DB-decoded JSON and ensure stable key order/types regardless
     * of whether the database driver returns JSON objects or strings.
     *
     * @return list<array{currency:string,entry_count:int,line_count:int,debit_total:string,credit_total:string}>|null
     */
    private function canonicalCurrencyTotals(array $totals): ?array
    {
        if (! array_is_list($totals)) {
            return null;
        }

        $canonical = [];
        $previousCurrency = null;

        foreach ($totals as $total) {
            if (! is_array($total)
                || ! is_string($total['currency'] ?? null)
                || ! is_string($total['debit_total'] ?? null)
                || ! is_string($total['credit_total'] ?? null)) {
                return null;
            }

            $currency = strtoupper($total['currency']);
            $entryCount = filter_var($total['entry_count'] ?? null, FILTER_VALIDATE_INT);
            $lineCount = filter_var($total['line_count'] ?? null, FILTER_VALIDATE_INT);

            if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1
                || $entryCount === false
                || $lineCount === false
                || $entryCount < 0
                || $lineCount < 0
                || ($previousCurrency !== null && strcmp($previousCurrency, $currency) >= 0)) {
                return null;
            }

            try {
                $debit = Decimal::add('0.0000', $total['debit_total']);
                $credit = Decimal::add('0.0000', $total['credit_total']);
            } catch (\Throwable) {
                return null;
            }

            $canonical[] = [
                'currency' => $currency,
                'entry_count' => (int) $entryCount,
                'line_count' => (int) $lineCount,
                'debit_total' => $debit,
                'credit_total' => $credit,
            ];
            $previousCurrency = $currency;
        }

        return $canonical;
    }
}

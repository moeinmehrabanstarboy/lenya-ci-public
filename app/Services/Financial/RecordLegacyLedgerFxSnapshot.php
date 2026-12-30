<?php

namespace App\Services\Financial;

use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RecordLegacyLedgerFxSnapshot
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly CurrencyPolicy $currencyPolicy,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    public function execute(
        Workspace $workspace,
        LedgerEntry $entry,
        User $actor,
        int $sourceExchangeRateId,
        string $reason,
        string $idempotencyKey,
    ): int {
        $tenant = $this->currentTenant->require();

        if ($sourceExchangeRateId < 1) {
            throw ValidationException::withMessages([
                'source_exchange_rate_id' => 'نرخ مرجع انتخاب‌شده معتبر نیست.',
            ]);
        }

        $reason = trim($reason);
        $idempotencyKey = trim($idempotencyKey);

        if ($reason === '' || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages([
                'reason' => 'دلیل ثبت Snapshot الزامی و حداکثر ۲۵۵ نویسه است.',
            ]);
        }

        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای درخواست معتبر نیست.',
            ]);
        }

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $entry,
            $actor,
            $sourceExchangeRateId,
            $reason,
            $idempotencyKey,
        ): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);
            $this->authorization->assertCanManageWorkspaceWide($lockedWorkspace, $tenant, $actor);

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->first(['currency', 'currency_precision', 'rounding_mode', 'timezone']);

            if (! $organization) {
                throw ValidationException::withMessages([
                    'workspace' => 'تنظیمات مالی سازمان یافت نشد.',
                ]);
            }

            $baseCurrency = $this->currencyPolicy->assertCurrency((string) $organization->currency);
            $lockedEntry = LedgerEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($entry->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $entryCurrency = $this->currencyPolicy->assertCurrency((string) $lockedEntry->currency);
            if (! in_array($lockedEntry->type, ['income', 'expense'], true)
                || $lockedEntry->created_at === null
                || CarbonImmutable::parse((string) $lockedEntry->created_at, 'UTC')->greaterThanOrEqualTo(
                    CarbonImmutable::parse('2026-12-21 14:20:00', 'UTC'),
                )
                || $entryCurrency === $baseCurrency
                || $lockedEntry->base_amount !== null
                || $lockedEntry->type === 'reversal'
                || $lockedEntry->reversal_of_id !== null
                || ($lockedEntry->base_currency !== null
                    && strtoupper((string) $lockedEntry->base_currency) !== $baseCurrency)) {
                throw ValidationException::withMessages([
                    'entry' => 'فقط ثبت قدیمیِ غیرمعکوس، ارزی و فاقد Snapshot تبدیل ارز قابل تکمیل است.',
                ]);
            }

            $timezone = (string) ($organization->timezone ?: config('app.timezone', 'UTC'));
            $occurredAt = CarbonImmutable::parse((string) $lockedEntry->occurred_at, 'UTC')
                ->setTimezone($timezone);
            $effectiveOn = $occurredAt->toDateString();

            $rate = DB::table('financial_exchange_rates')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $sourceExchangeRateId)
                ->where('base_currency', $baseCurrency)
                ->where('quote_currency', $entryCurrency)
                ->whereDate('effective_on', '<=', $effectiveOn)
                ->where(function ($query) use ($effectiveOn): void {
                    $query->whereNull('expires_on')
                        ->orWhereDate('expires_on', '>=', $effectiveOn);
                })
                ->first([
                    'id',
                    'rate',
                    'effective_on',
                    'revision',
                    'source',
                    'source_reference',
                ]);

            if (! $rate) {
                throw ValidationException::withMessages([
                    'source_exchange_rate_id' => 'نرخ انتخابی باید برای همان ارز و تاریخ ثبت معتبر و متعلق به همین Workspace باشد.',
                ]);
            }

            $exchangeRate = $this->currencyPolicy->normalize((string) $rate->rate, 4);
            $baseAmount = $this->currencyPolicy->toBase(
                (string) $lockedEntry->amount,
                $exchangeRate,
                (int) $organization->currency_precision,
                (string) $organization->rounding_mode,
            );

            $storedIdempotencyKey = hash('sha256', $idempotencyKey);
            $payloadHash = hash('sha256', json_encode([
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $lockedWorkspace->getKey(),
                'ledger_entry_id' => (int) $lockedEntry->getKey(),
                'source_exchange_rate_id' => (int) $rate->id,
                'base_currency' => $baseCurrency,
                'quote_currency' => $entryCurrency,
                'exchange_rate' => $exchangeRate,
                'base_amount' => $baseAmount,
                'effective_on' => $effectiveOn,
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingForEntry = DB::table('financial_legacy_ledger_fx_snapshots')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('ledger_entry_id', $lockedEntry->getKey())
                ->lockForUpdate()
                ->first(['id', 'idempotency_key', 'payload_hash']);

            if ($existingForEntry) {
                if (hash_equals((string) $existingForEntry->payload_hash, $payloadHash)) {
                    return (int) $existingForEntry->id;
                }

                throw ValidationException::withMessages([
                    'entry' => 'برای این ثبت قبلاً Snapshot ارزی ثبت شده است و قابل جایگزینی نیست.',
                ]);
            }

            $existingKey = DB::table('financial_legacy_ledger_fx_snapshots')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $storedIdempotencyKey)
                ->lockForUpdate()
                ->first(['id', 'payload_hash']);

            if ($existingKey) {
                if (hash_equals((string) $existingKey->payload_hash, $payloadHash)) {
                    return (int) $existingKey->id;
                }

                throw ValidationException::withMessages([
                    'idempotency_key' => 'این شناسه برای Snapshot دیگری استفاده شده است.',
                ]);
            }

            // Exact idempotent replay is safe even if the historical period
            // was closed after the original snapshot was recorded.
            $isClosed = DB::table('financial_accounting_period_closures')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereDate('period_start', '<=', $effectiveOn)
                ->whereDate('period_end', '>=', $effectiveOn)
                ->exists();

            if ($isClosed) {
                throw ValidationException::withMessages([
                    'entry' => 'این ثبت در دوره حسابداری بسته قرار دارد؛ اصلاح ارز آن باید با سند تعدیلی در یک دوره باز انجام شود.',
                ]);
            }

            $now = now();
            $snapshotId = (int) DB::table('financial_legacy_ledger_fx_snapshots')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'ledger_entry_id' => $lockedEntry->getKey(),
                'source_exchange_rate_id' => $rate->id,
                'base_currency' => $baseCurrency,
                'quote_currency' => $entryCurrency,
                'exchange_rate' => $exchangeRate,
                'base_amount' => $baseAmount,
                'source_effective_on' => $rate->effective_on,
                'source_revision' => (int) $rate->revision,
                'source_type' => (string) $rate->source,
                'source_reference' => $rate->source_reference,
                'reason' => $reason,
                'idempotency_key' => $storedIdempotencyKey,
                'payload_hash' => $payloadHash,
                'recorded_by' => $actor->getKey(),
                'recorded_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'financial.legacy_fx_snapshot.recorded',
                $snapshotId,
                [
                    'ledger_entry_id' => (int) $lockedEntry->getKey(),
                    'source_rate_id' => (int) $rate->id,
                    'base_currency' => $baseCurrency,
                    'quote_currency' => $entryCurrency,
                    'rate' => $exchangeRate,
                    'base_amount' => $baseAmount,
                    'effective_on' => (string) $rate->effective_on,
                    'revision' => (int) $rate->revision,
                    'source' => (string) $rate->source,
                    'reason_length' => mb_strlen($reason),
                ],
            );

            return $snapshotId;
        }, attempts: 1);
    }
}

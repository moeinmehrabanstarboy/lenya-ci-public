<?php

namespace App\Services\Financial;

use App\Models\AuditEvent;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PostFinancialJournalEntry
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly CurrencyPolicy $currencyPolicy,
    ) {}

    public function execute(Workspace $workspace, User $actor, array $data): int
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $data, $tenant): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->first(['currency', 'timezone', 'currency_precision', 'rounding_mode']);

            if (! $organization) {
                throw ValidationException::withMessages(['workspace' => 'تنظیمات مالی سازمان یافت نشد.']);
            }

            $currency = $this->currencyPolicy->assertCurrency((string) ($data['currency'] ?? $organization->currency));
            if ($currency !== strtoupper((string) $organization->currency)) {
                throw ValidationException::withMessages(['currency' => 'دفترکل حسابداری فقط با ارز مبنای سازمان ثبت می‌شود.']);
            }

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتای سند معتبر نیست.']);
            }

            $lines = $data['lines'] ?? [];
            if (! is_array($lines) || count($lines) < 2 || count($lines) > 40) {
                throw ValidationException::withMessages(['lines' => 'سند باید حداقل دو ردیف و حداکثر چهل ردیف داشته باشد.']);
            }

            $normalized = [];
            $debit = '0.0000';
            $credit = '0.0000';
            foreach (array_values($lines) as $index => $line) {
                $side = (string) ($line['side'] ?? '');
                $accountId = (int) ($line['chart_account_id'] ?? 0);
                $amountInput = $line['amount'] ?? null;

                if (! in_array($side, ['debit', 'credit'], true)
                    || $accountId < 1
                    || (! is_string($amountInput) && ! is_int($amountInput))) {
                    throw ValidationException::withMessages(['lines' => 'ساختار ردیف سند معتبر نیست.']);
                }

                $amount = $this->currencyPolicy->normalize(
                    (string) $amountInput,
                    (int) $organization->currency_precision,
                    (string) $organization->rounding_mode,
                );

                if (Decimal::compare($amount, '0') <= 0) {
                    throw ValidationException::withMessages(['lines' => 'مبلغ هر ردیف باید بزرگ‌تر از صفر باشد.']);
                }

                $costCenterId = isset($line['cost_center_id']) && $line['cost_center_id'] !== '' ? (int) $line['cost_center_id'] : null;
                if ($costCenterId !== null && $costCenterId < 1) {
                    throw ValidationException::withMessages(['lines' => 'مرکز هزینه ردیف سند معتبر نیست.']);
                }
                $normalized[] = [
                    'chart_account_id' => $accountId,
                    'cost_center_id' => $costCenterId,
                    'side' => $side,
                    'amount' => $amount,
                    'line_number' => $index + 1,
                ];

                if ($side === 'debit') {
                    $debit = Decimal::add($debit, $amount);
                } else {
                    $credit = Decimal::add($credit, $amount);
                }
            }

            if (Decimal::compare($debit, $credit) !== 0) {
                throw ValidationException::withMessages(['lines' => 'جمع بدهکار و بستانکار سند باید دقیقاً برابر باشد.']);
            }

            $accountIds = collect($normalized)->pluck('chart_account_id')->unique()->values();
            $accounts = DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereIn('id', $accountIds)
                ->where('is_active', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'financial_account_id'])
                ->keyBy('id');

            if ($accounts->count() !== $accountIds->count()) {
                throw ValidationException::withMessages(['lines' => 'یکی از حساب‌های سند غیرفعال یا خارج از فضای کاری است.']);
            }

            $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
            if ($branchId !== null && ! DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $branchId)
                ->where('status', 'active')
                ->exists()) {
                throw ValidationException::withMessages(['branch_id' => 'شعبه سند فعال یا متعلق به همین فضای کاری نیست.']);
            }

            $costCenterIds = collect($normalized)->pluck('cost_center_id')->filter()->unique()->values();
            if ($costCenterIds->isNotEmpty()) {
                $costCenters = DB::table('cost_centers')->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())->whereIn('id', $costCenterIds)
                    ->where('is_active', true)->lockForUpdate()->get(['id', 'branch_id'])->keyBy('id');
                if ($costCenters->count() !== $costCenterIds->count()) {
                    throw ValidationException::withMessages(['lines' => 'مرکز هزینه ردیف سند فعال یا متعلق به همین فضای کاری نیست.']);
                }
                foreach ($normalized as $line) {
                    if ($line['cost_center_id'] === null) {
                        continue;
                    }
                    $center = $costCenters[$line['cost_center_id']];
                    if ($center->branch_id !== null && (int) $center->branch_id !== $branchId) {
                        throw ValidationException::withMessages(['lines' => 'مرکز هزینه باید با شعبه سند یکسان باشد.']);
                    }
                }
            }

            $occurredAt = CarbonImmutable::parse(
                (string) ($data['occurred_at'] ?? now($organization->timezone)),
                (string) $organization->timezone,
            )->utc()->toDateTimeString();

            $description = trim((string) ($data['description'] ?? ''));
            if ($description === '' || mb_strlen($description) > 255) {
                throw ValidationException::withMessages(['description' => 'شرح سند الزامی و حداکثر ۲۵۵ نویسه است.']);
            }

            $sourceType = isset($data['source_type']) ? trim((string) $data['source_type']) : null;
            $sourceId = isset($data['source_id']) ? (int) $data['source_id'] : null;
            if ($sourceType !== null && (strlen($sourceType) > 48 || $sourceId === null || $sourceId < 1)) {
                throw ValidationException::withMessages(['source_type' => 'مرجع سند معتبر نیست.']);
            }

            $storedIdempotencyKey = hash('sha256', $idempotencyKey);
            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'currency' => $currency,
                'occurred_at' => $occurredAt,
                'description' => $description,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'lines' => $normalized,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = LedgerEntry::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $storedIdempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->idempotency_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای سند متفاوتی استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $journalNumber = 'JE-'.now('UTC')->format('YmdHis').'-'.strtoupper(bin2hex(random_bytes(3)));
            $entryId = (int) DB::table('ledger_entries')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'type' => 'journal',
                'amount' => $debit,
                'currency' => $currency,
                'description' => $journalNumber.' · '.($sourceType ? $sourceType.' '.$sourceId.' · ' : '').$description,
                'occurred_at' => $occurredAt,
                'created_by' => $actor->getKey(),
                'reversal_of_id' => null,
                'idempotency_key' => $storedIdempotencyKey,
                'idempotency_hash' => $payloadHash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($normalized as $line) {
                DB::table('ledger_lines')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'ledger_entry_id' => $entryId,
                    'financial_account_id' => $accounts[$line['chart_account_id']]->financial_account_id,
                    'category_id' => null,
                    'cost_center_id' => $line['cost_center_id'],
                    'chart_account_id' => $line['chart_account_id'],
                    'line_number' => $line['line_number'],
                    'side' => $line['side'],
                    'amount' => $line['amount'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            AuditEvent::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'actor_user_id' => $actor->getKey(),
                'event_key' => 'financial.journal.posted',
                'subject_type' => 'ledger_entry',
                'subject_id' => $entryId,
                'metadata' => [
                    'journal_number' => $journalNumber,
                    'ledger_entry_id' => $entryId,
                    'currency' => $currency,
                    'total' => $debit,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                ],
                'occurred_at' => now(),
            ]);

            return $entryId;
        });
    }
}

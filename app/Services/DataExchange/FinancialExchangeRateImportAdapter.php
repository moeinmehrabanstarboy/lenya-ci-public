<?php

namespace App\Services\DataExchange;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\ManageWorkspaceExchangeRates;
use App\Services\Operations\SharedOperationsService;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FinancialExchangeRateImportAdapter implements ImportAdapter, PermissionAwareImportAdapter
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly ManageWorkspaceExchangeRates $exchangeRates,
    ) {}

    public function requiredPermission(): string
    {
        return 'finance.manage';
    }

    public function key(): string
    {
        return 'financial_exchange_rates';
    }

    public function fields(): array
    {
        return [
            'base_currency' => 'ارز مبنای Workspace',
            'quote_currency' => 'ارز تبدیل (سه حرفی)',
            'rate' => 'نرخ ارز مبنا به ارز تبدیل',
            'effective_on' => 'تاریخ اثر (YYYY-MM-DD)',
            'expires_on' => 'پایان اعتبار (اختیاری)',
            'source' => 'نوع منبع نرخ',
            'source_reference' => 'مرجع منبع',
        ];
    }

    public function requiredFields(): array
    {
        return ['base_currency', 'quote_currency', 'rate', 'effective_on'];
    }

    public function validateRow(array $mapped, int $tenantId, int $workspaceId): array
    {
        $errors = [];
        $baseCurrency = strtoupper(trim((string) ($mapped['base_currency'] ?? '')));
        $quoteCurrency = strtoupper(trim((string) ($mapped['quote_currency'] ?? '')));
        $rate = trim((string) ($mapped['rate'] ?? ''));
        $source = trim((string) ($mapped['source'] ?? 'manual'));
        $sourceReference = trim((string) ($mapped['source_reference'] ?? ''));

        $workspaceBaseCurrency = DB::table('organizations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->value('currency');
        $workspaceBaseCurrency = is_string($workspaceBaseCurrency)
            ? strtoupper(trim($workspaceBaseCurrency))
            : '';

        if (preg_match('/^[A-Z]{3}$/D', $baseCurrency) !== 1) {
            $errors['base_currency'][] = 'ارز مبنا باید یک کد سه‌حرفی باشد.';
        } elseif ($workspaceBaseCurrency === '' || $baseCurrency !== $workspaceBaseCurrency) {
            $errors['base_currency'][] = 'ارز مبنای فایل با ارز مبنای فعلی Workspace یکسان نیست.';
        }

        if (preg_match('/^[A-Z]{3}$/D', $quoteCurrency) !== 1) {
            $errors['quote_currency'][] = 'کد ارز باید سه حرفی باشد.';
        } elseif ($quoteCurrency === $baseCurrency || $quoteCurrency === $workspaceBaseCurrency) {
            $errors['quote_currency'][] = 'ارز تبدیل باید با ارز مبنای Workspace متفاوت باشد.';
        }

        if (preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/D', $rate) !== 1
            || preg_match('/[1-9]/', $rate) !== 1) {
            $errors['rate'][] = 'نرخ باید مثبت و حداکثر با چهار رقم اعشار باشد.';
        }

        if (! in_array($source, ManageWorkspaceExchangeRates::SOURCES, true)) {
            $errors['source'][] = 'نوع منبع نرخ معتبر نیست.';
        }

        if ($source !== 'manual' && $sourceReference === '') {
            $errors['source_reference'][] = 'برای منبع انتخاب‌شده، مرجع یا شناسه منبع الزامی است.';
        }
        if (mb_strlen($sourceReference) > 160) {
            $errors['source_reference'][] = 'مرجع منبع حداکثر می‌تواند ۱۶۰ نویسه باشد.';
        }

        $effectiveOn = $this->validDate($mapped['effective_on'] ?? null);
        $expiresOn = filled($mapped['expires_on'] ?? null)
            ? $this->validDate($mapped['expires_on'])
            : null;

        if ($effectiveOn === null) {
            $errors['effective_on'][] = 'تاریخ اثر باید یک تاریخ واقعی با قالب YYYY-MM-DD باشد.';
        }
        if (filled($mapped['expires_on'] ?? null) && $expiresOn === null) {
            $errors['expires_on'][] = 'تاریخ پایان اعتبار باید یک تاریخ واقعی با قالب YYYY-MM-DD باشد.';
        } elseif ($effectiveOn !== null && $expiresOn !== null && $expiresOn < $effectiveOn) {
            $errors['expires_on'][] = 'پایان اعتبار نمی‌تواند پیش از تاریخ اثر باشد.';
        }

        return $errors;
    }

    public function findDuplicate(int $tenantId, int $workspaceId, array $mapped): ?object
    {
        $baseCurrency = strtoupper(trim((string) ($mapped['base_currency'] ?? '')));
        $effectiveOn = $this->validDate($mapped['effective_on'] ?? null);
        if (preg_match('/^[A-Z]{3}$/D', $baseCurrency) !== 1 || $effectiveOn === null) {
            return null;
        }

        $query = DB::table('financial_exchange_rates')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('base_currency', $baseCurrency)
            ->where('quote_currency', strtoupper(trim((string) ($mapped['quote_currency'] ?? ''))))
            ->where('effective_on', $effectiveOn)
            ->where('rate', trim((string) ($mapped['rate'] ?? '')))
            ->where('source', trim((string) ($mapped['source'] ?? 'manual')));

        $sourceReference = trim((string) ($mapped['source_reference'] ?? ''));
        if ($sourceReference === '') {
            $query->whereNull('source_reference');
        } else {
            $query->where('source_reference', $sourceReference);
        }

        $expiresOn = filled($mapped['expires_on'] ?? null)
            ? $this->validDate($mapped['expires_on'])
            : null;
        if ($expiresOn === null) {
            $query->whereNull('expires_on');
        } else {
            $query->where('expires_on', $expiresOn);
        }

        return $query->first(['id', 'revision']);
    }

    public function importRow(
        SharedOperationsService $operations,
        int $workspaceId,
        User $actor,
        array $mapped,
        ?object $duplicate,
        string $duplicatePolicy,
        string $idempotencyKey,
    ): array {
        return DB::transaction(function () use ($workspaceId, $actor, $mapped, $duplicatePolicy): array {
            $tenant = $this->currentTenant->require();
            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspaceId)
                ->lockForUpdate()
                ->firstOrFail();

            $applyErrors = $this->validateRow(
                $mapped,
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
            );
            if ($applyErrors !== []) {
                return [
                    'status' => 'rejected',
                    'resource_id' => null,
                    'errors' => $applyErrors,
                ];
            }

            $freshDuplicate = $this->findDuplicate(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $mapped,
            );

            if ($freshDuplicate !== null) {
                if (in_array($duplicatePolicy, ['skip', 'update'], true)) {
                    // Exchange rates are immutable. An identical row is an
                    // idempotent no-op; a changed rate creates a new revision.
                    return [
                        'status' => 'skipped',
                        'resource_id' => (int) $freshDuplicate->id,
                        'errors' => [],
                    ];
                }

                return [
                    'status' => 'rejected',
                    'resource_id' => null,
                    'errors' => ['duplicate' => ['این نسخه از نرخ ارز از قبل ثبت شده است.']],
                ];
            }

            $rateId = $this->exchangeRates->record($workspace, $actor, [
                'quote_currency' => strtoupper(trim((string) $mapped['quote_currency'])),
                'rate' => trim((string) $mapped['rate']),
                'effective_on' => (string) $mapped['effective_on'],
                'expires_on' => filled($mapped['expires_on'] ?? null)
                    ? (string) $mapped['expires_on']
                    : null,
                'source' => filled($mapped['source'] ?? null)
                    ? trim((string) $mapped['source'])
                    : 'manual',
                'source_reference' => filled($mapped['source_reference'] ?? null)
                    ? trim((string) $mapped['source_reference'])
                    : '',
            ]);

            return [
                'status' => 'imported',
                'resource_id' => $rateId,
                'errors' => [],
            ];
        }, attempts: 1);
    }

    private function validDate(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        return $date && $date->format('Y-m-d') === $value ? $date->toDateString() : null;
    }
}

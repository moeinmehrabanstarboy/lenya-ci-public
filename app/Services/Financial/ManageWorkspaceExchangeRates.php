<?php

namespace App\Services\Financial;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageWorkspaceExchangeRates
{
    public const SOURCES = [
        'manual',
        'central_bank_reference',
        'licensed_provider_reference',
        'contractual_reference',
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly CurrencyPolicy $currencyPolicy,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    public function pageData(Workspace $workspace, User $actor): array
    {
        $tenant = $this->currentTenant->require();
        $this->authorization->assertCanView($workspace, $tenant, $actor);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['currency', 'timezone']);

        abort_unless($organization, 404);

        $branchScope = $this->authorization->branchScope($workspace, $tenant, $actor);
        $rates = DB::table('financial_exchange_rates as rates')
            ->leftJoin('users as recorders', 'recorders.id', '=', 'rates.recorded_by')
            ->where('rates.tenant_id', $tenant->getKey())
            ->where('rates.workspace_id', $workspace->getKey())
            ->orderByDesc('rates.effective_on')
            ->orderByDesc('rates.revision')
            ->orderByDesc('rates.id')
            ->limit(200)
            ->get([
                'rates.id',
                'rates.base_currency',
                'rates.quote_currency',
                'rates.rate',
                'rates.effective_on',
                'rates.expires_on',
                'rates.revision',
                'rates.source',
                'rates.source_reference',
                'rates.recorded_at',
                'recorders.name as recorder_name',
            ])
            ->map(static fn (object $rate): array => [
                'id' => (int) $rate->id,
                'baseCurrency' => (string) $rate->base_currency,
                'quoteCurrency' => (string) $rate->quote_currency,
                'rate' => (string) $rate->rate,
                'effectiveOn' => (string) $rate->effective_on,
                'expiresOn' => $rate->expires_on === null ? null : (string) $rate->expires_on,
                'revision' => (int) $rate->revision,
                'source' => (string) $rate->source,
                'sourceReference' => $rate->source_reference,
                'recordedAt' => (string) $rate->recorded_at,
                'recorderName' => $rate->recorder_name,
            ])
            ->all();

        return [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => (string) $workspace->name,
            ],
            'baseCurrency' => strtoupper((string) $organization->currency),
            'today' => CarbonImmutable::now((string) ($organization->timezone ?: config('app.timezone', 'UTC')))->toDateString(),
            'canManage' => $branchScope === null
                && $this->authorization->canManage($workspace, $tenant, $actor),
            'rates' => $rates,
            'sources' => self::SOURCES,
        ];
    }

    public function record(Workspace $workspace, User $actor, array $data): int
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($tenant, $workspace, $actor, $data): int {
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
                ->first(['currency', 'timezone']);

            abort_unless($organization, 404);

            $baseCurrency = $this->currencyPolicy->assertCurrency((string) $organization->currency);
            $quoteCurrency = $this->currencyPolicy->assertCurrency((string) ($data['quote_currency'] ?? ''));
            if ($baseCurrency === $quoteCurrency) {
                throw ValidationException::withMessages([
                    'quote_currency' => 'ارز مقصد باید با ارز مبنای سازمان متفاوت باشد.',
                ]);
            }

            $rawRate = trim((string) ($data['rate'] ?? ''));
            if (preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $rawRate) !== 1) {
                throw ValidationException::withMessages([
                    'rate' => 'نرخ باید عدد مثبت با حداکثر چهار رقم اعشار باشد.',
                ]);
            }

            $rate = $this->currencyPolicy->normalize($rawRate, 4);
            if (Decimal::compare($rate, '0') <= 0) {
                throw ValidationException::withMessages([
                    'rate' => 'نرخ تبدیل باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            $source = (string) ($data['source'] ?? 'manual');
            if (! in_array($source, self::SOURCES, true)) {
                throw ValidationException::withMessages([
                    'source' => 'منبع نرخ تبدیل معتبر نیست.',
                ]);
            }

            $sourceReference = trim((string) ($data['source_reference'] ?? ''));
            if ($source !== 'manual' && $sourceReference === '') {
                throw ValidationException::withMessages([
                    'source_reference' => 'برای منبع انتخاب‌شده، مرجع یا شناسه منبع الزامی است.',
                ]);
            }
            if (mb_strlen($sourceReference) > 160) {
                throw ValidationException::withMessages([
                    'source_reference' => 'مرجع نرخ حداکثر می‌تواند ۱۶۰ نویسه باشد.',
                ]);
            }

            $timezone = (string) ($organization->timezone ?: config('app.timezone', 'UTC'));
            $effectiveOn = $this->date($data['effective_on'] ?? null, $timezone, 'effective_on');
            $expiresOn = filled($data['expires_on'] ?? null)
                ? $this->date($data['expires_on'], $timezone, 'expires_on')
                : null;

            if ($expiresOn !== null && $expiresOn < $effectiveOn) {
                throw ValidationException::withMessages([
                    'expires_on' => 'تاریخ پایان اعتبار نمی‌تواند پیش از تاریخ شروع باشد.',
                ]);
            }

            $revision = (int) DB::table('financial_exchange_rates')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('base_currency', $baseCurrency)
                ->where('quote_currency', $quoteCurrency)
                ->where('effective_on', $effectiveOn)
                ->lockForUpdate()
                ->max('revision') + 1;

            $now = now();
            $rateId = (int) DB::table('financial_exchange_rates')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'base_currency' => $baseCurrency,
                'quote_currency' => $quoteCurrency,
                'rate' => $rate,
                'effective_on' => $effectiveOn,
                'expires_on' => $expiresOn,
                'revision' => $revision,
                'source' => $source,
                'source_reference' => $sourceReference !== '' ? $sourceReference : null,
                'recorded_by' => $actor->getKey(),
                'recorded_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'financial.exchange_rate.recorded',
                $rateId,
                [
                    'base_currency' => $baseCurrency,
                    'quote_currency' => $quoteCurrency,
                    'rate' => $rate,
                    'effective_on' => $effectiveOn,
                    'revision' => $revision,
                    'source' => $source,
                    'has_source_reference' => $sourceReference !== '',
                ],
            );

            return $rateId;
        }, 3);
    }

    private function date(mixed $value, string $timezone, string $field): string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                $field => 'تاریخ باید با قالب YYYY-MM-DD وارد شود.',
            ]);
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, $timezone);
        } catch (\Throwable) {
            $date = null;
        }

        if (! $date || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([
                $field => 'تاریخ انتخاب‌شده معتبر نیست.',
            ]);
        }

        return $date->toDateString();
    }
}

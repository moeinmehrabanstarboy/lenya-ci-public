<?php

namespace App\Services\Financial;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Auth\Access\AuthorizationException;

final class ListLegacyLedgerFxEntries
{
    private const LEGACY_SNAPSHOT_CUTOFF = '2026-12-21 14:20:00';

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
    ) {}

    /** @return array<string, mixed> */
    public function pageData(Workspace $workspace, User $actor, int $page = 1): array
    {
        $tenant = $this->currentTenant->require();
        $this->authorization->assertCanView($workspace, $tenant, $actor, 'reports.view');

        if (! $workspace->isBusiness() || $workspace->isArchived()
            || $this->authorization->branchScope($workspace, $tenant, $actor) !== null) {
            throw new AuthorizationException('Legacy financial FX review is available only to Workspace-wide finance viewers.');
        }

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['currency', 'timezone']);

        abort_unless($organization, 404);

        $baseCurrency = strtoupper((string) $organization->currency);
        $timezone = (string) ($organization->timezone ?: config('app.timezone', 'UTC'));

        $page = max(1, min(100000, $page));
        $pageSize = 200;

        $entries = DB::table('ledger_entries as entries')
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.tenant_id', '=', 'entries.tenant_id')
                    ->on('branches.workspace_id', '=', 'entries.workspace_id')
                    ->on('branches.id', '=', 'entries.branch_id');
            })
            ->where('entries.tenant_id', $tenant->getKey())
            ->where('entries.workspace_id', $workspace->getKey())
            ->whereIn('entries.type', ['income', 'expense'])
            ->where('entries.currency', '<>', $baseCurrency)
            ->whereNull('entries.base_amount')
            ->where('entries.created_at', '<', self::LEGACY_SNAPSHOT_CUTOFF)
            ->where(function ($query) use ($baseCurrency): void {
                $query->whereNull('entries.base_currency')
                    ->orWhere('entries.base_currency', $baseCurrency);
            })
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('financial_legacy_ledger_fx_snapshots as fx')
                    ->whereColumn('fx.tenant_id', 'entries.tenant_id')
                    ->whereColumn('fx.workspace_id', 'entries.workspace_id')
                    ->whereColumn('fx.ledger_entry_id', 'entries.id');
            })
            ->orderBy('entries.occurred_at')
            ->orderBy('entries.id')
            ->offset(($page - 1) * $pageSize)
            ->limit($pageSize + 1)
            ->get([
                'entries.id',
                'entries.branch_id',
                'branches.name as branch_name',
                'entries.type',
                'entries.amount',
                'entries.currency',
                'entries.description',
                'entries.occurred_at',
            ]);

        $periods = DB::table('financial_accounting_period_closures')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->orderBy('period_start')
            ->get(['period_start', 'period_end']);

        $eligibleEntries = [];
        foreach ($entries->take($pageSize) as $entry) {
            $localDate = CarbonImmutable::parse((string) $entry->occurred_at, 'UTC')
                ->setTimezone($timezone)
                ->toDateString();

            $isClosed = $periods->contains(static fn (object $period): bool =>
                (string) $period->period_start <= $localDate
                && (string) $period->period_end >= $localDate
            );

            if ($isClosed) {
                continue;
            }

            $eligibleEntries[] = [
                'id' => (int) $entry->id,
                'branchId' => $entry->branch_id === null ? null : (int) $entry->branch_id,
                'branchName' => $entry->branch_name,
                'type' => (string) $entry->type,
                'amount' => (string) $entry->amount,
                'currency' => strtoupper((string) $entry->currency),
                'description' => (string) ($entry->description ?? ''),
                'occurredAt' => (string) $entry->occurred_at,
                'effectiveOn' => $localDate,
            ];
        }

        $quoteCurrencies = collect($eligibleEntries)
            ->pluck('currency')
            ->unique()
            ->values()
            ->all();

        $rates = $quoteCurrencies === []
            ? collect()
            : DB::table('financial_exchange_rates')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('base_currency', $baseCurrency)
                ->whereIn('quote_currency', $quoteCurrencies)
                ->orderByDesc('effective_on')
                ->orderByDesc('revision')
                ->get([
                    'id',
                    'quote_currency',
                    'rate',
                    'effective_on',
                    'expires_on',
                    'revision',
                    'source',
                    'source_reference',
                ]);

        $rows = collect($eligibleEntries)->map(function (array $entry) use ($rates): array {
            $options = $rates
                ->filter(static function (object $rate) use ($entry): bool {
                    if (strtoupper((string) $rate->quote_currency) !== $entry['currency']
                        || (string) $rate->effective_on > $entry['effectiveOn']) {
                        return false;
                    }

                    return $rate->expires_on === null
                        || (string) $rate->expires_on >= $entry['effectiveOn'];
                })
                ->take(20)
                ->map(static fn (object $rate): array => [
                    'id' => (int) $rate->id,
                    'rate' => (string) $rate->rate,
                    'effectiveOn' => (string) $rate->effective_on,
                    'expiresOn' => $rate->expires_on === null ? null : (string) $rate->expires_on,
                    'revision' => (int) $rate->revision,
                    'source' => (string) $rate->source,
                    'sourceReference' => $rate->source_reference,
                ])
                ->values()
                ->all();

            return [
                ...$entry,
                'rateOptions' => $options,
                'suggestedRateId' => $options[0]['id'] ?? null,
            ];
        })->values()->all();

        return [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => (string) $workspace->name,
            ],
            'baseCurrency' => $baseCurrency,
            'timezone' => $timezone,
            'entries' => $rows,
            'hasMore' => $entries->count() > $pageSize,
            'page' => $page,
            'canManage' => $this->authorization->canManage($workspace, $tenant, $actor),
            'cutoff' => self::LEGACY_SNAPSHOT_CUTOFF,
        ];
    }
}

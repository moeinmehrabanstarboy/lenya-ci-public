<?php

namespace App\Services\Financial;

use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WorkspaceCommerceSettlementService
{
    private const MAX_LINES = 1000;

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
    ) {}

    /**
     * Branch-scoped read-only settlement evidence for the Workspace UI.
     *
     * @return array{workspace: array{id:int,name:string}, summary: array{batch_count:int,unmatched_source_lines:int,unlinked_payouts:int}, batches:list<array<string,mixed>>}
     */
    public function overview(int $workspaceId, User $actor): array
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        if (! $workspace->isBusiness()) {
            throw new AuthorizationException('Commerce settlement history is available only in business Workspaces.');
        }

        $this->authorization->assertCanView($workspace, $tenant, $actor);
        $branchScope = $this->authorization->branchScope($workspace, $tenant, $actor);

        $lineCounts = DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->select('tenant_id', 'workspace_id', 'batch_id')
            ->selectRaw('COUNT(*) AS total_line_count')
            ->selectRaw("SUM(CASE WHEN line_type IN ('sale', 'refund', 'chargeback') THEN 1 ELSE 0 END) AS source_line_count")
            ->groupBy('tenant_id', 'workspace_id', 'batch_id');

        $matchCounts = DB::table('financial_commerce_settlement_line_matches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->select('tenant_id', 'workspace_id', 'batch_id')
            ->selectRaw('COUNT(*) AS matched_source_line_count')
            ->groupBy('tenant_id', 'workspace_id', 'batch_id');

        $bankMatches = DB::table('financial_commerce_settlement_bank_matches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->select('tenant_id', 'workspace_id', 'batch_id')
            ->selectRaw('COUNT(*) AS bank_match_count')
            ->groupBy('tenant_id', 'workspace_id', 'batch_id');

        $query = DB::table('financial_commerce_settlement_batches as batches')
            ->join('financial_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'batches.financial_account_id')
                    ->on('accounts.tenant_id', '=', 'batches.tenant_id')
                    ->on('accounts.workspace_id', '=', 'batches.workspace_id');
            })
            ->leftJoinSub($lineCounts, 'line_counts', function ($join): void {
                $join->on('line_counts.tenant_id', '=', 'batches.tenant_id')
                    ->on('line_counts.workspace_id', '=', 'batches.workspace_id')
                    ->on('line_counts.batch_id', '=', 'batches.id');
            })
            ->leftJoinSub($matchCounts, 'match_counts', function ($join): void {
                $join->on('match_counts.tenant_id', '=', 'batches.tenant_id')
                    ->on('match_counts.workspace_id', '=', 'batches.workspace_id')
                    ->on('match_counts.batch_id', '=', 'batches.id');
            })
            ->leftJoinSub($bankMatches, 'bank_matches', function ($join): void {
                $join->on('bank_matches.tenant_id', '=', 'batches.tenant_id')
                    ->on('bank_matches.workspace_id', '=', 'batches.workspace_id')
                    ->on('bank_matches.batch_id', '=', 'batches.id');
            })
            ->where('batches.tenant_id', $tenant->getKey())
            ->where('batches.workspace_id', $workspace->getKey());

        if ($branchScope !== null) {
            if ($branchScope === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('batches.branch_id', $branchScope);
            }
        }

        // Summary counters cover the full authorized scope; only the visible
        // batch list is capped to the latest 100 rows.
        $summaryBatchQuery = DB::table('financial_commerce_settlement_batches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());

        if ($branchScope !== null) {
            if ($branchScope === []) {
                $summaryBatchQuery->whereRaw('1 = 0');
            } else {
                $summaryBatchQuery->whereIn('branch_id', $branchScope);
            }
        }

        $totalBatchCount = (int) (clone $summaryBatchQuery)->count();

        $unlinkedPayoutCount = (int) (clone $summaryBatchQuery)
            ->whereNotExists(function ($subquery): void {
                $subquery->selectRaw('1')
                    ->from('financial_commerce_settlement_bank_matches as bank_matches')
                    ->whereColumn('bank_matches.tenant_id', 'financial_commerce_settlement_batches.tenant_id')
                    ->whereColumn('bank_matches.workspace_id', 'financial_commerce_settlement_batches.workspace_id')
                    ->whereColumn('bank_matches.batch_id', 'financial_commerce_settlement_batches.id');
            })
            ->count();

        $unmatchedSourceLineCount = (int) DB::table('financial_commerce_settlement_lines as lines')
            ->join('financial_commerce_settlement_batches as batches', function ($join): void {
                $join->on('batches.id', '=', 'lines.batch_id')
                    ->on('batches.tenant_id', '=', 'lines.tenant_id')
                    ->on('batches.workspace_id', '=', 'lines.workspace_id');
            })
            ->where('lines.tenant_id', $tenant->getKey())
            ->where('lines.workspace_id', $workspace->getKey())
            ->whereIn('lines.line_type', ['sale', 'refund', 'chargeback'])
            ->whereNotExists(function ($subquery): void {
                $subquery->selectRaw('1')
                    ->from('financial_commerce_settlement_line_matches as line_matches')
                    ->whereColumn('line_matches.tenant_id', 'lines.tenant_id')
                    ->whereColumn('line_matches.workspace_id', 'lines.workspace_id')
                    ->whereColumn('line_matches.settlement_line_id', 'lines.id');
            })
            ->when($branchScope !== null, function ($query) use ($branchScope): void {
                if ($branchScope === []) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('batches.branch_id', $branchScope);
                }
            })
            ->count();

        $rows = $query
            ->orderByDesc('batches.imported_at')
            ->orderByDesc('batches.id')
            ->limit(100)
            ->get([
                'batches.id',
                'batches.provider',
                'batches.provider_account_reference',
                'batches.settlement_reference',
                'batches.payout_reference',
                'batches.branch_id',
                'batches.financial_account_id',
                'accounts.name as financial_account_name',
                'batches.period_start',
                'batches.period_end',
                'batches.currency',
                'batches.gross_total',
                'batches.discount_total',
                'batches.fee_total',
                'batches.refund_total',
                'batches.adjustment_total',
                'batches.net_payout',
                'batches.imported_at',
                DB::raw('COALESCE(line_counts.total_line_count, 0) AS total_line_count'),
                DB::raw('COALESCE(line_counts.source_line_count, 0) AS source_line_count'),
                DB::raw('COALESCE(match_counts.matched_source_line_count, 0) AS matched_source_line_count'),
                DB::raw('COALESCE(bank_matches.bank_match_count, 0) AS bank_match_count'),
            ])
            ->map(static function (object $row): array {
                $sourceLines = (int) $row->source_line_count;
                $matchedLines = (int) $row->matched_source_line_count;

                return [
                    'id' => (int) $row->id,
                    'provider' => (string) $row->provider,
                    'provider_account_reference' => $row->provider_account_reference,
                    'settlement_reference' => (string) $row->settlement_reference,
                    'payout_reference' => $row->payout_reference,
                    'branch_id' => $row->branch_id === null ? null : (int) $row->branch_id,
                    'financial_account_id' => (int) $row->financial_account_id,
                    'financial_account_name' => (string) $row->financial_account_name,
                    'period_start' => (string) $row->period_start,
                    'period_end' => (string) $row->period_end,
                    'currency' => (string) $row->currency,
                    'gross_total' => Decimal::add('0.0000', (string) $row->gross_total),
                    'discount_total' => Decimal::add('0.0000', (string) $row->discount_total),
                    'fee_total' => Decimal::add('0.0000', (string) $row->fee_total),
                    'refund_total' => Decimal::add('0.0000', (string) $row->refund_total),
                    'adjustment_total' => Decimal::add('0.0000', (string) $row->adjustment_total),
                    'net_payout' => Decimal::add('0.0000', (string) $row->net_payout),
                    'line_count' => (int) $row->total_line_count,
                    'matched_source_line_count' => $matchedLines,
                    'unmatched_source_line_count' => max(0, $sourceLines - $matchedLines),
                    'bank_payout_matched' => (int) $row->bank_match_count > 0,
                    'imported_at' => (string) $row->imported_at,
                ];
            })
            ->values()
            ->all();

        return [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => (string) $workspace->name,
            ],
            'summary' => [
                'batch_count' => $totalBatchCount,
                'unmatched_source_lines' => $unmatchedSourceLineCount,
                'unlinked_payouts' => $unlinkedPayoutCount,
            ],
            'batches' => $rows,
        ];
    }

    /**
     * Read one settlement batch with exact source candidates for manual matching.
     *
     * @return array<string,mixed>
     */
    public function details(int $workspaceId, int $batchId, User $actor): array
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        if (! $workspace->isBusiness()) {
            throw new AuthorizationException('Commerce settlement history is available only in business Workspaces.');
        }

        $this->authorization->assertCanView($workspace, $tenant, $actor);
        $branchScope = $this->authorization->branchScope($workspace, $tenant, $actor);

        $batch = DB::table('financial_commerce_settlement_batches as batches')
            ->join('financial_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'batches.financial_account_id')
                    ->on('accounts.tenant_id', '=', 'batches.tenant_id')
                    ->on('accounts.workspace_id', '=', 'batches.workspace_id');
            })
            ->where('batches.tenant_id', $tenant->getKey())
            ->where('batches.workspace_id', $workspace->getKey())
            ->where('batches.id', $batchId)
            ->first([
                'batches.id',
                'batches.provider',
                'batches.provider_account_reference',
                'batches.settlement_reference',
                'batches.payout_reference',
                'batches.branch_id',
                'batches.financial_account_id',
                'accounts.name as financial_account_name',
                'batches.period_start',
                'batches.period_end',
                'batches.currency',
                'batches.gross_total',
                'batches.discount_total',
                'batches.fee_total',
                'batches.refund_total',
                'batches.adjustment_total',
                'batches.net_payout',
                'batches.line_count',
                'batches.imported_at',
            ]);

        abort_unless($batch, 404);

        if ($branchScope !== null
            && ($batch->branch_id === null || ! in_array((int) $batch->branch_id, $branchScope, true))) {
            abort(404);
        }

        $this->authorization->assertCanAccessBranch(
            $workspace,
            $tenant,
            $actor,
            $batch->branch_id === null ? null : (int) $batch->branch_id,
        );

        $canManage = true;
        try {
            $this->authorization->assertCanManage($workspace, $tenant, $actor, true);
        } catch (AuthorizationException) {
            $canManage = false;
        }

        $lineRows = DB::table('financial_commerce_settlement_lines as lines')
            ->leftJoin('financial_commerce_settlement_line_matches as matches', function ($join): void {
                $join->on('matches.tenant_id', '=', 'lines.tenant_id')
                    ->on('matches.workspace_id', '=', 'lines.workspace_id')
                    ->on('matches.settlement_line_id', '=', 'lines.id');
            })
            ->where('lines.tenant_id', $tenant->getKey())
            ->where('lines.workspace_id', $workspace->getKey())
            ->where('lines.batch_id', $batchId)
            ->orderBy('lines.line_number')
            ->get([
                'lines.id',
                'lines.line_number',
                'lines.line_type',
                'lines.line_reference',
                'lines.external_order_reference',
                'lines.gross_amount',
                'lines.discount_amount',
                'lines.fee_amount',
                'lines.refund_amount',
                'lines.adjustment_amount',
                'lines.net_amount',
                'matches.id as match_id',
                'matches.source_type as match_source_type',
                'matches.source_reference as match_source_reference',
                'matches.matched_amount',
                'matches.sale_order_id',
                'matches.credit_note_id',
                'matches.credit_note_refund_id',
                'matches.matched_at',
            ]);

        $sourceReferences = $lineRows
            ->pluck('external_order_reference')
            ->filter(static fn ($reference): bool => is_string($reference) && $reference !== '')
            ->unique()
            ->values()
            ->all();

        $saleRows = [];
        $saleMatchedAmounts = [];

        if ($sourceReferences !== []) {
            $saleRows = DB::table('operations_sales_orders as sales')
                ->join('operations_warehouses as warehouses', function ($join): void {
                    $join->on('warehouses.id', '=', 'sales.warehouse_id')
                        ->on('warehouses.tenant_id', '=', 'sales.tenant_id')
                        ->on('warehouses.workspace_id', '=', 'sales.workspace_id');
                })
                ->where('sales.tenant_id', $tenant->getKey())
                ->where('sales.workspace_id', $workspace->getKey())
                ->where('sales.status', 'posted')
                ->where('sales.currency', $batch->currency)
                ->whereIn('sales.source_reference', $sourceReferences)
                ->when(
                    $batch->branch_id !== null,
                    fn ($query) => $query->where('warehouses.branch_id', $batch->branch_id),
                )
                ->select('sales.id', 'sales.source_reference', 'sales.total_amount', 'sales.currency', 'warehouses.branch_id')
                ->orderBy('sales.id')
                ->get();

            $saleIds = $saleRows->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            if ($saleIds !== []) {
                $previousMatches = DB::table('financial_commerce_settlement_line_matches')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('source_type', 'sale')
                    ->whereIn('sale_order_id', $saleIds)
                    ->orderBy('id')
                    ->get(['sale_order_id', 'matched_amount']);

                foreach ($previousMatches as $previousMatch) {
                    $saleId = (int) $previousMatch->sale_order_id;
                    $saleMatchedAmounts[$saleId] = Decimal::add(
                        $saleMatchedAmounts[$saleId] ?? '0.0000',
                        (string) $previousMatch->matched_amount,
                    );
                }
            }
        }

        $creditNoteRows = collect();
        $refundRecordRows = collect();
        if ($sourceReferences !== []) {
            $creditNoteRows = DB::table('financial_receivable_credit_notes as notes')
                ->join('operations_sales_returns as returns', function ($join): void {
                    $join->on('returns.id', '=', 'notes.sale_return_id')
                        ->on('returns.tenant_id', '=', 'notes.tenant_id')
                        ->on('returns.workspace_id', '=', 'notes.workspace_id');
                })
                ->join('operations_sales_orders as sales', function ($join): void {
                    $join->on('sales.id', '=', 'returns.sale_order_id')
                        ->on('sales.tenant_id', '=', 'returns.tenant_id')
                        ->on('sales.workspace_id', '=', 'returns.workspace_id');
                })
                ->where('notes.tenant_id', $tenant->getKey())
                ->where('notes.workspace_id', $workspace->getKey())
                ->where('notes.refund_amount', '>', '0')
                ->whereIn('sales.source_reference', $sourceReferences)
                ->when(
                    $batch->branch_id !== null,
                    fn ($query) => $query->where('notes.branch_id', $batch->branch_id),
                )
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('financial_receivable_credit_note_refunds as refunds')
                        ->whereColumn('refunds.tenant_id', 'notes.tenant_id')
                        ->whereColumn('refunds.workspace_id', 'notes.workspace_id')
                        ->whereColumn('refunds.credit_note_id', 'notes.id');
                })
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('financial_commerce_settlement_line_matches as matches')
                        ->whereColumn('matches.tenant_id', 'notes.tenant_id')
                        ->whereColumn('matches.workspace_id', 'notes.workspace_id')
                        ->whereColumn('matches.credit_note_id', 'notes.id');
                })
                ->get([
                    'notes.id',
                    'notes.refund_amount',
                    'notes.refund_base_amount',
                    'notes.currency',
                    'notes.refund_account_currency',
                    'notes.branch_id',
                    'sales.source_reference',
                ]);

            $refundRecordRows = DB::table('financial_receivable_credit_note_refunds as refunds')
                ->join('financial_receivable_credit_notes as notes', function ($join): void {
                    $join->on('notes.id', '=', 'refunds.credit_note_id')
                        ->on('notes.tenant_id', '=', 'refunds.tenant_id')
                        ->on('notes.workspace_id', '=', 'refunds.workspace_id');
                })
                ->join('operations_sales_returns as returns', function ($join): void {
                    $join->on('returns.id', '=', 'notes.sale_return_id')
                        ->on('returns.tenant_id', '=', 'notes.tenant_id')
                        ->on('returns.workspace_id', '=', 'notes.workspace_id');
                })
                ->join('operations_sales_orders as sales', function ($join): void {
                    $join->on('sales.id', '=', 'returns.sale_order_id')
                        ->on('sales.tenant_id', '=', 'returns.tenant_id')
                        ->on('sales.workspace_id', '=', 'returns.workspace_id');
                })
                ->where('refunds.tenant_id', $tenant->getKey())
                ->where('refunds.workspace_id', $workspace->getKey())
                ->whereIn('sales.source_reference', $sourceReferences)
                ->when(
                    $batch->branch_id !== null,
                    fn ($query) => $query->where('refunds.branch_id', $batch->branch_id),
                )
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('financial_commerce_settlement_line_matches as matches')
                        ->whereColumn('matches.tenant_id', 'refunds.tenant_id')
                        ->whereColumn('matches.workspace_id', 'refunds.workspace_id')
                        ->whereColumn('matches.credit_note_refund_id', 'refunds.id');
                })
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('financial_commerce_settlement_line_matches as matches')
                        ->whereColumn('matches.tenant_id', 'refunds.tenant_id')
                        ->whereColumn('matches.workspace_id', 'refunds.workspace_id')
                        ->whereColumn('matches.credit_note_id', 'refunds.credit_note_id');
                })
                ->get([
                    'refunds.id',
                    'refunds.credit_note_id',
                    'refunds.currency',
                    'refunds.account_currency',
                    'refunds.amount',
                    'refunds.refund_base_amount',
                    'refunds.branch_id',
                    'sales.source_reference',
                ]);
        }

        $bankMatch = DB::table('financial_commerce_settlement_bank_matches as matches')
            ->join('financial_bank_transactions as transactions', function ($join): void {
                $join->on('transactions.id', '=', 'matches.bank_transaction_id')
                    ->on('transactions.tenant_id', '=', 'matches.tenant_id')
                    ->on('transactions.workspace_id', '=', 'matches.workspace_id');
            })
            ->where('matches.tenant_id', $tenant->getKey())
            ->where('matches.workspace_id', $workspace->getKey())
            ->where('matches.batch_id', $batchId)
            ->first([
                'matches.id as match_id',
                'transactions.id as bank_transaction_id',
                'transactions.transaction_date',
                'transactions.amount',
                'transactions.currency',
                'transactions.external_reference',
            ]);

        $bankCandidates = collect();
        if ($bankMatch === null) {
            $bankCandidates = DB::table('financial_bank_transactions as transactions')
                ->where('transactions.tenant_id', $tenant->getKey())
                ->where('transactions.workspace_id', $workspace->getKey())
                ->where('transactions.financial_account_id', $batch->financial_account_id)
                ->where('transactions.currency', $batch->currency)
                ->whereBetween('transactions.transaction_date', [$batch->period_start, $batch->period_end])
                ->where('transactions.amount', $batch->net_payout)
                ->where('transactions.status', '!=', 'ignored')
                ->when(
                    $batch->payout_reference !== null,
                    fn ($query) => $query->where('transactions.external_reference', $batch->payout_reference),
                )
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('financial_commerce_settlement_bank_matches as matches')
                        ->whereColumn('matches.tenant_id', 'transactions.tenant_id')
                        ->whereColumn('matches.workspace_id', 'transactions.workspace_id')
                        ->whereColumn('matches.bank_transaction_id', 'transactions.id');
                })
                ->orderBy('transactions.transaction_date')
                ->orderBy('transactions.id')
                ->limit(50)
                ->get([
                    'transactions.id',
                    'transactions.transaction_date',
                    'transactions.amount',
                    'transactions.currency',
                    'transactions.external_reference',
                    'transactions.description',
                ]);
        }

        $lines = $lineRows->map(function (object $line) use (
            $batch,
            $saleRows,
            $saleMatchedAmounts,
            $creditNoteRows,
            $refundRecordRows,
        ): array {
            $saleTarget = Decimal::subtract((string) $line->gross_amount, (string) $line->discount_amount);
            $saleCandidates = collect();
            $creditNoteCandidates = collect();
            $refundRecordCandidates = collect();

            if (
                $line->line_type === 'sale'
                && $line->external_order_reference !== null
                && Decimal::compare($saleTarget, '0') > 0
            ) {
                $saleCandidates = $saleRows
                    ->filter(function (object $sale) use ($line, $saleTarget, $saleMatchedAmounts): bool {
                        if (! hash_equals((string) $line->external_order_reference, (string) $sale->source_reference)) {
                            return false;
                        }

                        $matched = $saleMatchedAmounts[(int) $sale->id] ?? '0.0000';
                        $remaining = Decimal::subtractSigned((string) $sale->total_amount, $matched);

                        return Decimal::compare($remaining, $saleTarget) >= 0;
                    })
                    ->map(function (object $sale) use ($saleMatchedAmounts): array {
                        $matched = $saleMatchedAmounts[(int) $sale->id] ?? '0.0000';

                        return [
                            'id' => (int) $sale->id,
                            'source_reference' => (string) $sale->source_reference,
                            'total_amount' => Decimal::add('0.0000', (string) $sale->total_amount),
                            'matched_amount' => $matched,
                            'remaining_amount' => Decimal::subtractSigned((string) $sale->total_amount, $matched),
                            'branch_id' => $sale->branch_id === null ? null : (int) $sale->branch_id,
                        ];
                    })
                    ->values();
            }

            if (in_array($line->line_type, ['refund', 'chargeback'], true) && $line->external_order_reference !== null) {
                $creditNoteCandidates = $creditNoteRows
                    ->filter(function (object $note) use ($line, $batch): bool {
                        if (! hash_equals((string) $line->external_order_reference, (string) $note->source_reference)) {
                            return false;
                        }

                        $accountCurrency = strtoupper((string) ($note->refund_account_currency ?? $note->currency));
                        if ($accountCurrency !== strtoupper((string) $batch->currency)) {
                            return false;
                        }

                        $accountAmount = strtoupper((string) $note->currency) === $accountCurrency
                            ? (string) $note->refund_amount
                            : (string) $note->refund_base_amount;

                        return $accountAmount !== ''
                            && Decimal::compare($accountAmount, (string) $line->refund_amount) === 0;
                    })
                    ->map(fn (object $note): array => [
                        'id' => (int) $note->id,
                        'source_reference' => (string) $note->source_reference,
                        'amount' => strtoupper((string) $note->currency) === strtoupper((string) ($note->refund_account_currency ?? $note->currency))
                            ? Decimal::add('0.0000', (string) $note->refund_amount)
                            : Decimal::add('0.0000', (string) $note->refund_base_amount),
                        'currency' => strtoupper((string) ($note->refund_account_currency ?? $note->currency)),
                    ])
                    ->values();

                $refundRecordCandidates = $refundRecordRows
                    ->filter(function (object $refund) use ($line, $batch): bool {
                        if (! hash_equals((string) $line->external_order_reference, (string) $refund->source_reference)
                            || strtoupper((string) $refund->account_currency) !== strtoupper((string) $batch->currency)) {
                            return false;
                        }

                        $accountAmount = strtoupper((string) $refund->currency) === strtoupper((string) $refund->account_currency)
                            ? (string) $refund->amount
                            : (string) $refund->refund_base_amount;

                        return $accountAmount !== ''
                            && Decimal::compare($accountAmount, (string) $line->refund_amount) === 0;
                    })
                    ->map(fn (object $refund): array => [
                        'id' => (int) $refund->id,
                        'source_reference' => (string) $refund->source_reference,
                        'credit_note_id' => (int) $refund->credit_note_id,
                        'amount' => strtoupper((string) $refund->currency) === strtoupper((string) $refund->account_currency)
                            ? Decimal::add('0.0000', (string) $refund->amount)
                            : Decimal::add('0.0000', (string) $refund->refund_base_amount),
                        'currency' => strtoupper((string) $refund->account_currency),
                    ])
                    ->values();
            }

            $matched = $line->match_id === null ? null : [
                'id' => (int) $line->match_id,
                'source_type' => (string) $line->match_source_type,
                'source_reference' => (string) $line->match_source_reference,
                'amount' => Decimal::add('0.0000', (string) $line->matched_amount),
                'sale_order_id' => $line->sale_order_id === null ? null : (int) $line->sale_order_id,
                'credit_note_id' => $line->credit_note_id === null ? null : (int) $line->credit_note_id,
                'credit_note_refund_id' => $line->credit_note_refund_id === null ? null : (int) $line->credit_note_refund_id,
                'matched_at' => $line->matched_at,
            ];

            return [
                'id' => (int) $line->id,
                'line_number' => (int) $line->line_number,
                'line_type' => (string) $line->line_type,
                'line_reference' => $line->line_reference,
                'external_order_reference' => $line->external_order_reference,
                'gross_amount' => Decimal::add('0.0000', (string) $line->gross_amount),
                'discount_amount' => Decimal::add('0.0000', (string) $line->discount_amount),
                'fee_amount' => Decimal::add('0.0000', (string) $line->fee_amount),
                'refund_amount' => Decimal::add('0.0000', (string) $line->refund_amount),
                'adjustment_amount' => Decimal::add('0.0000', (string) $line->adjustment_amount),
                'net_amount' => Decimal::add('0.0000', (string) $line->net_amount),
                'matched' => $matched !== null,
                'match' => $matched,
                'sale_candidates' => $saleCandidates->all(),
                'credit_note_candidates' => $creditNoteCandidates->all(),
                'refund_record_candidates' => $refundRecordCandidates->all(),
            ];
        })->all();

        return [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => (string) $workspace->name,
            ],
            'batch' => [
                'id' => (int) $batch->id,
                'provider' => (string) $batch->provider,
                'settlement_reference' => (string) $batch->settlement_reference,
                'payout_reference' => $batch->payout_reference,
                'branch_id' => $batch->branch_id === null ? null : (int) $batch->branch_id,
                'financial_account_id' => (int) $batch->financial_account_id,
                'financial_account_name' => (string) $batch->financial_account_name,
                'period_start' => (string) $batch->period_start,
                'period_end' => (string) $batch->period_end,
                'currency' => (string) $batch->currency,
                'gross_total' => Decimal::add('0.0000', (string) $batch->gross_total),
                'discount_total' => Decimal::add('0.0000', (string) $batch->discount_total),
                'fee_total' => Decimal::add('0.0000', (string) $batch->fee_total),
                'refund_total' => Decimal::add('0.0000', (string) $batch->refund_total),
                'adjustment_total' => Decimal::add('0.0000', (string) $batch->adjustment_total),
                'net_payout' => Decimal::add('0.0000', (string) $batch->net_payout),
                'line_count' => (int) $batch->line_count,
                'imported_at' => (string) $batch->imported_at,
            ],
            'lines' => $lines,
            'bank_match' => $bankMatch === null ? null : [
                'match_id' => (int) $bankMatch->match_id,
                'bank_transaction_id' => (int) $bankMatch->bank_transaction_id,
                'transaction_date' => (string) $bankMatch->transaction_date,
                'amount' => Decimal::add('0.0000', (string) $bankMatch->amount),
                'currency' => (string) $bankMatch->currency,
                'external_reference' => $bankMatch->external_reference,
            ],
            'bank_candidates' => $bankCandidates->map(static fn (object $candidate): array => [
                'id' => (int) $candidate->id,
                'transaction_date' => (string) $candidate->transaction_date,
                'amount' => Decimal::add('0.0000', (string) $candidate->amount),
                'currency' => (string) $candidate->currency,
                'external_reference' => $candidate->external_reference,
                'description' => $candidate->description,
            ])->all(),
            'can_manage' => $canManage,
        ];
    }

    /**
     * Import a normalized provider batch as immutable financial evidence.
     * This method intentionally creates no income, expense, refund or journal.
     *
     * @return array{id:int, line_count:int, net_payout:string, payload_hash:string, replayed:bool}
     */
    public function ingest(int $workspaceId, User $actor, array $data): array
    {
        [$tenant, $workspace] = $this->authorizedWorkspace($workspaceId, $actor);
        $provider = trim((string) ($data['provider'] ?? ''));
        $reference = trim((string) ($data['settlement_reference'] ?? ''));
        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));

        if (preg_match('/^[a-z][a-z0-9_-]{1,39}$/D', $provider) !== 1
            || $reference === '' || mb_strlen($reference) > 160
            || preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $idempotencyKey) !== 1) {
            throw ValidationException::withMessages([
                'provider' => 'شناسه Provider، مرجع تسویه یا کلید یکتای درخواست معتبر نیست.',
            ]);
        }

        $periodStart = $this->date((string) ($data['period_start'] ?? ''), 'period_start');
        $periodEnd = $this->date((string) ($data['period_end'] ?? ''), 'period_end');
        if ($periodEnd->lessThan($periodStart) || $periodStart->diffInDays($periodEnd) > 366) {
            throw ValidationException::withMessages([
                'period_end' => 'دوره تسویه باید معتبر، معکوس‌نشده و حداکثر ۳۶۷ روز باشد.',
            ]);
        }

        $linesInput = $data['lines'] ?? null;
        if (! is_array($linesInput) || ! array_is_list($linesInput)
            || $linesInput === [] || count($linesInput) > self::MAX_LINES) {
            throw ValidationException::withMessages([
                'lines' => 'هر تسویه باید بین ۱ تا ۱۰۰۰ ریزخط معتبر داشته باشد.',
            ]);
        }

        // Distinct bank-account row locks do not serialize imports that
        // race on the same Workspace idempotency key or Provider reference.
        // Capture the canonical identity so a unique-index loser can resolve
        // the committed winner after its transaction has rolled back.
        $attemptedPayloadHash = null;

        try {
            return DB::transaction(function () use (
                $tenant,
                $workspace,
                $actor,
                $provider,
                $reference,
                $idempotencyKey,
                $periodStart,
                $periodEnd,
                $linesInput,
                $data,
                &$attemptedPayloadHash,
            ): array {
                $accountId = (int) ($data['financial_account_id'] ?? 0);
                $account = DB::table('financial_accounts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $accountId)
                    ->where('type', 'bank')
                    ->lockForUpdate()
                    ->first(['id', 'branch_id', 'currency', 'is_active']);

                if (! $account) {
                    throw ValidationException::withMessages([
                        'financial_account_id' => 'حساب بانکی فعال و متعلق به همین Workspace انتخاب کنید.',
                    ]);
                }

                $this->authorization->assertCanAccessBranch(
                    $workspace,
                    $tenant,
                    $actor,
                    $account->branch_id === null ? null : (int) $account->branch_id,
                );

                $currency = strtoupper(trim((string) ($data['currency'] ?? '')));
                if ($currency !== strtoupper((string) $account->currency)) {
                    throw ValidationException::withMessages([
                        'currency' => 'ارز تسویه باید با ارز حساب بانکی مقصد یکسان باشد.',
                    ]);
                }

                $providerAccountReference = $this->optionalReference(
                    $data['provider_account_reference'] ?? null,
                    120,
                    'provider_account_reference',
                );
                $payoutReference = $this->optionalReference(
                    $data['payout_reference'] ?? null,
                    160,
                    'payout_reference',
                );

                $normalizedLines = [];
                $seenLineReferences = [];
                $totals = [
                    'gross_total' => '0.0000',
                    'discount_total' => '0.0000',
                    'fee_total' => '0.0000',
                    'refund_total' => '0.0000',
                    'adjustment_total' => '0.0000',
                    'net_payout' => '0.0000',
                ];

                foreach ($linesInput as $index => $line) {
                    if (! is_array($line)) {
                        throw ValidationException::withMessages([
                            "lines.{$index}" => 'ساختار ریزخط تسویه معتبر نیست.',
                        ]);
                    }

                    $lineType = trim((string) ($line['line_type'] ?? ''));
                    if (! in_array($lineType, ['sale', 'refund', 'chargeback', 'fee', 'adjustment'], true)) {
                        throw ValidationException::withMessages([
                            "lines.{$index}.line_type" => 'نوع ریزخط تسویه پشتیبانی نمی‌شود.',
                        ]);
                    }

                    $lineReference = $this->optionalReference($line['line_reference'] ?? null, 160, "lines.{$index}.line_reference");
                    if ($lineReference !== null) {
                        if (isset($seenLineReferences[$lineReference])) {
                            throw ValidationException::withMessages([
                                "lines.{$index}.line_reference" => 'مرجع ریزخط در یک تسویه نباید تکراری باشد.',
                            ]);
                        }
                        $seenLineReferences[$lineReference] = true;
                    }

                    $externalOrderReference = $this->optionalReference(
                        $line['external_order_reference'] ?? null,
                        100,
                        "lines.{$index}.external_order_reference",
                    );

                    $gross = $this->amount($line['gross_amount'] ?? '0', false, "lines.{$index}.gross_amount");
                    $discount = $this->amount($line['discount_amount'] ?? '0', false, "lines.{$index}.discount_amount");
                    $fee = $this->amount($line['fee_amount'] ?? '0', false, "lines.{$index}.fee_amount");
                    $refund = $this->amount($line['refund_amount'] ?? '0', false, "lines.{$index}.refund_amount");
                    $adjustment = $this->amount($line['adjustment_amount'] ?? '0', true, "lines.{$index}.adjustment_amount");

                    if (Decimal::compare($discount, $gross) > 0) {
                        throw ValidationException::withMessages([
                            "lines.{$index}.discount_amount" => 'تخفیف ریزخط نمی‌تواند از فروش ناخالص بیشتر باشد.',
                        ]);
                    }

                    $this->validateLineShape(
                        $lineType,
                        $externalOrderReference,
                        $gross,
                        $discount,
                        $fee,
                        $refund,
                        $adjustment,
                        $index,
                    );

                    // Fees and refunds can produce a legitimate negative payout movement.
                    // Keep the entire calculation exact without the non-negative subtract guard.
                    $net = Decimal::add(
                        Decimal::subtractSigned(
                            Decimal::subtractSigned(
                                Decimal::subtractSigned($gross, $discount),
                                $fee,
                            ),
                            $refund,
                        ),
                        $adjustment,
                    );

                    $fingerprint = hash('sha256', json_encode([
                        'line_number' => $index + 1,
                        'line_type' => $lineType,
                        'line_reference' => $lineReference,
                        'external_order_reference' => $externalOrderReference,
                        'gross_amount' => $gross,
                        'discount_amount' => $discount,
                        'fee_amount' => $fee,
                        'refund_amount' => $refund,
                        'adjustment_amount' => $adjustment,
                        'net_amount' => $net,
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

                    $normalizedLines[] = [
                        'line_number' => $index + 1,
                        'line_type' => $lineType,
                        'line_reference' => $lineReference,
                        'external_order_reference' => $externalOrderReference,
                        'gross_amount' => $gross,
                        'discount_amount' => $discount,
                        'fee_amount' => $fee,
                        'refund_amount' => $refund,
                        'adjustment_amount' => $adjustment,
                        'net_amount' => $net,
                        'fingerprint' => $fingerprint,
                    ];

                    $totals['gross_total'] = Decimal::add($totals['gross_total'], $gross);
                    $totals['discount_total'] = Decimal::add($totals['discount_total'], $discount);
                    $totals['fee_total'] = Decimal::add($totals['fee_total'], $fee);
                    $totals['refund_total'] = Decimal::add($totals['refund_total'], $refund);
                    $totals['adjustment_total'] = Decimal::add($totals['adjustment_total'], $adjustment);
                    $totals['net_payout'] = Decimal::add($totals['net_payout'], $net);
                }

                foreach ([
                    'gross_total',
                    'discount_total',
                    'fee_total',
                    'refund_total',
                    'adjustment_total',
                    'net_payout',
                ] as $field) {
                    $provided = $this->amount($data[$field] ?? null, $field === 'adjustment_total' || $field === 'net_payout', $field);
                    if (Decimal::compare($provided, $totals[$field]) !== 0) {
                        throw ValidationException::withMessages([
                            $field => 'جمع اعلام‌شده با مجموع دقیق ریزخط‌های تسویه سازگار نیست.',
                        ]);
                    }
                }

                $payload = [
                    'provider' => $provider,
                    'provider_account_reference' => $providerAccountReference,
                    'settlement_reference' => $reference,
                    'payout_reference' => $payoutReference,
                    'financial_account_id' => $accountId,
                    'branch_id' => $account->branch_id === null ? null : (int) $account->branch_id,
                    'period_start' => $periodStart->toDateString(),
                    'period_end' => $periodEnd->toDateString(),
                    'currency' => $currency,
                    ...$totals,
                    'lines' => $normalizedLines,
                ];
                $payloadHash = hash('sha256', json_encode(
                    $payload,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                ));
                $attemptedPayloadHash = $payloadHash;

                $existing = DB::table('financial_commerce_settlement_batches')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('idempotency_key', $idempotencyKey)
                    ->first(['id', 'payload_hash', 'line_count', 'net_payout']);

                if ($existing) {
                    if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'کلید تکراری تسویه با اطلاعات متفاوت استفاده شده است.',
                        ]);
                    }

                    return [
                        'id' => (int) $existing->id,
                        'line_count' => (int) $existing->line_count,
                        'net_payout' => Decimal::add('0.0000', (string) $existing->net_payout),
                        'payload_hash' => (string) $existing->payload_hash,
                        'replayed' => true,
                    ];
                }

                // Existing exact retries remain readable after an account is deactivated.
                // New settlement imports still require an active bank account.
                if (! (bool) $account->is_active) {
                    throw ValidationException::withMessages([
                        'financial_account_id' => 'برای واردکردن تسویه جدید، حساب بانکی فعال و متعلق به همین Workspace انتخاب کنید.',
                    ]);
                }

                $duplicateReference = DB::table('financial_commerce_settlement_batches')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('provider', $provider)
                    ->where('settlement_reference', $reference)
                    ->exists();

                if ($duplicateReference) {
                    throw ValidationException::withMessages([
                        'settlement_reference' => 'این مرجع تسویه قبلاً برای همین Provider در Workspace ثبت شده است.',
                    ]);
                }

                $batchId = (int) DB::table('financial_commerce_settlement_batches')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $payload['branch_id'],
                    'financial_account_id' => $accountId,
                    'provider' => $provider,
                    'provider_account_reference' => $providerAccountReference,
                    'settlement_reference' => $reference,
                    'payout_reference' => $payoutReference,
                    'period_start' => $payload['period_start'],
                    'period_end' => $payload['period_end'],
                    'currency' => $currency,
                    ...$totals,
                    'line_count' => count($normalizedLines),
                    'payload_hash' => $payloadHash,
                    'idempotency_key' => $idempotencyKey,
                    'created_by' => $actor->getKey(),
                    'imported_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                foreach ($normalizedLines as $line) {
                    DB::table('financial_commerce_settlement_lines')->insert([
                        'tenant_id' => $tenant->getKey(),
                        'workspace_id' => $workspace->getKey(),
                        'batch_id' => $batchId,
                        ...$line,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $this->audit(
                    (int) $tenant->getKey(),
                    (int) $workspace->getKey(),
                    (int) $actor->getKey(),
                    'financial.commerce.settlement.imported',
                    'financial_commerce_settlement_batch',
                    $batchId,
                    [
                        'provider' => $provider,
                        'settlement_reference' => $reference,
                        'line_count' => count($normalizedLines),
                        'currency' => $currency,
                        'net_payout' => $totals['net_payout'],
                        'payload_hash' => $payloadHash,
                    ],
                );

                return [
                    'id' => $batchId,
                    'line_count' => count($normalizedLines),
                    'net_payout' => $totals['net_payout'],
                    'payload_hash' => $payloadHash,
                    'replayed' => false,
                ];
            }, 3);
        } catch (QueryException $exception) {
            if ($attemptedPayloadHash === null || ! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            // Recover only recognized unique-index races. Foreign-key, connection,
            // timeout, and all other database failures remain visible to callers.
            $committedWinner = DB::table('financial_commerce_settlement_batches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first(['id', 'payload_hash', 'line_count', 'net_payout']);

            if ($committedWinner) {
                if (! hash_equals((string) $committedWinner->payload_hash, $attemptedPayloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'کلید تکراری تسویه با اطلاعات متفاوت استفاده شده است.',
                    ]);
                }

                return [
                    'id' => (int) $committedWinner->id,
                    'line_count' => (int) $committedWinner->line_count,
                    'net_payout' => Decimal::add('0.0000', (string) $committedWinner->net_payout),
                    'payload_hash' => (string) $committedWinner->payload_hash,
                    'replayed' => true,
                ];
            }

            $duplicateReference = DB::table('financial_commerce_settlement_batches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('provider', $provider)
                ->where('settlement_reference', $reference)
                ->exists();

            if ($duplicateReference) {
                throw ValidationException::withMessages([
                    'settlement_reference' => 'این مرجع تسویه قبلاً برای همین Provider در Workspace ثبت شده است.',
                ]);
            }

            throw $exception;
        }
    }

    /**
     * Link a sale settlement line to a posted local sale by stable source reference,
     * never by amount or customer name alone. Partial settlements are cumulative.
     */
    public function matchSaleLine(
        int $workspaceId,
        int $batchId,
        int $lineId,
        int $saleOrderId,
        User $actor,
    ): int {
        [$tenant, $workspace] = $this->authorizedWorkspace($workspaceId, $actor);

        return DB::transaction(function () use ($tenant, $workspace, $actor, $batchId, $lineId, $saleOrderId): int {
            $batch = DB::table('financial_commerce_settlement_batches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $batchId)
                ->lockForUpdate()
                ->first();

            abort_unless($batch, 404);
            $this->authorization->assertCanAccessBranch(
                $workspace,
                $tenant,
                $actor,
                $batch->branch_id === null ? null : (int) $batch->branch_id,
            );
            $line = $this->lockedLine((int) $tenant->getKey(), (int) $workspace->getKey(), $batchId, $lineId);
            if ($line->line_type !== 'sale' || $line->external_order_reference === null) {
                throw ValidationException::withMessages([
                    'line' => 'فقط ریزخط فروش دارای شناسه مبدأ قابل تطبیق با سفارش فروش است.',
                ]);
            }

            $sale = DB::table('operations_sales_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $saleOrderId)
                ->lockForUpdate()
                ->first(['id', 'source_reference', 'status', 'currency', 'total_amount', 'warehouse_id']);

            if (! $sale || $sale->status !== 'posted'
                || ! hash_equals((string) $line->external_order_reference, (string) ($sale->source_reference ?? ''))
                || strtoupper((string) $sale->currency) !== strtoupper((string) $batch->currency)) {
                throw ValidationException::withMessages([
                    'sale_order_id' => 'سفارش فروش باید نهایی‌شده، هم‌ارز و دارای شناسه مبدأ دقیقاً یکسان باشد.',
                ]);
            }

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $sale->warehouse_id)
                ->first(['branch_id']);
            if (! $warehouse || ($batch->branch_id !== null
                && (int) ($warehouse->branch_id ?? 0) !== (int) $batch->branch_id)) {
                throw ValidationException::withMessages([
                    'sale_order_id' => 'سفارش فروش به شعبه حساب تسویه تعلق ندارد.',
                ]);
            }

            $matchedRevenue = Decimal::subtract(
                (string) $line->gross_amount,
                (string) $line->discount_amount,
            );
            if (Decimal::compare($matchedRevenue, '0') <= 0) {
                throw ValidationException::withMessages([
                    'line' => 'مبلغ خالص فروش ریزخط باید مثبت باشد.',
                ]);
            }

            $existingMatchId = $this->existingLineMatch(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $batchId,
                $lineId,
                'sale',
                $saleOrderId,
                null,
                null,
                (string) $sale->source_reference,
                $matchedRevenue,
            );
            if ($existingMatchId !== null) {
                return $existingMatchId;
            }

            // SQLite may coerce DECIMAL SUM to a floating-point number.
            // Fold persisted decimal strings through Decimal so partial
            // settlements stay exact on every supported database engine.
            $previous = '0.0000';
            // Authorization reads above can establish a REPEATABLE READ snapshot
            // before this transaction waits for the sale row lock. Read matches
            // with a current locking read so earlier committed batches are visible.
            $previousMatches = DB::table('financial_commerce_settlement_line_matches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('source_type', 'sale')
                ->where('sale_order_id', $saleOrderId)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('matched_amount');

            foreach ($previousMatches as $previousMatchAmount) {
                $previous = Decimal::add($previous, (string) $previousMatchAmount);
            }

            if (Decimal::compare(Decimal::add($previous, $matchedRevenue), (string) $sale->total_amount) > 0) {
                throw ValidationException::withMessages([
                    'line' => 'مجموع تسویه‌های قبلی و جدید از مبلغ سفارش فروش بیشتر می‌شود.',
                ]);
            }

            $matchId = (int) DB::table('financial_commerce_settlement_line_matches')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'batch_id' => $batchId,
                'settlement_line_id' => $lineId,
                'source_type' => 'sale',
                'sale_order_id' => $saleOrderId,
                'credit_note_id' => null,
                'credit_note_refund_id' => null,
                'source_reference' => (string) $sale->source_reference,
                'matched_amount' => $matchedRevenue,
                'matched_by' => $actor->getKey(),
                'matched_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.commerce.settlement.sale_line_matched',
                'financial_commerce_settlement_line_match',
                $matchId,
                [
                    'batch_id' => $batchId,
                    'line_id' => $lineId,
                    'sale_order_id' => $saleOrderId,
                    'source_reference' => $sale->source_reference,
                    'matched_amount' => $matchedRevenue,
                ],
            );

            return $matchId;
        }, 3);
    }

    /** Match a refund/chargeback line to an immutable customer credit-note refund. */
    public function matchCreditNoteRefundLine(
        int $workspaceId,
        int $batchId,
        int $lineId,
        int $creditNoteId,
        User $actor,
    ): int {
        [$tenant, $workspace] = $this->authorizedWorkspace($workspaceId, $actor);

        return DB::transaction(function () use ($tenant, $workspace, $actor, $batchId, $lineId, $creditNoteId): int {
            $batch = DB::table('financial_commerce_settlement_batches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $batchId)
                ->lockForUpdate()
                ->first();

            abort_unless($batch, 404);
            $this->authorization->assertCanAccessBranch(
                $workspace,
                $tenant,
                $actor,
                $batch->branch_id === null ? null : (int) $batch->branch_id,
            );
            $line = $this->lockedLine((int) $tenant->getKey(), (int) $workspace->getKey(), $batchId, $lineId);
            if (! in_array($line->line_type, ['refund', 'chargeback'], true)
                || $line->external_order_reference === null) {
                throw ValidationException::withMessages([
                    'line' => 'فقط ریزخط بازپرداخت یا برگشت وجه دارای شناسه سفارش قابل تطبیق است.',
                ]);
            }

            $note = DB::table('financial_receivable_credit_notes as notes')
                ->join('operations_sales_returns as returns', function ($join): void {
                    $join->on('returns.id', '=', 'notes.sale_return_id')
                        ->on('returns.tenant_id', '=', 'notes.tenant_id')
                        ->on('returns.workspace_id', '=', 'notes.workspace_id');
                })
                ->join('operations_sales_orders as sales', function ($join): void {
                    $join->on('sales.id', '=', 'returns.sale_order_id')
                        ->on('sales.tenant_id', '=', 'returns.tenant_id')
                        ->on('sales.workspace_id', '=', 'returns.workspace_id');
                })
                ->where('notes.tenant_id', $tenant->getKey())
                ->where('notes.workspace_id', $workspace->getKey())
                ->where('notes.id', $creditNoteId)
                ->lockForUpdate()
                ->first([
                    'notes.id',
                    'notes.refund_amount',
                    'notes.refund_base_amount',
                    'notes.currency',
                    'notes.refund_account_currency',
                    'notes.branch_id',
                    'sales.source_reference',
                    'sales.currency as sale_currency',
                ]);

            if (! $note
                || ! hash_equals((string) $line->external_order_reference, (string) ($note->source_reference ?? ''))
                || strtoupper((string) ($note->refund_account_currency ?? $note->currency)) !== strtoupper((string) $batch->currency)
                || ($batch->branch_id !== null && (int) ($note->branch_id ?? 0) !== (int) $batch->branch_id)) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'اعتبارنامه باید به همان شناسه مبدأ سفارش و ارز تسویه تعلق داشته باشد.',
                ]);
            }

            // The credit note is locked above; use a current read after any lock wait.
            $hasSeparateRefundRecords = DB::table('financial_receivable_credit_note_refunds')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('credit_note_id', $creditNoteId)
                ->lockForUpdate()
                ->first(['id']) !== null;

            if ($hasSeparateRefundRecords) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'برای این اعتبارنامه سند بازپرداخت مستقل وجود دارد؛ همان سند بازپرداخت را به ریزخط Provider متصل کنید.',
                ]);
            }

            $accountAmount = strtoupper((string) $note->currency) === strtoupper((string) $note->refund_account_currency)
                ? (string) $note->refund_amount
                : (string) $note->refund_base_amount;

            if (Decimal::compare($accountAmount, (string) $line->refund_amount) !== 0) {
                throw ValidationException::withMessages([
                    'line' => 'مبلغ بازپرداخت Provider با بازپرداخت نقدی ثبت‌شده در اعتبارنامه یکسان نیست.',
                ]);
            }

            $existingMatchId = $this->existingLineMatch(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $batchId,
                $lineId,
                'credit_note',
                null,
                $creditNoteId,
                null,
                (string) $note->source_reference,
                $accountAmount,
            );
            if ($existingMatchId !== null) {
                return $existingMatchId;
            }

            $alreadyMatched = DB::table('financial_commerce_settlement_line_matches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('source_type', 'credit_note')
                ->where('credit_note_id', $creditNoteId)
                ->lockForUpdate()
                ->first(['id']) !== null;

            if ($alreadyMatched) {
                throw ValidationException::withMessages([
                    'credit_note_id' => 'این بازپرداخت قبلاً به یک ریزخط تسویه متصل شده است.',
                ]);
            }

            $matchId = (int) DB::table('financial_commerce_settlement_line_matches')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'batch_id' => $batchId,
                'settlement_line_id' => $lineId,
                'source_type' => 'credit_note',
                'sale_order_id' => null,
                'credit_note_id' => $creditNoteId,
                'credit_note_refund_id' => null,
                'source_reference' => (string) $note->source_reference,
                'matched_amount' => $accountAmount,
                'matched_by' => $actor->getKey(),
                'matched_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.commerce.settlement.refund_line_matched',
                'financial_commerce_settlement_line_match',
                $matchId,
                [
                    'batch_id' => $batchId,
                    'line_id' => $lineId,
                    'credit_note_id' => $creditNoteId,
                    'source_reference' => $note->source_reference,
                    'matched_amount' => $accountAmount,
                ],
            );

            return $matchId;
        }, 3);
    }

    /** Match a later, separately recorded cash refund to its provider settlement line. */
    public function matchRefundRecordLine(
        int $workspaceId,
        int $batchId,
        int $lineId,
        int $refundRecordId,
        User $actor,
    ): int {
        [$tenant, $workspace] = $this->authorizedWorkspace($workspaceId, $actor);

        return DB::transaction(function () use ($tenant, $workspace, $actor, $batchId, $lineId, $refundRecordId): int {
            $batch = DB::table('financial_commerce_settlement_batches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $batchId)
                ->lockForUpdate()
                ->first();

            abort_unless($batch, 404);
            $this->authorization->assertCanAccessBranch(
                $workspace,
                $tenant,
                $actor,
                $batch->branch_id === null ? null : (int) $batch->branch_id,
            );
            $line = $this->lockedLine((int) $tenant->getKey(), (int) $workspace->getKey(), $batchId, $lineId);
            if (! in_array($line->line_type, ['refund', 'chargeback'], true)
                || $line->external_order_reference === null) {
                throw ValidationException::withMessages([
                    'line' => 'فقط ریزخط بازپرداخت یا برگشت وجه دارای شناسه سفارش قابل تطبیق است.',
                ]);
            }

            $refund = DB::table('financial_receivable_credit_note_refunds as refunds')
                ->join('financial_receivable_credit_notes as notes', function ($join): void {
                    $join->on('notes.id', '=', 'refunds.credit_note_id')
                        ->on('notes.tenant_id', '=', 'refunds.tenant_id')
                        ->on('notes.workspace_id', '=', 'refunds.workspace_id');
                })
                ->join('operations_sales_returns as returns', function ($join): void {
                    $join->on('returns.id', '=', 'notes.sale_return_id')
                        ->on('returns.tenant_id', '=', 'notes.tenant_id')
                        ->on('returns.workspace_id', '=', 'notes.workspace_id');
                })
                ->join('operations_sales_orders as sales', function ($join): void {
                    $join->on('sales.id', '=', 'returns.sale_order_id')
                        ->on('sales.tenant_id', '=', 'returns.tenant_id')
                        ->on('sales.workspace_id', '=', 'returns.workspace_id');
                })
                ->where('refunds.tenant_id', $tenant->getKey())
                ->where('refunds.workspace_id', $workspace->getKey())
                ->where('refunds.id', $refundRecordId)
                ->lockForUpdate()
                ->first([
                    'refunds.id',
                    'refunds.currency',
                    'refunds.account_currency',
                    'refunds.amount',
                    'refunds.refund_base_amount',
                    'refunds.branch_id',
                    'refunds.credit_note_id',
                    'sales.source_reference',
                ]);

            if (! $refund
                || ! hash_equals((string) $line->external_order_reference, (string) ($refund->source_reference ?? ''))
                || strtoupper((string) $refund->account_currency) !== strtoupper((string) $batch->currency)
                || ($batch->branch_id !== null && (int) ($refund->branch_id ?? 0) !== (int) $batch->branch_id)) {
                throw ValidationException::withMessages([
                    'refund_record_id' => 'بازپرداخت باید به شناسه مبدأ سفارش و حساب/ارز همین تسویه تعلق داشته باشد.',
                ]);
            }

            $accountAmount = strtoupper((string) $refund->currency) === strtoupper((string) $refund->account_currency)
                ? (string) $refund->amount
                : (string) $refund->refund_base_amount;
            if (Decimal::compare($accountAmount, (string) $line->refund_amount) !== 0) {
                throw ValidationException::withMessages([
                    'line' => 'مبلغ بازپرداخت Provider با سند بازپرداخت نقدی محلی یکسان نیست.',
                ]);
            }

            $existingMatchId = $this->existingLineMatch(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $batchId,
                $lineId,
                'credit_note_refund',
                null,
                null,
                $refundRecordId,
                (string) $refund->source_reference,
                $accountAmount,
            );
            if ($existingMatchId !== null) {
                return $existingMatchId;
            }

            $alreadyMatched = DB::table('financial_commerce_settlement_line_matches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where(function ($query) use ($refundRecordId, $refund): void {
                    $query->where(function ($nested) use ($refundRecordId): void {
                        $nested->where('source_type', 'credit_note_refund')
                            ->where('credit_note_refund_id', $refundRecordId);
                    })->orWhere(function ($nested) use ($refund): void {
                        $nested->where('source_type', 'credit_note')
                            ->where('credit_note_id', $refund->credit_note_id);
                    });
                })
                ->lockForUpdate()
                ->first(['id']) !== null;
            if ($alreadyMatched) {
                throw ValidationException::withMessages([
                    'refund_record_id' => 'این سند بازپرداخت قبلاً به یک ریزخط تسویه متصل شده است.',
                ]);
            }

            $matchId = (int) DB::table('financial_commerce_settlement_line_matches')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'batch_id' => $batchId,
                'settlement_line_id' => $lineId,
                'source_type' => 'credit_note_refund',
                'sale_order_id' => null,
                'credit_note_id' => null,
                'credit_note_refund_id' => $refundRecordId,
                'source_reference' => (string) $refund->source_reference,
                'matched_amount' => $accountAmount,
                'matched_by' => $actor->getKey(),
                'matched_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.commerce.settlement.refund_record_matched',
                'financial_commerce_settlement_line_match',
                $matchId,
                [
                    'batch_id' => $batchId,
                    'line_id' => $lineId,
                    'credit_note_refund_id' => $refundRecordId,
                    'source_reference' => $refund->source_reference,
                    'matched_amount' => $accountAmount,
                ],
            );

            return $matchId;
        }, 3);
    }

    /** Link provider net payout to one exact bank row without changing its ledger reconciliation state. */
    public function linkBankPayout(
        int $workspaceId,
        int $batchId,
        int $bankTransactionId,
        User $actor,
    ): int {
        [$tenant, $workspace] = $this->authorizedWorkspace($workspaceId, $actor);

        return DB::transaction(function () use ($tenant, $workspace, $actor, $batchId, $bankTransactionId): int {
            $batch = DB::table('financial_commerce_settlement_batches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $batchId)
                ->lockForUpdate()
                ->first();

            abort_unless($batch, 404);
            $this->authorization->assertCanAccessBranch(
                $workspace,
                $tenant,
                $actor,
                $batch->branch_id === null ? null : (int) $batch->branch_id,
            );

            $bank = DB::table('financial_bank_transactions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $bankTransactionId)
                ->lockForUpdate()
                ->first(['id', 'financial_account_id', 'transaction_date', 'amount', 'currency', 'status', 'external_reference']);

            if (! $bank
                || (int) $bank->financial_account_id !== (int) $batch->financial_account_id
                || strtoupper((string) $bank->currency) !== strtoupper((string) $batch->currency)
                || (string) $bank->transaction_date < (string) $batch->period_start
                || (string) $bank->transaction_date > (string) $batch->period_end
                || $bank->status === 'ignored'
                || Decimal::compare((string) $bank->amount, (string) $batch->net_payout) !== 0) {
                throw ValidationException::withMessages([
                    'bank_transaction_id' => 'تراکنش بانکی باید متعلق به حساب و ارز تسویه، در بازه دوره و با مبلغ خالص دقیقاً یکسان باشد.',
                ]);
            }

            if ($batch->payout_reference !== null
                && ($bank->external_reference === null
                    || ! hash_equals((string) $batch->payout_reference, (string) $bank->external_reference))) {
                throw ValidationException::withMessages([
                    'bank_transaction_id' => 'شناسه واریز Provider با مرجع تراکنش بانکی یکسان نیست.',
                ]);
            }

            $existingBatchMatch = DB::table('financial_commerce_settlement_bank_matches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('batch_id', $batchId)
                ->lockForUpdate()
                ->first();

            if ($existingBatchMatch) {
                $sameMatch = (int) $existingBatchMatch->bank_transaction_id === $bankTransactionId
                    && (int) $existingBatchMatch->financial_account_id === (int) $batch->financial_account_id
                    && strtoupper((string) $existingBatchMatch->currency) === strtoupper((string) $batch->currency)
                    && Decimal::compare((string) $existingBatchMatch->matched_amount, (string) $batch->net_payout) === 0;

                if ($sameMatch) {
                    return (int) $existingBatchMatch->id;
                }

                throw ValidationException::withMessages([
                    'bank_transaction_id' => 'این تسویه قبلاً به تراکنش بانکی دیگری متصل شده است و شواهد ثبت‌شده تغییرناپذیر هستند.',
                ]);
            }

            $existingBankMatch = DB::table('financial_commerce_settlement_bank_matches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('bank_transaction_id', $bankTransactionId)
                ->lockForUpdate()
                ->first();

            if ($existingBankMatch) {
                throw ValidationException::withMessages([
                    'bank_transaction_id' => 'این تراکنش بانکی قبلاً به یک batch تسویه دیگر متصل شده است.',
                ]);
            }

            $matchId = (int) DB::table('financial_commerce_settlement_bank_matches')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'batch_id' => $batchId,
                'bank_transaction_id' => $bankTransactionId,
                'financial_account_id' => $batch->financial_account_id,
                'matched_amount' => $batch->net_payout,
                'currency' => $batch->currency,
                'matched_by' => $actor->getKey(),
                'matched_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'financial.commerce.settlement.payout_matched',
                'financial_commerce_settlement_bank_match',
                $matchId,
                [
                    'batch_id' => $batchId,
                    'bank_transaction_id' => $bankTransactionId,
                    'financial_account_id' => (int) $batch->financial_account_id,
                    'matched_amount' => $batch->net_payout,
                    'currency' => $batch->currency,
                ],
            );

            return $matchId;
        }, 3);
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $message = strtolower($exception->getMessage());

        return in_array($driverCode, [1062, 23505], true)
            || ($driverCode === 19 && str_contains($message, 'unique constraint'))
            || str_contains($message, 'duplicate entry')
            || str_contains($message, 'duplicate key value violates unique constraint');
    }

    /** @return array{Tenant,Workspace} */
    private function authorizedWorkspace(int $workspaceId, User $actor): array
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        if (! $workspace->isBusiness()) {
            throw ValidationException::withMessages([
                'workspace' => 'تسویه کانال فروش فقط در Workspace کسب‌وکار قابل استفاده است.',
            ]);
        }

        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        return [$tenant, $workspace];
    }

    private function lockedLine(int $tenantId, int $workspaceId, int $batchId, int $lineId): object
    {
        $line = DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('batch_id', $batchId)
            ->where('id', $lineId)
            ->lockForUpdate()
            ->first();

        abort_unless($line, 404);

        return $line;
    }

    /**
     * Return an existing immutable settlement-line match only for an exact retry.
     * Conflicting targets or amounts remain rejected as domain validation errors.
     */
    private function existingLineMatch(
        int $tenantId,
        int $workspaceId,
        int $batchId,
        int $lineId,
        string $sourceType,
        ?int $saleOrderId,
        ?int $creditNoteId,
        ?int $creditNoteRefundId,
        string $sourceReference,
        string $matchedAmount,
    ): ?int {
        $existing = DB::table('financial_commerce_settlement_line_matches')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('settlement_line_id', $lineId)
            ->lockForUpdate()
            ->first();

        if (! $existing) {
            return null;
        }

        $actualReferences = [
            'sale_order_id' => $existing->sale_order_id === null ? null : (int) $existing->sale_order_id,
            'credit_note_id' => $existing->credit_note_id === null ? null : (int) $existing->credit_note_id,
            'credit_note_refund_id' => $existing->credit_note_refund_id === null ? null : (int) $existing->credit_note_refund_id,
        ];
        $expectedReferences = [
            'sale_order_id' => $saleOrderId,
            'credit_note_id' => $creditNoteId,
            'credit_note_refund_id' => $creditNoteRefundId,
        ];

        $sameMatch = (int) $existing->batch_id === $batchId
            && (string) $existing->source_type === $sourceType
            && $actualReferences === $expectedReferences
            && hash_equals((string) $existing->source_reference, $sourceReference)
            && Decimal::compare((string) $existing->matched_amount, $matchedAmount) === 0;

        if ($sameMatch) {
            return (int) $existing->id;
        }

        throw ValidationException::withMessages([
            'line' => 'این ریزخط قبلاً با سند یا مبلغ متفاوتی تطبیق داده شده است.',
        ]);
    }

    private function validateLineShape(
        string $lineType,
        ?string $externalOrderReference,
        string $gross,
        string $discount,
        string $fee,
        string $refund,
        string $adjustment,
        int $index,
    ): void {
        if (in_array($lineType, ['sale', 'refund', 'chargeback'], true) && $externalOrderReference === null) {
            throw ValidationException::withMessages([
                "lines.{$index}.external_order_reference" => 'شناسه سفارش مبدأ برای ریزخط فروش، بازپرداخت یا برگشت وجه الزامی است.',
            ]);
        }

        if ($lineType === 'sale'
            && (Decimal::compare($gross, '0') <= 0
                || Decimal::compare($fee, '0') !== 0
                || Decimal::compare($refund, '0') !== 0
                || Decimal::compare($adjustment, '0') !== 0)) {
            throw ValidationException::withMessages([
                "lines.{$index}.gross_amount" => 'ریزخط فروش باید مبلغ ناخالص مثبت داشته باشد و کارمزد، بازپرداخت و تعدیل آن در ریزخط‌های مستقل ثبت شوند.',
            ]);
        }

        if (in_array($lineType, ['refund', 'chargeback'], true)
            && (Decimal::compare($refund, '0') <= 0
                || Decimal::compare($gross, '0') !== 0
                || Decimal::compare($discount, '0') !== 0
                || Decimal::compare($fee, '0') !== 0
                || Decimal::compare($adjustment, '0') !== 0)) {
            throw ValidationException::withMessages([
                "lines.{$index}.refund_amount" => 'ریزخط بازپرداخت باید فقط مبلغ بازپرداخت مثبت داشته باشد.',
            ]);
        }

        if ($lineType === 'fee'
            && (Decimal::compare($fee, '0') <= 0
                || Decimal::compare($gross, '0') !== 0
                || Decimal::compare($discount, '0') !== 0
                || Decimal::compare($refund, '0') !== 0
                || Decimal::compare($adjustment, '0') !== 0
                || $externalOrderReference !== null)) {
            throw ValidationException::withMessages([
                "lines.{$index}.fee_amount" => 'ریزخط کارمزد باید فقط مبلغ کارمزد مثبت و بدون مرجع سفارش داشته باشد.',
            ]);
        }

        if ($lineType === 'adjustment'
            && (Decimal::compare($adjustment, '0') === 0
                || Decimal::compare($gross, '0') !== 0
                || Decimal::compare($discount, '0') !== 0
                || Decimal::compare($fee, '0') !== 0
                || Decimal::compare($refund, '0') !== 0
                || $externalOrderReference !== null)) {
            throw ValidationException::withMessages([
                "lines.{$index}.adjustment_amount" => 'ریزخط تعدیل باید فقط تعدیل علامت‌دار و بدون مرجع سفارش داشته باشد.',
            ]);
        }
    }

    private function amount(mixed $value, bool $signed, string $field): string
    {
        if (! is_string($value) && ! is_int($value)) {
            throw ValidationException::withMessages([
                $field => 'مبلغ باید رشته عددی دقیق باشد.',
            ]);
        }

        $raw = trim((string) $value);
        $pattern = $signed
            ? '/^-?(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/D'
            : '/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/D';

        if (preg_match($pattern, $raw) !== 1) {
            throw ValidationException::withMessages([
                $field => 'مبلغ باید عددی با حداکثر چهار رقم اعشار و بدون جداکننده هزارگان باشد.',
            ]);
        }

        return Decimal::add('0.0000', $raw);
    }

    private function date(string $value, string $field): CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
            if (! $date || $date->format('Y-m-d') !== $value) {
                throw new \InvalidArgumentException('Invalid date.');
            }

            return $date;
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                $field => 'تاریخ باید با قالب YYYY-MM-DD معتبر باشد.',
            ]);
        }
    }

    private function optionalReference(mixed $value, int $maxLength, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value)) {
            throw ValidationException::withMessages([
                $field => 'شناسه مرجع باید متن باشد.',
            ]);
        }

        $reference = trim($value);
        if ($reference === '' || mb_strlen($reference) > $maxLength
            || preg_match('/[\x00-\x1F\x7F]/u', $reference) === 1) {
            throw ValidationException::withMessages([
                $field => 'شناسه مرجع خالی، بیش از حد مجاز یا دارای نویسه کنترلی است.',
            ]);
        }

        return $reference;
    }

    private function audit(
        int $tenantId,
        int $workspaceId,
        int $actorId,
        string $eventKey,
        string $subjectType,
        int $subjectId,
        array $metadata,
    ): void {
        AuditEvent::query()->create([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actorId,
            'event_key' => $eventKey,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }
}

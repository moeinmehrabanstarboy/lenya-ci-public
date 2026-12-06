<?php

namespace App\Services\Manufacturing;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\PostFinancialJournalEntry;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManufacturingCostingLedgerService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly PostFinancialJournalEntry $journals,
        private readonly CurrencyPolicy $currencyPolicy,
    ) {}

    public function postWipEntry(Workspace $workspace, User $actor, int $wipEntryId): int
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($tenant, $workspace, $actor, $wipEntryId): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $entry = DB::table('manufacturing_wip_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $wipEntryId)
                ->lockForUpdate()
                ->first();

            if (! $entry) {
                abort(404);
            }

            $existing = DB::table('manufacturing_cost_ledger_links')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('source_type', 'wip_entry')
                ->where('source_id', $wipEntryId)
                ->lockForUpdate()
                ->first(['ledger_entry_id', 'amount', 'currency']);

            if ($existing) {
                if (Decimal::compare((string) $existing->amount, (string) $entry->amount) !== 0
                    || strtoupper((string) $existing->currency) !== strtoupper((string) $entry->currency)) {
                    throw ValidationException::withMessages([
                        'wip' => 'The existing manufacturing journal link does not match the immutable WIP source.',
                    ]);
                }

                return (int) $existing->ledger_entry_id;
            }

            if (Decimal::compare((string) $entry->amount, '0') <= 0) {
                throw ValidationException::withMessages(['wip' => 'Only positive actual WIP amounts may be posted.']);
            }

            $order = DB::table('manufacturing_production_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $entry->production_order_id)
                ->first(['id', 'order_number', 'branch_id']);

            if (! $order) {
                abort(404);
            }

            $inventoryMovementId = $this->assertWipInventorySource(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                $entry,
            );

            $organization = $this->organization((int) $tenant->getKey(), (int) $lockedWorkspace->getKey());
            $currency = strtoupper((string) $entry->currency);
            if ($currency !== strtoupper((string) $organization->currency)) {
                throw ValidationException::withMessages([
                    'currency' => 'WIP currency must match the Workspace functional currency; no implicit FX conversion is allowed.',
                ]);
            }
            $this->assertExactLedgerAmount((string) $entry->amount, $organization);

            $journalSourceType = 'manufacturing_wip_entry';
            $journalSourceId = $wipEntryId;

            if ($entry->source_type === 'wip_reversal') {
                [$debitAccountId, $creditAccountId, $inventoryMovementId, $sourceLabel, $reversalRecordId] = $this->resolveWipReversalAccounts(
                    (int) $tenant->getKey(),
                    (int) $lockedWorkspace->getKey(),
                    $entry,
                );
                $journalSourceType = 'manufacturing_wip_reversal';
                $journalSourceId = $reversalRecordId;
            } else {
                $wipAccountId = $this->mappedAccount(
                    $tenant,
                    $lockedWorkspace,
                    'work_in_progress_asset',
                    'asset',
                    'debit',
                );

                $inventoryAccountId = $this->mappedAccount(
                    $tenant,
                    $lockedWorkspace,
                    'inventory_asset',
                    'asset',
                    'debit',
                );

                if ($wipAccountId === $inventoryAccountId) {
                    throw ValidationException::withMessages([
                        'chart_account_id' => 'Inventory and WIP must use distinct control accounts.',
                    ]);
                }

                $sourceExpenseAccountId = null;
                if ($entry->source_type === 'direct_cost' && $entry->entry_type === 'debit') {
                    $sourceExpenseAccountId = $this->directCostExpenseAccount(
                        (int) $tenant->getKey(),
                        (int) $lockedWorkspace->getKey(),
                        (int) $entry->source_id,
                        (string) $entry->amount,
                    );
                }

                if ($entry->source_type === 'material_issue' && $entry->entry_type === 'debit') {
                    $debitAccountId = $wipAccountId;
                    $creditAccountId = $inventoryAccountId;
                    $sourceLabel = 'material issue';
                } elseif ($entry->source_type === 'production_output' && $entry->entry_type === 'credit') {
                    $debitAccountId = $inventoryAccountId;
                    $creditAccountId = $wipAccountId;
                    $sourceLabel = 'finished output';
                } elseif ($entry->source_type === 'direct_cost' && $entry->entry_type === 'debit' && $sourceExpenseAccountId !== null) {
                    $debitAccountId = $wipAccountId;
                    $creditAccountId = $sourceExpenseAccountId;
                    $sourceLabel = 'actual direct cost';
                } elseif ($entry->source_type === 'wip_variance' && $entry->entry_type === 'credit') {
                    $debitAccountId = $this->mappedAccount(
                        $tenant,
                        $lockedWorkspace,
                        'wip_variance_expense',
                        'expense',
                        'debit',
                    );
                    $creditAccountId = $wipAccountId;
                    $sourceLabel = 'approved WIP variance';
                } else {
                    throw ValidationException::withMessages([
                        'wip' => 'This WIP source type is not enabled for automatic general-ledger posting.',
                    ]);
                }
            }

            if ($debitAccountId === $creditAccountId) {
                throw ValidationException::withMessages(['chart_account_id' => 'Debit and credit accounts must be different.']);
            }

            $payloadHash = hash('sha256', json_encode([
                'source_type' => 'wip_entry',
                'source_id' => $wipEntryId,
                'debit_account_id' => $debitAccountId,
                'credit_account_id' => $creditAccountId,
                'amount' => (string) $entry->amount,
                'currency' => $currency,
            ], JSON_THROW_ON_ERROR));

            $idempotencyKey = 'manufacturing-wip-ledger-'.substr(hash('sha256', 'wip:'.$wipEntryId), 0, 40);
            $payload = [
                'currency' => $currency,
                'idempotency_key' => $idempotencyKey,
                'description' => 'Manufacturing '.$sourceLabel.' · '.$order->order_number,
                'occurred_at' => \Carbon\CarbonImmutable::parse((string) $entry->occurred_at, 'UTC')->toIso8601String(),
                'source_type' => $journalSourceType,
                'source_id' => $journalSourceId,
                'branch_id' => $order->branch_id === null ? null : (int) $order->branch_id,
                'lines' => [
                    ['chart_account_id' => $debitAccountId, 'side' => 'debit', 'amount' => (string) $entry->amount],
                    ['chart_account_id' => $creditAccountId, 'side' => 'credit', 'amount' => (string) $entry->amount],
                ],
            ];

            if (in_array($entry->source_type, ['material_issue', 'production_output'], true)) {
                $ledgerEntryId = $this->journals->executeForManufacturing(
                    $lockedWorkspace,
                    $actor,
                    $payload,
                    (int) $entry->production_order_id,
                );
            } else {
                // Direct-cost entry creation already requires Finance Manage.
                $ledgerEntryId = $this->journals->execute($lockedWorkspace, $actor, $payload);
            }

            DB::table('manufacturing_cost_ledger_links')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'source_type' => 'wip_entry',
                'source_id' => $wipEntryId,
                'wip_entry_id' => $wipEntryId,
                'inventory_movement_id' => $inventoryMovementId,
                'production_order_id' => $entry->production_order_id,
                'ledger_entry_id' => $ledgerEntryId,
                'debit_chart_account_id' => $debitAccountId,
                'credit_chart_account_id' => $creditAccountId,
                'amount' => $entry->amount,
                'currency' => $currency,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'occurred_at' => $entry->occurred_at,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $ledgerEntryId;
        });
    }

    public function postOpeningValuation(Workspace $workspace, User $actor, int $movementId): int
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($tenant, $workspace, $actor, $movementId): int {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $movement = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $movementId)
                ->where('type', 'opening_valuation')
                ->where('reference_type', 'opening_valuation')
                ->lockForUpdate()
                ->first();

            if (! $movement || (int) $movement->created_by !== (int) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'opening_valuation' => 'The opening valuation source is not valid for this actor.',
                ]);
            }

            $existing = DB::table('manufacturing_cost_ledger_links')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('source_type', 'opening_valuation')
                ->where('source_id', $movementId)
                ->lockForUpdate()
                ->first(['ledger_entry_id', 'amount', 'currency']);

            if ($existing) {
                if (Decimal::compare((string) $existing->amount, (string) $movement->total_cost) !== 0
                    || strtoupper((string) $existing->currency) !== strtoupper((string) $movement->valuation_currency)) {
                    throw ValidationException::withMessages([
                        'opening_valuation' => 'The existing opening valuation link does not match its immutable movement.',
                    ]);
                }

                return (int) $existing->ledger_entry_id;
            }

            if ($movement->unit_cost === null
                || $movement->total_cost === null
                || $movement->valuation_currency === null
                || Decimal::compare((string) $movement->unit_cost, '0') <= 0
                || Decimal::compare((string) $movement->total_cost, '0') <= 0
                || Decimal::compare((string) $movement->quantity, '0') !== 0
                || trim((string) $movement->reason) === '') {
                throw ValidationException::withMessages([
                    'opening_valuation' => 'Opening valuation must have a positive immutable cost, currency, reason and zero physical quantity.',
                ]);
            }

            $organization = $this->organization((int) $tenant->getKey(), (int) $lockedWorkspace->getKey());
            $currency = strtoupper((string) $movement->valuation_currency);
            if ($currency !== strtoupper((string) $organization->currency)) {
                throw ValidationException::withMessages([
                    'currency' => 'Opening valuation currency must match the Workspace functional currency.',
                ]);
            }
            $this->assertExactLedgerAmount((string) $movement->total_cost, $organization);

            $inventoryAccountId = $this->mappedAccount(
                $tenant,
                $lockedWorkspace,
                'inventory_asset',
                'asset',
                'debit',
            );
            $openingEquityAccountId = $this->mappedAccount(
                $tenant,
                $lockedWorkspace,
                'opening_balance_equity',
                'equity',
                'credit',
            );

            if ($inventoryAccountId === $openingEquityAccountId) {
                throw ValidationException::withMessages([
                    'chart_account_id' => 'Inventory and opening-balance offset accounts must be different.',
                ]);
            }

            $idempotencyKey = 'manufacturing-opening-ledger-'.substr(hash('sha256', 'opening:'.$movementId), 0, 32);
            $payloadHash = hash('sha256', json_encode([
                'source_type' => 'opening_valuation',
                'source_id' => $movementId,
                'debit_account_id' => $inventoryAccountId,
                'credit_account_id' => $openingEquityAccountId,
                'amount' => (string) $movement->total_cost,
                'currency' => $currency,
            ], JSON_THROW_ON_ERROR));

            $ledgerEntryId = $this->journals->execute($lockedWorkspace, $actor, [
                'currency' => $currency,
                'idempotency_key' => $idempotencyKey,
                'description' => 'Opening inventory valuation · '.$movementId,
                'occurred_at' => \Carbon\CarbonImmutable::parse((string) $movement->created_at, 'UTC')->toIso8601String(),
                'source_type' => 'manufacturing_opening_valuation',
                'source_id' => $movementId,
                'lines' => [
                    ['chart_account_id' => $inventoryAccountId, 'side' => 'debit', 'amount' => (string) $movement->total_cost],
                    ['chart_account_id' => $openingEquityAccountId, 'side' => 'credit', 'amount' => (string) $movement->total_cost],
                ],
            ]);

            DB::table('manufacturing_cost_ledger_links')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'source_type' => 'opening_valuation',
                'source_id' => $movementId,
                'wip_entry_id' => null,
                'inventory_movement_id' => $movementId,
                'production_order_id' => null,
                'ledger_entry_id' => $ledgerEntryId,
                'debit_chart_account_id' => $inventoryAccountId,
                'credit_chart_account_id' => $openingEquityAccountId,
                'amount' => $movement->total_cost,
                'currency' => $currency,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'occurred_at' => $movement->created_at,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $ledgerEntryId;
        });
    }

    /**
     * Reversals reuse the exact historical control-account IDs from the
     * original journal link. Current mapping revisions must never redirect a
     * correction to different accounts.
     *
     * @return array{0:int,1:int,2:?int,3:string,4:int}
     */
    private function resolveWipReversalAccounts(int $tenantId, int $workspaceId, object $entry): array
    {
        $reversal = DB::table('manufacturing_wip_reversals')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('reversal_wip_entry_id', $entry->id)
            ->lockForUpdate()
            ->first();

        if (! $reversal
            || (int) $reversal->original_wip_entry_id !== (int) $entry->source_id
            || (int) $reversal->production_order_id !== (int) $entry->production_order_id
            || (int) $reversal->created_by !== (int) $entry->created_by
            || Decimal::compare((string) $reversal->quantity, (string) $entry->quantity) !== 0
            || Decimal::compare((string) $reversal->unit_cost, (string) $entry->unit_cost) !== 0
            || Decimal::compare((string) $reversal->amount, (string) $entry->amount) !== 0
            || strtoupper((string) $reversal->currency) !== strtoupper((string) $entry->currency)) {
            throw ValidationException::withMessages([
                'wip' => 'سند برگشت به منبع WIP تغییرناپذیر و معتبر متصل نیست.',
            ]);
        }

        $original = DB::table('manufacturing_wip_entries')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $reversal->original_wip_entry_id)
            ->first();

        $originalLink = DB::table('manufacturing_cost_ledger_links')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('wip_entry_id', $reversal->original_wip_entry_id)
            ->where('source_type', 'wip_entry')
            ->first();

        if (! $original || ! $originalLink
            || (int) $original->production_order_id !== (int) $entry->production_order_id
            || strtoupper((string) $original->currency) !== strtoupper((string) $entry->currency)
            || (int) $original->source_id !== (int) $reversal->source_id
            || (int) $originalLink->source_id !== (int) $original->id
            || Decimal::compare((string) $originalLink->amount, (string) $original->amount) !== 0
            || strtoupper((string) $originalLink->currency) !== strtoupper((string) $original->currency)) {
            throw ValidationException::withMessages([
                'wip' => 'سند منبع یا پیوند دفترکل اصلی برای برگشت معتبر نیست.',
            ]);
        }

        $validKind = match ($reversal->source_type) {
            'production_output' => $original->source_type === 'production_output'
                && $original->entry_type === 'credit'
                && $entry->entry_type === 'debit'
                && $reversal->original_inventory_movement_id !== null
                && $reversal->reversal_inventory_movement_id !== null,
            'material_issue' => $original->source_type === 'material_issue'
                && $original->entry_type === 'debit'
                && $entry->entry_type === 'credit'
                && $reversal->original_inventory_movement_id !== null
                && $reversal->reversal_inventory_movement_id !== null,
            'direct_cost' => $original->source_type === 'direct_cost'
                && $original->entry_type === 'debit'
                && $entry->entry_type === 'credit'
                && $reversal->original_inventory_movement_id === null
                && $reversal->reversal_inventory_movement_id === null,
            default => false,
        };

        if (! $validKind
            || Decimal::compare((string) $original->amount, '0') <= 0
            || ($reversal->source_type === 'production_output'
                && Decimal::compare((string) $reversal->amount, '0') <= 0)) {
            throw ValidationException::withMessages([
                'wip' => 'نوع برگشت برای منبع WIP پشتیبانی یا تأیید نشده است.',
            ]);
        }

        if ($reversal->source_type === 'production_output') {
            $output = DB::table('manufacturing_production_outputs')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $reversal->source_id)
                ->where('production_order_id', $reversal->production_order_id)
                ->first(['inventory_movement_id', 'product_id', 'warehouse_id', 'quantity', 'created_by']);

            $sourceMovement = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $reversal->original_inventory_movement_id)
                ->where('type', 'manufacturing_output')
                ->where('reference_type', 'manufacturing_order')
                ->where('reference_id', $reversal->production_order_id)
                ->first();

            $reversalMovement = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $reversal->reversal_inventory_movement_id)
                ->where('type', 'manufacturing_output_reversal')
                ->where('reference_type', 'manufacturing_output_reversal')
                ->where('reference_id', $reversal->source_id)
                ->first();

            if (! $output || ! $sourceMovement || ! $reversalMovement
                || (int) $output->created_by !== (int) $original->created_by
                || (int) $output->inventory_movement_id !== (int) $originalLink->inventory_movement_id
                || Decimal::compare((string) $output->quantity, (string) $original->quantity) !== 0
                || (int) $sourceMovement->id !== (int) $originalLink->inventory_movement_id
                || (int) $reversalMovement->created_by !== (int) $reversal->created_by
                || (int) $sourceMovement->product_id !== (int) $output->product_id
                || (int) $sourceMovement->warehouse_id !== (int) $output->warehouse_id
                || (int) $reversalMovement->product_id !== (int) $output->product_id
                || (int) $reversalMovement->warehouse_id !== (int) $output->warehouse_id
                || (int) $sourceMovement->created_by !== (int) $original->created_by
                || Decimal::compare((string) $sourceMovement->quantity, (string) $original->quantity) !== 0
                || Decimal::compare((string) $sourceMovement->unit_cost, (string) $original->unit_cost) !== 0
                || Decimal::compare((string) $sourceMovement->total_cost, (string) $original->amount) !== 0
                || strtoupper((string) $sourceMovement->valuation_currency) !== strtoupper((string) $original->currency)
                || Decimal::compare((string) $reversalMovement->quantity, '-'.(string) $reversal->quantity) !== 0
                || Decimal::compare((string) $reversalMovement->unit_cost, (string) $reversal->unit_cost) !== 0
                || Decimal::compare((string) $reversalMovement->total_cost, (string) $reversal->amount) !== 0
                || strtoupper((string) $reversalMovement->valuation_currency) !== strtoupper((string) $reversal->currency)) {
                throw ValidationException::withMessages([
                    'wip' => 'حرکت انبار برگشت با سند منبع قابل تطبیق نیست.',
                ]);
            }
        } elseif ($reversal->source_type === 'direct_cost') {
            $cost = DB::table('manufacturing_production_cost_entries')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $reversal->source_id)
                ->where('production_order_id', $reversal->production_order_id)
                ->first(['ledger_entry_id', 'amount', 'currency', 'created_by']);

            $sourceExpenseLine = $cost
                ? DB::table('ledger_lines')
                    ->join('financial_chart_accounts as accounts', function ($join): void {
                        $join->on('accounts.id', '=', 'ledger_lines.chart_account_id')
                            ->on('accounts.tenant_id', '=', 'ledger_lines.tenant_id')
                            ->on('accounts.workspace_id', '=', 'ledger_lines.workspace_id');
                    })
                    ->where('ledger_lines.tenant_id', $tenantId)
                    ->where('ledger_lines.workspace_id', $workspaceId)
                    ->where('ledger_lines.ledger_entry_id', $cost->ledger_entry_id)
                    ->where('ledger_lines.side', 'debit')
                    ->where('ledger_lines.chart_account_id', $originalLink->credit_chart_account_id)
                    ->where('ledger_lines.amount', $original->amount)
                    ->where('accounts.account_type', 'expense')
                    ->where('accounts.is_active', true)
                    ->first(['ledger_lines.chart_account_id', 'ledger_lines.amount'])
                : null;

            if (! $cost || ! $sourceExpenseLine
                || (int) $cost->created_by !== (int) $original->created_by
                || Decimal::compare((string) $cost->amount, (string) $original->amount) !== 0
                || strtoupper((string) $cost->currency) !== strtoupper((string) $original->currency)
                || (int) $sourceExpenseLine->chart_account_id !== (int) $originalLink->credit_chart_account_id
                || Decimal::compare((string) $sourceExpenseLine->amount, (string) $original->amount) !== 0) {
                throw ValidationException::withMessages([
                    'wip' => 'هزینه واقعی منبع باید با حساب هزینه و مبلغ Snapshot‌شده در پیوند WIP تطبیق داشته باشد؛ برگشت خودکار مجاز نیست.',
                ]);
            }
        } elseif ($reversal->source_type === 'material_issue') {
            $source = DB::table('manufacturing_material_issues')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $reversal->source_id)
                ->where('production_order_id', $reversal->production_order_id)
                ->first(['inventory_movement_id', 'order_material_id', 'product_id', 'warehouse_id', 'quantity', 'scrap_quantity', 'allocation_history_complete', 'created_by']);

            $sourceMovement = $source
                ? DB::table('operations_inventory_movements')
                    ->where('tenant_id', $tenantId)
                    ->where('workspace_id', $workspaceId)
                    ->where('id', $source->inventory_movement_id)
                    ->where('type', 'manufacturing_consumption')
                    ->where('reference_type', 'manufacturing_order')
                    ->where('reference_id', $reversal->production_order_id)
                    ->first(['id', 'product_id', 'warehouse_id', 'quantity', 'unit_cost', 'total_cost', 'valuation_currency', 'created_by'])
                : null;

            $reversalMovement = DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $reversal->reversal_inventory_movement_id)
                ->where('type', 'manufacturing_consumption_reversal')
                ->where('reference_type', 'manufacturing_material_issue_reversal')
                ->where('reference_id', $reversal->source_id)
                ->first(['id', 'product_id', 'warehouse_id', 'quantity', 'unit_cost', 'total_cost', 'valuation_currency', 'created_by']);

            $orderMaterial = DB::table('manufacturing_production_order_materials')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('production_order_id', $reversal->production_order_id)
                ->where('id', $source->order_material_id ?? 0)
                ->first(['product_id', 'warehouse_id']);

            $sourceAllocations = DB::table('manufacturing_material_issue_reservation_allocations')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('material_issue_id', $reversal->source_id)
                ->orderBy('id')
                ->get(['id', 'reservation_id', 'quantity', 'scrap_quantity', 'created_by']);
            $sourceReservations = DB::table('manufacturing_material_reservations')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('production_order_id', $reversal->production_order_id)
                ->where('order_material_id', $source->order_material_id ?? 0)
                ->where('product_id', $source->product_id ?? 0)
                ->where('warehouse_id', $source->warehouse_id ?? 0)
                ->where('allocation_history_complete', true)
                ->whereIn('id', $sourceAllocations->pluck('reservation_id')->all())
                ->get(['id'])
                ->keyBy('id');
            $reversalAllocations = DB::table('manufacturing_material_issue_reversal_allocations')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('wip_reversal_id', $reversal->id)
                ->orderBy('source_allocation_id')
                ->get(['source_allocation_id', 'reservation_id', 'quantity', 'scrap_quantity', 'created_by']);

            $sourceAllocationQuantity = '0.0000';
            $sourceAllocationScrap = '0.0000';
            foreach ($sourceAllocations as $sourceAllocation) {
                $sourceAllocationQuantity = Decimal::add($sourceAllocationQuantity, (string) $sourceAllocation->quantity);
                $sourceAllocationScrap = Decimal::add($sourceAllocationScrap, (string) $sourceAllocation->scrap_quantity);
            }

            $reversalAllocationQuantity = '0.0000';
            $reversalAllocationScrap = '0.0000';
            $allocationsMatch = $sourceAllocations->isNotEmpty()
                && $sourceAllocations->count() === $reversalAllocations->count();
            foreach ($sourceAllocations as $sourceAllocation) {
                $reversalAllocation = $reversalAllocations->firstWhere('source_allocation_id', $sourceAllocation->id);
                $sourceReservation = $sourceReservations->get((int) $sourceAllocation->reservation_id);

                if (! $sourceReservation
                    || (int) $sourceAllocation->created_by !== (int) $original->created_by
                    || Decimal::compare((string) $sourceAllocation->quantity, '0') <= 0
                    || Decimal::compare((string) $sourceAllocation->scrap_quantity, '0') < 0
                    || Decimal::compare((string) $sourceAllocation->scrap_quantity, (string) $sourceAllocation->quantity) > 0
                    || ! $reversalAllocation
                    || (int) $reversalAllocation->reservation_id !== (int) $sourceAllocation->reservation_id
                    || (int) $reversalAllocation->created_by !== (int) $reversal->created_by
                    || Decimal::compare((string) $reversalAllocation->quantity, (string) $sourceAllocation->quantity) !== 0
                    || Decimal::compare((string) $reversalAllocation->scrap_quantity, (string) $sourceAllocation->scrap_quantity) !== 0) {
                    $allocationsMatch = false;
                    break;
                }

                $reversalAllocationQuantity = Decimal::add($reversalAllocationQuantity, (string) $reversalAllocation->quantity);
                $reversalAllocationScrap = Decimal::add($reversalAllocationScrap, (string) $reversalAllocation->scrap_quantity);
            }

            if (! $source || ! $sourceMovement || ! $reversalMovement || ! $orderMaterial
                || ! $source->allocation_history_complete
                || $original->source_type !== 'material_issue'
                || $original->entry_type !== 'debit'
                || (int) $source->created_by !== (int) $original->created_by
                || (int) $sourceMovement->created_by !== (int) $original->created_by
                || (int) $sourceMovement->id !== (int) $originalLink->inventory_movement_id
                || (int) $source->product_id !== (int) $orderMaterial->product_id
                || (int) $source->warehouse_id !== (int) $orderMaterial->warehouse_id
                || (int) $sourceMovement->product_id !== (int) $source->product_id
                || (int) $sourceMovement->warehouse_id !== (int) $source->warehouse_id
                || (int) $reversalMovement->product_id !== (int) $source->product_id
                || (int) $reversalMovement->warehouse_id !== (int) $source->warehouse_id
                || Decimal::compare((string) $source->quantity, (string) $original->quantity) !== 0
                || Decimal::compare((string) $source->quantity, (string) $reversal->quantity) !== 0
                || Decimal::compare((string) $source->scrap_quantity, (string) $reversal->scrap_quantity) !== 0
                || Decimal::compare((string) $sourceMovement->quantity, '-'.(string) $source->quantity) !== 0
                || Decimal::compare((string) $sourceMovement->unit_cost, (string) $original->unit_cost) !== 0
                || Decimal::compare((string) $sourceMovement->total_cost, (string) $original->amount) !== 0
                || Decimal::compare((string) $sourceMovement->unit_cost, '0') <= 0
                || Decimal::compare((string) $sourceMovement->total_cost, '0') <= 0
                || strtoupper((string) $sourceMovement->valuation_currency) !== strtoupper((string) $original->currency)
                || Decimal::compare((string) $sourceAllocationQuantity, (string) $source->quantity) !== 0
                || Decimal::compare((string) $sourceAllocationScrap, (string) $source->scrap_quantity) !== 0
                || ! $allocationsMatch
                || Decimal::compare((string) $reversalAllocationQuantity, (string) $reversal->quantity) !== 0
                || Decimal::compare((string) $reversalAllocationScrap, (string) $reversal->scrap_quantity) !== 0
                || (int) $reversalMovement->created_by !== (int) $reversal->created_by
                || Decimal::compare((string) $reversalMovement->quantity, (string) $reversal->quantity) !== 0
                || Decimal::compare((string) $reversalMovement->unit_cost, (string) $reversal->unit_cost) !== 0
                || Decimal::compare((string) $reversalMovement->total_cost, (string) $reversal->amount) !== 0
                || strtoupper((string) $reversalMovement->valuation_currency) !== strtoupper((string) $reversal->currency)
                || strtoupper((string) $sourceMovement->valuation_currency) !== strtoupper((string) $reversal->currency)) {
                throw ValidationException::withMessages([
                    'wip' => 'برگشت مصرف مواد با تخصیص رزرو، WIP و حرکت موجودی اصلی تطبیق ندارد.',
                ]);
            }
        }

        $originalLines = DB::table('ledger_lines')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('ledger_entry_id', $originalLink->ledger_entry_id)
            ->get(['chart_account_id', 'side', 'amount']);

        $originalDebit = $originalLines->first(static fn (object $line): bool =>
            $line->side === 'debit'
            && (int) $line->chart_account_id === (int) $originalLink->debit_chart_account_id
            && Decimal::compare((string) $line->amount, (string) $original->amount) === 0
        );
        $originalCredit = $originalLines->first(static fn (object $line): bool =>
            $line->side === 'credit'
            && (int) $line->chart_account_id === (int) $originalLink->credit_chart_account_id
            && Decimal::compare((string) $line->amount, (string) $original->amount) === 0
        );

        if ($originalLines->count() !== 2 || ! $originalDebit || ! $originalCredit) {
            throw ValidationException::withMessages([
                'wip' => 'سند دفترکل اصلی با Snapshot حساب‌ها تطبیق ندارد؛ برگشت خودکار متوقف شد.',
            ]);
        }

        $reversedAmount = DB::table('manufacturing_wip_reversals')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('original_wip_entry_id', $original->id)
            ->sum('amount');

        if (Decimal::compare((string) $reversedAmount, (string) $original->amount) > 0) {
            throw ValidationException::withMessages([
                'wip' => 'مجموع برگشت‌ها از مبلغ سند اصلی بیشتر شده است.',
            ]);
        }

        return [
            (int) $originalLink->credit_chart_account_id,
            (int) $originalLink->debit_chart_account_id,
            $reversal->reversal_inventory_movement_id === null
                ? null
                : (int) $reversal->reversal_inventory_movement_id,
            match ($reversal->source_type) {
                'production_output' => 'finished output reversal',
                'material_issue' => 'material issue reversal',
                default => 'direct-cost capitalization reversal',
            },
            (int) $reversal->id,
        ];
    }

    private function assertWipInventorySource(int $tenantId, int $workspaceId, object $entry): ?int
    {
        if (! in_array($entry->source_type, ['material_issue', 'production_output'], true)) {
            return null;
        }

        if ($entry->source_type === 'material_issue') {
            if ($entry->entry_type !== 'debit') {
                throw ValidationException::withMessages(['wip' => 'A material issue must debit WIP.']);
            }

            $source = DB::table('manufacturing_material_issues')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $entry->source_id)
                ->where('production_order_id', $entry->production_order_id)
                ->first(['inventory_movement_id', 'product_id', 'warehouse_id', 'quantity', 'created_by']);

            $expectedMovementType = 'manufacturing_consumption';
        } else {
            if ($entry->entry_type !== 'credit') {
                throw ValidationException::withMessages(['wip' => 'A finished output must credit WIP.']);
            }

            $source = DB::table('manufacturing_production_outputs')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('id', $entry->source_id)
                ->where('production_order_id', $entry->production_order_id)
                ->first(['inventory_movement_id', 'product_id', 'warehouse_id', 'quantity', 'created_by']);

            $expectedMovementType = 'manufacturing_output';
        }

        if (! $source) {
            throw ValidationException::withMessages(['wip' => 'The WIP entry has no matching manufacturing source document.']);
        }

        $movement = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $source->inventory_movement_id)
            ->where('type', $expectedMovementType)
            ->where('reference_type', 'manufacturing_order')
            ->where('reference_id', $entry->production_order_id)
            ->first([
                'id',
                'product_id',
                'warehouse_id',
                'quantity',
                'unit_cost',
                'total_cost',
                'valuation_currency',
                'created_by',
            ]);

        if (! $movement
            || (int) $source->created_by !== (int) $entry->created_by
            || (int) $movement->created_by !== (int) $entry->created_by
            || (int) $source->product_id !== (int) $movement->product_id
            || (int) $source->warehouse_id !== (int) $movement->warehouse_id
            || $movement->unit_cost === null
            || $movement->total_cost === null
            || $movement->valuation_currency === null
            || Decimal::compare((string) $source->quantity, (string) $entry->quantity) !== 0
            || Decimal::compare((string) $entry->unit_cost, (string) $movement->unit_cost) !== 0
            || Decimal::compare((string) $entry->amount, (string) $movement->total_cost) !== 0
            || strtoupper((string) $entry->currency) !== strtoupper((string) $movement->valuation_currency)) {
            throw ValidationException::withMessages([
                'wip' => 'The WIP amount, quantity, currency or creator does not exactly match its immutable inventory movement.',
            ]);
        }

        $movementQuantity = (string) $movement->quantity;
        if ($entry->source_type === 'material_issue') {
            if (! str_starts_with($movementQuantity, '-')
                || Decimal::compare(substr($movementQuantity, 1), (string) $entry->quantity) !== 0) {
                throw ValidationException::withMessages([
                    'wip' => 'The material issue movement quantity does not match the WIP debit.',
                ]);
            }
        } elseif (str_starts_with($movementQuantity, '-')
            || Decimal::compare($movementQuantity, (string) $entry->quantity) !== 0) {
            throw ValidationException::withMessages([
                'wip' => 'The finished output movement quantity does not match the WIP credit.',
            ]);
        }

        return (int) $movement->id;
    }

    private function directCostExpenseAccount(int $tenantId, int $workspaceId, int $costEntryId, string $expectedAmount): int
    {
        $costEntry = DB::table('manufacturing_production_cost_entries')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('id', $costEntryId)
            ->first(['ledger_entry_id', 'amount', 'currency']);

        if (! $costEntry || Decimal::compare((string) $costEntry->amount, $expectedAmount) !== 0) {
            throw ValidationException::withMessages([
                'wip' => 'The actual direct-cost WIP source does not match its posted expense transaction.',
            ]);
        }

        $expenseLines = DB::table('ledger_lines')
            ->join('financial_chart_accounts as accounts', function ($join): void {
                $join->on('accounts.id', '=', 'ledger_lines.chart_account_id')
                    ->on('accounts.tenant_id', '=', 'ledger_lines.tenant_id')
                    ->on('accounts.workspace_id', '=', 'ledger_lines.workspace_id');
            })
            ->where('ledger_lines.tenant_id', $tenantId)
            ->where('ledger_lines.workspace_id', $workspaceId)
            ->where('ledger_lines.ledger_entry_id', $costEntry->ledger_entry_id)
            ->where('ledger_lines.side', 'debit')
            ->where('accounts.account_type', 'expense')
            ->where('accounts.is_active', true)
            ->get(['ledger_lines.chart_account_id', 'ledger_lines.amount']);

        if ($expenseLines->count() !== 1
            || Decimal::compare((string) $expenseLines->first()->amount, $expectedAmount) !== 0) {
            throw ValidationException::withMessages([
                'wip' => 'The posted direct cost must resolve to one exact active expense chart line before capitalization.',
            ]);
        }

        return (int) $expenseLines->first()->chart_account_id;
    }

    private function mappedAccount(
        Tenant $tenant,
        Workspace $workspace,
        string $role,
        string $expectedType,
        string $expectedNormalSide,
    ): int {
        $mapping = DB::table('manufacturing_ledger_account_mappings')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('mapping_role', $role)
            ->orderByDesc('revision')
            ->lockForUpdate()
            ->first(['chart_account_id']);

        if (! $mapping) {
            throw ValidationException::withMessages([
                'chart_account_id' => 'Finance must configure the '.$role.' account mapping before manufacturing posting is enabled.',
            ]);
        }

        $account = DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $mapping->chart_account_id)
            ->where('is_active', true)
            ->first(['id', 'account_type', 'normal_side', 'financial_account_id', 'financial_category_id']);

        if (! $account
            || $account->account_type !== $expectedType
            || $account->normal_side !== $expectedNormalSide
            || $account->financial_account_id !== null
            || $account->financial_category_id !== null
            || DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('parent_account_id', $account->id ?? 0)
                ->exists()) {
            throw ValidationException::withMessages([
                'chart_account_id' => 'The configured '.$role.' account is inactive or no longer a compatible leaf control account.',
            ]);
        }

        return (int) $account->id;
    }

    private function organization(int $tenantId, int $workspaceId): object
    {
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->first(['currency', 'currency_precision', 'rounding_mode']);

        if (! $organization) {
            throw ValidationException::withMessages(['workspace' => 'Organization finance settings are unavailable.']);
        }

        return $organization;
    }

    private function assertExactLedgerAmount(string $amount, object $organization): void
    {
        $normalized = $this->currencyPolicy->normalize(
            $amount,
            (int) $organization->currency_precision,
            (string) $organization->rounding_mode,
        );

        if (Decimal::compare($normalized, $amount) !== 0) {
            throw ValidationException::withMessages([
                'amount' => 'The source amount cannot be represented exactly at Workspace ledger currency precision.',
            ]);
        }
    }
}

<?php

namespace App\Services\Procurement;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReconcileProcurementBudgetCommitment
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
    ) {}

    /**
     * Reconcile a requisition commitment only when its purchase order is fully
     * received and every receipt's supplier payable has a posted journal entry.
     *
     * This records the actual payable total; it does not post or mutate a
     * ledger entry, stock balance, or cash payment.
     */
    public function execute(Workspace $workspace, User $actor, int $purchaseOrderId): void
    {
        $tenant = $this->currentTenant->require();

        if ((int) $workspace->tenant_id !== (int) $tenant->getKey() || $purchaseOrderId < 1) {
            return;
        }

        $order = DB::table('operations_purchase_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $purchaseOrderId)
            ->lockForUpdate()
            ->first(['id', 'status']);

        if (! $order || $order->status !== 'received') {
            return;
        }

        $receiptIds = DB::table('operations_purchase_receipts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        if ($receiptIds === []) {
            return;
        }

        $receiptSet = array_fill_keys($receiptIds, true);
        $payables = DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->orderBy('id')
            ->lockForUpdate()
            ->get([
                'id',
                'purchase_receipt_id',
                'journal_entry_id',
                'total_amount',
                'currency',
                'status',
            ]);

        // A receipt without its unique supplier payable must remain open for
        // reconciliation rather than silently releasing a budget commitment.
        if ($payables->count() !== count($receiptIds)) {
            return;
        }

        $payableIds = [];
        $reconciledAmount = '0.0000';
        $currency = null;

        foreach ($payables as $payable) {
            $receiptId = (int) $payable->purchase_receipt_id;

            if (! isset($receiptSet[$receiptId])
                || $payable->journal_entry_id === null
                || ! in_array($payable->status, ['open', 'partially_paid', 'paid'], true)) {
                return;
            }

            $payableCurrency = strtoupper((string) $payable->currency);
            if ($currency !== null && $currency !== $payableCurrency) {
                throw ValidationException::withMessages([
                    'payable' => 'ارز اسناد بدهی یک سفارش با یکدیگر سازگار نیست؛ تعهد بودجه تطبیق نشد.',
                ]);
            }

            $currency = $payableCurrency;
            $reconciledAmount = Decimal::add($reconciledAmount, (string) $payable->total_amount);
            $payableIds[] = (int) $payable->id;
        }

        $commitments = DB::table('procurement_budget_commitments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->where('status', 'ordered')
            ->lockForUpdate()
            ->get();

        // V1 links one requisition to one purchase order. Do not guess allocation
        // when a future consolidated purchase order has multiple commitments.
        if ($commitments->count() !== 1) {
            return;
        }

        $commitment = $commitments->first();
        if ($currency !== strtoupper((string) $commitment->currency)) {
            throw ValidationException::withMessages([
                'payable' => 'ارز سند بدهی با ارز تعهد بودجه یکسان نیست؛ تطبیق انجام نشد.',
            ]);
        }

        $variance = Decimal::subtract($reconciledAmount, (string) $commitment->amount);
        $reconciledAt = now();
        $reason = 'تمام اقلام سفارش دریافت شده و تمام اسناد بدهی رسیدها در دفترکل ثبت شده‌اند.';
        $updated = DB::table('procurement_budget_commitments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $commitment->id)
            ->where('status', 'ordered')
            ->update([
                'status' => 'reconciled',
                'reconciled_amount' => $reconciledAmount,
                'reconciliation_variance' => $variance,
                'reconciled_at' => $reconciledAt,
                'reconciled_by' => $actor->getKey(),
                'reconciliation_reason' => $reason,
                'updated_at' => $reconciledAt,
            ]);

        if ($updated !== 1) {
            return;
        }

        $requestId = (int) $commitment->procurement_request_id;
        $eventKey = hash('sha256', implode('|', [
            'budget_commitment_reconciled',
            $tenant->getKey(),
            $workspace->getKey(),
            $requestId,
            $purchaseOrderId,
        ]));

        DB::table('procurement_events')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'procurement_request_id' => $requestId,
            'event_type' => 'budget_commitment_reconciled',
            'from_status' => 'converted',
            'to_status' => 'converted',
            'payload' => json_encode([
                'purchase_order_id' => $purchaseOrderId,
                'payable_ids' => $payableIds,
                'reconciled_amount' => $reconciledAmount,
                'commitment_amount' => (string) $commitment->amount,
                'variance' => $variance,
                'currency' => $currency,
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR),
            'idempotency_key' => $eventKey,
            'actor_id' => $actor->getKey(),
            'created_at' => $reconciledAt,
        ]);
    }
}

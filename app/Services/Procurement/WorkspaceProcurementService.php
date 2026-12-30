<?php

namespace App\Services\Procurement;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Operations\MeasurementUnitConversionService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WorkspaceProcurementService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly EntitlementService $entitlements,
        private readonly MeasurementUnitConversionService $unitConversions,
        private readonly SharedOperationsService $operations,
    ) {}

    /** @return array<string, mixed> */
    public function pageData(Workspace $workspace, User $actor): array
    {
        [$tenant, $workspace, $role] = $this->context($workspace, $actor, 'procurement.view', false);
        $branchScope = $this->branchScope($tenant, $workspace, $actor, $role, false);

        $canWriteWorkspace = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->exists();

        if ($canWriteWorkspace) {
            try {
                $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
            } catch (AuthorizationException) {
                // Keep the procurement read model available while hiding all write actions.
                $canWriteWorkspace = false;
            }
        }

        $requests = DB::table('procurement_requests as requests')
            ->join('users as requesters', 'requesters.id', '=', 'requests.requested_by')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.tenant_id', '=', 'requests.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'requests.workspace_id')
                    ->on('warehouses.id', '=', 'requests.warehouse_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.tenant_id', '=', 'requests.tenant_id')
                    ->on('branches.workspace_id', '=', 'requests.workspace_id')
                    ->on('branches.id', '=', 'requests.branch_id');
            })
            ->leftJoin('financial_budgets as budgets', function ($join): void {
                $join->on('budgets.tenant_id', '=', 'requests.tenant_id')
                    ->on('budgets.workspace_id', '=', 'requests.workspace_id')
                    ->on('budgets.id', '=', 'requests.budget_id');
            })
            ->leftJoin('cost_centers as centers', function ($join): void {
                $join->on('centers.tenant_id', '=', 'requests.tenant_id')
                    ->on('centers.workspace_id', '=', 'requests.workspace_id')
                    ->on('centers.id', '=', 'requests.cost_center_id');
            })
            ->where('requests.tenant_id', $tenant->getKey())
            ->where('requests.workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('requests.branch_id', $branchScope))
            ->orderByDesc('requests.created_at')
            ->limit(100)
            ->get([
                'requests.id',
                'requests.request_number',
                'requests.status',
                'requests.required_by',
                'requests.currency',
                'requests.department',
                'requests.purpose',
                'requests.justification',
                'requests.estimated_total',
                'requests.revision',
                'requests.approval_round',
                'requests.requested_by',
                'requests.warehouse_id',
                'requesters.name as requester_name',
                'warehouses.name as warehouse_name',
                'branches.name as branch_name',
                'budgets.name as budget_name',
                'requests.budget_id',
                'requests.cost_center_id',
                'centers.name as cost_center_name',
                'requests.selected_quote_id',
                'requests.purchase_order_id',
            ]);

        $writeBranchScope = $this->branchScope($tenant, $workspace, $actor, $role, true);
        $canManageReceiptInspections = $canWriteWorkspace
            && $this->permissions->allows($role, 'procurement.manage', (int) $workspace->getKey());
        $receiptRows = DB::table('operations_purchase_receipts as receipts')
            ->join('operations_purchase_orders as orders', function ($join): void {
                $join->on('orders.tenant_id', '=', 'receipts.tenant_id')
                    ->on('orders.workspace_id', '=', 'receipts.workspace_id')
                    ->on('orders.id', '=', 'receipts.purchase_order_id');
            })
            ->join('procurement_requests as requests', function ($join): void {
                $join->on('requests.tenant_id', '=', 'orders.tenant_id')
                    ->on('requests.workspace_id', '=', 'orders.workspace_id')
                    ->on('requests.purchase_order_id', '=', 'orders.id');
            })
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.tenant_id', '=', 'receipts.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'receipts.workspace_id')
                    ->on('warehouses.id', '=', 'receipts.warehouse_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.tenant_id', '=', 'warehouses.tenant_id')
                    ->on('branches.workspace_id', '=', 'warehouses.workspace_id')
                    ->on('branches.id', '=', 'warehouses.branch_id');
            })
            ->leftJoin('operations_parties as suppliers', function ($join): void {
                $join->on('suppliers.tenant_id', '=', 'orders.tenant_id')
                    ->on('suppliers.workspace_id', '=', 'orders.workspace_id')
                    ->on('suppliers.id', '=', 'orders.party_id');
            })
            ->where('receipts.tenant_id', $tenant->getKey())
            ->where('receipts.workspace_id', $workspace->getKey())
            ->when($branchScope !== null, fn ($query) => $query->whereIn('warehouses.branch_id', $branchScope))
            ->orderByDesc('receipts.received_at')
            ->orderByDesc('receipts.id')
            ->limit(40)
            ->get([
                'receipts.id',
                'receipts.purchase_order_id',
                'receipts.warehouse_id',
                'receipts.received_at',
                'orders.number as order_number',
                'orders.status as order_status',
                'warehouses.name as warehouse_name',
                'warehouses.branch_id',
                'branches.name as branch_name',
                'suppliers.name as supplier_name',
            ]);
        $receiptIds = $receiptRows->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $receiptLines = $receiptIds === []
            ? collect()
            : DB::table('operations_purchase_receipt_items as receipt_items')
                ->join('operations_purchase_order_items as order_items', function ($join): void {
                    $join->on('order_items.tenant_id', '=', 'receipt_items.tenant_id')
                        ->on('order_items.workspace_id', '=', 'receipt_items.workspace_id')
                        ->on('order_items.id', '=', 'receipt_items.purchase_order_item_id');
                })
                ->join('operations_products as products', function ($join): void {
                    $join->on('products.tenant_id', '=', 'order_items.tenant_id')
                        ->on('products.workspace_id', '=', 'order_items.workspace_id')
                        ->on('products.id', '=', 'order_items.product_id');
                })
                ->leftJoin('procurement_receipt_inspections as inspections', function ($join): void {
                    $join->on('inspections.tenant_id', '=', 'receipt_items.tenant_id')
                        ->on('inspections.workspace_id', '=', 'receipt_items.workspace_id')
                        ->on('inspections.receipt_item_id', '=', 'receipt_items.id');
                })
                ->leftJoin('users as inspectors', 'inspectors.id', '=', 'inspections.inspected_by')
                ->leftJoin('users as changers', 'changers.id', '=', 'inspections.last_changed_by')
                ->where('receipt_items.tenant_id', $tenant->getKey())
                ->where('receipt_items.workspace_id', $workspace->getKey())
                ->whereIn('receipt_items.receipt_id', $receiptIds)
                ->orderBy('receipt_items.receipt_id')
                ->orderBy('receipt_items.id')
                ->get([
                    'receipt_items.id',
                    'receipt_items.receipt_id',
                    'receipt_items.quantity',
                    'products.name as product_name',
                    'products.sku',
                    'inspections.id as inspection_id',
                    'inspections.inspection_status',
                    'inspections.discrepancy_type',
                    'inspections.discrepancy_quantity',
                    'inspections.reason as inspection_reason',
                    'inspections.resolution_status',
                    'inspections.resolution_reference',
                    'inspections.resolution_note',
                    'inspections.revision as inspection_revision',
                    'inspections.inspected_at',
                    'inspectors.name as inspector_name',
                    'changers.name as last_changed_by_name',
                ])
                ->groupBy('receipt_id');
        $receiptInspectionEvents = $receiptIds === []
            ? collect()
            : DB::table('procurement_receipt_inspection_events as events')
                ->join('users as actors', 'actors.id', '=', 'events.actor_id')
                ->where('events.tenant_id', $tenant->getKey())
                ->where('events.workspace_id', $workspace->getKey())
                ->whereIn('events.receipt_id', $receiptIds)
                ->orderByDesc('events.id')
                ->limit(400)
                ->get([
                    'events.receipt_item_id',
                    'events.event_type',
                    'events.payload',
                    'events.created_at',
                    'actors.name as actor_name',
                ])
                ->groupBy('receipt_item_id');
        $receiptInspections = $receiptRows->map(function ($receipt) use ($receiptLines, $receiptInspectionEvents, $canManageReceiptInspections, $writeBranchScope): array {
            $branchId = $receipt->branch_id === null ? null : (int) $receipt->branch_id;
            $canInspect = $canManageReceiptInspections
                && ($writeBranchScope === null || ($branchId !== null && in_array($branchId, $writeBranchScope, true)));

            return [
                'id' => (int) $receipt->id,
                'purchaseOrderId' => (int) $receipt->purchase_order_id,
                'purchaseOrderNumber' => (string) $receipt->order_number,
                'purchaseOrderStatus' => (string) $receipt->order_status,
                'supplierName' => $receipt->supplier_name ?: 'تأمین‌کننده ثبت‌نشده',
                'warehouseName' => (string) $receipt->warehouse_name,
                'branchName' => $receipt->branch_name,
                'receivedAt' => (string) $receipt->received_at,
                'canInspect' => $canInspect,
                'items' => ($receiptLines->get($receipt->id) ?? collect())->map(static fn ($line): array => [
                    'id' => (int) $line->id,
                    'productName' => (string) $line->product_name,
                    'sku' => $line->sku,
                    'receivedQuantity' => (string) $line->quantity,
                    'inspection' => $line->inspection_id === null ? null : [
                        'id' => (int) $line->inspection_id,
                        'status' => (string) $line->inspection_status,
                        'discrepancyType' => $line->discrepancy_type,
                        'discrepancyQuantity' => (string) $line->discrepancy_quantity,
                        'reason' => $line->inspection_reason,
                        'resolutionStatus' => (string) $line->resolution_status,
                        'resolutionReference' => $line->resolution_reference,
                        'resolutionNote' => $line->resolution_note,
                        'revision' => (int) $line->inspection_revision,
                        'inspectedAt' => $line->inspected_at,
                        'inspectorName' => $line->inspector_name,
                        'lastChangedByName' => $line->last_changed_by_name,
                        'events' => ($receiptInspectionEvents->get($line->id) ?? collect())->take(5)->map(static fn ($event): array => [
                            'type' => (string) $event->event_type,
                            'payload' => json_decode((string) $event->payload, true) ?: [],
                            'createdAt' => (string) $event->created_at,
                            'actorName' => (string) $event->actor_name,
                        ])->values()->all(),
                    ],
                ])->values()->all(),
            ];
        })->values()->all();

        $requestIds = $requests->pluck('id')->all();
        $purchaseOrderIds = $requests->pluck('purchaseOrderId')
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
        $deliverySchedules = $purchaseOrderIds === []
            ? collect()
            : DB::table('procurement_purchase_order_delivery_schedules as schedules')
                ->join('operations_purchase_orders as orders', function ($join): void {
                    $join->on('orders.tenant_id', '=', 'schedules.tenant_id')
                        ->on('orders.workspace_id', '=', 'schedules.workspace_id')
                        ->on('orders.id', '=', 'schedules.purchase_order_id');
                })
                ->leftJoin('operations_parties as suppliers', function ($join): void {
                    $join->on('suppliers.tenant_id', '=', 'orders.tenant_id')
                        ->on('suppliers.workspace_id', '=', 'orders.workspace_id')
                        ->on('suppliers.id', '=', 'orders.party_id');
                })
                ->leftJoin('users as creators', 'creators.id', '=', 'schedules.created_by')
                ->where('schedules.tenant_id', $tenant->getKey())
                ->where('schedules.workspace_id', $workspace->getKey())
                ->whereIn('schedules.purchase_order_id', $purchaseOrderIds)
                ->orderBy('schedules.expected_delivery_at')
                ->orderBy('schedules.id')
                ->limit(100)
                ->get([
                    'schedules.id',
                    'schedules.purchase_order_id',
                    'schedules.expected_delivery_at',
                    'schedules.supplier_reference',
                    'schedules.notes',
                    'schedules.status',
                    'schedules.status_note',
                    'schedules.revision',
                    'schedules.created_at',
                    'creators.name as creator_name',
                    'suppliers.name as supplier_name',
                ])
                ->map(static fn ($schedule): array => [
                    'id' => (int) $schedule->id,
                    'purchaseOrderId' => (int) $schedule->purchase_order_id,
                    'expectedDeliveryAt' => (string) $schedule->expected_delivery_at,
                    'supplierReference' => $schedule->supplier_reference,
                    'notes' => $schedule->notes,
                    'status' => (string) $schedule->status,
                    'statusNote' => $schedule->status_note,
                    'revision' => (int) $schedule->revision,
                    'createdAt' => (string) $schedule->created_at,
                    'creatorName' => $schedule->creator_name,
                    'supplierName' => $schedule->supplier_name,
                ])
                ->values();
        $items = $requestIds === []
            ? collect()
            : DB::table('procurement_request_items as items')
                ->join('operations_products as products', function ($join): void {
                    $join->on('products.tenant_id', '=', 'items.tenant_id')
                        ->on('products.workspace_id', '=', 'items.workspace_id')
                        ->on('products.id', '=', 'items.product_id');
                })
                ->where('items.tenant_id', $tenant->getKey())
                ->where('items.workspace_id', $workspace->getKey())
                ->whereIn('items.procurement_request_id', $requestIds)
                ->orderBy('items.id')
                ->get([
                    'items.procurement_request_id',
                    'items.product_id',
                    'items.unit_id',
                    'items.quantity',
                    'items.estimated_unit_price',
                    'items.notes',
                    'items.stock_on_hand_snapshot',
                    'items.stock_reserved_snapshot',
                    'items.stock_checked_at',
                    'products.name as product_name',
                    'products.sku',
                ])
                ->groupBy('procurement_request_id');

        $commitments = $requestIds === []
            ? collect()
            : DB::table('procurement_budget_commitments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('procurement_request_id', $requestIds)
                ->get([
                    'procurement_request_id',
                    'amount',
                    'currency',
                    'status',
                    'purchase_order_id',
                    'release_reason',
                    'released_at',
                    'reconciled_amount',
                    'reconciliation_variance',
                    'reconciled_at',
                    'reconciled_by',
                    'reconciliation_reason',
                ])
                ->keyBy('procurement_request_id');

        $events = $requestIds === []
            ? collect()
            : DB::table('procurement_events as events')
                ->join('users as actors', 'actors.id', '=', 'events.actor_id')
                ->where('events.tenant_id', $tenant->getKey())
                ->where('events.workspace_id', $workspace->getKey())
                ->whereIn('events.procurement_request_id', $requestIds)
                ->orderByDesc('events.created_at')
                ->limit(300)
                ->get([
                    'events.procurement_request_id',
                    'events.event_type',
                    'events.from_status',
                    'events.to_status',
                    'events.payload',
                    'events.created_at',
                    'actors.name as actor_name',
                ])
                ->groupBy('procurement_request_id');

        $approvalSteps = $requestIds === []
            ? collect()
            : DB::table('procurement_approval_steps')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('procurement_request_id', $requestIds)
                ->orderBy('approval_round')
                ->orderBy('sequence')
                ->get()
                ->groupBy('procurement_request_id');

        $quoteItems = $requestIds === []
            ? collect()
            : DB::table('procurement_supplier_quote_items as items')
                ->join('operations_products as products', function ($join): void {
                    $join->on('products.tenant_id', '=', 'items.tenant_id')
                        ->on('products.workspace_id', '=', 'items.workspace_id')
                        ->on('products.id', '=', 'items.product_id');
                })
                ->join('operations_units as units', function ($join): void {
                    $join->on('units.tenant_id', '=', 'items.tenant_id')
                        ->on('units.workspace_id', '=', 'items.workspace_id')
                        ->on('units.id', '=', 'items.unit_id');
                })
                ->where('items.tenant_id', $tenant->getKey())
                ->where('items.workspace_id', $workspace->getKey())
                ->whereIn('items.quote_id', function ($query) use ($tenant, $workspace, $requestIds): void {
                    $query->select('id')
                        ->from('procurement_supplier_quotes')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->whereIn('procurement_request_id', $requestIds);
                })
                ->orderBy('items.id')
                ->get([
                    'items.quote_id',
                    'items.product_id',
                    'items.unit_id',
                    'items.quantity',
                    'items.unit_price',
                    'items.line_total',
                    'products.name as product_name',
                    'products.sku',
                    'units.name as unit_name',
                ])
                ->groupBy('quote_id');

        $quotes = $requestIds === []
            ? collect()
            : DB::table('procurement_supplier_quotes as quotes')
                ->join('operations_parties as suppliers', function ($join): void {
                    $join->on('suppliers.tenant_id', '=', 'quotes.tenant_id')
                        ->on('suppliers.workspace_id', '=', 'quotes.workspace_id')
                        ->on('suppliers.id', '=', 'quotes.supplier_party_id');
                })
                ->where('quotes.tenant_id', $tenant->getKey())
                ->where('quotes.workspace_id', $workspace->getKey())
                ->whereIn('quotes.procurement_request_id', $requestIds)
                ->orderBy('quotes.id')
                ->get([
                    'quotes.id',
                    'quotes.procurement_request_id',
                    'quotes.quote_reference',
                    'quotes.currency',
                    'quotes.valid_until',
                    'quotes.delivery_lead_days',
                    'quotes.total_amount',
                    'quotes.price_score',
                    'quotes.quality_score',
                    'quotes.delivery_score',
                    'quotes.status',
                    'quotes.evaluation_notes',
                    'quotes.award_reason',
                    'suppliers.name as supplier_name',
                ])
                ->groupBy('procurement_request_id');

        $requests = $requests->map(function ($request) use ($items, $approvalSteps, $quotes, $quoteItems, $events, $commitments, $actor): array {
            return [
                'id' => (int) $request->id,
                'number' => $request->request_number,
                'status' => $request->status,
                'requiredBy' => $request->required_by,
                'currency' => $request->currency,
                'department' => $request->department,
                'purpose' => $request->purpose,
                'justification' => $request->justification,
                'estimatedTotal' => $request->estimated_total,
                'revision' => (int) $request->revision,
                'approvalRound' => (int) $request->approval_round,
                'selectedQuoteId' => $request->selected_quote_id ? (int) $request->selected_quote_id : null,
                'requesterId' => (int) $request->requested_by,
                'requesterName' => $request->requester_name,
                'warehouseId' => (int) $request->warehouse_id,
                'warehouseName' => $request->warehouse_name,
                'branchName' => $request->branch_name,
                'budgetId' => $request->budget_id ? (int) $request->budget_id : null,
                'budgetName' => $request->budget_name,
                'costCenterId' => $request->cost_center_id ? (int) $request->cost_center_id : null,
                'costCenterName' => $request->cost_center_name,
                'budgetCommitment' => ($commitment = $commitments->get($request->id)) ? [
                    'amount' => (string) $commitment->amount,
                    'currency' => (string) $commitment->currency,
                    'status' => (string) $commitment->status,
                    'purchaseOrderId' => $commitment->purchase_order_id ? (int) $commitment->purchase_order_id : null,
                    'releaseReason' => $commitment->release_reason,
                    'releasedAt' => $commitment->released_at,
                    'reconciledAmount' => (string) $commitment->reconciled_amount,
                    'reconciliationVariance' => (string) $commitment->reconciliation_variance,
                    'reconciledAt' => $commitment->reconciled_at,
                    'reconciledBy' => $commitment->reconciled_by === null ? null : (int) $commitment->reconciled_by,
                    'reconciliationReason' => $commitment->reconciliation_reason,
                ] : null,
                'purchaseOrderId' => $request->purchase_order_id ? (int) $request->purchase_order_id : null,
                'isMine' => (int) $request->requested_by === (int) $actor->getKey(),
                'items' => ($items->get($request->id) ?? collect())->map(fn ($item): array => [
                    'productId' => (int) $item->product_id,
                    'productName' => $item->product_name,
                    'sku' => $item->sku,
                    'unitId' => (int) $item->unit_id,
                    'quantity' => $item->quantity,
                    'estimatedUnitPrice' => $item->estimated_unit_price,
                    'stockOnHand' => $item->stock_on_hand_snapshot,
                    'stockReserved' => $item->stock_reserved_snapshot,
                    'stockCheckedAt' => $item->stock_checked_at,
                    'notes' => $item->notes,
                ])->values()->all(),
                'events' => ($events->get($request->id) ?? collect())->map(fn ($event): array => [
                    'type' => $event->event_type,
                    'fromStatus' => $event->from_status,
                    'toStatus' => $event->to_status,
                    'payload' => json_decode((string) $event->payload, true) ?: [],
                    'createdAt' => $event->created_at,
                    'actorName' => $event->actor_name,
                ])->values()->all(),
                'approvalSteps' => ($approvalSteps->get($request->id) ?? collect())->map(fn ($step): array => [
                    'round' => (int) $step->approval_round,
                    'sequence' => (int) $step->sequence,
                    'role' => $step->role_key,
                    'status' => $step->status,
                    'decidedBy' => $step->decided_by ? (int) $step->decided_by : null,
                    'reason' => $step->reason,
                ])->values()->all(),
                'quotes' => ($quotes->get($request->id) ?? collect())->map(fn ($quote): array => [
                    'id' => (int) $quote->id,
                    'supplierName' => $quote->supplier_name,
                    'reference' => $quote->quote_reference,
                    'currency' => $quote->currency,
                    'validUntil' => $quote->valid_until,
                    'deliveryLeadDays' => $quote->delivery_lead_days,
                    'totalAmount' => $quote->total_amount,
                    'priceScore' => $quote->price_score,
                    'qualityScore' => $quote->quality_score,
                    'deliveryScore' => $quote->delivery_score,
                    'status' => $quote->status,
                    'evaluationNotes' => $quote->evaluation_notes,
                    'awardReason' => $quote->award_reason,
                    'items' => ($quoteItems->get($quote->id) ?? collect())->map(fn ($item): array => [
                        'productId' => (int) $item->product_id,
                        'productName' => $item->product_name,
                        'sku' => $item->sku,
                        'unitId' => (int) $item->unit_id,
                        'unitName' => $item->unit_name,
                        'quantity' => $item->quantity,
                        'unitPrice' => $item->unit_price,
                        'lineTotal' => $item->line_total,
                    ])->values()->all(),
                ])->values()->all(),
            ];
        })->values();

        $warehouses = DB::table('operations_warehouses')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
            ->orderBy('name')
            ->get(['id', 'name', 'branch_id']);

        $products = DB::table('operations_products as products')
            ->join('operations_units as units', function ($join): void {
                $join->on('units.tenant_id', '=', 'products.tenant_id')
                    ->on('units.workspace_id', '=', 'products.workspace_id')
                    ->on('units.id', '=', 'products.unit_id');
            })
            ->where('products.tenant_id', $tenant->getKey())
            ->where('products.workspace_id', $workspace->getKey())
            ->where('products.status', 'active')
            ->where('products.track_inventory', true)
            ->orderBy('products.name')
            ->limit(500)
            ->get(['products.id', 'products.sku', 'products.name', 'products.unit_id', 'units.name as unit_name']);

        $suppliers = DB::table('operations_parties')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->whereIn('type', ['supplier', 'both'])
            ->orderBy('name')
            ->get(['id', 'name']);

        $budgets = DB::table('financial_budgets')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->when($branchScope !== null, fn ($query) => $query->whereIn('branch_id', $branchScope))
            ->orderBy('name')
            ->get(['id', 'name', 'currency', 'starts_on', 'ends_on', 'branch_id']);

        $costCenters = DB::table('cost_centers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->when($branchScope !== null, fn ($query) => $query->where(function ($scope) use ($branchScope): void {
                $scope->whereNull('branch_id')->orWhereIn('branch_id', $branchScope);
            }))
            ->orderBy('name')
            ->get(['id', 'name', 'branch_id']);

        $approvalRoles = collect([
            ['role' => 'owner', 'name' => 'مالک فضای کاری'],
            ['role' => 'admin', 'name' => 'مدیر سامانه'],
            ['role' => 'manager', 'name' => 'مدیر'],
        ])->filter(fn (array $candidate): bool => $this->permissions->allows($candidate['role'], 'procurement.approve', (int) $workspace->getKey()))
            ->merge(DB::table('workspace_roles')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->orderBy('name')
                ->get(['role_key', 'name'])
                ->map(fn ($candidate): array => [
                    'role' => (string) $candidate->role_key,
                    'name' => (string) $candidate->name,
                ])
                ->filter(fn (array $candidate): bool => $this->permissions->allows($candidate['role'], 'procurement.approve', (int) $workspace->getKey())))
            ->values();

        $policy = DB::table('procurement_approval_policies')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->orderByDesc('version')
            ->first(['version', 'approval_steps', 'require_budget']);

        $organizationType = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('business_type');
        $profile = $this->profileAccess->profile($workspace);
        $orderPermission = ($profile['family'] ?? null) === 'contracting'
            ? 'projects.manage'
            : (in_array($organizationType, ['retail', 'store', 'shop', 'market'], true) ? 'store.manage' : 'operations.manage');

        return [
            'workspace' => [
                'id' => (int) $workspace->getKey(),
                'name' => (string) $workspace->name,
                'currency' => strtoupper((string) DB::table('organizations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->value('currency')),
            ],
            'requests' => $requests,
            'deliverySchedules' => $deliverySchedules,
            'receiptInspections' => $receiptInspections,
            'canManageReceiptInspections' => $canManageReceiptInspections,
            'warehouses' => $warehouses,
            'products' => $products,
            'suppliers' => $suppliers,
            'budgets' => $budgets,
            'costCenters' => $costCenters,
            'policy' => $policy ? [
                'version' => (int) $policy->version,
                'approvalSteps' => json_decode((string) $policy->approval_steps, true) ?: [],
                'requireBudget' => (bool) $policy->require_budget,
            ] : null,
            'approvalRoles' => $approvalRoles,
            'permissions' => [
                'canRequest' => $canWriteWorkspace && $this->permissions->allows($role, 'procurement.request', (int) $workspace->getKey()),
                'canApprove' => $canWriteWorkspace && $this->permissions->allows($role, 'procurement.approve', (int) $workspace->getKey()),
                'canEvaluate' => $canWriteWorkspace && $this->permissions->allows($role, 'procurement.evaluate', (int) $workspace->getKey()),
                'canManage' => $canWriteWorkspace && $this->permissions->allows($role, 'procurement.manage', (int) $workspace->getKey()),
                'canConvert' => $canWriteWorkspace
                    && $this->permissions->allows($role, 'procurement.manage', (int) $workspace->getKey())
                    && $this->permissions->allows($role, $orderPermission, (int) $workspace->getKey()),
                'canManagePolicy' => $canWriteWorkspace && $this->permissions->allows($role, 'procurement.manage', (int) $workspace->getKey())
                    && $branchScope === null,
            ],
            'currentUserId' => (int) $actor->getKey(),
            'currentRole' => $role,
        ];
    }

    /**
     * Bounded operational requisition register for CSV export.
     * Free-text justification, line notes, supplier quote values, requester identity
     * and every monetary amount are deliberately omitted.
     *
     * @return array{count:int,query:Builder}
     */
    public function reportExportData(Workspace $workspace, User $actor): array
    {
        [$tenant, $lockedWorkspace, $role] = $this->context(
            $workspace,
            $actor,
            'procurement.view',
            false,
        );
        $branchScope = $this->branchScope($tenant, $lockedWorkspace, $actor, $role, false);

        $query = DB::table('procurement_requests as requests')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.tenant_id', '=', 'requests.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'requests.workspace_id')
                    ->on('warehouses.id', '=', 'requests.warehouse_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.tenant_id', '=', 'requests.tenant_id')
                    ->on('branches.workspace_id', '=', 'requests.workspace_id')
                    ->on('branches.id', '=', 'requests.branch_id');
            })
            ->leftJoin('procurement_budget_commitments as commitments', function ($join): void {
                $join->on('commitments.tenant_id', '=', 'requests.tenant_id')
                    ->on('commitments.workspace_id', '=', 'requests.workspace_id')
                    ->on('commitments.procurement_request_id', '=', 'requests.id');
            })
            ->where('requests.tenant_id', $tenant->getKey())
            ->where('requests.workspace_id', $lockedWorkspace->getKey())
            ->when($branchScope !== null, fn ($builder) => $builder->whereIn('requests.branch_id', $branchScope))
            ->select([
                'requests.id',
                'requests.request_number',
                'requests.status',
                'requests.required_by',
                'requests.revision',
                'requests.approval_round',
                'requests.selected_quote_id',
                'requests.purchase_order_id',
                'requests.created_at',
                'requests.updated_at',
                'warehouses.name as warehouse_name',
                'branches.name as branch_name',
                'commitments.status as commitment_status',
            ])
            ->selectSub(
                DB::table('procurement_request_items as items')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('items.tenant_id', 'requests.tenant_id')
                    ->whereColumn('items.workspace_id', 'requests.workspace_id')
                    ->whereColumn('items.procurement_request_id', 'requests.id'),
                'item_count',
            )
            ->selectSub(
                DB::table('procurement_approval_steps as steps')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('steps.tenant_id', 'requests.tenant_id')
                    ->whereColumn('steps.workspace_id', 'requests.workspace_id')
                    ->whereColumn('steps.procurement_request_id', 'requests.id')
                    ->whereColumn('steps.approval_round', 'requests.approval_round'),
                'approval_step_count',
            )
            ->selectSub(
                DB::table('procurement_approval_steps as steps')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('steps.tenant_id', 'requests.tenant_id')
                    ->whereColumn('steps.workspace_id', 'requests.workspace_id')
                    ->whereColumn('steps.procurement_request_id', 'requests.id')
                    ->whereColumn('steps.approval_round', 'requests.approval_round')
                    ->where('steps.status', 'approved'),
                'approved_step_count',
            )
            ->selectSub(
                DB::table('procurement_supplier_quotes as quotes')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('quotes.tenant_id', 'requests.tenant_id')
                    ->whereColumn('quotes.workspace_id', 'requests.workspace_id')
                    ->whereColumn('quotes.procurement_request_id', 'requests.id'),
                'quote_count',
            )
            ->orderByDesc('requests.created_at')
            ->orderByDesc('requests.id');

        return [
            'count' => (clone $query)->count('requests.id'),
            'query' => $query,
        ];
    }

    /**
     * Export only classified receipt-inspection facts, never free-text reasons,
     * resolution notes, identities or commercial amounts.
     *
     * @return array{count:int,query:Builder}
     */
    public function receiptInspectionExportData(Workspace $workspace, User $actor, array $filters = []): array
    {
        [$tenant, $lockedWorkspace, $role] = $this->context(
            $workspace,
            $actor,
            'procurement.view',
            false,
        );
        $branchScope = $this->branchScope($tenant, $lockedWorkspace, $actor, $role, false);

        $query = DB::table('procurement_receipt_inspections as inspections')
            ->join('operations_purchase_receipts as receipts', function ($join): void {
                $join->on('receipts.tenant_id', '=', 'inspections.tenant_id')
                    ->on('receipts.workspace_id', '=', 'inspections.workspace_id')
                    ->on('receipts.id', '=', 'inspections.receipt_id');
            })
            ->join('operations_purchase_orders as orders', function ($join): void {
                $join->on('orders.tenant_id', '=', 'receipts.tenant_id')
                    ->on('orders.workspace_id', '=', 'receipts.workspace_id')
                    ->on('orders.id', '=', 'receipts.purchase_order_id');
            })
            ->join('procurement_requests as requests', function ($join): void {
                $join->on('requests.tenant_id', '=', 'orders.tenant_id')
                    ->on('requests.workspace_id', '=', 'orders.workspace_id')
                    ->on('requests.purchase_order_id', '=', 'orders.id');
            })
            ->join('operations_purchase_receipt_items as receipt_items', function ($join): void {
                $join->on('receipt_items.tenant_id', '=', 'inspections.tenant_id')
                    ->on('receipt_items.workspace_id', '=', 'inspections.workspace_id')
                    ->on('receipt_items.id', '=', 'inspections.receipt_item_id')
                    ->on('receipt_items.receipt_id', '=', 'inspections.receipt_id');
            })
            ->join('operations_purchase_order_items as order_items', function ($join): void {
                $join->on('order_items.tenant_id', '=', 'receipt_items.tenant_id')
                    ->on('order_items.workspace_id', '=', 'receipt_items.workspace_id')
                    ->on('order_items.id', '=', 'receipt_items.purchase_order_item_id')
                    ->on('order_items.purchase_order_id', '=', 'orders.id');
            })
            ->join('operations_products as products', function ($join): void {
                $join->on('products.tenant_id', '=', 'order_items.tenant_id')
                    ->on('products.workspace_id', '=', 'order_items.workspace_id')
                    ->on('products.id', '=', 'order_items.product_id');
            })
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.tenant_id', '=', 'receipts.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'receipts.workspace_id')
                    ->on('warehouses.id', '=', 'receipts.warehouse_id');
            })
            ->leftJoin('branches', function ($join): void {
                $join->on('branches.tenant_id', '=', 'warehouses.tenant_id')
                    ->on('branches.workspace_id', '=', 'warehouses.workspace_id')
                    ->on('branches.id', '=', 'warehouses.branch_id');
            })
            ->where('inspections.tenant_id', $tenant->getKey())
            ->where('inspections.workspace_id', $lockedWorkspace->getKey())
            ->when($branchScope !== null, fn ($builder) => $builder->whereIn('warehouses.branch_id', $branchScope))
            ->when(
                filled($filters['from'] ?? null),
                fn ($builder) => $builder->whereDate('receipts.received_at', '>=', $filters['from']),
            )
            ->when(
                filled($filters['to'] ?? null),
                fn ($builder) => $builder->whereDate('receipts.received_at', '<=', $filters['to']),
            )
            ->when(
                filled($filters['inspection_status'] ?? null),
                fn ($builder) => $builder->where('inspections.inspection_status', $filters['inspection_status']),
            )
            ->when(
                filled($filters['resolution_status'] ?? null),
                fn ($builder) => $builder->where('inspections.resolution_status', $filters['resolution_status']),
            )
            ->select([
                'requests.request_number',
                'orders.number as purchase_order_number',
                'receipts.id as receipt_id',
                'receipts.received_at',
                'branches.name as branch_name',
                'warehouses.name as warehouse_name',
                'products.name as product_name',
                'products.sku',
                'receipt_items.quantity as received_quantity',
                'inspections.inspection_status',
                'inspections.discrepancy_type',
                'inspections.discrepancy_quantity',
                'inspections.resolution_status',
                'inspections.revision',
                'inspections.inspected_at',
                'inspections.updated_at',
            ])
            ->orderByDesc('receipts.received_at')
            ->orderByDesc('inspections.id');

        return [
            'count' => (clone $query)->count('inspections.id'),
            'query' => $query,
            'filters' => [
                'from' => $filters['from'] ?? null,
                'to' => $filters['to'] ?? null,
                'inspection_status' => $filters['inspection_status'] ?? null,
                'resolution_status' => $filters['resolution_status'] ?? null,
            ],
        ];
    }

    /** @param array<string, mixed> $data */
    public function configurePolicy(Workspace $workspace, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspace, $actor, $data): int {
            [$tenant, $workspace, $role] = $this->context($workspace, $actor, 'procurement.manage');

            if ($this->branchScope($tenant, $workspace, $actor, $role) !== null) {
                throw new AuthorizationException('سیاست تأیید تدارکات فقط از سطح مدیریت کل فضای کاری قابل تغییر است.');
            }

            $steps = $data['approval_steps'] ?? [];

            if (! is_array($steps) || $steps === [] || count($steps) > 8) {
                throw ValidationException::withMessages([
                    'approval_steps' => 'زنجیره تأیید باید بین یک تا هشت مرحله داشته باشد.',
                ]);
            }

            $normalized = [];
            foreach (array_values($steps) as $index => $step) {
                $stepRole = is_array($step) ? trim((string) ($step['role'] ?? '')) : '';

                if ($stepRole === ''
                    || ! $this->permissions->isAssignableRole($workspace, $tenant, $stepRole)
                    || ! $this->permissions->allows($stepRole, 'procurement.approve', (int) $workspace->getKey())
                    || in_array($stepRole, $normalized, true)) {
                    throw ValidationException::withMessages([
                        'approval_steps' => 'هر مرحله باید یک نقش معتبر و دارای مجوز تأییدِ یکتا داشته باشد.',
                    ]);
                }

                $normalized[] = $stepRole;
            }

            DB::table('procurement_approval_policies')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->update(['is_active' => false]);

            $version = (int) DB::table('procurement_approval_policies')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->max('version') + 1;

            DB::table('procurement_approval_policies')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'version' => $version,
                'approval_steps' => json_encode($normalized, JSON_THROW_ON_ERROR),
                'require_budget' => (bool) ($data['require_budget'] ?? false),
                'is_active' => true,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
            ]);

            return $version;
        });
    }

    /** @param array<string, mixed> $data */
    public function createDraft(Workspace $workspace, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspace, $actor, $data): int {
            [$tenant, $workspace] = $this->context($workspace, $actor, 'procurement.request');
            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) ($data['warehouse_id'] ?? 0))
                ->where('status', 'active')
                ->first();

            if (! $warehouse) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'انبار فعال متعلق به همین فضای کاری انتخاب کنید.',
                ]);
            }

            $this->assertBranchAccess($tenant, $workspace, $actor, $role = $this->membershipRole($tenant, $workspace, $actor), $warehouse->branch_id ? (int) $warehouse->branch_id : null, true);
            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency']);

            $currency = strtoupper((string) ($organization?->currency ?? ''));
            if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
                throw ValidationException::withMessages(['currency' => 'واحد پول سازمان معتبر نیست.']);
            }

            $lines = $data['items'] ?? [];
            if (! is_array($lines) || $lines === [] || count($lines) > 100) {
                throw ValidationException::withMessages(['items' => 'درخواست باید حداقل یک و حداکثر صد قلم داشته باشد.']);
            }

            [$normalizedLines, $total] = $this->normalizeLines(
                $tenant,
                $workspace,
                (int) $warehouse->id,
                $lines,
            );

            $budgetId = isset($data['budget_id']) && $data['budget_id'] !== ''
                ? (int) $data['budget_id']
                : null;
            $costCenterId = isset($data['cost_center_id']) && $data['cost_center_id'] !== ''
                ? (int) $data['cost_center_id']
                : null;
            $this->assertCostCenterReference(
                $tenant,
                $workspace,
                $costCenterId,
                $warehouse->branch_id === null ? null : (int) $warehouse->branch_id,
            );
            if ($budgetId !== null) {
                $this->assertBudgetReference($tenant, $workspace, $actor, $budgetId, $warehouse->branch_id ? (int) $warehouse->branch_id : null, $currency);
            }

            if ($idempotencyKey !== '') {
                $existingRequest = DB::table('procurement_requests')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existingRequest) {
                    if ((int) $existingRequest->requested_by !== (int) $actor->getKey()) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'این شناسه یکتا قبلاً استفاده شده است؛ شناسه جدید ارسال کنید.',
                        ]);
                    }

                    $this->assertBranchAccess(
                        $tenant,
                        $workspace,
                        $actor,
                        $role,
                        $existingRequest->branch_id ? (int) $existingRequest->branch_id : null,
                        true,
                    );

                    $existingLines = DB::table('procurement_request_items')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('procurement_request_id', $existingRequest->id)
                        ->get()
                        ->keyBy('product_id');

                    $samePayload = (int) $existingRequest->warehouse_id === (int) $warehouse->id
                        && (int) ($existingRequest->budget_id ?? 0) === (int) ($budgetId ?? 0)
                        && (int) ($existingRequest->cost_center_id ?? 0) === (int) ($costCenterId ?? 0)
                        && (string) $existingRequest->required_by === (string) $data['required_by']
                        && strtoupper((string) $existingRequest->currency) === $currency
                        && $existingRequest->department === (trim((string) ($data['department'] ?? '')) ?: null)
                        && (string) $existingRequest->purpose === trim((string) $data['purpose'])
                        && (string) $existingRequest->justification === trim((string) $data['justification'])
                        && Decimal::compare((string) $existingRequest->estimated_total, $total) === 0
                        && $existingLines->count() === count($normalizedLines);

                    foreach ($normalizedLines as $line) {
                        $existingLine = $existingLines->get($line['product_id']);
                        if (! $existingLine
                            || (int) $existingLine->unit_id !== (int) $line['unit_id']
                            || Decimal::compare((string) $existingLine->quantity, (string) $line['quantity']) !== 0
                            || Decimal::compare((string) $existingLine->estimated_unit_price, (string) $line['estimated_unit_price']) !== 0
                            || $existingLine->notes !== $line['notes']) {
                            $samePayload = false;
                            break;
                        }
                    }

                    if ($samePayload) {
                        return (int) $existingRequest->id;
                    }

                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه یکتا برای اطلاعات درخواست دیگری استفاده شده است.',
                    ]);
                }
            }

            $requestId = DB::table('procurement_requests')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $warehouse->branch_id,
                'warehouse_id' => $warehouse->id,
                'budget_id' => $budgetId,
                'cost_center_id' => $costCenterId,
                'requested_by' => $actor->getKey(),
                'request_number' => 'PRQ-'.now()->format('Ymd').'-'.strtoupper(bin2hex(random_bytes(4))),
                'status' => 'draft',
                'revision' => 1,
                'required_by' => $data['required_by'],
                'currency' => $currency,
                'department' => trim((string) ($data['department'] ?? '')) ?: null,
                'purpose' => trim((string) $data['purpose']),
                'justification' => trim((string) $data['justification']),
                'estimated_total' => $total,
                'idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($normalizedLines as $line) {
                DB::table('procurement_request_items')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'procurement_request_id' => $requestId,
                    ...$line,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->event($tenant, $workspace, $requestId, $actor, 'created', null, 'draft', [
                'line_count' => count($normalizedLines),
                'estimated_total' => $total,
            ]);

            return $requestId;
        });
    }

    /** @param array<string, mixed> $data */
    public function updateDraft(Workspace $workspace, int $requestId, User $actor, array $data): void
    {
        DB::transaction(function () use ($workspace, $requestId, $actor, $data): void {
            [$tenant, $workspace, $role] = $this->context($workspace, $actor, 'procurement.request');
            $request = $this->lockRequest($tenant, $workspace, $requestId, $actor);

            if (! in_array($request->status, ['draft', 'returned'], true)) {
                throw ValidationException::withMessages([
                    'request' => 'فقط پیش‌نویس یا درخواست برگشتی قابل ویرایش است.',
                ]);
            }

            if ((int) $request->requested_by !== (int) $actor->getKey()
                && ! $this->permissions->allows($role, 'procurement.manage', (int) $workspace->getKey())) {
                throw new AuthorizationException('فقط درخواست‌دهنده یا مدیر تدارکات می‌تواند درخواست را ویرایش کند.');
            }

            $expectedRevision = filter_var($data['revision'] ?? null, FILTER_VALIDATE_INT);
            if ($expectedRevision === false || $expectedRevision !== (int) $request->revision) {
                throw ValidationException::withMessages([
                    'revision' => 'این نسخه از درخواست قدیمی است. صفحه را تازه‌سازی کنید و تغییرات را دوباره بررسی کنید.',
                ]);
            }

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) ($data['warehouse_id'] ?? 0))
                ->where('status', 'active')
                ->first();

            if (! $warehouse) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'انبار فعال متعلق به همین فضای کاری انتخاب کنید.',
                ]);
            }

            $this->assertBranchAccess(
                $tenant,
                $workspace,
                $actor,
                $role,
                $warehouse->branch_id ? (int) $warehouse->branch_id : null,
                true,
            );

            $organizationCurrency = strtoupper((string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('currency'));

            if ($organizationCurrency !== strtoupper((string) $request->currency)) {
                throw ValidationException::withMessages([
                    'currency' => 'ارز درخواست پس از ثبت اولیه قابل تغییر نیست؛ ابتدا واحد پول سازمان را بررسی کنید.',
                ]);
            }

            $lines = $data['items'] ?? [];
            if (! is_array($lines)) {
                throw ValidationException::withMessages(['items' => 'ساختار اقلام درخواست معتبر نیست.']);
            }

            [$normalizedLines, $total] = $this->normalizeLines(
                $tenant,
                $workspace,
                (int) $warehouse->id,
                $lines,
            );

            $budgetId = isset($data['budget_id']) && $data['budget_id'] !== ''
                ? (int) $data['budget_id']
                : null;

            if ($budgetId !== null) {
                $this->assertBudgetReference(
                    $tenant,
                    $workspace,
                    $actor,
                    $budgetId,
                    $warehouse->branch_id ? (int) $warehouse->branch_id : null,
                    $organizationCurrency,
                );
            }

            $costCenterId = isset($data['cost_center_id']) && $data['cost_center_id'] !== ''
                ? (int) $data['cost_center_id']
                : null;
            $this->assertCostCenterReference(
                $tenant,
                $workspace,
                $costCenterId,
                $warehouse->branch_id === null ? null : (int) $warehouse->branch_id,
            );

            $previousItems = DB::table('procurement_request_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->orderBy('id')
                ->get([
                    'product_id',
                    'unit_id',
                    'quantity',
                    'estimated_unit_price',
                    'stock_on_hand_snapshot',
                    'stock_reserved_snapshot',
                    'stock_checked_at',
                    'notes',
                ])
                ->map(static fn ($item): array => (array) $item)
                ->all();

            DB::table('procurement_request_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->delete();

            foreach ($normalizedLines as $line) {
                DB::table('procurement_request_items')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'procurement_request_id' => $requestId,
                    ...$line,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('procurement_requests')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $requestId)
                ->update([
                    'branch_id' => $warehouse->branch_id,
                    'warehouse_id' => $warehouse->id,
                    'budget_id' => $budgetId,
                    'cost_center_id' => $costCenterId,
                    'required_by' => $data['required_by'],
                    'department' => trim((string) ($data['department'] ?? '')) ?: null,
                    'purpose' => trim((string) $data['purpose']),
                    'justification' => trim((string) $data['justification']),
                    'estimated_total' => $total,
                    'revision' => (int) $request->revision + 1,
                    'updated_at' => now(),
                ]);

            $this->event($tenant, $workspace, $requestId, $actor, 'revised', (string) $request->status, (string) $request->status, [
                'revision' => (int) $request->revision + 1,
                'previous_warehouse_id' => (int) $request->warehouse_id,
                'warehouse_id' => (int) $warehouse->id,
                'previous_budget_id' => $request->budget_id ? (int) $request->budget_id : null,
                'budget_id' => $budgetId,
                'previous_cost_center_id' => $request->cost_center_id ? (int) $request->cost_center_id : null,
                'cost_center_id' => $costCenterId,
                'previous_required_by' => (string) $request->required_by,
                'required_by' => (string) $data['required_by'],
                'previous_estimated_total' => (string) $request->estimated_total,
                'estimated_total' => $total,
                'previous_items' => $previousItems,
                'items' => $normalizedLines,
            ]);
        });
    }

    public function submit(Workspace $workspace, int $requestId, User $actor): void
    {
        DB::transaction(function () use ($workspace, $requestId, $actor): void {
            [$tenant, $workspace] = $this->context($workspace, $actor, 'procurement.request');
            $request = $this->lockRequest($tenant, $workspace, $requestId, $actor);
            if (! in_array($request->status, ['draft', 'returned'], true)) {
                throw ValidationException::withMessages(['request' => 'فقط پیش‌نویس یا درخواست برگشتی قابل ارسال است.']);
            }
            if ((int) $request->requested_by !== (int) $actor->getKey()
                && ! $this->permissions->allows($this->membershipRole($tenant, $workspace, $actor), 'procurement.manage', (int) $workspace->getKey())) {
                throw new AuthorizationException('فقط درخواست‌دهنده یا مدیر تدارکات می‌تواند درخواست را ارسال کند.');
            }

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) $request->warehouse_id)
                ->lockForUpdate()
                ->first();

            if (! $warehouse || $warehouse->status !== 'active') {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'پیش از ارسال، یک انبار فعال در همین فضای کاری انتخاب کنید.',
                ]);
            }

            $warehouseBranchId = $warehouse->branch_id === null ? null : (int) $warehouse->branch_id;
            $requestBranchId = $request->branch_id === null ? null : (int) $request->branch_id;
            if ($warehouseBranchId !== $requestBranchId) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'شعبه انبار پس از ثبت پیش‌نویس تغییر کرده است؛ درخواست را بازبینی و ذخیره کنید.',
                ]);
            }

            $policy = DB::table('procurement_approval_policies')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->orderByDesc('version')
                ->lockForUpdate()
                ->first();
            if (! $policy) {
                throw ValidationException::withMessages(['policy' => 'پیش از ارسال درخواست، زنجیره تأیید فضای کاری را تنظیم کنید.']);
            }

            $steps = json_decode((string) $policy->approval_steps, true);
            if (! is_array($steps) || $steps === [] || count($steps) > 8) {
                throw ValidationException::withMessages(['policy' => 'سیاست تأیید فعال معتبر نیست.']);
            }

            $validatedRoles = [];
            foreach ($steps as $stepRole) {
                if (! is_string($stepRole)
                    || trim($stepRole) === ''
                    || in_array($stepRole, $validatedRoles, true)
                    || ! $this->permissions->isAssignableRole($workspace, $tenant, $stepRole)
                    || ! $this->permissions->allows($stepRole, 'procurement.approve', (int) $workspace->getKey())) {
                    throw ValidationException::withMessages([
                        'policy' => 'یکی از نقش‌های سیاست تأیید حذف شده یا مجوز تأیید ندارد؛ سیاست جدید تنظیم کنید.',
                    ]);
                }

                $validatedRoles[] = $stepRole;
            }

            if ((bool) $policy->require_budget && ! $request->budget_id) {
                throw ValidationException::withMessages(['budget_id' => 'طبق سیاست تدارکات، انتخاب بودجه الزامی است.']);
            }

            $this->refreshStockSnapshots($tenant, $workspace, $request, $actor);

            if ($request->budget_id) {
                $this->holdBudgetCommitment($tenant, $workspace, $request, $actor, (string) $request->estimated_total);
            }

            $approvalRound = (int) $request->approval_round + 1;
            foreach (array_values($steps) as $index => $roleKey) {
                DB::table('procurement_approval_steps')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'procurement_request_id' => $requestId,
                    'approval_round' => $approvalRound,
                    'sequence' => $index + 1,
                    'role_key' => (string) $roleKey,
                    'status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->setStatus($tenant, $workspace, $request, $actor, 'awaiting_approval', 'submitted', [
                'approval_policy_version' => (int) $policy->version,
            ], [
                'approval_policy_version' => (int) $policy->version,
                'approval_round' => $approvalRound,
            ]);
        });
    }

    public function decide(Workspace $workspace, int $requestId, User $actor, string $decision, string $reason): void
    {
        if (! in_array($decision, ['approve', 'reject', 'return'], true)) {
            throw ValidationException::withMessages(['decision' => 'تصمیم تأیید معتبر نیست.']);
        }

        DB::transaction(function () use ($workspace, $requestId, $actor, $decision, $reason): void {
            [$tenant, $workspace, $role] = $this->context($workspace, $actor, 'procurement.approve');
            $request = $this->lockRequest($tenant, $workspace, $requestId, $actor);
            if ((int) $request->requested_by === (int) $actor->getKey()) {
                throw new AuthorizationException('درخواست‌دهنده مجاز به تأیید درخواست خودش نیست.');
            }

            $reason = trim($reason);
            if ($reason === '') {
                throw ValidationException::withMessages(['reason' => 'ثبت دلیل تصمیم الزامی است.']);
            }

            $stepStatus = match ($decision) {
                'approve' => 'approved',
                'reject' => 'rejected',
                default => 'returned',
            };

            $priorDecision = DB::table('procurement_approval_steps')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->where('approval_round', (int) $request->approval_round)
                ->where('decided_by', $actor->getKey())
                ->lockForUpdate()
                ->first();

            if ($priorDecision !== null) {
                if (
                    (string) $priorDecision->status === $stepStatus
                    && (string) $priorDecision->reason === $reason
                ) {
                    return;
                }

                throw ValidationException::withMessages([
                    'decision' => 'برای این مرحله قبلاً تصمیم دیگری ثبت شده است و امکان بازنویسی آن وجود ندارد.',
                ]);
            }

            if ($request->status !== 'awaiting_approval') {
                throw ValidationException::withMessages(['request' => 'این درخواست در انتظار تأیید نیست.']);
            }

            $step = DB::table('procurement_approval_steps')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->where('approval_round', (int) $request->approval_round)
                ->where('status', 'pending')
                ->orderBy('sequence')
                ->lockForUpdate()
                ->first();
            if (! $step || (string) $step->role_key !== $role) {
                throw new AuthorizationException('این مرحله فقط برای نقش تأییدکنندهٔ تعیین‌شده فعال است.');
            }
            DB::table('procurement_approval_steps')
                ->where('id', $step->id)
                ->update([
                    'status' => $stepStatus,
                    'decided_by' => $actor->getKey(),
                    'reason' => $reason,
                    'decided_at' => now(),
                    'updated_at' => now(),
                ]);

            if ($decision === 'reject') {
                $this->releaseCommitment($tenant, $workspace, $requestId, $actor, 'رد درخواست: '.$reason);
                $this->setStatus($tenant, $workspace, $request, $actor, 'rejected', 'approval_rejected', [
                    'sequence' => (int) $step->sequence,
                    'reason' => trim($reason),
                ]);

                return;
            }

            if ($decision === 'return') {
                $this->releaseCommitment($tenant, $workspace, $requestId, $actor, 'بازگشت برای اصلاح: '.$reason);
                $this->setStatus($tenant, $workspace, $request, $actor, 'returned', 'approval_returned', [
                    'sequence' => (int) $step->sequence,
                    'reason' => trim($reason),
                ]);

                return;
            }

            $next = DB::table('procurement_approval_steps')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->where('approval_round', (int) $request->approval_round)
                ->where('status', 'pending')
                ->exists();
            $targetStatus = $next ? 'awaiting_approval' : 'approved';
            $this->setStatus($tenant, $workspace, $request, $actor, $targetStatus, 'approval_approved', [
                'sequence' => (int) $step->sequence,
                'reason' => trim($reason),
            ]);
        });
    }

    /** @param array<string, mixed> $data */
    public function addQuote(Workspace $workspace, int $requestId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspace, $requestId, $actor, $data): int {
            [$tenant, $workspace] = $this->context($workspace, $actor, 'procurement.evaluate');
            $request = $this->lockRequest($tenant, $workspace, $requestId, $actor);
            if (! in_array($request->status, ['approved', 'sourcing'], true)) {
                throw ValidationException::withMessages(['request' => 'برای ثبت پیشنهاد تأمین‌کننده، درخواست باید تأیید شده باشد.']);
            }
            $supplier = DB::table('operations_parties')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) ($data['supplier_party_id'] ?? 0))
                ->where('status', 'active')
                ->whereIn('type', ['supplier', 'both'])
                ->first();
            if (! $supplier) {
                throw ValidationException::withMessages(['supplier_party_id' => 'تأمین‌کننده فعال همین فضای کاری انتخاب کنید.']);
            }

            $validUntil = (string) $data['valid_until'];
            if ($validUntil < now()->toDateString()) {
                throw ValidationException::withMessages(['valid_until' => 'اعتبار پیشنهاد نمی‌تواند در گذشته پایان یافته باشد.']);
            }

            $requestItems = DB::table('procurement_request_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->get()
                ->keyBy('product_id');
            $quoteLines = $data['items'] ?? [];
            if (! is_array($quoteLines) || count($quoteLines) !== $requestItems->count()) {
                throw ValidationException::withMessages(['items' => 'پیشنهاد باید دقیقاً تمام اقلام درخواست را پوشش دهد.']);
            }

            $seen = [];
            $normalized = [];
            $total = '0.0000';
            foreach ($quoteLines as $line) {
                $productId = (int) ($line['product_id'] ?? 0);
                $requested = $requestItems->get($productId);
                if (! $requested || in_array($productId, $seen, true)) {
                    throw ValidationException::withMessages(['items' => 'قلم اضافی، تکراری یا نامرتبط در پیشنهاد وجود دارد.']);
                }
                $seen[] = $productId;
                $quantity = Decimal::add((string) ($line['quantity'] ?? '0'), '0');
                $unitId = (int) ($line['unit_id'] ?? 0);
                $price = Decimal::add((string) ($line['unit_price'] ?? '0'), '0');
                if (Decimal::compare($quantity, (string) $requested->quantity) !== 0
                    || $unitId !== (int) $requested->unit_id
                    || Decimal::compare($price, '0') < 0) {
                    throw ValidationException::withMessages(['items' => 'تعداد و واحد پیشنهاد باید با درخواست مصوب یکسان باشد.']);
                }
                $lineTotal = Decimal::multiply($quantity, $price);
                $total = Decimal::add($total, $lineTotal);
                $normalized[] = [
                    'product_id' => $productId,
                    'unit_id' => $unitId,
                    'quantity' => $quantity,
                    'unit_price' => $price,
                    'line_total' => $lineTotal,
                ];
            }

            $currency = strtoupper((string) ($data['currency'] ?? $request->currency));
            if ($currency !== strtoupper((string) $request->currency)) {
                throw ValidationException::withMessages(['currency' => 'مقایسه پیشنهاد با ارز متفاوت در نسخه اول مجاز نیست.']);
            }

            $quoteReference = trim((string) $data['quote_reference']);
            $deliveryLeadDays = isset($data['delivery_lead_days']) && $data['delivery_lead_days'] !== ''
                ? (int) $data['delivery_lead_days']
                : null;
            $evaluationNotes = trim((string) ($data['evaluation_notes'] ?? '')) ?: null;

            // Treat a repeated supplier reference with identical commercial terms as a
            // safe retry. Reusing the same reference for different terms is rejected.
            $existingQuote = DB::table('procurement_supplier_quotes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->where('supplier_party_id', $supplier->id)
                ->where('quote_reference', $quoteReference)
                ->first();

            if ($existingQuote) {
                $existingLines = DB::table('procurement_supplier_quote_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('quote_id', $existingQuote->id)
                    ->get()
                    ->keyBy('product_id');
                $sameTerms = (string) $existingQuote->currency === $currency
                    && (string) $existingQuote->valid_until === $validUntil
                    && ($existingQuote->delivery_lead_days === null ? null : (int) $existingQuote->delivery_lead_days) === $deliveryLeadDays
                    && $existingQuote->evaluation_notes === $evaluationNotes
                    && $existingLines->count() === count($normalized);

                foreach ($normalized as $line) {
                    $existingLine = $existingLines->get($line['product_id']);
                    if (! $existingLine
                        || (int) $existingLine->unit_id !== (int) $line['unit_id']
                        || Decimal::compare((string) $existingLine->quantity, (string) $line['quantity']) !== 0
                        || Decimal::compare((string) $existingLine->unit_price, (string) $line['unit_price']) !== 0) {
                        $sameTerms = false;
                        break;
                    }
                }

                foreach (['price_score', 'quality_score', 'delivery_score'] as $scoreField) {
                    $existingScore = $existingQuote->{$scoreField};
                    $requestedScore = $data[$scoreField] ?? null;
                    if (($existingScore === null) !== ($requestedScore === null)
                        || ($existingScore !== null && Decimal::compare((string) $existingScore, (string) $requestedScore) !== 0)) {
                        $sameTerms = false;
                        break;
                    }
                }

                if ($sameTerms && $existingQuote->status === 'submitted') {
                    return (int) $existingQuote->id;
                }

                throw ValidationException::withMessages([
                    'quote_reference' => 'شماره پیشنهاد این تأمین‌کننده برای درخواست قبلاً با اطلاعات دیگری ثبت شده است.',
                ]);
            }

            $quoteId = DB::table('procurement_supplier_quotes')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'procurement_request_id' => $requestId,
                'supplier_party_id' => $supplier->id,
                'quote_reference' => $quoteReference,
                'currency' => $currency,
                'valid_until' => $validUntil,
                'delivery_lead_days' => $deliveryLeadDays,
                'total_amount' => $total,
                'price_score' => $data['price_score'] ?? null,
                'quality_score' => $data['quality_score'] ?? null,
                'delivery_score' => $data['delivery_score'] ?? null,
                'status' => 'submitted',
                'evaluated_by' => $actor->getKey(),
                'evaluation_notes' => $evaluationNotes,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($normalized as $line) {
                DB::table('procurement_supplier_quote_items')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'quote_id' => $quoteId,
                    ...$line,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($request->status === 'approved') {
                $this->setStatus($tenant, $workspace, $request, $actor, 'sourcing', 'sourcing_started', [
                    'quote_id' => $quoteId,
                    'supplier_party_id' => (int) $supplier->id,
                ]);
            } else {
                $this->event($tenant, $workspace, $requestId, $actor, 'quote_submitted', $request->status, $request->status, [
                    'quote_id' => $quoteId,
                    'supplier_party_id' => (int) $supplier->id,
                    'total_amount' => $total,
                ]);
            }

            return $quoteId;
        });
    }

    public function awardQuote(Workspace $workspace, int $requestId, int $quoteId, User $actor, string $reason): void
    {
        DB::transaction(function () use ($workspace, $requestId, $quoteId, $actor, $reason): void {
            [$tenant, $workspace] = $this->context($workspace, $actor, 'procurement.manage');
            $request = $this->lockRequest($tenant, $workspace, $requestId, $actor);
            $reason = trim($reason);
            if ($reason === '') {
                throw ValidationException::withMessages(['reason' => 'علت انتخاب تأمین‌کننده الزامی است.']);
            }

            if (in_array($request->status, ['awarded', 'converted'], true)) {
                $alreadyAwardedQuote = DB::table('procurement_supplier_quotes')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('procurement_request_id', $requestId)
                    ->where('id', $quoteId)
                    ->where('status', 'awarded')
                    ->lockForUpdate()
                    ->first();

                if (
                    (int) ($request->selected_quote_id ?? 0) === $quoteId
                    && $alreadyAwardedQuote !== null
                    && (string) $alreadyAwardedQuote->award_reason === $reason
                ) {
                    return;
                }

                throw ValidationException::withMessages([
                    'request' => 'برای این درخواست قبلاً پیشنهاد دیگری انتخاب شده یا انتخاب ثبت‌شده قابل بازنویسی نیست.',
                ]);
            }

            if (! in_array($request->status, ['sourcing', 'approved'], true)) {
                throw ValidationException::withMessages(['request' => 'این درخواست در مرحله انتخاب تأمین‌کننده نیست.']);
            }

            $quote = DB::table('procurement_supplier_quotes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->where('id', $quoteId)
                ->lockForUpdate()
                ->first();
            if (! $quote || $quote->status !== 'submitted' || $quote->valid_until < now()->toDateString()) {
                throw ValidationException::withMessages(['quote' => 'پیشنهاد معتبر و ثبت‌شده برای این درخواست پیدا نشد.']);
            }

            $itemCount = DB::table('procurement_supplier_quote_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('quote_id', $quoteId)
                ->count();
            $requestItemCount = DB::table('procurement_request_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->count();
            if ($itemCount !== $requestItemCount || $itemCount === 0) {
                throw ValidationException::withMessages(['quote' => 'پیشنهاد تمام اقلام درخواست را پوشش نمی‌دهد.']);
            }

            if ($request->budget_id) {
                $this->holdBudgetCommitment($tenant, $workspace, $request, $actor, (string) $quote->total_amount, true);
            }

            DB::table('procurement_supplier_quotes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->where('id', '<>', $quoteId)
                ->where('status', 'submitted')
                ->update(['status' => 'not_selected', 'updated_at' => now()]);

            DB::table('procurement_supplier_quotes')
                ->where('id', $quoteId)
                ->update([
                    'status' => 'awarded',
                    'award_reason' => $reason,
                    'awarded_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('procurement_requests')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $requestId)
                ->update([
                    'selected_quote_id' => $quoteId,
                    'status' => 'awarded',
                    'revision' => (int) $request->revision + 1,
                    'updated_at' => now(),
                ]);

            $this->event($tenant, $workspace, $requestId, $actor, 'quote_awarded', (string) $request->status, 'awarded', [
                'quote_id' => $quoteId,
                'supplier_party_id' => (int) $quote->supplier_party_id,
                'reason' => trim($reason),
                'total_amount' => (string) $quote->total_amount,
            ]);
        });
    }

    /**
     * Record a non-financial quality inspection of a receipt line that belongs to
     * an approved procurement request. Existing receipt items and stock movements
     * are immutable; this layer records evidence only and never posts or reverses stock.
     *
     * @param  array<string,mixed>  $data
     */
    public function inspectReceiptItem(
        Workspace $workspace,
        int $receiptId,
        int $receiptItemId,
        User $actor,
        array $data,
    ): void {
        DB::transaction(function () use ($workspace, $receiptId, $receiptItemId, $actor, $data): void {
            [$tenant, $lockedWorkspace, $role] = $this->context($workspace, $actor, 'procurement.manage');
            $receiptItem = DB::table('operations_purchase_receipt_items as receipt_items')
                ->join('operations_purchase_receipts as receipts', function ($join): void {
                    $join->on('receipts.tenant_id', '=', 'receipt_items.tenant_id')
                        ->on('receipts.workspace_id', '=', 'receipt_items.workspace_id')
                        ->on('receipts.id', '=', 'receipt_items.receipt_id');
                })
                ->join('operations_purchase_orders as orders', function ($join): void {
                    $join->on('orders.tenant_id', '=', 'receipts.tenant_id')
                        ->on('orders.workspace_id', '=', 'receipts.workspace_id')
                        ->on('orders.id', '=', 'receipts.purchase_order_id');
                })
                ->join('procurement_requests as requests', function ($join): void {
                    $join->on('requests.tenant_id', '=', 'orders.tenant_id')
                        ->on('requests.workspace_id', '=', 'orders.workspace_id')
                        ->on('requests.purchase_order_id', '=', 'orders.id');
                })
                ->join('operations_warehouses as warehouses', function ($join): void {
                    $join->on('warehouses.tenant_id', '=', 'receipts.tenant_id')
                        ->on('warehouses.workspace_id', '=', 'receipts.workspace_id')
                        ->on('warehouses.id', '=', 'receipts.warehouse_id');
                })
                ->where('receipt_items.tenant_id', $tenant->getKey())
                ->where('receipt_items.workspace_id', $lockedWorkspace->getKey())
                ->where('receipt_items.receipt_id', $receiptId)
                ->where('receipt_items.id', $receiptItemId)
                ->lockForUpdate()
                ->first([
                    'receipt_items.id',
                    'receipt_items.quantity',
                    'receipts.id as receipt_id',
                    'warehouses.branch_id',
                    'requests.id as procurement_request_id',
                    'orders.id as purchase_order_id',
                ]);

            if (! $receiptItem) {
                throw ValidationException::withMessages([
                    'receipt_item' => 'قلم رسید به درخواست تدارکات این فضای کاری تعلق ندارد.',
                ]);
            }

            $this->assertBranchAccess(
                $tenant,
                $lockedWorkspace,
                $actor,
                $role,
                $receiptItem->branch_id === null ? null : (int) $receiptItem->branch_id,
                true,
            );

            $status = (string) ($data['inspection_status'] ?? '');
            $allowedStatuses = ['accepted', 'accepted_with_discrepancy', 'rejected_for_followup'];
            if (! in_array($status, $allowedStatuses, true)) {
                throw ValidationException::withMessages([
                    'inspection_status' => 'نتیجه بازرسی معتبر نیست.',
                ]);
            }

            $discrepancyType = $data['discrepancy_type'] ?? null;
            $discrepancyQuantity = trim((string) ($data['discrepancy_quantity'] ?? '0'));
            $reason = trim((string) ($data['reason'] ?? ''));
            if ($status === 'accepted') {
                $discrepancyType = null;
                $discrepancyQuantity = '0';
                $reason = '';
            } else {
                if (! in_array($discrepancyType, [
                    'quantity_shortage', 'damage', 'quality', 'wrong_item', 'documentation', 'other',
                ], true) || $reason === ''
                    || preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/D', $discrepancyQuantity) !== 1) {
                    throw ValidationException::withMessages([
                        'reason' => 'برای ثبت مغایرت، نوع و شرح آن الزامی است.',
                    ]);
                }
                if (Decimal::compare($discrepancyQuantity, '0') < 0
                    || Decimal::compare($discrepancyQuantity, (string) $receiptItem->quantity) > 0) {
                    throw ValidationException::withMessages([
                        'discrepancy_quantity' => 'مقدار مغایرت باید بین صفر و مقدار دریافت‌شده باشد.',
                    ]);
                }
            }

            $clientKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $clientKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'کلید تکرار درخواست معتبر نیست.']);
            }

            $payload = [
                'receipt_item_id' => $receiptItemId,
                'inspection_status' => $status,
                'discrepancy_type' => $discrepancyType,
                'discrepancy_quantity' => $discrepancyQuantity,
                'reason' => $reason === '' ? null : $reason,
            ];
            $requestHash = hash('sha256', json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ));
            $idempotencyKey = hash('sha256', implode('|', [
                $tenant->getKey(),
                $lockedWorkspace->getKey(),
                $receiptId,
                $receiptItemId,
                $clientKey,
            ]));

            $existingEvent = DB::table('procurement_receipt_inspection_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent) {
                $existingPayload = json_decode((string) $existingEvent->payload, true) ?: [];
                if (! hash_equals((string) ($existingPayload['request_hash'] ?? ''), $requestHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً با محتوای دیگری استفاده شده است.',
                    ]);
                }

                return;
            }

            $inspection = DB::table('procurement_receipt_inspections')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('receipt_item_id', $receiptItemId)
                ->lockForUpdate()
                ->first();

            if ($inspection !== null
                && $inspection->inspection_status !== 'accepted'
                && ! in_array($inspection->resolution_status, ['open', 'closed'], true)) {
                throw ValidationException::withMessages([
                    'inspection' => 'پس از آغاز پیگیری تأمین‌کننده، نتیجه بازرسی تا ثبت مستند بستن پیگیری قابل بازنویسی نیست.',
                ]);
            }

            $expectedRevision = (int) ($data['revision'] ?? 0);
            if ($inspection === null && $expectedRevision !== 0) {
                throw ValidationException::withMessages([
                    'revision' => 'اطلاعات بازرسی تغییر کرده است؛ صفحه را تازه‌سازی کنید.',
                ]);
            }
            if ($inspection !== null && (int) $inspection->revision !== $expectedRevision) {
                throw ValidationException::withMessages([
                    'revision' => 'اطلاعات بازرسی هم‌زمان تغییر کرده است؛ صفحه را تازه‌سازی کنید.',
                ]);
            }

            $nextRevision = $inspection ? (int) $inspection->revision + 1 : 1;
            $now = now();
            $values = [
                'inspection_status' => $status,
                'discrepancy_type' => $discrepancyType,
                'discrepancy_quantity' => $discrepancyQuantity,
                'reason' => $reason === '' ? null : $reason,
                'resolution_status' => $status === 'accepted' ? 'closed' : 'open',
                'resolution_reference' => null,
                'resolution_note' => null,
                'revision' => $nextRevision,
                'inspected_by' => $actor->getKey(),
                'inspected_at' => $now,
                'last_changed_by' => $actor->getKey(),
                'updated_at' => $now,
            ];

            if ($inspection === null) {
                DB::table('procurement_receipt_inspections')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    'receipt_id' => $receiptId,
                    'receipt_item_id' => $receiptItemId,
                    ...$values,
                    'created_at' => $now,
                ]);
            } else {
                DB::table('procurement_receipt_inspections')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('receipt_item_id', $receiptItemId)
                    ->update($values);
            }

            DB::table('procurement_receipt_inspection_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'receipt_id' => $receiptId,
                'receipt_item_id' => $receiptItemId,
                'revision' => $nextRevision,
                'event_type' => 'inspection_recorded',
                'payload' => json_encode(
                    [...$payload, 'request_hash' => $requestHash],
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                ),
                'idempotency_key' => $idempotencyKey,
                'actor_id' => $actor->getKey(),
                'created_at' => $now,
            ]);
        });
    }

    /**
     * Record the documented follow-up for a supplier discrepancy. This updates
     * the audit trail only; a physical return or supplier credit must still use
     * the existing purchase-return and financial-document workflows.
     *
     * @param  array<string,mixed>  $data
     */
    public function resolveReceiptInspection(
        Workspace $workspace,
        int $receiptId,
        int $receiptItemId,
        User $actor,
        array $data,
    ): void {
        DB::transaction(function () use ($workspace, $receiptId, $receiptItemId, $actor, $data): void {
            [$tenant, $lockedWorkspace, $role] = $this->context($workspace, $actor, 'procurement.manage');
            $record = DB::table('procurement_receipt_inspections as inspections')
                ->join('operations_purchase_receipts as receipts', function ($join): void {
                    $join->on('receipts.tenant_id', '=', 'inspections.tenant_id')
                        ->on('receipts.workspace_id', '=', 'inspections.workspace_id')
                        ->on('receipts.id', '=', 'inspections.receipt_id');
                })
                ->join('operations_warehouses as warehouses', function ($join): void {
                    $join->on('warehouses.tenant_id', '=', 'receipts.tenant_id')
                        ->on('warehouses.workspace_id', '=', 'receipts.workspace_id')
                        ->on('warehouses.id', '=', 'receipts.warehouse_id');
                })
                ->join('operations_purchase_orders as orders', function ($join): void {
                    $join->on('orders.tenant_id', '=', 'receipts.tenant_id')
                        ->on('orders.workspace_id', '=', 'receipts.workspace_id')
                        ->on('orders.id', '=', 'receipts.purchase_order_id');
                })
                ->join('procurement_requests as requests', function ($join): void {
                    $join->on('requests.tenant_id', '=', 'orders.tenant_id')
                        ->on('requests.workspace_id', '=', 'orders.workspace_id')
                        ->on('requests.purchase_order_id', '=', 'orders.id');
                })
                ->where('inspections.tenant_id', $tenant->getKey())
                ->where('inspections.workspace_id', $lockedWorkspace->getKey())
                ->where('inspections.receipt_id', $receiptId)
                ->where('inspections.receipt_item_id', $receiptItemId)
                ->lockForUpdate()
                ->first([
                    'inspections.*',
                    'warehouses.branch_id',
                ]);

            if (! $record) {
                throw ValidationException::withMessages(['inspection' => 'برای این قلم هنوز بازرسی ثبت نشده است.']);
            }

            $this->assertBranchAccess(
                $tenant,
                $lockedWorkspace,
                $actor,
                $role,
                $record->branch_id === null ? null : (int) $record->branch_id,
                true,
            );

            if ($record->inspection_status === 'accepted') {
                throw ValidationException::withMessages(['inspection' => 'قلم پذیرفته‌شده نیازی به پیگیری مغایرت ندارد.']);
            }

            $resolution = (string) ($data['resolution_status'] ?? '');
            if (! in_array($resolution, ['supplier_contacted', 'return_recorded', 'credit_recorded', 'closed'], true)) {
                throw ValidationException::withMessages(['resolution_status' => 'وضعیت پیگیری معتبر نیست.']);
            }

            $allowedResolutionTransitions = [
                'open' => ['supplier_contacted', 'return_recorded', 'credit_recorded', 'closed'],
                'supplier_contacted' => ['return_recorded', 'credit_recorded', 'closed'],
                'return_recorded' => ['credit_recorded', 'closed'],
                'credit_recorded' => ['closed'],
                'closed' => [],
            ];
            $currentResolution = (string) $record->resolution_status;
            if ($resolution !== $currentResolution
                && ! in_array($resolution, $allowedResolutionTransitions[$currentResolution] ?? [], true)) {
                throw ValidationException::withMessages([
                    'resolution_status' => 'تغییر وضعیت پیگیری با چرخه فعلی مغایرت دارد.',
                ]);
            }

            $reference = trim((string) ($data['resolution_reference'] ?? ''));
            $note = trim((string) ($data['resolution_note'] ?? ''));
            if ($note === '' || (in_array($resolution, ['return_recorded', 'credit_recorded'], true) && $reference === '')) {
                throw ValidationException::withMessages([
                    'resolution_note' => 'شرح پیگیری و در صورت ثبت برگشت یا اعتبار، مرجع مستند الزامی است.',
                ]);
            }

            $clientKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $clientKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'کلید تکرار درخواست معتبر نیست.']);
            }

            $payload = [
                'receipt_item_id' => $receiptItemId,
                'resolution_status' => $resolution,
                'resolution_reference' => $reference === '' ? null : $reference,
                'resolution_note' => $note,
            ];
            $requestHash = hash('sha256', json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ));
            $idempotencyKey = hash('sha256', implode('|', [
                $tenant->getKey(),
                $lockedWorkspace->getKey(),
                $receiptId,
                $receiptItemId,
                'resolution',
                $clientKey,
            ]));

            $existingEvent = DB::table('procurement_receipt_inspection_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent) {
                $existingPayload = json_decode((string) $existingEvent->payload, true) ?: [];
                if (! hash_equals((string) ($existingPayload['request_hash'] ?? ''), $requestHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای محتوای متفاوتی استفاده شده است.',
                    ]);
                }

                return;
            }

            if ((int) ($data['revision'] ?? 0) !== (int) $record->revision) {
                throw ValidationException::withMessages([
                    'revision' => 'پیگیری این مغایرت هم‌زمان تغییر کرده است؛ صفحه را تازه‌سازی کنید.',
                ]);
            }

            $nextRevision = (int) $record->revision + 1;
            $now = now();
            DB::table('procurement_receipt_inspections')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('receipt_item_id', $receiptItemId)
                ->update([
                    'resolution_status' => $resolution,
                    'resolution_reference' => $reference === '' ? null : $reference,
                    'resolution_note' => $note,
                    'revision' => $nextRevision,
                    'last_changed_by' => $actor->getKey(),
                    'updated_at' => $now,
                ]);

            DB::table('procurement_receipt_inspection_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'receipt_id' => $receiptId,
                'receipt_item_id' => $receiptItemId,
                'revision' => $nextRevision,
                'event_type' => 'resolution_updated',
                'payload' => json_encode(
                    [...$payload, 'request_hash' => $requestHash],
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                ),
                'idempotency_key' => $idempotencyKey,
                'actor_id' => $actor->getKey(),
                'created_at' => $now,
            ]);
        });
    }

    /**
     * Convert compatible awarded requisitions into one canonical Purchase Order.
     *
     * @param  array<int, mixed>  $requestIds
     */
    public function consolidateToPurchaseOrder(Workspace $workspace, array $requestIds, User $actor): int
    {
        return DB::transaction(function () use ($workspace, $requestIds, $actor): int {
            [$tenant, $workspace, $role] = $this->context($workspace, $actor, 'procurement.manage');

            $ids = [];
            foreach ($requestIds as $rawId) {
                $id = filter_var($rawId, FILTER_VALIDATE_INT);
                if ($id === false || $id < 1) {
                    throw ValidationException::withMessages(['request_ids' => 'شناسه هر درخواست برای تجمیع باید معتبر باشد.']);
                }
                $ids[] = (int) $id;
            }
            $ids = array_values(array_unique($ids));
            sort($ids);

            if (count($ids) < 2 || count($ids) > 25) {
                throw ValidationException::withMessages(['request_ids' => 'برای تجمیع باید بین دو تا ۲۵ درخواست انتخاب شود.']);
            }

            // Lock in stable ID order to avoid deadlocks on overlapping batch submissions.
            $requests = [];
            foreach ($ids as $id) {
                $requests[] = $this->lockRequest($tenant, $workspace, $id, $actor);
            }

            $existingOrderIds = collect($requests)->pluck('purchase_order_id')->filter()
                ->map(static fn ($id): int => (int) $id)->unique()->values();
            if ($existingOrderIds->count() === 1 && collect($requests)->every(
                static fn ($request): bool => (int) ($request->purchase_order_id ?? 0) === (int) $existingOrderIds->first()
                    && (string) $request->status === 'converted',
            )) {
                return (int) $existingOrderIds->first();
            }
            if ($existingOrderIds->isNotEmpty()) {
                throw ValidationException::withMessages(['request_ids' => 'درخواست انتخاب‌شده قبلاً به سفارش دیگری متصل است؛ برای تجمیع همه درخواست‌ها باید هنوز تبدیل نشده باشند.']);
            }

            $first = $requests[0];
            $warehouseId = (int) $first->warehouse_id;
            $branchId = $first->branch_id === null ? null : (int) $first->branch_id;
            $costCenterId = $first->cost_center_id === null ? null : (int) $first->cost_center_id;
            $currency = strtoupper((string) $first->currency);
            $supplierId = null;
            $quotesByRequest = [];
            $quoteIds = [];

            foreach ($requests as $request) {
                if (
                    (string) $request->status !== 'awarded'
                    || ! $request->selected_quote_id
                    || (int) $request->warehouse_id !== $warehouseId
                    || ($request->branch_id === null ? null : (int) $request->branch_id) !== $branchId
                    || ($request->cost_center_id === null ? null : (int) $request->cost_center_id) !== $costCenterId
                    || strtoupper((string) $request->currency) !== $currency
                ) {
                    throw ValidationException::withMessages(['request_ids' => 'درخواست‌ها باید همگی پیشنهاد منتخب داشته و از نظر شعبه، انبار، مرکز هزینه و ارز یکسان باشند.']);
                }

                $quote = DB::table('procurement_supplier_quotes')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('procurement_request_id', $request->id)
                    ->where('id', (int) $request->selected_quote_id)
                    ->where('status', 'awarded')
                    ->lockForUpdate()
                    ->first();
                if (! $quote || (string) $quote->valid_until < now()->toDateString()) {
                    throw ValidationException::withMessages(['request_ids' => 'یکی از پیشنهادهای منتخب منقضی یا نامعتبر است؛ ابتدا پیشنهاد را به‌روزرسانی کنید.']);
                }
                if (strtoupper((string) $quote->currency) !== $currency) {
                    throw ValidationException::withMessages(['request_ids' => 'ارز پیشنهاد منتخب با ارز مشترک درخواست‌ها یکسان نیست.']);
                }

                $quoteSupplierId = (int) $quote->supplier_party_id;
                if ($supplierId !== null && $supplierId !== $quoteSupplierId) {
                    throw ValidationException::withMessages(['request_ids' => 'برای تجمیع در یک سفارش، تأمین‌کننده منتخب همه درخواست‌ها باید یکسان باشد.']);
                }
                $supplierId = $quoteSupplierId;
                $quotesByRequest[(int) $request->id] = $quote;
                $quoteIds[] = (int) $quote->id;
            }

            $organizationType = (string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('business_type');
            $profile = $this->profileAccess->profile($workspace);
            $orderPermission = ($profile['family'] ?? null) === 'contracting'
                ? 'projects.manage'
                : (in_array($organizationType, ['retail', 'store', 'shop', 'market'], true) ? 'store.manage' : 'operations.manage');
            if (! $this->permissions->allows($role, $orderPermission, (int) $workspace->getKey())) {
                throw new AuthorizationException('برای ایجاد سفارش تجمیعی، مجوز مدیریت خرید و عملیات لازم است.');
            }

            $quoteLines = DB::table('procurement_supplier_quote_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('quote_id', $quoteIds)
                ->orderBy('id')
                ->get(['quote_id', 'product_id', 'unit_id', 'quantity', 'unit_price']);
            $byQuote = $quoteLines->groupBy('quote_id');
            $consolidatedLines = [];

            foreach ($requests as $request) {
                $quote = $quotesByRequest[(int) $request->id];
                $lines = $byQuote->get((int) $quote->id, collect());
                if ($lines->isEmpty()) {
                    throw ValidationException::withMessages(['request_ids' => 'یکی از پیشنهادهای منتخب فاقد قلم معتبر است.']);
                }
                foreach ($lines as $line) {
                    $key = implode(':', [(int) $line->product_id, (int) $line->unit_id, (string) $line->unit_price]);
                    if (! isset($consolidatedLines[$key])) {
                        $consolidatedLines[$key] = [
                            'product_id' => (int) $line->product_id,
                            'unit_id' => (int) $line->unit_id,
                            'quantity' => '0.0000',
                            'unit_price' => (string) $line->unit_price,
                        ];
                    }
                    $consolidatedLines[$key]['quantity'] = Decimal::add(
                        (string) $consolidatedLines[$key]['quantity'],
                        (string) $line->quantity,
                    );
                }
            }

            $fingerprint = implode('|', array_map(
                static fn ($request): string => implode(':', [(int) $request->id, (int) $request->revision, (int) $request->selected_quote_id]),
                $requests,
            ));
            $orderId = $this->operations->createPurchase((int) $workspace->getKey(), $actor, [
                'party_id' => $supplierId,
                'warehouse_id' => $warehouseId,
                'currency' => $currency,
                'cost_center_id' => $costCenterId,
                'idempotency_key' => 'procurement-batch-'.substr(hash('sha256', $fingerprint), 0, 48),
                'items' => array_values($consolidatedLines),
            ]);

            foreach ($requests as $request) {
                $quote = $quotesByRequest[(int) $request->id];
                DB::table('procurement_requests')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', (int) $request->id)
                    ->update([
                        'purchase_order_id' => $orderId,
                        'status' => 'converted',
                        'revision' => (int) $request->revision + 1,
                        'updated_at' => now(),
                    ]);

                DB::table('procurement_budget_commitments')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('procurement_request_id', (int) $request->id)
                    ->whereIn('status', ['held', 'ordered'])
                    ->update([
                        'status' => 'ordered',
                        'purchase_order_id' => $orderId,
                        'updated_at' => now(),
                    ]);

                $this->event($tenant, $workspace, (int) $request->id, $actor, 'purchase_order_consolidated', 'awarded', 'converted', [
                    'purchase_order_id' => $orderId,
                    'quote_id' => (int) $quote->id,
                    'consolidated_request_ids' => $ids,
                    'cost_center_id' => $costCenterId,
                ]);
            }

            return $orderId;
        });
    }

    public function convertToPurchaseOrder(Workspace $workspace, int $requestId, User $actor): int
    {
        return DB::transaction(function () use ($workspace, $requestId, $actor): int {
            [$tenant, $workspace, $role] = $this->context($workspace, $actor, 'procurement.manage');
            $request = $this->lockRequest($tenant, $workspace, $requestId, $actor);
            if ($request->purchase_order_id) {
                return (int) $request->purchase_order_id;
            }
            if ($request->status !== 'awarded' || ! $request->selected_quote_id) {
                throw ValidationException::withMessages(['request' => 'فقط درخواست دارای پیشنهاد منتخب و تأییدشده قابل تبدیل به سفارش خرید است.']);
            }

            $organizationType = (string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('business_type');
            $profile = $this->profileAccess->profile($workspace);
            $orderPermission = ($profile['family'] ?? null) === 'contracting'
                ? 'projects.manage'
                : (in_array($organizationType, ['retail', 'store', 'shop', 'market'], true) ? 'store.manage' : 'operations.manage');
            if (! $this->permissions->allows($role, $orderPermission, (int) $workspace->getKey())) {
                throw new AuthorizationException('برای تبدیل درخواست به سفارش خرید، مجوز مدیریت خرید و عملیات لازم است.');
            }

            $quote = DB::table('procurement_supplier_quotes')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->where('id', (int) $request->selected_quote_id)
                ->where('status', 'awarded')
                ->first();
            if (! $quote || $quote->valid_until < now()->toDateString()) {
                throw ValidationException::withMessages(['quote' => 'پیشنهاد منتخب منقضی شده یا معتبر نیست.']);
            }

            $lines = DB::table('procurement_supplier_quote_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('quote_id', $quote->id)
                ->orderBy('id')
                ->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['quote' => 'پیشنهاد منتخب فاقد اقلام معتبر است.']);
            }

            $orderId = $this->operations->createPurchase((int) $workspace->getKey(), $actor, [
                'party_id' => (int) $quote->supplier_party_id,
                'warehouse_id' => (int) $request->warehouse_id,
                'currency' => (string) $request->currency,
                'cost_center_id' => $request->cost_center_id === null ? null : (int) $request->cost_center_id,
                'idempotency_key' => 'procurement-'.$requestId.'-r'.(int) $request->revision,
                'items' => $lines->map(fn ($line): array => [
                    'product_id' => (int) $line->product_id,
                    'unit_id' => (int) $line->unit_id,
                    'quantity' => (string) $line->quantity,
                    'unit_price' => (string) $line->unit_price,
                ])->all(),
            ]);

            DB::table('procurement_requests')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $requestId)
                ->update([
                    'purchase_order_id' => $orderId,
                    'status' => 'converted',
                    'revision' => (int) $request->revision + 1,
                    'updated_at' => now(),
                ]);

            DB::table('procurement_budget_commitments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', $requestId)
                ->whereIn('status', ['held', 'ordered'])
                ->update([
                    'status' => 'ordered',
                    'purchase_order_id' => $orderId,
                    'updated_at' => now(),
                ]);

            $this->event($tenant, $workspace, $requestId, $actor, 'purchase_order_created', 'awarded', 'converted', [
                'purchase_order_id' => $orderId,
                'quote_id' => (int) $quote->id,
            ]);

            return $orderId;
        });
    }

    public function cancel(Workspace $workspace, int $requestId, User $actor, string $reason): void
    {
        DB::transaction(function () use ($workspace, $requestId, $actor, $reason): void {
            [$tenant, $workspace, $role] = $this->context($workspace, $actor, 'procurement.request');
            $request = $this->lockRequest($tenant, $workspace, $requestId, $actor);
            if (in_array($request->status, ['converted', 'cancelled', 'rejected'], true)) {
                throw ValidationException::withMessages(['request' => 'این درخواست در وضعیت قابل لغو نیست.']);
            }
            if ((int) $request->requested_by !== (int) $actor->getKey()
                && ! $this->permissions->allows($role, 'procurement.manage', (int) $workspace->getKey())) {
                throw new AuthorizationException('فقط درخواست‌دهنده یا مدیر تدارکات می‌تواند درخواست را لغو کند.');
            }
            if (trim($reason) === '') {
                throw ValidationException::withMessages(['reason' => 'علت لغو الزامی است.']);
            }
            $this->releaseCommitment($tenant, $workspace, $requestId, $actor, trim($reason));
            $this->setStatus($tenant, $workspace, $request, $actor, 'cancelled', 'cancelled', ['reason' => trim($reason)]);
        });
    }

    /**
     * Refresh the advisory stock snapshot immediately before each approval round.
     *
     * @param  object{ id:int|string, warehouse_id:int|string, status:string }  $request
     */
    private function refreshStockSnapshots(
        Tenant $tenant,
        Workspace $workspace,
        object $request,
        User $actor,
    ): void {
        $items = DB::table('procurement_request_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('procurement_request_id', (int) $request->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get([
                'id',
                'product_id',
                'unit_id',
                'quantity',
                'stock_on_hand_snapshot',
                'stock_reserved_snapshot',
            ]);

        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'برای ارسال درخواست، دست‌کم یک قلم معتبر لازم است.',
            ]);
        }

        $productIds = $items->pluck('product_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $products = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->where('track_inventory', true)
            ->whereIn('id', $productIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($products->count() !== count($productIds)) {
            throw ValidationException::withMessages([
                'items' => 'یکی از کالاهای درخواست غیرفعال شده یا دیگر موجودی‌پذیر نیست؛ پیش‌نویس را بازبینی کنید.',
            ]);
        }

        foreach ($items as $item) {
            $product = $products->get((int) $item->product_id);
            $this->unitConversions->toStockUnit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $product,
                (string) $item->quantity,
                (int) $item->unit_id,
                'purchase',
            );
        }

        $balances = DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', (int) $request->warehouse_id)
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->lockForUpdate()
            ->get(['product_id', 'quantity', 'reserved_quantity'])
            ->keyBy('product_id');

        $checkedAt = now();
        $snapshotHistory = [];

        foreach ($items as $item) {
            $balance = $balances->get((int) $item->product_id);
            $onHand = (string) ($balance->quantity ?? '0.0000');
            $reserved = (string) ($balance->reserved_quantity ?? '0.0000');

            DB::table('procurement_request_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('procurement_request_id', (int) $request->id)
                ->where('id', (int) $item->id)
                ->update([
                    'stock_on_hand_snapshot' => $onHand,
                    'stock_reserved_snapshot' => $reserved,
                    'stock_checked_at' => $checkedAt,
                    'updated_at' => $checkedAt,
                ]);

            $snapshotHistory[] = [
                'product_id' => (int) $item->product_id,
                'previous_on_hand' => (string) $item->stock_on_hand_snapshot,
                'previous_reserved' => (string) $item->stock_reserved_snapshot,
                'on_hand' => $onHand,
                'reserved' => $reserved,
            ];
        }

        $this->event(
            $tenant,
            $workspace,
            (int) $request->id,
            $actor,
            'stock_snapshot_refreshed',
            (string) $request->status,
            (string) $request->status,
            [
                'warehouse_id' => (int) $request->warehouse_id,
                'checked_at' => $checkedAt->toISOString(),
                'items' => $snapshotHistory,
            ],
        );
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{list<array<string, mixed>>, string}
     */
    private function normalizeLines(
        Tenant $tenant,
        Workspace $workspace,
        int $warehouseId,
        array $lines,
    ): array {
        if ($lines === [] || count($lines) > 100) {
            throw ValidationException::withMessages(['items' => 'درخواست باید حداقل یک و حداکثر صد قلم داشته باشد.']);
        }

        $productIds = [];
        $normalized = [];
        $total = '0.0000';

        foreach ($lines as $line) {
            if (! is_array($line)) {
                throw ValidationException::withMessages(['items' => 'ساختار اقلام درخواست معتبر نیست.']);
            }
            $productId = filter_var($line['product_id'] ?? null, FILTER_VALIDATE_INT);
            $unitId = filter_var($line['unit_id'] ?? null, FILTER_VALIDATE_INT);
            if ($productId === false || $productId < 1 || $unitId === false || $unitId < 1
                || in_array($productId, $productIds, true)) {
                throw ValidationException::withMessages(['items' => 'کالا یا واحد تکراری و نامعتبر است.']);
            }
            $productIds[] = $productId;
            $product = DB::table('operations_products')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $productId)
                ->where('status', 'active')
                ->where('track_inventory', true)
                ->first();
            if (! $product) {
                throw ValidationException::withMessages(['items' => 'کالای فعال و موجودی‌پذیر متعلق به همین فضا انتخاب کنید.']);
            }

            try {
                $quantity = Decimal::add((string) ($line['quantity'] ?? '0'), '0');
                $unitPrice = Decimal::add((string) ($line['estimated_unit_price'] ?? '0'), '0');
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages(['items' => 'تعداد یا برآورد قیمت خارج از محدوده دقت مجاز است.']);
            }
            if (Decimal::compare($quantity, '0') <= 0 || Decimal::compare($unitPrice, '0') < 0) {
                throw ValidationException::withMessages(['items' => 'تعداد باید مثبت و برآورد قیمت نمی‌تواند منفی باشد.']);
            }

            $this->unitConversions->toStockUnit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $product,
                $quantity,
                $unitId,
                'purchase',
            );
            $stock = DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('warehouse_id', $warehouseId)
                ->where('product_id', $productId)
                ->first(['quantity', 'reserved_quantity']);

            $total = Decimal::add($total, Decimal::multiply($quantity, $unitPrice));
            $normalized[] = [
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => $quantity,
                'estimated_unit_price' => $unitPrice,
                'stock_on_hand_snapshot' => (string) ($stock->quantity ?? '0.0000'),
                'stock_reserved_snapshot' => (string) ($stock->reserved_quantity ?? '0.0000'),
                'stock_checked_at' => now(),
                'notes' => trim((string) ($line['notes'] ?? '')) ?: null,
            ];
        }

        return [$normalized, $total];
    }

    /**
     * Record a planned supplier delivery against an issued purchase order.
     * This is a forecast only: it never changes stock, receipts or the ledger.
     *
     * @param  array<string, mixed>  $data
     */
    public function createDeliverySchedule(
        Workspace $workspace,
        int $purchaseOrderId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspace, $purchaseOrderId, $actor, $data): int {
            [$tenant, $workspace, $role] = $this->context($workspace, $actor, 'procurement.manage');
            $order = DB::table('operations_purchase_orders')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $purchaseOrderId)
                ->lockForUpdate()
                ->first(['id', 'party_id', 'warehouse_id', 'status']);

            if (! $order) {
                abort(404);
            }
            if (! in_array((string) $order->status, ['draft', 'ordered', 'partially_received'], true)) {
                throw ValidationException::withMessages([
                    'purchase_order' => 'برای سفارش دریافت‌شده یا بسته‌شده امکان برنامه‌ریزی تحویل جدید وجود ندارد.',
                ]);
            }
            if ($order->party_id === null) {
                throw ValidationException::withMessages([
                    'purchase_order' => 'برای برنامه‌ریزی تحویل باید سفارش به تأمین‌کننده متصل باشد.',
                ]);
            }

            $warehouse = DB::table('operations_warehouses')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) $order->warehouse_id)
                ->where('status', 'active')
                ->first(['id', 'branch_id']);
            if (! $warehouse) {
                throw ValidationException::withMessages([
                    'purchase_order' => 'انبار سفارش فعال نیست؛ برنامه‌ریزی تحویل متوقف شد.',
                ]);
            }
            $branchId = $warehouse->branch_id === null ? null : (int) $warehouse->branch_id;
            $this->assertBranchAccess($tenant, $workspace, $actor, $role, $branchId, true);

            $expectedDate = trim((string) ($data['expected_delivery_at'] ?? ''));
            if ($expectedDate === '' || $expectedDate < now()->toDateString()) {
                throw ValidationException::withMessages([
                    'expected_delivery_at' => 'تاریخ برنامه‌ریزی تحویل باید امروز یا در آینده باشد.',
                ]);
            }

            $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'شناسه یکتای برنامه تحویل معتبر نیست.',
                ]);
            }

            $supplierReference = trim((string) ($data['supplier_reference'] ?? ''));
            $supplierReference = $supplierReference === '' ? null : mb_substr($supplierReference, 0, 120);
            $notes = trim((string) ($data['notes'] ?? ''));
            $notes = $notes === '' ? null : mb_substr($notes, 0, 500);
            $payloadHash = hash('sha256', json_encode([
                'purchase_order_id' => $purchaseOrderId,
                'expected_delivery_at' => $expectedDate,
                'supplier_reference' => $supplierReference,
                'notes' => $notes,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('procurement_purchase_order_delivery_schedules')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first(['id', 'purchase_order_id', 'payload_hash']);

            if ($existing) {
                if ((int) $existing->purchase_order_id === $purchaseOrderId
                    && hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    return (int) $existing->id;
                }
                throw ValidationException::withMessages([
                    'idempotency_key' => 'این شناسه یکتا قبلاً برای برنامه تحویل دیگری استفاده شده است.',
                ]);
            }

            $scheduleId = DB::table('procurement_purchase_order_delivery_schedules')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'purchase_order_id' => $purchaseOrderId,
                'expected_delivery_at' => $expectedDate,
                'supplier_reference' => $supplierReference,
                'notes' => $notes,
                'status' => 'scheduled',
                'status_note' => null,
                'revision' => 1,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('procurement_purchase_order_delivery_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'schedule_id' => $scheduleId,
                'revision' => 1,
                'event_type' => 'created',
                'from_status' => null,
                'to_status' => 'scheduled',
                'payload' => json_encode([
                    'purchase_order_id' => $purchaseOrderId,
                    'expected_delivery_at' => $expectedDate,
                    'supplier_reference' => $supplierReference,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'idempotency_key' => hash('sha256', 'procurement-delivery-created:'.$tenant->getKey().':'.$workspace->getKey().':'.$scheduleId),
                'actor_id' => $actor->getKey(),
                'created_at' => now(),
            ]);

            return $scheduleId;
        });
    }

    /**
     * Change the non-financial delivery forecast state using optimistic concurrency.
     *
     * @param  array<string, mixed>  $data
     */
    public function transitionDeliverySchedule(
        Workspace $workspace,
        int $scheduleId,
        User $actor,
        array $data,
    ): void {
        DB::transaction(function () use ($workspace, $scheduleId, $actor, $data): void {
            [$tenant, $workspace, $role] = $this->context($workspace, $actor, 'procurement.manage');
            $schedule = DB::table('procurement_purchase_order_delivery_schedules as schedules')
                ->join('operations_purchase_orders as orders', function ($join): void {
                    $join->on('orders.tenant_id', '=', 'schedules.tenant_id')
                        ->on('orders.workspace_id', '=', 'schedules.workspace_id')
                        ->on('orders.id', '=', 'schedules.purchase_order_id');
                })
                ->join('operations_warehouses as warehouses', function ($join): void {
                    $join->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                        ->on('warehouses.workspace_id', '=', 'orders.workspace_id')
                        ->on('warehouses.id', '=', 'orders.warehouse_id');
                })
                ->where('schedules.tenant_id', $tenant->getKey())
                ->where('schedules.workspace_id', $workspace->getKey())
                ->where('schedules.id', $scheduleId)
                ->lockForUpdate()
                ->first([
                    'schedules.id',
                    'schedules.purchase_order_id',
                    'schedules.status',
                    'schedules.revision',
                    'warehouses.branch_id',
                ]);

            if (! $schedule) {
                abort(404);
            }
            $branchId = $schedule->branch_id === null ? null : (int) $schedule->branch_id;
            $this->assertBranchAccess($tenant, $workspace, $actor, $role, $branchId, true);

            $expectedRevision = filter_var($data['revision'] ?? null, FILTER_VALIDATE_INT);
            if ($expectedRevision === false || $expectedRevision !== (int) $schedule->revision) {
                throw ValidationException::withMessages([
                    'revision' => 'وضعیت برنامه تحویل هم‌زمان تغییر کرده است؛ اطلاعات را تازه‌سازی کنید.',
                ]);
            }

            $toStatus = (string) ($data['status'] ?? '');
            $allowed = [
                'scheduled' => ['confirmed', 'delayed', 'cancelled'],
                'confirmed' => ['delayed', 'cancelled'],
                'delayed' => ['confirmed', 'cancelled'],
                'cancelled' => [],
            ];
            if (! in_array($toStatus, $allowed[(string) $schedule->status] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status' => 'تغییر وضعیت برنامه تحویل در این مرحله مجاز نیست.',
                ]);
            }

            $reason = trim((string) ($data['reason'] ?? ''));
            if (in_array($toStatus, ['delayed', 'cancelled'], true) && mb_strlen($reason) < 3) {
                throw ValidationException::withMessages([
                    'reason' => 'برای تأخیر یا لغو برنامه تحویل، توضیح حداقل سه حرفی لازم است.',
                ]);
            }
            $reason = $reason === '' ? null : mb_substr($reason, 0, 500);
            $revision = (int) $schedule->revision + 1;

            DB::table('procurement_purchase_order_delivery_schedules')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $scheduleId)
                ->update([
                    'status' => $toStatus,
                    'status_note' => $reason,
                    'revision' => $revision,
                    'updated_by' => $actor->getKey(),
                    'updated_at' => now(),
                ]);

            DB::table('procurement_purchase_order_delivery_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'schedule_id' => $scheduleId,
                'revision' => $revision,
                'event_type' => 'status_changed',
                'from_status' => (string) $schedule->status,
                'to_status' => $toStatus,
                'payload' => json_encode([
                    'purchase_order_id' => (int) $schedule->purchase_order_id,
                    'reason' => $reason,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'idempotency_key' => hash('sha256', implode('|', [
                    'procurement-delivery-status',
                    $tenant->getKey(),
                    $workspace->getKey(),
                    $scheduleId,
                    $revision,
                    $toStatus,
                ])),
                'actor_id' => $actor->getKey(),
                'created_at' => now(),
            ]);
        });
    }

    private function context(
        Workspace $workspace,
        User $actor,
        string $permission,
        bool $write = true,
    ): array {
        $tenant = $this->currentTenant->require();
        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey());
        if ($write) {
            $workspaceQuery->lockForUpdate();
        }
        $lockedWorkspace = $workspaceQuery->firstOrFail();
        $actorQuery = DB::table('users')->where('id', $actor->getKey());

        if (DB::transactionLevel() > 0) {
            $actorQuery->lockForUpdate();
        }

        $actorRecord = $actorQuery->first(['disabled_at']);

        if (! $actorRecord || $actorRecord->disabled_at !== null) {
            throw new AuthorizationException('An active account is required to access Procurement.');
        }

        abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);
        $this->profileAccess->assertSupportsAnyModule($lockedWorkspace, ['operations', 'inventory']);

        $tenantMember = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();
        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);
        if (! $tenantMember || ! $membership) {
            throw new AuthorizationException('عضویت فعال در Tenant و فضای کاری لازم است.');
        }
        $role = (string) $membership->role;
        if (! $this->permissions->allows($role, $permission, (int) $lockedWorkspace->getKey())) {
            throw new AuthorizationException('مجوز لازم برای عملیات تدارکات را ندارید.');
        }

        if ($write) {
            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->first(['status']);
            if (! $organization || $organization->status !== 'active') {
                throw new AuthorizationException('ثبت عملیات جدید در سازمان غیرفعال مجاز نیست.');
            }
            $this->entitlements->assertCanWriteBusinessWorkspace(
                $tenant,
                $lockedWorkspace,
                DB::transactionLevel() > 0,
            );
        }

        return [$tenant, $lockedWorkspace, $role];
    }

    private function membershipRole(Tenant $tenant, Workspace $workspace, User $actor): string
    {
        return (string) DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');
    }

    /** @return list<int>|null */
    private function branchScope(
        Tenant $tenant,
        Workspace $workspace,
        User $actor,
        string $role,
        bool $write = true,
    ): ?array {
        if (in_array($role, ['owner', 'admin'], true)) {
            return null;
        }

        $memberships = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->get(['branch_id', 'role']);

        // Workspace managers without branch assignments retain workspace-wide access.
        // Once assigned to one or more branches, their scope is restricted like other members.
        if ($role === 'manager' && $memberships->isEmpty()) {
            return null;
        }

        $allowedBranchRoles = [
            'branch_manager',
            'supervisor',
            'employee',
            'operator',
            'organization_manager',
        ];
        if (! $write) {
            $allowedBranchRoles[] = 'viewer';
        }

        $memberships = $memberships->whereIn('role', $allowedBranchRoles);

        $branchIds = $memberships->pluck('branch_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $organizationIds = $memberships
            ->where('role', 'organization_manager')
            ->pluck('branch_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($organizationIds !== []) {
            $managedOrganizations = DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('id', $organizationIds)
                ->whereNotNull('organization_id')
                ->pluck('organization_id')
                ->unique()
                ->values()
                ->all();

            if ($managedOrganizations !== []) {
                $branchIds = $branchIds->merge(
                    DB::table('branches')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->whereIn('organization_id', $managedOrganizations)
                        ->pluck('id')
                        ->map(static fn ($id): int => (int) $id),
                );
            }
        }

        return $branchIds->unique()->values()->all();
    }

    private function assertBranchAccess(
        Tenant $tenant,
        Workspace $workspace,
        User $actor,
        string $role,
        ?int $branchId,
        bool $write,
    ): void {
        $scope = $this->branchScope($tenant, $workspace, $actor, $role, $write);

        if ($branchId === null) {
            if ($scope === null) {
                return;
            }

            throw new AuthorizationException('دسترسی به انبار عمومی فضای کاری فقط برای مدیران مجاز است.');
        }

        $branchExists = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $branchId)
            ->where('status', 'active')
            ->exists();

        if (! $branchExists) {
            throw ValidationException::withMessages(['warehouse_id' => 'شعبه انبار انتخاب‌شده فعال یا متعلق به همین فضا نیست.']);
        }

        if ($scope !== null && ! in_array($branchId, $scope, true)) {
            throw new AuthorizationException('به انبار یا شعبهٔ درخواست دسترسی ندارید.');
        }
    }

    private function assertCostCenterReference(
        Tenant $tenant,
        Workspace $workspace,
        ?int $costCenterId,
        ?int $branchId,
    ): void {
        if ($costCenterId === null) {
            return;
        }

        $center = DB::table('cost_centers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $costCenterId)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first(['id', 'branch_id']);

        $centerBranchId = $center?->branch_id === null ? null : (int) $center->branch_id;
        if (! $center || ($centerBranchId !== null && $centerBranchId !== $branchId)) {
            throw ValidationException::withMessages([
                'cost_center_id' => 'مرکز هزینه باید فعال و متعلق به همین فضای کاری و همین شعبه یا کل فضای کاری باشد.',
            ]);
        }
    }

    private function assertBudgetReference(
        Tenant $tenant,
        Workspace $workspace,
        User $actor,
        int $budgetId,
        ?int $branchId,
        string $currency,
    ): object {
        $budget = DB::table('financial_budgets')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $budgetId)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first();
        $role = $this->membershipRole($tenant, $workspace, $actor);
        $workspaceWideRole = $this->branchScope($tenant, $workspace, $actor, $role) === null;
        $branchMatches = $budget !== null
            && $budget->branch_id !== null
            && (int) $budget->branch_id === $branchId;
        $workspaceBudgetAllowed = $budget !== null
            && $budget->branch_id === null
            && $workspaceWideRole;

        if (! $budget
            || strtoupper((string) $budget->currency) !== $currency
            || (! $workspaceBudgetAllowed && ! $branchMatches)) {
            throw ValidationException::withMessages(['budget_id' => 'بودجه فعال، هم‌ارز و در محدوده دسترسی شعبه انتخاب کنید.']);
        }

        return $budget;
    }

    private function holdBudgetCommitment(
        Tenant $tenant,
        Workspace $workspace,
        object $request,
        User $actor,
        string $amount,
        bool $updateExisting = false,
    ): void {
        $budgetId = (int) ($request->budget_id ?? 0);
        if ($budgetId < 1) {
            throw ValidationException::withMessages(['budget_id' => 'برای نگهداری تعهد بودجه، انتخاب بودجه الزامی است.']);
        }

        $budget = $this->assertBudgetReference(
            $tenant,
            $workspace,
            $actor,
            $budgetId,
            $request->branch_id ? (int) $request->branch_id : null,
            strtoupper((string) $request->currency),
        );
        if ((string) $request->required_by < (string) $budget->starts_on
            || (string) $request->required_by > (string) $budget->ends_on) {
            throw ValidationException::withMessages(['budget_id' => 'تاریخ موردنیاز خارج از دوره بودجه انتخاب‌شده است.']);
        }

        $timezone = (string) (DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone') ?: config('app.timezone', 'UTC'));
        $startsAtUtc = CarbonImmutable::parse((string) $budget->starts_on, $timezone)
            ->startOfDay()->utc()->toDateTimeString();
        $endsAtUtc = CarbonImmutable::parse((string) $budget->ends_on, $timezone)
            ->addDay()->startOfDay()->utc()->toDateTimeString();

        $actual = DB::table('ledger_lines as lines')
            ->join('ledger_entries as entries', function ($join): void {
                $join->on('entries.tenant_id', '=', 'lines.tenant_id')
                    ->on('entries.workspace_id', '=', 'lines.workspace_id')
                    ->on('entries.id', '=', 'lines.ledger_entry_id');
            })
            ->join('financial_categories as categories', function ($join): void {
                $join->on('categories.tenant_id', '=', 'lines.tenant_id')
                    ->on('categories.workspace_id', '=', 'lines.workspace_id')
                    ->on('categories.id', '=', 'lines.category_id');
            })
            ->leftJoin('ledger_entries as original', function ($join): void {
                $join->on('original.tenant_id', '=', 'entries.tenant_id')
                    ->on('original.workspace_id', '=', 'entries.workspace_id')
                    ->on('original.id', '=', 'entries.reversal_of_id');
            })
            ->where('lines.tenant_id', $tenant->getKey())
            ->where('lines.workspace_id', $workspace->getKey())
            ->where('lines.category_id', $budget->category_id)
            ->where('entries.currency', $budget->currency)
            ->where('entries.occurred_at', '>=', $startsAtUtc)
            ->where('entries.occurred_at', '<', $endsAtUtc)
            ->where('categories.type', 'expense')
            ->whereIn('entries.type', ['expense', 'reversal'])
            ->when($budget->branch_id !== null, fn ($query) => $query->where('entries.branch_id', $budget->branch_id))
            ->selectRaw("
                COALESCE(SUM(
                    CASE
                        WHEN entries.type = 'expense' AND lines.side = 'debit' THEN lines.amount
                        WHEN entries.type = 'reversal'
                            AND original.type = 'expense'
                            AND lines.side = 'credit' THEN -lines.amount
                        ELSE 0
                    END
                ), 0) AS actual_amount
            ")
            ->value('actual_amount') ?? '0.0000';

        $commitments = DB::table('procurement_budget_commitments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('budget_id', $budgetId)
            ->whereIn('status', ['held', 'ordered', 'reconciled'])
            ->when($updateExisting, fn ($query) => $query->where('procurement_request_id', '<>', $request->id))
            ->selectRaw("
                COALESCE(SUM(
                    CASE
                        WHEN status = 'reconciled' AND reconciled_at IS NOT NULL THEN reconciled_amount
                        ELSE amount
                    END
                ), 0) AS committed_amount
            ")
            ->value('committed_amount') ?? '0.0000';

        $available = Decimal::subtract(
            Decimal::subtract((string) $budget->target_amount, (string) $actual),
            Decimal::add((string) $commitments, '0'),
        );
        if (Decimal::compare($amount, $available) > 0) {
            throw ValidationException::withMessages(['budget_id' => 'مبلغ درخواست از مانده قابل‌تعهد بودجه بیشتر است.']);
        }

        $existing = DB::table('procurement_budget_commitments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('procurement_request_id', $request->id)
            ->lockForUpdate()
            ->first();
        if ($existing) {
            if ($existing->status === 'held' && $updateExisting) {
                DB::table('procurement_budget_commitments')
                    ->where('id', $existing->id)
                    ->update([
                        'amount' => $amount,
                        'updated_at' => now(),
                    ]);

                $this->event($tenant, $workspace, (int) $request->id, $actor, 'budget_commitment_adjusted', (string) $request->status, (string) $request->status, [
                    'previous_amount' => (string) $existing->amount,
                    'amount' => $amount,
                    'budget_id' => $budgetId,
                ]);

                return;
            }

            if ($existing->status === 'released' && ! $updateExisting) {
                DB::table('procurement_budget_commitments')
                    ->where('id', $existing->id)
                    ->update([
                        'budget_id' => $budgetId,
                        'amount' => $amount,
                        'currency' => $request->currency,
                        'status' => 'held',
                        'created_by' => $actor->getKey(),
                        'released_by' => null,
                        'release_reason' => null,
                        'released_at' => null,
                        'purchase_order_id' => null,
                        'updated_at' => now(),
                    ]);

                $this->event($tenant, $workspace, (int) $request->id, $actor, 'budget_commitment_reheld', (string) $request->status, (string) $request->status, [
                    'previous_amount' => (string) $existing->amount,
                    'amount' => $amount,
                    'budget_id' => $budgetId,
                ]);

                return;
            }

            throw ValidationException::withMessages(['budget_id' => 'تعهد بودجه این درخواست در وضعیت فعلی قابل نگهداری یا تغییر نیست.']);
        }

        DB::table('procurement_budget_commitments')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'procurement_request_id' => $request->id,
            'budget_id' => $budgetId,
            'amount' => $amount,
            'currency' => $request->currency,
            'status' => 'held',
            'created_by' => $actor->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->event($tenant, $workspace, (int) $request->id, $actor, 'budget_commitment_held', (string) $request->status, (string) $request->status, [
            'amount' => $amount,
            'budget_id' => $budgetId,
            'currency' => (string) $request->currency,
        ]);
    }

    private function releaseCommitment(
        Tenant $tenant,
        Workspace $workspace,
        int $requestId,
        User $actor,
        string $reason,
    ): void {
        $released = DB::table('procurement_budget_commitments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('procurement_request_id', $requestId)
            ->where('status', 'held')
            ->update([
                'status' => 'released',
                'released_by' => $actor->getKey(),
                'release_reason' => mb_substr($reason, 0, 500),
                'released_at' => now(),
                'updated_at' => now(),
            ]);

        if ($released > 0) {
            $request = DB::table('procurement_requests')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $requestId)
                ->first(['status']);

            $this->event($tenant, $workspace, $requestId, $actor, 'budget_commitment_released', $request?->status, $request?->status, [
                'reason' => mb_substr($reason, 0, 500),
            ]);
        }
    }

    private function lockRequest(
        Tenant $tenant,
        Workspace $workspace,
        int $requestId,
        User $actor,
    ): object {
        $request = DB::table('procurement_requests')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $requestId)
            ->lockForUpdate()
            ->first();

        abort_if($request === null, 404);

        $role = $this->membershipRole($tenant, $workspace, $actor);

        $this->assertBranchAccess(
            $tenant,
            $workspace,
            $actor,
            $role,
            $request->branch_id ? (int) $request->branch_id : null,
            true,
        );

        return $request;
    }

    private function setStatus(
        Tenant $tenant,
        Workspace $workspace,
        object $request,
        User $actor,
        string $status,
        string $eventType,
        array $payload = [],
        array $extra = [],
    ): void {
        DB::table('procurement_requests')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $request->id)
            ->update([
                'status' => $status,
                'revision' => (int) $request->revision + 1,
                ...$extra,
                'updated_at' => now(),
            ]);
        $this->event($tenant, $workspace, (int) $request->id, $actor, $eventType, (string) $request->status, $status, $payload);
    }

    private function event(
        Tenant $tenant,
        Workspace $workspace,
        int $requestId,
        User $actor,
        string $eventType,
        ?string $fromStatus,
        ?string $toStatus,
        array $payload,
    ): void {
        DB::table('procurement_events')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'procurement_request_id' => $requestId,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'idempotency_key' => hash('sha256', implode('|', [
                $tenant->getKey(),
                $workspace->getKey(),
                $requestId,
                $eventType,
                bin2hex(random_bytes(8)),
            ])),
            'actor_id' => $actor->getKey(),
            'created_at' => now(),
        ]);
    }
}

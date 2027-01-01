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
                'requests.selected_quote_id',
                'requests.purchase_order_id',
            ]);

        $requestIds = $requests->pluck('id')->all();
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
            'warehouses' => $warehouses,
            'products' => $products,
            'suppliers' => $suppliers,
            'budgets' => $budgets,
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
            if ($request->status !== 'awaiting_approval') {
                throw ValidationException::withMessages(['request' => 'این درخواست در انتظار تأیید نیست.']);
            }
            if ((int) $request->requested_by === (int) $actor->getKey()) {
                throw new AuthorizationException('درخواست‌دهنده مجاز به تأیید درخواست خودش نیست.');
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
            if (trim($reason) === '') {
                throw ValidationException::withMessages(['reason' => 'ثبت دلیل تصمیم الزامی است.']);
            }

            $stepStatus = match ($decision) {
                'approve' => 'approved',
                'reject' => 'rejected',
                default => 'returned',
            };
            DB::table('procurement_approval_steps')
                ->where('id', $step->id)
                ->update([
                    'status' => $stepStatus,
                    'decided_by' => $actor->getKey(),
                    'reason' => trim($reason),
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
            if (! in_array($request->status, ['sourcing', 'approved'], true)) {
                throw ValidationException::withMessages(['request' => 'این درخواست در مرحله انتخاب تأمین‌کننده نیست.']);
            }
            if (trim($reason) === '') {
                throw ValidationException::withMessages(['reason' => 'علت انتخاب تأمین‌کننده الزامی است.']);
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

            $this->assertQuoteStillMatchesRequest($tenant, $workspace, $request, $quote);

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
                    'award_reason' => trim($reason),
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
                ->lockForUpdate()
                ->first();
            if (! $quote) {
                throw ValidationException::withMessages(['quote' => 'پیشنهاد منتخب منقضی شده یا معتبر نیست.']);
            }

            $lines = collect($this->assertQuoteStillMatchesRequest($tenant, $workspace, $request, $quote));

            $orderId = $this->operations->createPurchase((int) $workspace->getKey(), $actor, [
                'party_id' => (int) $quote->supplier_party_id,
                'warehouse_id' => (int) $request->warehouse_id,
                'currency' => (string) $request->currency,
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
     * @param list<array<string, mixed>> $lines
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
        abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);
        $this->profileAccess->assertSupportsAnyModule($lockedWorkspace, ['operations', 'inventory']);

        $tenantMember = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists()
            && DB::table('tenant_user')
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

        $actualRows = DB::table('ledger_lines as lines')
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
            ->where('lines.tenant_id', $tenant->getKey())
            ->where('lines.workspace_id', $workspace->getKey())
            ->where('lines.category_id', $budget->category_id)
            ->where('entries.currency', $budget->currency)
            ->where('entries.occurred_at', '>=', $startsAtUtc)
            ->where('entries.occurred_at', '<', $endsAtUtc)
            ->where('categories.type', 'expense')
            ->when($budget->branch_id !== null, fn ($query) => $query->where('entries.branch_id', $budget->branch_id))
            ->select([
                'lines.id as line_id',
                'entries.type as entry_type',
                'lines.side',
                'lines.amount',
            ])
            ->orderBy('lines.id');

        $actual = '0.0000';
        foreach ($actualRows->cursor() as $actualRow) {
            // Financial transactions are posted as balanced journal entries;
            // the expense category on the line is the reliable classifier.
            // Reversal journals retain that category and reverse the debit as
            // a credit, regardless of the original journal's generic type.
            if ($actualRow->entry_type === 'reversal' && $actualRow->side === 'credit') {
                $actual = Decimal::subtractSigned($actual, (string) $actualRow->amount);
            } elseif ($actualRow->entry_type !== 'reversal' && $actualRow->side === 'debit') {
                $actual = Decimal::add($actual, (string) $actualRow->amount);
            }
        }

        $commitmentRows = DB::table('procurement_budget_commitments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('budget_id', $budgetId)
            ->whereIn('status', ['held', 'ordered', 'reconciled'])
            ->when($updateExisting, fn ($query) => $query->where('procurement_request_id', '<>', $request->id))
            ->orderBy('id')
            // Force an InnoDB current read after locking the budget row above;
            // a consistent read could retain a snapshot from before that lock wait.
            ->lockForUpdate()
            ->get(['status', 'reconciled_at', 'reconciled_amount', 'amount']);

        $commitments = '0.0000';
        foreach ($commitmentRows as $commitmentRow) {
            $committedAmount = $commitmentRow->status === 'reconciled' && $commitmentRow->reconciled_at !== null
                ? (string) $commitmentRow->reconciled_amount
                : (string) $commitmentRow->amount;
            $commitments = Decimal::add($commitments, $committedAmount);
        }

        $available = Decimal::subtractSigned(
            Decimal::subtractSigned((string) $budget->target_amount, (string) $actual),
            $commitments,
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

    /**
     * Revalidate the supplier and the complete commercial snapshot immediately
     * before award and again before purchase-order conversion. A quote is not
     * trusted merely because it was valid when it was first submitted.
     *
     * @return list<object>
     */
    private function assertQuoteStillMatchesRequest(
        Tenant $tenant,
        Workspace $workspace,
        object $request,
        object $quote,
    ): array {
        if ((string) $quote->valid_until < now()->toDateString()) {
            throw ValidationException::withMessages([
                'quote' => 'اعتبار پیشنهاد تأمین‌کننده پایان یافته است.',
            ]);
        }

        if (strtoupper((string) $quote->currency) !== strtoupper((string) $request->currency)) {
            throw ValidationException::withMessages([
                'currency' => 'ارز پیشنهاد منتخب با ارز درخواست مصوب یکسان نیست.',
            ]);
        }

        $supplier = DB::table('operations_parties')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', (int) $quote->supplier_party_id)
            ->where('status', 'active')
            ->whereIn('type', ['supplier', 'both'])
            ->lockForUpdate()
            ->first(['id']);

        if (! $supplier) {
            throw ValidationException::withMessages([
                'supplier_party_id' => 'تأمین‌کننده پیشنهاد دیگر فعال یا مجاز به تأمین نیست.',
            ]);
        }

        $requestItems = DB::table('procurement_request_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('procurement_request_id', (int) $request->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['product_id', 'unit_id', 'quantity'])
            ->keyBy('product_id');

        $quoteItems = DB::table('procurement_supplier_quote_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('quote_id', (int) $quote->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($requestItems->isEmpty() || $quoteItems->count() !== $requestItems->count()) {
            throw ValidationException::withMessages([
                'items' => 'پیشنهاد منتخب دیگر تمام اقلام درخواست مصوب را پوشش نمی‌دهد.',
            ]);
        }

        $productIds = $requestItems->keys()
            ->map(static fn (mixed $id): int => (int) $id)
            ->sort()
            ->values()
            ->all();
        $products = DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('id', $productIds)
            ->where('status', 'active')
            ->where('track_inventory', true)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($products->count() !== count($productIds)) {
            throw ValidationException::withMessages([
                'items' => 'یکی از کالاهای درخواست غیرفعال یا از چرخه موجودی خارج شده است.',
            ]);
        }

        $seen = [];
        $calculatedTotal = '0.0000';
        foreach ($quoteItems as $line) {
            $productId = (int) $line->product_id;
            $requested = $requestItems->get($productId);
            if (! $requested || in_array($productId, $seen, true)) {
                throw ValidationException::withMessages([
                    'items' => 'پیشنهاد شامل قلم اضافی یا تکراری است.',
                ]);
            }
            $seen[] = $productId;

            $quantity = Decimal::add((string) $line->quantity, '0');
            $unitPrice = Decimal::add((string) $line->unit_price, '0');
            $lineTotal = Decimal::multiply($quantity, $unitPrice);

            if ((int) $line->unit_id !== (int) $requested->unit_id
                || Decimal::compare($quantity, (string) $requested->quantity) !== 0
                || Decimal::compare($unitPrice, '0') < 0
                || Decimal::compare($lineTotal, (string) $line->line_total) !== 0) {
                throw ValidationException::withMessages([
                    'items' => 'تعداد، واحد یا مبلغ یکی از اقلام پیشنهاد با درخواست مصوب مطابقت ندارد.',
                ]);
            }

            $this->unitConversions->toStockUnit(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                $products->get($productId),
                (string) $quantity,
                (int) $line->unit_id,
                'purchase',
            );

            $calculatedTotal = Decimal::add($calculatedTotal, $lineTotal);
        }

        if (Decimal::compare($calculatedTotal, (string) $quote->total_amount) !== 0) {
            throw ValidationException::withMessages([
                'quote' => 'جمع پیشنهاد منتخب با مجموع اقلام آن یکسان نیست.',
            ]);
        }

        return $quoteItems->all();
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

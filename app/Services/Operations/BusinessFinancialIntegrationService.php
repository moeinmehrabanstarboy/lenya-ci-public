<?php

namespace App\Services\Operations;

use App\Models\AuditEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BusinessFinancialIntegrationService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
        private readonly RecordFinancialTransaction $financialTransactions,
    ) {}

    /**
     * Resolve the active business workspace and the user's financial scope.
     *
     * @return array{0: object, 1: Workspace, 2: string, 3: array<int>|null}
     */
    private function context(int $workspaceId, User $actor, bool $write = false): array
    {
        $tenant = $this->currentTenant->require();
        $tenantMembershipExists = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $tenantMembershipExists) {
            throw new AuthorizationException('Active Tenant membership is required to access purchase payments.');
        }
        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId);

        if ($write) {
            $workspaceQuery->lockForUpdate();
        }

        $workspace = $workspaceQuery->firstOrFail();
        $actorQuery = DB::table('users')->where('id', $actor->getKey());

        if (DB::transactionLevel() > 0) {
            $actorQuery->lockForUpdate();
        }

        $actorRecord = $actorQuery->first(['disabled_at']);

        if (! $actorRecord || $actorRecord->disabled_at !== null) {
            throw new AuthorizationException('An active account is required to access purchase payments.');
        }

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->first(['id']);

        abort_unless($organization, 404);

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first();

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در فضای کاری لازم است.');
        }

        $hasBranchMembership = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        $organizationManager = DB::table('branch_memberships as membership')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'membership.branch_id')
                    ->on('branches.tenant_id', '=', 'membership.tenant_id')
                    ->on('branches.workspace_id', '=', 'membership.workspace_id');
            })
            ->where('membership.tenant_id', $tenant->getKey())
            ->where('membership.workspace_id', $workspace->getKey())
            ->where('membership.user_id', $actor->getKey())
            ->where('membership.role', 'organization_manager')
            ->where('membership.status', 'active')
            ->where('branches.organization_id', $organization->id)
            ->exists();

        $workspaceRole = (string) $membership->role;
        $canViewAllBranches = in_array($workspaceRole, ['owner', 'admin', 'manager'], true)
            || $organizationManager
            || (! $hasBranchMembership && $this->permissions->allows($workspaceRole, 'operations.view', (int) $workspace->getKey()));

        if ($write) {
            $this->permissions->assert($workspaceRole, 'operations.manage', (int) $workspace->getKey());
            $this->permissions->assert($workspaceRole, 'finance.manage', (int) $workspace->getKey());
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
        } elseif (! $canViewAllBranches && ! $hasBranchMembership) {
            throw new AuthorizationException('برای مشاهده عملیات، عضویت فعال در شعبه لازم است.');
        }

        $allowedBranchIds = $canViewAllBranches
            ? null
            : DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

        return [$tenant, $workspace, $workspaceRole, $allowedBranchIds];
    }

    public function purchasePaymentsPageData(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace, $role, $allowedBranchIds] = $this->context($workspaceId, $actor);
        $canViewFinance = $this->permissions->allows($role, 'finance.view', (int) $workspace->getKey());

        $ordersQuery = DB::table('operations_purchase_orders as orders')
            ->join('operations_warehouses as warehouses', function ($join): void {
                $join->on('warehouses.id', '=', 'orders.warehouse_id')
                    ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                    ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
            })
            ->leftJoin('operations_parties as parties', function ($join): void {
                $join->on('parties.id', '=', 'orders.party_id')
                    ->on('parties.tenant_id', '=', 'orders.tenant_id')
                    ->on('parties.workspace_id', '=', 'orders.workspace_id');
            })
            ->where('orders.tenant_id', $tenant->getKey())
            ->where('orders.workspace_id', $workspace->getKey())
            ->whereIn('orders.status', ['partially_received', 'received'])
            ->when($allowedBranchIds !== null, fn ($query) => $query->whereIn('warehouses.branch_id', $allowedBranchIds))
            ->orderByDesc('orders.id');

        $orders = $ordersQuery->limit(100)->get([
            'orders.id',
            'orders.number',
            'orders.status',
            'orders.total_amount',
            'orders.currency',
            'orders.created_at',
            'orders.warehouse_id',
            'warehouses.name as warehouse_name',
            'warehouses.branch_id',
            'parties.name as supplier_name',
        ]);

        $inventoryPurchaseIds = DB::table('operations_purchase_order_items as items')
            ->join('operations_products as products', function ($join): void {
                $join->on('products.id', '=', 'items.product_id')
                    ->on('products.tenant_id', '=', 'items.tenant_id')
                    ->on('products.workspace_id', '=', 'items.workspace_id');
            })
            ->where('items.tenant_id', $tenant->getKey())
            ->where('items.workspace_id', $workspace->getKey())
            ->whereIn('items.purchase_order_id', $orders->pluck('id'))
            ->where('products.track_inventory', true)
            ->distinct()
            ->pluck('items.purchase_order_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $payments = DB::table('operations_purchase_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('purchase_order_id', $orders->pluck('id'))
            ->orderByDesc('paid_at')
            ->get()
            ->groupBy('purchase_order_id');

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'canPay' => $this->permissions->allows($role, 'finance.manage', (int) $workspace->getKey())
                && $this->permissions->allows($role, 'operations.manage', (int) $workspace->getKey()),
            'orders' => $orders->map(function (object $order) use ($payments, $canViewFinance): array {
                $paid = '0.0000';
                foreach ($payments->get($order->id, collect()) as $payment) {
                    $paid = Decimal::add($paid, (string) $payment->amount);
                }

                return [
                    'id' => (int) $order->id,
                    'number' => $order->number,
                    'status' => $order->status,
                    'totalAmount' => (string) $order->total_amount,
                    'paidAmount' => $canViewFinance ? $paid : null,
                    'remainingAmount' => $canViewFinance
                        ? Decimal::subtract((string) $order->total_amount, $paid)
                        : null,
                    'currency' => $order->currency,
                    'supplierName' => $order->supplier_name,
                    'warehouseName' => $order->warehouse_name,
                    'branchId' => $order->branch_id === null ? null : (int) $order->branch_id,
                    'canRecordLedgerPayment' => ! in_array((int) $order->id, $inventoryPurchaseIds, true),
                    'paymentBlockReason' => in_array((int) $order->id, $inventoryPurchaseIds, true)
                        ? 'این خرید شامل کالای دارای موجودی است؛ ثبت پرداخت به‌عنوان هزینه، دارایی موجودی را نادرست می‌کند. ابتدا قرارداد بدهی تأمین‌کننده و بهای موجودی باید در هسته مالی تکمیل شود.'
                        : null,
                    'payments' => $canViewFinance
                        ? $payments->get($order->id, collect())->map(fn (object $payment): array => [
                            'id' => (int) $payment->id,
                            'amount' => (string) $payment->amount,
                            'currency' => $payment->currency,
                            'paidAt' => $payment->paid_at,
                            'note' => $payment->note,
                            'ledgerEntryId' => (int) $payment->ledger_entry_id,
                        ])->values()
                        : [],
                ];
            })->values(),
            'financialAccounts' => $canViewFinance
                ? DB::table('financial_accounts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('is_active', true)
                    ->when($allowedBranchIds !== null, fn ($query) => $query->where(function ($nested) use ($allowedBranchIds): void {
                        $nested->whereNull('branch_id')->orWhereIn('branch_id', $allowedBranchIds);
                    }))
                    ->orderBy('name')
                    ->get(['id', 'name', 'currency', 'branch_id'])
                    ->values()
                : collect(),
            'expenseCategories' => $canViewFinance
                ? DB::table('financial_categories')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('type', 'expense')
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->values()
                : collect(),
        ];
    }

    public function recordPurchasePayment(
        int $workspaceId,
        int $purchaseOrderId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspaceId, $purchaseOrderId, $actor, $data): int {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);

            $order = DB::table('operations_purchase_orders as orders')
                ->join('operations_warehouses as warehouses', function ($join): void {
                    $join->on('warehouses.id', '=', 'orders.warehouse_id')
                        ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                        ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
                })
                ->where('orders.tenant_id', $tenant->getKey())
                ->where('orders.workspace_id', $workspace->getKey())
                ->where('orders.id', $purchaseOrderId)
                ->lockForUpdate()
                ->first([
                    'orders.id',
                    'orders.number',
                    'orders.status',
                    'orders.total_amount',
                    'orders.currency',
                    'orders.warehouse_id',
                    'warehouses.branch_id',
                ]);

            abort_unless($order, 404);

            if (! in_array($order->status, ['partially_received', 'received'], true)) {
                throw ValidationException::withMessages([
                    'order' => 'پرداخت فقط برای خریدی که حداقل بخشی از آن دریافت شده مجاز است.',
                ]);
            }

            $idempotencyKey = trim((string) $data['idempotency_key']);
            if (preg_match('/^[A-Za-z0-9._:-]{16,64}$/', $idempotencyKey) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'شناسه یکتای پرداخت معتبر نیست.',
                ]);
            }

            $amount = trim((string) $data['amount']);
            $categoryId = (int) $data['category_id'];
            $accountId = (int) $data['financial_account_id'];
            $note = trim((string) ($data['note'] ?? ''));

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'purchase_order_id' => $purchaseOrderId,
                'amount' => $amount,
                'currency' => $order->currency,
                'financial_account_id' => $accountId,
                'category_id' => $categoryId,
                'note' => $note,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('operations_purchase_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals($existing->payload_hash, $payloadHash)
                    || (int) $existing->purchase_order_id !== $purchaseOrderId) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای پرداخت دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $amount)
                || ! preg_match('/[1-9]/', $amount)) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ پرداخت باید بزرگ‌تر از صفر و حداکثر چهار رقم اعشار باشد.',
                ]);
            }

            $containsInventory = DB::table('operations_purchase_order_items as items')
                ->join('operations_products as products', function ($join): void {
                    $join->on('products.id', '=', 'items.product_id')
                        ->on('products.tenant_id', '=', 'items.tenant_id')
                        ->on('products.workspace_id', '=', 'items.workspace_id');
                })
                ->where('items.tenant_id', $tenant->getKey())
                ->where('items.workspace_id', $workspace->getKey())
                ->where('items.purchase_order_id', $purchaseOrderId)
                ->where('products.track_inventory', true)
                ->exists();

            if ($containsInventory) {
                throw ValidationException::withMessages([
                    'order' => 'برای خرید کالای دارای موجودی، قرارداد بدهی تأمین‌کننده و ثبت بهای موجودی در هسته مالی لازم است. پرداخت به‌عنوان هزینه ثبت نشد.',
                ]);
            }

            $paidAmount = (string) DB::table('operations_purchase_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('purchase_order_id', $purchaseOrderId)
                ->sum('amount');
            $remaining = Decimal::subtract((string) $order->total_amount, $paidAmount);

            if (Decimal::compare($amount, $remaining) > 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ پرداخت از مانده سفارش بیشتر است.',
                ]);
            }

            $branchId = $order->branch_id === null ? null : (int) $order->branch_id;
            $entry = $this->financialTransactions->execute($workspace, $actor, [
                'type' => 'expense',
                'amount' => $amount,
                'currency' => $order->currency,
                'financial_account_id' => $accountId,
                'category_id' => $categoryId,
                'branch_id' => $branchId,
                'description' => 'پرداخت سفارش خرید '.$order->number.($note !== '' ? ' — '.$note : ''),
                'occurred_at' => now(),
                'idempotency_key' => hash('sha256', 'business.purchase-payment:'.$tenant->getKey().':'.$workspace->getKey().':'.$idempotencyKey),
            ]);

            $paymentId = (int) DB::table('operations_purchase_payments')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'purchase_order_id' => $purchaseOrderId,
                'financial_account_id' => $accountId,
                'category_id' => $categoryId,
                'ledger_entry_id' => $entry->getKey(),
                'amount' => $amount,
                'currency' => $order->currency,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'note' => $note !== '' ? $note : null,
                'created_by' => $actor->getKey(),
                'paid_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'actor_user_id' => $actor->getKey(),
                'event_key' => 'operations.purchase.payment_recorded',
                'subject_type' => 'operations_purchase_payment',
                'subject_id' => $paymentId,
                'metadata' => [
                    'purchase_order_id' => $purchaseOrderId,
                    'ledger_entry_id' => $entry->getKey(),
                    'amount' => $amount,
                    'currency' => $order->currency,
                ],
                'occurred_at' => now(),
            ]);

            return $paymentId;
        });
    }
}

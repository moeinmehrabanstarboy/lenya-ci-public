<?php

namespace App\Services\Tax;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CreateSalesTaxInvoiceSnapshot
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly WorkspacePermission $permissions,
        private readonly EntitlementService $entitlements,
        private readonly QueueTaxInvoiceSubmission $queue,
    ) {}

    public function execute(Workspace $workspace, User $actor, int $saleOrderId): int
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $saleOrderId, $tenant): int {
            $account = DB::table('users')
                ->where('id', $actor->getKey())
                ->lockForUpdate()
                ->first(['disabled_at']);

            abort_unless($account && $account->disabled_at === null, 403);

            $tenantMembership = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['user_id']);

            abort_unless($tenantMembership, 403);

            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedWorkspace->isBusiness() && ! $lockedWorkspace->isArchived(), 404);
            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true, 'tax_invoices.manage');
            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $lockedWorkspace);

            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['role']);

            abort_unless($membership, 403);
            $role = (string) $membership->role;
            $this->permissions->assert($role, 'tax_invoices.manage', (int) $lockedWorkspace->getKey());

            $order = DB::table('operations_sales_orders as orders')
                ->join('operations_warehouses as warehouses', function ($join): void {
                    $join->on('warehouses.id', '=', 'orders.warehouse_id')
                        ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                        ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
                })
                ->leftJoin('operations_parties as customers', function ($join): void {
                    $join->on('customers.id', '=', 'orders.party_id')
                        ->on('customers.tenant_id', '=', 'orders.tenant_id')
                        ->on('customers.workspace_id', '=', 'orders.workspace_id');
                })
                ->where('orders.tenant_id', $tenant->getKey())
                ->where('orders.workspace_id', $lockedWorkspace->getKey())
                ->where('orders.id', $saleOrderId)
                ->lockForUpdate()
                ->first([
                    'orders.id',
                    'orders.party_id',
                    'orders.warehouse_id',
                    'orders.number',
                    'orders.status',
                    'orders.total_amount',
                    'orders.currency',
                    'orders.ledger_entry_id',
                    'orders.posted_at',
                    'warehouses.branch_id',
                    'customers.name as customer_name',
                    'customers.type as customer_type',
                ]);

            abort_unless($order, 404);

            if ($order->status !== 'posted' || $order->posted_at === null || $order->ledger_entry_id === null) {
                throw ValidationException::withMessages([
                    'sale_order' => 'فقط فروش نهایی‌شده دارای سند دفترکل قابلیت ایجاد Snapshot صورتحساب دارد.',
                ]);
            }

            $branchId = $order->branch_id === null ? null : (int) $order->branch_id;
            if (! in_array($role, ['owner', 'admin'], true)) {
                $allowed = $branchId !== null && DB::table('branch_memberships')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('branch_id', $branchId)
                    ->where('user_id', $actor->getKey())
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->first(['id']) !== null;

                abort_unless($allowed, 403, 'برای تهیه صورتحساب باید دسترسی به شعبه فروش داشته باشید.');
            }

            $receivable = DB::table('financial_receivables')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('sale_order_id', $saleOrderId)
                ->lockForUpdate()
                ->first([
                    'branch_id',
                    'journal_entry_id',
                    'currency',
                    'total_amount',
                    'base_total',
                ]);

            if (! $receivable
                || $receivable->journal_entry_id === null
                || (int) $receivable->journal_entry_id !== (int) $order->ledger_entry_id
                || (int) ($receivable->branch_id ?? 0) !== (int) ($branchId ?? 0)
                || strtoupper((string) $receivable->currency) !== strtoupper((string) $order->currency)
                || Decimal::compare((string) $receivable->total_amount, (string) $order->total_amount) !== 0) {
                throw ValidationException::withMessages([
                    'sale_order' => 'ارتباط سفارش فروش، سند دریافتنی و دفترکل سازگار نیست؛ Snapshot مالیاتی متوقف شد.',
                ]);
            }

            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['currency']);
            $organizationCurrency = $organization?->currency;

            $ledgerEntry = DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('id', $order->ledger_entry_id)
                ->first(['type', 'branch_id', 'amount', 'currency']);

            if (! $ledgerEntry
                || $ledgerEntry->type !== 'journal'
                || (int) ($ledgerEntry->branch_id ?? 0) !== (int) ($branchId ?? 0)
                || ! is_string($organizationCurrency)
                || strtoupper((string) $ledgerEntry->currency) !== strtoupper($organizationCurrency)
                || Decimal::compare((string) $ledgerEntry->amount, (string) $receivable->base_total) !== 0) {
                throw ValidationException::withMessages([
                    'sale_order' => 'سند دفترکل با دریافتنی ثبت‌شده فروش سازگار نیست؛ Snapshot مالیاتی متوقف شد.',
                ]);
            }

            if ($order->party_id === null || ! filled($order->customer_name)
                || ! in_array((string) $order->customer_type, ['customer', 'both'], true)) {
                throw ValidationException::withMessages([
                    'customer' => 'برای تهیه Snapshot صورتحساب، طرف حساب معتبر از نوع مشتری باید به سفارش فروش متصل باشد.',
                ]);
            }

            $priorSubmissions = DB::table('tax_invoice_outbox')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('source_type', 'sale_order')
                ->where('source_id', $saleOrderId)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get(['id', 'status', 'source_type', 'source_id', 'branch_id']);

            $latestSubmission = $priorSubmissions->first();
            if ($latestSubmission && $latestSubmission->status !== 'cancelled') {
                if ((string) $latestSubmission->source_type !== 'sale_order'
                    || (int) $latestSubmission->source_id !== $saleOrderId
                    || (int) ($latestSubmission->branch_id ?? 0) !== (int) ($branchId ?? 0)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Snapshot قبلی این فروش با دامنه شعبه یا سند مبدأ ناسازگار است.',
                    ]);
                }

                return (int) $latestSubmission->id;
            }

            $snapshotRevision = $priorSubmissions->count() + 1;
            $idempotencyKey = 'tax-sale-order:'.$saleOrderId.':snapshot:v'.$snapshotRevision;

            $items = DB::table('operations_sales_order_items as items')
                ->join('operations_products as products', function ($join): void {
                    $join->on('products.id', '=', 'items.product_id')
                        ->on('products.tenant_id', '=', 'items.tenant_id')
                        ->on('products.workspace_id', '=', 'items.workspace_id');
                })
                ->leftJoin('operations_units as units', function ($join): void {
                    $join->on('units.id', '=', 'products.unit_id')
                        ->on('units.tenant_id', '=', 'products.tenant_id')
                        ->on('units.workspace_id', '=', 'products.workspace_id');
                })
                ->where('items.tenant_id', $tenant->getKey())
                ->where('items.workspace_id', $lockedWorkspace->getKey())
                ->where('items.sale_order_id', $saleOrderId)
                ->orderBy('items.id')
                ->lockForUpdate()
                ->get([
                    'items.id',
                    'items.product_id',
                    'items.quantity',
                    'items.unit_price',
                    'items.returned_quantity',
                    'products.sku',
                    'products.name as product_name',
                    'products.description as product_description',
                    'products.type as product_type',
                    'products.unit as legacy_unit',
                    'units.code as unit_code',
                    'units.name as unit_name',
                ]);

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'سفارش فروش بدون قلم قابل تبدیل به Snapshot صورتحساب نیست.',
                ]);
            }

            $computedTotal = '0.0000';
            $snapshotLines = [];

            foreach ($items as $item) {
                if (Decimal::compare((string) $item->returned_quantity, '0') > 0) {
                    throw ValidationException::withMessages([
                        'items' => 'این سفارش دارای برگشت ثبت‌شده است؛ تا تکمیل گردش صورتحساب اصلاحی، Snapshot صورتحساب اولیه از این مسیر ساخته نمی‌شود.',
                    ]);
                }

                $quantity = (string) $item->quantity;
                $unitPrice = (string) $item->unit_price;
                if (Decimal::compare($quantity, '0') <= 0 || Decimal::compare($unitPrice, '0') < 0) {
                    throw ValidationException::withMessages([
                        'items' => 'مقدار یا قیمت یکی از اقلام فروش برای Snapshot معتبر نیست.',
                    ]);
                }

                $lineTotal = Decimal::multiply($quantity, $unitPrice);
                $computedTotal = Decimal::add($computedTotal, $lineTotal);

                $snapshotLines[] = [
                    'source_line_id' => (int) $item->id,
                    'product_id' => (int) $item->product_id,
                    'sku' => (string) $item->sku,
                    'description' => (string) $item->product_name,
                    'catalog_description' => $item->product_description,
                    'description_source' => 'current_catalog_at_snapshot',
                    'product_type' => (string) $item->product_type,
                    'unit_code' => $item->unit_code ?? 'legacy',
                    'unit_name' => $item->unit_name ?? $item->legacy_unit,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                ];
            }

            $declaredTotal = (string) $order->total_amount;
            if (Decimal::compare($computedTotal, $declaredTotal) !== 0) {
                throw ValidationException::withMessages([
                    'total_amount' => 'جمع اقلام با مبلغ ثبت‌شده سفارش فروش برابر نیست؛ Snapshot ساخته نشد.',
                ]);
            }

            $profile = null;
            if ($branchId !== null) {
                $profile = DB::table('tax_invoice_profiles')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('scope_key', 'branch:'.$branchId)
                    ->where('environment', 'sandbox')
                    ->where('status', 'ready_for_sandbox')
                    ->where('provider_key', 'unconfigured')
                    ->first();
            }

            if (! $profile && in_array($role, ['owner', 'admin'], true)) {
                $profile = DB::table('tax_invoice_profiles')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('scope_key', 'workspace')
                    ->where('environment', 'sandbox')
                    ->where('status', 'ready_for_sandbox')
                    ->where('provider_key', 'unconfigured')
                    ->first();
            }

            if (! $profile) {
                throw ValidationException::withMessages([
                    'tax_profile' => 'برای این شعبه پروفایل مالیاتی تأییدشده داخلی و آماده Sandbox وجود ندارد.',
                ]);
            }

            $invoiceUid = (string) Str::uuid();
            $payload = [
                'snapshot_schema' => 'lenya.tax_invoice_snapshot.v1',
                'official_provider_schema' => false,
                'provider_key' => 'unconfigured',
                'environment' => 'sandbox',
                'document' => [
                    'kind' => 'sale',
                    'number' => (string) $order->number,
                    'source_type' => 'sale_order',
                    'source_id' => (int) $order->id,
                    'invoice_uid' => $invoiceUid,
                    'issued_at' => (string) $order->posted_at,
                    'branch_id' => $branchId,
                    'ledger_entry_id' => (int) $order->ledger_entry_id,
                ],
                'seller' => [
                    'profile_id' => (int) $profile->id,
                    'legal_name' => (string) $profile->seller_legal_name,
                    'taxpayer_identifier' => $this->decryptProfileIdentifier(
                        $profile->taxpayer_identifier === null ? null : (string) $profile->taxpayer_identifier,
                        'شناسه مؤدی',
                    ),
                    'terminal_id' => $this->decryptProfileIdentifier(
                        $profile->terminal_id === null ? null : (string) $profile->terminal_id,
                        'شناسه پایانه',
                    ),
                    'economic_code' => $this->decryptProfileIdentifier(
                        $profile->economic_code === null ? null : (string) $profile->economic_code,
                        'کد اقتصادی',
                    ),
                    'environment' => (string) $profile->environment,
                ],
                'buyer' => [
                    'party_id' => (int) $order->party_id,
                    'display_name' => (string) $order->customer_name,
                ],
                'currency' => strtoupper((string) $order->currency),
                'lines' => $snapshotLines,
                'totals' => [
                    'line_total' => $computedTotal,
                    'declared_sale_total' => $declaredTotal,
                    'tax_total' => null,
                    'tax_calculation_status' => 'not_calculated_without_verified_statutory_rules',
                ],
                'provenance' => [
                    'source' => 'posted_operations_sales_order',
                    'generated_at' => now()->toIso8601String(),
                    'catalog_descriptions_are_current_at_snapshot_time' => true,
                    'official_schema_verified' => false,
                    'external_submission_performed' => false,
                ],
            ];

            return $this->queue->execute(
                $lockedWorkspace,
                $actor,
                $branchId,
                'sale_order',
                $saleOrderId,
                $invoiceUid,
                $idempotencyKey,
                $payload,
            );
        });
    }

    private function decryptProfileIdentifier(?string $ciphertext, string $label): ?string
    {
        if ($ciphertext === null || $ciphertext === '') {
            return null;
        }

        try {
            return Crypt::decryptString($ciphertext);
        } catch (DecryptException) {
            throw ValidationException::withMessages([
                'tax_profile' => 'مقدار رمزنگاری‌شده '.$label.' قابل خواندن نیست؛ ساخت Snapshot متوقف شد.',
            ]);
        }
    }
}

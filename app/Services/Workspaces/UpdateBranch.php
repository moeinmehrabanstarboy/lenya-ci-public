<?php

namespace App\Services\Workspaces;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateBranch
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function execute(
        Branch $branch,
        User $user,
        array $data
    ): Branch {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $branch,
            $tenant,
            $user,
            $data
        ): Branch {
            // Lock the parent first so branch creation, promotion and deletion
            // follow the same lock order and cannot race one another.
            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($branch->workspace_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage(
                $workspace,
                $tenant,
                $user,
                true,
                'branches.manage',
            );

            $organization = Organization::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedBranch = Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('organization_id', $organization->getKey())
                ->whereKey($branch->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                (int) $lockedBranch->organization_id === (int) $organization->getKey(),
                403,
                'Branch organization does not match its workspace.'
            );

            $before = [
                'status' => $lockedBranch->status,
                'is_main' => $lockedBranch->is_main,
            ];

            $allowedFields = [
                'name',
                'code',
                'phone',
                'email',
                'country_code',
                'province',
                'city',
                'address',
                'postal_code',
                'status',
                'is_main',
            ];

            $updates = array_intersect_key(
                $data,
                array_flip($allowedFields)
            );

            if (! $organization->isActive() && $updates !== []) {
                throw ValidationException::withMessages([
                    'branch' => 'مدیریت شعب در سازمان غیرفعال امکان‌پذیر نیست؛ ابتدا سازمان را فعال کنید.',
                ]);
            }

            if (array_key_exists('is_main', $updates)) {
                $updates['is_main'] = (bool) $updates['is_main'];
            }

            if (($updates['is_main'] ?? null) === false && $lockedBranch->is_main) {
                throw ValidationException::withMessages([
                    'is_main' => 'برای حفظ شعبه اصلی، ابتدا شعبه دیگری را به‌عنوان شعبه اصلی انتخاب کنید.',
                ]);
            }

            if (($updates['status'] ?? null) === 'inactive' && $lockedBranch->is_main) {
                throw ValidationException::withMessages([
                    'status' => 'برای غیرفعال‌کردن شعبه اصلی، ابتدا شعبه اصلی دیگری تعیین کنید.',
                ]);
            }

            $willBeMain = $updates['is_main'] ?? $lockedBranch->is_main;
            $willBeActive = ($updates['status'] ?? $lockedBranch->status) === 'active';

            if ($willBeMain && ! $willBeActive) {
                throw ValidationException::withMessages([
                    'is_main' => 'شعبه اصلی باید فعال باشد؛ ابتدا وضعیت شعبه را فعال کنید.',
                ]);
            }

            if (($updates['status'] ?? null) === 'inactive'
                && DB::table('branch_memberships')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $lockedBranch->getKey())
                    ->where('status', 'active')
                    ->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'ابتدا عضویت فعال کارکنان این شعبه را غیرفعال یا به شعبه دیگری منتقل کنید.',
                ]);
            }

            if (($updates['status'] ?? null) === 'inactive') {
                $hasOpenTransfer = DB::table('branch_operation_transfers')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereIn('status', ['draft', 'requested', 'approved', 'in_transit', 'received'])
                    ->where(function ($query) use ($lockedBranch): void {
                        $query->where('source_branch_id', $lockedBranch->getKey())
                            ->orWhere('destination_branch_id', $lockedBranch->getKey());
                    })
                    ->exists();

                if ($hasOpenTransfer) {
                    throw ValidationException::withMessages([
                        'status' => 'تا تعیین تکلیف انتقال‌های باز بین شعب، غیرفعال‌سازی این شعبه مجاز نیست.',
                    ]);
                }

                $hasOpenPurchaseOrder = DB::table('operations_purchase_orders as orders')
                    ->join('operations_warehouses as warehouses', function ($join): void {
                        $join->on('warehouses.id', '=', 'orders.warehouse_id')
                            ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                            ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
                    })
                    ->where('orders.tenant_id', $tenant->getKey())
                    ->where('orders.workspace_id', $workspace->getKey())
                    ->where('warehouses.branch_id', $lockedBranch->getKey())
                    ->whereIn('orders.status', ['draft', 'ordered', 'partially_received'])
                    ->exists();

                if ($hasOpenPurchaseOrder) {
                    throw ValidationException::withMessages([
                        'status' => 'ابتدا سفارش‌های خرید باز این شعبه را دریافت یا لغو کنید.',
                    ]);
                }

                $hasOpenSaleOrder = DB::table('operations_sales_orders as orders')
                    ->join('operations_warehouses as warehouses', function ($join): void {
                        $join->on('warehouses.id', '=', 'orders.warehouse_id')
                            ->on('warehouses.tenant_id', '=', 'orders.tenant_id')
                            ->on('warehouses.workspace_id', '=', 'orders.workspace_id');
                    })
                    ->where('orders.tenant_id', $tenant->getKey())
                    ->where('orders.workspace_id', $workspace->getKey())
                    ->where('warehouses.branch_id', $lockedBranch->getKey())
                    ->where('orders.status', 'draft')
                    ->exists();

                if ($hasOpenSaleOrder) {
                    throw ValidationException::withMessages([
                        'status' => 'ابتدا پیش‌نویس‌های فروش این شعبه را نهایی یا لغو کنید.',
                    ]);
                }

                $hasOpenRestaurantOrder = DB::table('restaurant_orders')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $lockedBranch->getKey())
                    ->whereIn('status', ['submitted', 'confirmed', 'preparing', 'ready'])
                    ->exists();

                if ($hasOpenRestaurantOrder) {
                    throw ValidationException::withMessages([
                        'status' => 'ابتدا سفارش‌های باز رستوران این شعبه را تکمیل یا لغو کنید.',
                    ]);
                }

                $hasOpenCashShift = DB::table('operations_cash_shifts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $lockedBranch->getKey())
                    ->where('status', 'open')
                    ->exists();

                if ($hasOpenCashShift) {
                    throw ValidationException::withMessages([
                        'status' => 'ابتدا شیفت‌های صندوق باز این شعبه را ببندید.',
                    ]);
                }

                $hasActiveGamingSession = DB::table('gaming_sessions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $lockedBranch->getKey())
                    ->where('status', 'active')
                    ->exists();

                if ($hasActiveGamingSession) {
                    throw ValidationException::withMessages([
                        'status' => 'تا پایان نشست‌های فعال گیم‌نت، غیرفعال‌سازی این شعبه مجاز نیست.',
                    ]);
                }

                $hasActiveFinancialAccount = DB::table('financial_accounts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $lockedBranch->getKey())
                    ->where('is_active', true)
                    ->exists();

                if ($hasActiveFinancialAccount) {
                    throw ValidationException::withMessages([
                        'status' => 'ابتدا حساب‌های مالی فعال متصل به این شعبه را غیرفعال کنید.',
                    ]);
                }

                $activeWarehouseIds = DB::table('operations_warehouses')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $lockedBranch->getKey())
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->pluck('id');

                if ($activeWarehouseIds->isNotEmpty()) {
                    $hasRemainingStock = DB::table('operations_stock_balances')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->whereIn('warehouse_id', $activeWarehouseIds)
                        ->where('quantity', '<>', 0)
                        ->exists();

                    if ($hasRemainingStock) {
                        throw ValidationException::withMessages([
                            'status' => 'برای غیرفعال‌سازی شعبه، ابتدا موجودی انبارهای آن را منتقل یا تسویه کنید.',
                        ]);
                    }
                }
            }

            if (($updates['is_main'] ?? false) === true) {
                $previousMainBranches = Branch::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('organization_id', $organization->getKey())
                    ->whereKeyNot($lockedBranch->getKey())
                    ->where('is_main', true)
                    ->lockForUpdate()
                    ->get();

                Branch::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('organization_id', $organization->getKey())
                    ->whereKeyNot($lockedBranch->getKey())
                    ->where('is_main', true)
                    ->update(['is_main' => false]);

                foreach ($previousMainBranches as $previousMainBranch) {
                    $this->auditEvents->execute(
                        $tenant,
                        $workspace,
                        $user,
                        'workspace.branch.updated',
                        (int) $previousMainBranch->getKey(),
                        [
                            'before' => [
                                'status' => $previousMainBranch->status,
                                'is_main' => true,
                            ],
                            'after' => [
                                'status' => $previousMainBranch->status,
                                'is_main' => false,
                            ],
                            'changed_fields' => ['is_main'],
                        ],
                    );
                }
            }

            if (($updates['status'] ?? null) === 'inactive') {
                DB::table('operations_warehouses')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $lockedBranch->getKey())
                    ->where('status', 'active')
                    ->update([
                        'status' => 'inactive',
                        'updated_at' => now(),
                    ]);
            }

            $lockedBranch->fill($updates);
            $changedFields = array_keys($lockedBranch->getDirty());

            if (($updates['is_main'] ?? false) === true
                && ! in_array('is_main', $changedFields, true)) {
                $changedFields[] = 'is_main';
            }

            $lockedBranch->save();

            if ($changedFields !== []) {
                $this->auditEvents->execute(
                    $tenant,
                    $workspace,
                    $user,
                    'workspace.branch.updated',
                    (int) $lockedBranch->getKey(),
                    [
                        'before' => $before,
                        'after' => [
                            'status' => $lockedBranch->status,
                            'is_main' => $lockedBranch->is_main,
                        ],
                        'changed_fields' => $changedFields,
                    ],
                );
            }

            return $lockedBranch->refresh();
        });
    }
}

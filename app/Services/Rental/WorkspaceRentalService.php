<?php

namespace App\Services\Rental;

use App\Models\Branch;
use App\Models\IndustryPackInstallation;
use App\Models\RentalAsset;
use App\Models\RentalBooking;
use App\Models\RentalContract;
use App\Models\RentalContractDepositRefund;
use App\Models\RentalContractPayment;
use App\Models\RentalEvent;
use App\Models\RentalMaintenanceRecord;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\CurrencyPolicy;
use App\Support\IndustryPacks\IndustryPackSettingsSchemaRegistry;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WorkspaceRentalService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly WorkspacePermission $permissions,
        private readonly FinancialAccountAuthorization $financialAuthorization,
        private readonly RentalFinancialService $financial,
        private readonly CurrencyPolicy $currencyPolicy,
    ) {}

    public function workspaceEntryBranchId(int $workspaceId, User $actor): ?int
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        if (! $workspace->isBusiness() || $workspace->isArchived()) {
            throw new AuthorizationException('عملیات اجاره فقط در فضای کاری تجاری فعال مجاز است.');
        }

        $this->profileAccess->assertSupportsModule($workspace, 'rental');

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);
        $tenantMembership = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $membership || ! $tenantMembership
            || ! $this->permissions->allows((string) $membership->role, 'rental.view', (int) $workspace->getKey())) {
            throw new AuthorizationException('برای مشاهده مرکز اجاره، عضویت و مجوز فعال لازم است.');
        }

        $branchScope = $this->financialAuthorization->branchScope($workspace, $tenant, $actor);

        return Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->when($branchScope !== null, fn ($query) => $query->whereIn('id', $branchScope))
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->value('id');
    }

    /** @return array<string, mixed> */
    public function pageData(Workspace $workspace, Branch $branch, User $actor): array
    {
        [$tenant, $lockedWorkspace, $lockedBranch, $role, $organization] = $this->context($workspace, $branch, $actor, false);
        $branchId = (int) $lockedBranch->getKey();

        $assets = RentalAsset::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $branchId)
            ->orderBy('name')
            ->limit(200)
            ->get();

        $bookings = RentalBooking::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $branchId)
            ->with('asset:id,tenant_id,workspace_id,asset_code,name')
            ->orderByDesc('start_date')
            ->limit(100)
            ->get();

        $contracts = RentalContract::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $branchId)
            ->with('asset:id,tenant_id,workspace_id,asset_code,name')
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        $maintenanceRecords = RentalMaintenanceRecord::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $branchId)
            ->with('asset:id,tenant_id,workspace_id,asset_code,name')
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $canManage = false;
        if ($this->permissions->allows($role, 'rental.manage', (int) $lockedWorkspace->getKey())) {
            try {
                $this->permissions->assert($role, 'rental.manage', (int) $lockedWorkspace->getKey());
                $canManage = true;
            } catch (AuthorizationException) {
                // A subscription-quota read-only workspace remains visible but cannot mutate rental data.
            }
        }
        $canViewFinance = $this->permissions->allows($role, 'finance.view', (int) $lockedWorkspace->getKey())
            || $this->permissions->allows($role, 'finance.manage', (int) $lockedWorkspace->getKey());

        $canManageFinance = false;
        if ($this->permissions->allows($role, 'finance.manage', (int) $lockedWorkspace->getKey())) {
            try {
                $this->permissions->assert($role, 'finance.manage', (int) $lockedWorkspace->getKey());
                $canManageFinance = true;
            } catch (AuthorizationException) {
                // A subscription-quota read-only workspace cannot perform financial mutations.
            }
        }

        $branchScope = $this->financialAuthorization->branchScope($lockedWorkspace, $tenant, $actor);
        $transferBranches = [];
        if ($canManage) {
            $transferBranches = Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('status', 'active')
                ->where('id', '!=', $branchId)
                ->when($branchScope !== null, fn ($query) => $query->whereIn('id', $branchScope))
                ->whereNotExists(function ($query) use ($tenant, $lockedWorkspace, $actor): void {
                    $query->selectRaw('1')
                        ->from('branch_memberships')
                        ->whereColumn('branch_memberships.tenant_id', 'branches.tenant_id')
                        ->whereColumn('branch_memberships.workspace_id', 'branches.workspace_id')
                        ->whereColumn('branch_memberships.branch_id', 'branches.id')
                        ->where('branch_memberships.user_id', $actor->getKey())
                        ->where('branch_memberships.role', 'viewer')
                        ->where('branch_memberships.status', 'active');
                })
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(static fn (Branch $candidate): array => [
                    'id' => (int) $candidate->getKey(),
                    'name' => (string) $candidate->name,
                ])
                ->all();
        }
        $accounts = [];

        if ($canManageFinance) {
            $accountQuery = DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('is_active', true)
                ->where('currency', DB::table('organizations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->value('currency'));

            if ($branchScope !== null) {
                $accountQuery->where('branch_id', $branchId);
            } else {
                $accountQuery->where(function ($query) use ($branchId): void {
                    $query->whereNull('branch_id')->orWhere('branch_id', $branchId);
                });
            }

            $accounts = $accountQuery
                ->orderBy('name')
                ->get(['id', 'name', 'type', 'currency', 'branch_id'])
                ->map(static fn (object $account): array => [
                    'id' => (int) $account->id,
                    'name' => (string) $account->name,
                    'type' => (string) $account->type,
                    'currency' => (string) $account->currency,
                    'branchId' => $account->branch_id === null ? null : (int) $account->branch_id,
                ])
                ->all();
        }

        $today = CarbonImmutable::now((string) $organization->timezone)->toDateString();

        // The visible lists are intentionally bounded for page performance. Summary
        // metrics must query the full branch scope instead of those paginated slices.
        $assetScope = static fn () => RentalAsset::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $branchId);
        $bookingScope = static fn () => RentalBooking::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $branchId);
        $contractScope = static fn () => RentalContract::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $branchId);

        $maintenanceScope = static fn () => RentalMaintenanceRecord::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $branchId);

        $assetCount = $assetScope()->count();
        $availableAssetCount = $assetScope()->where('status', 'available')->count();
        $confirmedBookingCount = $bookingScope()->where('status', 'confirmed')->count();
        $activeContractCount = $contractScope()->where('status', 'active')->count();
        $overdueContractCount = $contractScope()
            ->where('status', 'active')
            ->whereDate('expected_return_date', '<', $today)
            ->count();
        $upcomingReturnWindowEnd = CarbonImmutable::now((string) $organization->timezone)
            ->addDays(7)
            ->toDateString();
        $upcomingReturnCount = $contractScope()
            ->where('status', 'active')
            ->whereDate('expected_return_date', '>=', $today)
            ->whereDate('expected_return_date', '<=', $upcomingReturnWindowEnd)
            ->count();

        $scheduledMaintenanceCount = $maintenanceScope()->where('status', 'scheduled')->count();
        $inProgressMaintenanceCount = $maintenanceScope()->where('status', 'in_progress')->count();
        $dueMaintenanceCount = $maintenanceScope()
            ->whereIn('status', ['scheduled', 'in_progress'])
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->count();
        $completedMaintenanceCount = $maintenanceScope()
            ->where('status', 'completed')
            ->whereDate('completed_on', '>=', CarbonImmutable::now((string) $organization->timezone)->subDays(30)->toDateString())
            ->count();

        $outstandingAmount = null;
        if ($canViewFinance) {
            $outstandingAmount = '0.0000';
            foreach (DB::table('rental_contracts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $branchId)
                ->where('outstanding_amount', '>', 0)
                ->orderBy('id')
                ->cursor() as $contractBalance) {
                $outstandingAmount = Decimal::add($outstandingAmount, (string) $contractBalance->outstanding_amount);
            }
        }

        return [
            'branch' => [
                'id' => $branchId,
                'name' => (string) $lockedBranch->name,
            ],
            'currency' => (string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->value('currency'),
            'canManage' => $canManage,
            'canViewFinance' => $canViewFinance,
            'canManageFinance' => $canManageFinance,
            'rentalPreferences' => $this->rentalPreferences($tenant, $lockedWorkspace),
            'transferBranches' => $transferBranches,
            'assets' => $assets->map(fn (RentalAsset $asset): array => $this->assetResource($asset, $canViewFinance, $canManage))->all(),
            'bookings' => $bookings->map(fn (RentalBooking $booking): array => $this->bookingResource($booking, $canViewFinance, $canManage))->all(),
            'contracts' => $contracts->map(fn (RentalContract $contract): array => $this->contractResource($contract, $canViewFinance, $canManage))->all(),
            'maintenanceRecords' => $maintenanceRecords->map(fn (RentalMaintenanceRecord $record): array => $this->maintenanceResource($record, $canManage))->all(),
            'financialAccounts' => $accounts,
            'summary' => [
                'assets' => $assetCount,
                'availableAssets' => $availableAssetCount,
                'confirmedBookings' => $confirmedBookingCount,
                'activeContracts' => $activeContractCount,
                'overdueContracts' => $overdueContractCount,
                'upcomingReturns' => $upcomingReturnCount,
                'scheduledMaintenance' => $scheduledMaintenanceCount,
                'inProgressMaintenance' => $inProgressMaintenanceCount,
                'dueMaintenance' => $dueMaintenanceCount,
                'completedMaintenanceLast30Days' => $completedMaintenanceCount,
                'outstandingAmount' => $outstandingAmount,
            ],
        ];
    }

    /** @param array<string, mixed> $data */
    /**
     * Return a permission-filtered, branch-scoped contract snapshot for printing.
     *
     * @return array{branch:array{id:int,name:string},contract:array<string,mixed>,canManage:bool,canViewFinance:bool}
     */
    public function contractDocumentData(
        Workspace $workspace,
        Branch $branch,
        User $actor,
        int $contractId,
    ): array {
        [$tenant, $lockedWorkspace, $lockedBranch, $role] = $this->context($workspace, $branch, $actor, false);

        $contract = RentalContract::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->with('asset:id,tenant_id,workspace_id,asset_code,name')
            ->whereKey($contractId)
            ->firstOrFail();

        $canViewFinance = $this->permissions->allows($role, 'finance.view', (int) $lockedWorkspace->getKey())
            || $this->permissions->allows($role, 'finance.manage', (int) $lockedWorkspace->getKey());

        $canManage = false;
        if ($this->permissions->allows($role, 'rental.manage', (int) $lockedWorkspace->getKey())) {
            try {
                $this->permissions->assert($role, 'rental.manage', (int) $lockedWorkspace->getKey());
                $canManage = true;
            } catch (AuthorizationException) {
                // A quota-limited workspace remains readable without exposing operational contact data.
            }
        }

        return [
            'branch' => [
                'id' => (int) $lockedBranch->getKey(),
                'name' => (string) $lockedBranch->name,
            ],
            'canManage' => $canManage,
            'canViewFinance' => $canViewFinance,
            'contract' => [
                'id' => (int) $contract->getKey(),
                'contractNumber' => (string) $contract->contract_number,
                'assetCode' => $contract->asset?->asset_code,
                'assetName' => $contract->asset?->name,
                'customerName' => $canManage ? (string) $contract->customer_name : 'مشتری (اطلاعات محدود)',
                'customerPhone' => $canManage ? $contract->customer_phone : null,
                'customerEmail' => $canManage ? $contract->customer_email : null,
                'startDate' => $contract->start_date->toDateString(),
                'expectedReturnDate' => $contract->expected_return_date->toDateString(),
                'returnedAt' => $contract->returned_at?->toDateString(),
                'status' => (string) $contract->status,
                'handoverCondition' => $contract->handover_condition,
                'handoverNotes' => $canManage ? $contract->handover_notes : null,
                'returnCondition' => $contract->return_condition,
                'returnNotes' => $canManage ? $contract->return_notes : null,
                'rentalDays' => (int) $contract->rental_days,
                'lateDays' => (int) $contract->late_days,
                'currency' => (string) $contract->currency,
                'dailyRate' => $canViewFinance ? (string) $contract->daily_rate_snapshot : null,
                'lateFeePerDay' => $canViewFinance ? (string) $contract->late_fee_per_day_snapshot : null,
                'depositReceived' => $canViewFinance ? (string) $contract->deposit_received_amount : null,
                'depositRefundable' => $canViewFinance ? (string) $contract->deposit_refundable_amount : null,
                'depositApplied' => $canViewFinance ? (string) $contract->deposit_applied_amount : null,
                'rentAmount' => $canViewFinance ? (string) $contract->rent_amount : null,
                'lateFeeAmount' => $canViewFinance ? (string) $contract->late_fee_amount : null,
                'damageFeeAmount' => $canViewFinance ? (string) $contract->damage_fee_amount : null,
                'totalCharge' => $canViewFinance ? (string) $contract->total_charge : null,
                'receivedAmount' => $canViewFinance ? (string) $contract->received_amount : null,
                'outstandingAmount' => $canViewFinance ? (string) $contract->outstanding_amount : null,
            ],
        ];
    }

    /**
     * Build a branch-scoped CSV report query with column-level permission filtering.
     *
     * @return array{columns:list<array{key:string,label:string}>,query:\Illuminate\Database\Query\Builder}
     */
    /**
     * Branch-scoped utilization report. Usage and maintenance intervals are unioned
     * so overlaps never inflate occupied days or produce negative availability.
     *
     * @return array{periodDays:int,summary:array<string,int|float>,rows:list<array<string,int|string|float>>}
     */

    /**
     * Branch-scoped maintenance and inspection CSV definition.
     * The projection intentionally excludes free-text notes, customer details and finance.
     *
     * @return array{columns:list<array{key:string,label:string}>,query:\Illuminate\Database\Query\Builder}
     */
    public function maintenanceReportDefinition(
        Workspace $workspace,
        Branch $branch,
        User $actor,
        string $from,
        string $to,
    ): array {
        [$tenant, $lockedWorkspace, $lockedBranch] = $this->context($workspace, $branch, $actor, false);
        $periodStart = CarbonImmutable::createFromFormat('!Y-m-d', $from);
        $periodEnd = CarbonImmutable::createFromFormat('!Y-m-d', $to);

        if (! $periodStart || ! $periodEnd || $periodEnd->lessThan($periodStart)) {
            throw ValidationException::withMessages(['from' => 'بازه گزارش نگهداری معتبر نیست.']);
        }

        if ($periodStart->diffInDays($periodEnd) > 366) {
            throw ValidationException::withMessages(['to' => 'بازه گزارش نگهداری نمی‌تواند بیش از ۳۶۶ روز باشد.']);
        }

        $query = DB::table('rental_maintenance_records as records')
            ->join('rental_assets as assets', function ($join): void {
                $join->on('assets.id', '=', 'records.rental_asset_id')
                    ->on('assets.tenant_id', '=', 'records.tenant_id')
                    ->on('assets.workspace_id', '=', 'records.workspace_id')
                    ->on('assets.branch_id', '=', 'records.branch_id');
            })
            ->where('records.tenant_id', $tenant->getKey())
            ->where('records.workspace_id', $lockedWorkspace->getKey())
            ->where('records.branch_id', $lockedBranch->getKey())
            ->whereDate('records.starts_on', '<=', $to)
            ->whereDate('records.ends_on', '>=', $from)
            ->select([
                'assets.asset_code',
                'assets.name as asset_name',
                'records.maintenance_type',
                'records.title',
                'records.priority',
                'records.status',
                'records.starts_on',
                'records.ends_on',
                'records.completed_on',
                'records.condition_before',
                'records.condition_after',
                'records.revision',
            ])
            ->orderBy('records.starts_on')
            ->orderBy('assets.asset_code')
            ->orderBy('records.id');

        if ((clone $query)->count() > 25000) {
            throw ValidationException::withMessages([
                'to' => 'تعداد سوابق این خروجی بیش از حد مجاز است؛ بازه کوتاه‌تری انتخاب کنید.',
            ]);
        }

        return [
            'columns' => [
                ['key' => 'asset_code', 'label' => 'کد دارایی'],
                ['key' => 'asset_name', 'label' => 'نام دارایی'],
                ['key' => 'maintenance_type', 'label' => 'نوع برنامه'],
                ['key' => 'title', 'label' => 'عنوان'],
                ['key' => 'priority', 'label' => 'اولویت'],
                ['key' => 'status', 'label' => 'وضعیت'],
                ['key' => 'starts_on', 'label' => 'شروع'],
                ['key' => 'ends_on', 'label' => 'پایان برنامه'],
                ['key' => 'completed_on', 'label' => 'تاریخ تکمیل'],
                ['key' => 'condition_before', 'label' => 'وضعیت پیش از کار'],
                ['key' => 'condition_after', 'label' => 'وضعیت پس از کار'],
                ['key' => 'revision', 'label' => 'نسخه'],
            ],
            'query' => $query,
        ];
    }

    public function utilizationReportData(
        Workspace $workspace,
        Branch $branch,
        User $actor,
        string $from,
        string $to,
    ): array {
        [$tenant, $lockedWorkspace, $lockedBranch] = $this->context($workspace, $branch, $actor, false);
        $periodStart = CarbonImmutable::createFromFormat('!Y-m-d', $from);
        $periodEnd = CarbonImmutable::createFromFormat('!Y-m-d', $to);

        if (! $periodStart || ! $periodEnd || $periodEnd->lessThan($periodStart)) {
            throw ValidationException::withMessages(['from' => 'بازه گزارش معتبر نیست.']);
        }

        $periodDays = (int) $periodStart->diffInDays($periodEnd) + 1;
        $assets = RentalAsset::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->orderBy('asset_code')
            ->limit(5001)
            ->get(['id', 'asset_code', 'name', 'category', 'status']);

        if ($assets->count() > 5000) {
            throw ValidationException::withMessages([
                'to' => 'تعداد دارایی‌ها برای این خروجی زیاد است؛ گزارش را برای شعبه یا بازه کوچک‌تری اجرا کنید.',
            ]);
        }

        $rentalIntervals = [];
        $maintenanceIntervals = [];
        $appendInterval = static function (array &$target, int $assetId, string $start, string $end) use ($from, $to): void {
            $clippedStart = $start < $from ? $from : $start;
            $clippedEnd = $end > $to ? $to : $end;

            if ($clippedStart <= $clippedEnd) {
                $target[$assetId][] = [$clippedStart, $clippedEnd];
            }
        };

        $bookings = RentalBooking::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->where('status', 'confirmed')
            ->whereDate('start_date', '<=', $to)
            ->whereDate('expected_return_date', '>=', $from)
            ->limit(25001)
            ->get(['rental_asset_id', 'start_date', 'expected_return_date']);

        $contracts = RentalContract::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->where('status', 'active')
            ->whereDate('start_date', '<=', $to)
            ->whereDate('expected_return_date', '>=', $from)
            ->limit(25001)
            ->get(['rental_asset_id', 'start_date', 'expected_return_date']);

        $maintenance = RentalMaintenanceRecord::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->whereIn('status', ['scheduled', 'in_progress'])
            ->whereDate('starts_on', '<=', $to)
            ->whereDate('ends_on', '>=', $from)
            ->limit(25001)
            ->get(['rental_asset_id', 'starts_on', 'ends_on']);

        if ($bookings->count() > 25000 || $contracts->count() > 25000 || $maintenance->count() > 25000) {
            throw ValidationException::withMessages([
                'to' => 'حجم داده‌های بازه انتخابی بیش از حد مجاز است؛ گزارش را برای بازه کوتاه‌تری اجرا کنید.',
            ]);
        }

        foreach ($bookings as $booking) {
            $appendInterval($rentalIntervals, (int) $booking->rental_asset_id, $booking->start_date->toDateString(), $booking->expected_return_date->toDateString());
        }
        foreach ($contracts as $contract) {
            $appendInterval($rentalIntervals, (int) $contract->rental_asset_id, $contract->start_date->toDateString(), $contract->expected_return_date->toDateString());
        }
        foreach ($maintenance as $record) {
            $appendInterval($maintenanceIntervals, (int) $record->rental_asset_id, $record->starts_on->toDateString(), $record->ends_on->toDateString());
        }

        $unionDays = static function (array $intervals): int {
            if ($intervals === []) {
                return 0;
            }

            usort($intervals, static fn (array $left, array $right): int => [$left[0], $left[1]] <=> [$right[0], $right[1]]);
            $currentStart = null;
            $currentEnd = null;
            $total = 0;

            foreach ($intervals as [$start, $end]) {
                if ($currentStart === null) {
                    $currentStart = $start;
                    $currentEnd = $end;
                    continue;
                }

                $nextAvailableDate = CarbonImmutable::parse($currentEnd)->addDay()->toDateString();
                if ($start <= $nextAvailableDate) {
                    if ($end > $currentEnd) {
                        $currentEnd = $end;
                    }
                    continue;
                }

                $total += (int) CarbonImmutable::parse($currentStart)->diffInDays(CarbonImmutable::parse($currentEnd)) + 1;
                $currentStart = $start;
                $currentEnd = $end;
            }

            return $total + (int) CarbonImmutable::parse($currentStart)->diffInDays(CarbonImmutable::parse($currentEnd)) + 1;
        };

        $rows = [];
        $totalRentalDays = 0;
        $totalMaintenanceDays = 0;
        $totalAvailableDays = 0;

        foreach ($assets as $asset) {
            $assetId = (int) $asset->getKey();
            $rental = $rentalIntervals[$assetId] ?? [];
            $repair = $maintenanceIntervals[$assetId] ?? [];
            $rentalDays = min($periodDays, $unionDays($rental));
            $maintenanceDays = min($periodDays, $unionDays($repair));
            $busyDays = min($periodDays, $unionDays([...$rental, ...$repair]));
            $availableDays = max(0, $periodDays - $busyDays);
            $totalRentalDays += $rentalDays;
            $totalMaintenanceDays += $maintenanceDays;
            $totalAvailableDays += $availableDays;

            $rows[] = [
                'assetCode' => (string) $asset->asset_code,
                'name' => (string) $asset->name,
                'category' => (string) $asset->category,
                'status' => (string) $asset->status,
                'periodDays' => $periodDays,
                'rentalDays' => $rentalDays,
                'maintenanceDays' => $maintenanceDays,
                'availableDays' => $availableDays,
                'utilizationPercent' => round(($rentalDays / $periodDays) * 100, 1),
            ];
        }

        $capacityDays = $assets->count() * $periodDays;

        return [
            'periodDays' => $periodDays,
            'summary' => [
                'assets' => $assets->count(),
                'capacityDays' => $capacityDays,
                'rentalDays' => $totalRentalDays,
                'maintenanceDays' => $totalMaintenanceDays,
                'availableDays' => $totalAvailableDays,
                'utilizationPercent' => $capacityDays > 0 ? round(($totalRentalDays / $capacityDays) * 100, 1) : 0.0,
            ],
            'rows' => $rows,
        ];
    }

    /**
     * Branch-scoped overdue-contract report. The projection intentionally
     * excludes customer identity, private notes and all financial amounts.
     *
     * @return array{
     *     asOf:string,
     *     columns:list<array{key:string,label:string}>,
     *     query:\Illuminate\Database\Query\Builder
     * }
     */
    public function overdueContractsReportDefinition(
        Workspace $workspace,
        Branch $branch,
        User $actor,
    ): array {
        [$tenant, $lockedWorkspace, $lockedBranch, , $organization] = $this->context(
            $workspace,
            $branch,
            $actor,
            false,
        );

        $asOf = CarbonImmutable::now((string) $organization->timezone)->toDateString();

        $query = DB::table('rental_contracts as contracts')
            ->join('rental_assets as assets', function ($join): void {
                $join->on('assets.id', '=', 'contracts.rental_asset_id')
                    ->on('assets.tenant_id', '=', 'contracts.tenant_id')
                    ->on('assets.workspace_id', '=', 'contracts.workspace_id')
                    ->on('assets.branch_id', '=', 'contracts.branch_id');
            })
            ->where('contracts.tenant_id', $tenant->getKey())
            ->where('contracts.workspace_id', $lockedWorkspace->getKey())
            ->where('contracts.branch_id', $lockedBranch->getKey())
            ->where('contracts.status', 'active')
            ->whereDate('contracts.expected_return_date', '<', $asOf)
            ->orderBy('contracts.expected_return_date')
            ->orderBy('contracts.contract_number')
            ->orderBy('contracts.id')
            ->select([
                'contracts.contract_number',
                'assets.asset_code',
                'assets.name as asset_name',
                'contracts.start_date',
                'contracts.expected_return_date',
                'contracts.status',
                'contracts.revision',
            ]);

        if ((clone $query)->count() > 25000) {
            throw ValidationException::withMessages([
                'report' => 'تعداد قراردادهای معوق برای یک خروجی بیش از حد مجاز است؛ گزارش را با پشتیبانی تقسیم کنید.',
            ]);
        }

        return [
            'asOf' => $asOf,
            'columns' => [
                ['key' => 'contract_number', 'label' => 'شماره قرارداد'],
                ['key' => 'asset_code', 'label' => 'کد دارایی'],
                ['key' => 'asset_name', 'label' => 'نام دارایی'],
                ['key' => 'start_date', 'label' => 'تاریخ شروع'],
                ['key' => 'expected_return_date', 'label' => 'تاریخ بازگشت برنامه‌ریزی‌شده'],
                ['key' => 'days_overdue', 'label' => 'روزهای تأخیر تا تاریخ گزارش'],
                ['key' => 'status', 'label' => 'وضعیت'],
                ['key' => 'revision', 'label' => 'نسخه'],
            ],
            'query' => $query,
        ];
    }

    /**
     * Branch-scoped list of active contracts whose expected return falls
     * between the organization-local report date and the next seven days.
     *
     * Customer identity, private notes and financial values are intentionally
     * excluded from this operational reminder/export.
     *
     * @return array{
     *     asOf:string,
     *     windowEnd:string,
     *     columns:list<array{key:string,label:string}>,
     *     query:\Illuminate\Database\Query\Builder
     * }
     */
    public function upcomingContractsReportDefinition(
        Workspace $workspace,
        Branch $branch,
        User $actor,
    ): array {
        [$tenant, $lockedWorkspace, $lockedBranch, , $organization] = $this->context(
            $workspace,
            $branch,
            $actor,
            false,
        );

        $asOf = CarbonImmutable::now((string) $organization->timezone)->toDateString();
        $windowEnd = CarbonImmutable::parse($asOf, (string) $organization->timezone)
            ->addDays(7)
            ->toDateString();

        $query = DB::table('rental_contracts as contracts')
            ->join('rental_assets as assets', function ($join): void {
                $join->on('assets.id', '=', 'contracts.rental_asset_id')
                    ->on('assets.tenant_id', '=', 'contracts.tenant_id')
                    ->on('assets.workspace_id', '=', 'contracts.workspace_id')
                    ->on('assets.branch_id', '=', 'contracts.branch_id');
            })
            ->where('contracts.tenant_id', $tenant->getKey())
            ->where('contracts.workspace_id', $lockedWorkspace->getKey())
            ->where('contracts.branch_id', $lockedBranch->getKey())
            ->where('contracts.status', 'active')
            ->whereDate('contracts.expected_return_date', '>=', $asOf)
            ->whereDate('contracts.expected_return_date', '<=', $windowEnd)
            ->orderBy('contracts.expected_return_date')
            ->orderBy('contracts.contract_number')
            ->orderBy('contracts.id')
            ->select([
                'contracts.contract_number',
                'assets.asset_code',
                'assets.name as asset_name',
                'contracts.start_date',
                'contracts.expected_return_date',
                'contracts.status',
                'contracts.revision',
            ]);

        if ((clone $query)->count() > 25000) {
            throw ValidationException::withMessages([
                'report' => 'تعداد قراردادهای نزدیک به سررسید برای یک خروجی بیش از حد مجاز است.',
            ]);
        }

        return [
            'asOf' => $asOf,
            'windowEnd' => $windowEnd,
            'columns' => [
                ['key' => 'contract_number', 'label' => 'شماره قرارداد'],
                ['key' => 'asset_code', 'label' => 'کد دارایی'],
                ['key' => 'asset_name', 'label' => 'نام دارایی'],
                ['key' => 'start_date', 'label' => 'تاریخ شروع'],
                ['key' => 'expected_return_date', 'label' => 'موعد بازگشت'],
                ['key' => 'days_until_return', 'label' => 'روز تا موعد بازگشت'],
                ['key' => 'status', 'label' => 'وضعیت'],
                ['key' => 'revision', 'label' => 'نسخه'],
            ],
            'query' => $query,
        ];
    }

    public function contractReportDefinition(
        Workspace $workspace,
        Branch $branch,
        User $actor,
        string $from,
        string $to,
    ): array {
        [$tenant, $lockedWorkspace, $lockedBranch, $role] = $this->context($workspace, $branch, $actor, false);

        $canViewFinance = $this->permissions->allows($role, 'finance.view', (int) $lockedWorkspace->getKey())
            || $this->permissions->allows($role, 'finance.manage', (int) $lockedWorkspace->getKey());
        $canManage = false;
        if ($this->permissions->allows($role, 'rental.manage', (int) $lockedWorkspace->getKey())) {
            try {
                $this->permissions->assert($role, 'rental.manage', (int) $lockedWorkspace->getKey());
                $canManage = true;
            } catch (AuthorizationException) {
                // Export follows the same privacy projection as the Workspace rental read model.
            }
        }

        $columns = [
            ['key' => 'contract_number', 'label' => 'شماره قرارداد'],
            ['key' => 'asset_code', 'label' => 'کد دارایی'],
            ['key' => 'asset_name', 'label' => 'نام دارایی'],
        ];
        $select = [
            'c.contract_number as contract_number',
            'a.asset_code as asset_code',
            'a.name as asset_name',
            'c.start_date as start_date',
            'c.expected_return_date as expected_return_date',
            'c.returned_at as returned_at',
            'c.status as status',
            'c.rental_days as rental_days',
            'c.late_days as late_days',
            'c.currency as currency',
        ];

        if ($canManage) {
            $columns[] = ['key' => 'customer_name', 'label' => 'نام مشتری'];
            $columns[] = ['key' => 'customer_phone', 'label' => 'تلفن مشتری'];
            $select[] = 'c.customer_name as customer_name';
            $select[] = 'c.customer_phone as customer_phone';
        }

        array_push(
            $columns,
            ['key' => 'start_date', 'label' => 'تاریخ شروع'],
            ['key' => 'expected_return_date', 'label' => 'تاریخ بازگشت برنامه‌ریزی‌شده'],
            ['key' => 'returned_at', 'label' => 'تاریخ بازگشت واقعی'],
            ['key' => 'status', 'label' => 'وضعیت'],
            ['key' => 'rental_days', 'label' => 'روزهای اجاره'],
            ['key' => 'late_days', 'label' => 'روزهای تأخیر'],
            ['key' => 'currency', 'label' => 'ارز'],
        );

        if ($canViewFinance) {
            foreach ([
                'daily_rate_snapshot' => 'نرخ روزانه',
                'security_deposit_amount' => 'سپرده تضمین',
                'deposit_received_amount' => 'سپرده دریافتی',
                'deposit_refundable_amount' => 'سپرده قابل استرداد',
                'rent_amount' => 'هزینه اجاره',
                'late_fee_amount' => 'هزینه دیرکرد',
                'damage_fee_amount' => 'هزینه خسارت',
                'total_charge' => 'جمع هزینه',
                'received_amount' => 'مبلغ دریافت‌شده',
                'outstanding_amount' => 'مانده',
            ] as $key => $label) {
                $columns[] = ['key' => $key, 'label' => $label];
                $select[] = 'c.'.$key.' as '.$key;
            }
        }

        $query = DB::table('rental_contracts as c')
            ->leftJoin('rental_assets as a', function ($join): void {
                $join->on('a.tenant_id', '=', 'c.tenant_id')
                    ->on('a.workspace_id', '=', 'c.workspace_id')
                    ->on('a.id', '=', 'c.rental_asset_id');
            })
            ->where('c.tenant_id', $tenant->getKey())
            ->where('c.workspace_id', $lockedWorkspace->getKey())
            ->where('c.branch_id', $lockedBranch->getKey())
            ->whereDate('c.start_date', '>=', $from)
            ->whereDate('c.start_date', '<=', $to)
            ->orderBy('c.start_date')
            ->orderBy('c.id')
            ->select($select);

        return ['columns' => $columns, 'query' => $query];
    }

    /**
     * Return a bounded, privacy-safe calendar projection for one month.
     *
     * @return array{month:string,items:list<array{id:int,type:string,title:string,assetName:?string,assetCode:?string,startDate:string,endDate:string,status:string,contractNumber:?string}>,truncated:bool}
     */
    public function calendarData(
        Workspace $workspace,
        Branch $branch,
        User $actor,
        string $month,
    ): array {
        [$tenant, $lockedWorkspace, $lockedBranch, $role] = $this->context($workspace, $branch, $actor, false);

        $monthStart = CarbonImmutable::createFromFormat('!Y-m-d', $month.'-01');
        if (! $monthStart) {
            throw ValidationException::withMessages(['month' => 'ماه انتخاب‌شده معتبر نیست.']);
        }
        $from = $monthStart->toDateString();
        $to = $monthStart->endOfMonth()->toDateString();

        $canManage = false;
        if ($this->permissions->allows($role, 'rental.manage', (int) $lockedWorkspace->getKey())) {
            try {
                $this->permissions->assert($role, 'rental.manage', (int) $lockedWorkspace->getKey());
                $canManage = true;
            } catch (AuthorizationException) {
                // In quota read-only mode the calendar keeps customer identities private.
            }
        }

        $bookings = RentalBooking::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->where('status', 'confirmed')
            ->whereDate('start_date', '<=', $to)
            ->whereDate('expected_return_date', '>=', $from)
            ->with('asset:id,tenant_id,workspace_id,asset_code,name')
            ->orderBy('start_date')
            ->limit(501)
            ->get();

        $contracts = RentalContract::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->where('status', 'active')
            ->whereDate('start_date', '<=', $to)
            ->whereDate('expected_return_date', '>=', $from)
            ->with('asset:id,tenant_id,workspace_id,asset_code,name')
            ->orderBy('start_date')
            ->limit(501)
            ->get();

        $maintenance = RentalMaintenanceRecord::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('branch_id', $lockedBranch->getKey())
            ->whereIn('status', ['scheduled', 'in_progress'])
            ->whereDate('starts_on', '<=', $to)
            ->whereDate('ends_on', '>=', $from)
            ->with('asset:id,tenant_id,workspace_id,asset_code,name')
            ->orderBy('starts_on')
            ->limit(501)
            ->get();

        $items = [];
        foreach ($bookings as $booking) {
            $items[] = [
                'id' => (int) $booking->getKey(),
                'type' => 'booking',
                'title' => $canManage ? (string) $booking->customer_name : 'مشتری (اطلاعات محدود)',
                'assetName' => $booking->asset?->name,
                'assetCode' => $booking->asset?->asset_code,
                'startDate' => $booking->start_date->toDateString(),
                'endDate' => $booking->expected_return_date->toDateString(),
                'status' => 'confirmed',
                'contractNumber' => null,
            ];
        }
        foreach ($contracts as $contract) {
            $items[] = [
                'id' => (int) $contract->getKey(),
                'type' => 'contract',
                'title' => $canManage ? (string) $contract->customer_name : 'مشتری (اطلاعات محدود)',
                'assetName' => $contract->asset?->name,
                'assetCode' => $contract->asset?->asset_code,
                'startDate' => $contract->start_date->toDateString(),
                'endDate' => $contract->expected_return_date->toDateString(),
                'status' => 'active',
                'contractNumber' => (string) $contract->contract_number,
            ];
        }
        foreach ($maintenance as $record) {
            $items[] = [
                'id' => (int) $record->getKey(),
                'type' => 'maintenance',
                'title' => $record->title,
                'assetName' => $record->asset?->name,
                'assetCode' => $record->asset?->asset_code,
                'startDate' => $record->starts_on->toDateString(),
                'endDate' => $record->ends_on->toDateString(),
                'status' => (string) $record->status,
                'contractNumber' => null,
            ];
        }

        usort($items, static fn (array $left, array $right): int => [$left['startDate'], $left['type'], $left['id']] <=> [$right['startDate'], $right['type'], $right['id']]);

        return [
            'month' => $month,
            'items' => array_slice($items, 0, 500),
            'truncated' => count($items) > 500
                || $bookings->count() > 500
                || $contracts->count() > 500
                || $maintenance->count() > 500,
        ];
    }

    /**
     * Resolve the active Rental pack's validated settings, preserving defaults for
     * pre-upgrade installations and keeping the JSON document non-executable.
     *
     * @return array{defaultBookingDurationDays:int,calendarStartDay:string}
     */
    private function rentalPreferences(Tenant $tenant, Workspace $workspace): array
    {
        $installation = IndustryPackInstallation::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('pack_id', 'commercial.rental_goods')
            ->where('status', 'active')
            ->first();

        $stored = is_array($installation?->settings) ? $installation->settings : [];

        try {
            $settings = IndustryPackSettingsSchemaRegistry::normalize('rental.operations', $stored);
        } catch (\InvalidArgumentException) {
            $settings = IndustryPackSettingsSchemaRegistry::defaults('rental.operations');
        }

        return [
            'defaultBookingDurationDays' => (int) $settings['default_booking_duration_days'],
            'calendarStartDay' => (string) $settings['calendar_start_day'],
        ];
    }

    public function createAsset(Workspace $workspace, Branch $branch, User $actor, array $data): RentalAsset
    {
        return DB::transaction(function () use ($workspace, $branch, $actor, $data): RentalAsset {
            [$tenant, $lockedWorkspace, $lockedBranch, $role] = $this->context($workspace, $branch, $actor, true);
            $this->permissions->assert($role, 'finance.manage', (int) $lockedWorkspace->getKey());
            $code = strtoupper(trim((string) ($data['asset_code'] ?? '')));
            if (preg_match('/^[A-Z0-9][A-Z0-9._\/-]{0,63}$/D', $code) !== 1) {
                throw ValidationException::withMessages(['asset_code' => 'شناسه کالا فقط می‌تواند شامل حروف لاتین، عدد و . _ / - باشد.']);
            }

            $currency = $this->organizationCurrency($tenant, $lockedWorkspace);
            $dailyRate = $this->money($data['daily_rate'] ?? null, $tenant, $lockedWorkspace, 'daily_rate');
            $lateFee = $this->money($data['late_fee_per_day'] ?? '0', $tenant, $lockedWorkspace, 'late_fee_per_day');
            $deposit = $this->money($data['security_deposit_amount'] ?? '0', $tenant, $lockedWorkspace, 'security_deposit_amount');
            $this->positive($dailyRate, 'daily_rate');

            $asset = RentalAsset::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $lockedBranch->getKey(),
                'created_by' => $actor->getKey(),
                'asset_code' => $code,
                'name' => $this->requiredText($data['name'] ?? null, 'name', 160),
                'category' => $this->requiredText($data['category'] ?? null, 'category', 100),
                'serial_number' => $this->nullableText($data['serial_number'] ?? null, 120),
                'daily_rate' => $dailyRate,
                'late_fee_per_day' => $lateFee,
                'security_deposit_amount' => $deposit,
                'currency' => $currency,
                'status' => 'available',
                'asset_condition' => 'good',
                'location' => $this->nullableText($data['location'] ?? null, 160),
                'notes' => $this->nullableText($data['notes'] ?? null, 2000),
                'revision' => 1,
            ]);

            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'asset', (int) $asset->getKey(), (int) $asset->revision,
                'registered', null, 'available',
                ['asset_code' => $code, 'daily_rate' => $dailyRate, 'currency' => $currency],
                'rental-asset-created-'.$asset->getKey(),
                (int) $asset->getKey(), null, null,
            );

            return $asset->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function updateAsset(
        Workspace $workspace,
        Branch $branch,
        RentalAsset $asset,
        User $actor,
        array $data,
    ): RentalAsset {
        return DB::transaction(function () use ($workspace, $branch, $asset, $actor, $data): RentalAsset {
            [$tenant, $lockedWorkspace, $lockedBranch, $role] = $this->context($workspace, $branch, $actor, true);
            $lockedAsset = RentalAsset::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey($asset->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $expectedRevision = (int) ($data['revision'] ?? 0);
            if ($expectedRevision !== (int) $lockedAsset->revision) {
                throw ValidationException::withMessages(['revision' => 'اطلاعات کالا تغییر کرده است؛ صفحه را تازه‌سازی کنید.']);
            }

            $currency = $this->organizationCurrency($tenant, $lockedWorkspace);
            $changes = [];
            foreach (['name' => 160, 'category' => 100, 'serial_number' => 120, 'location' => 160, 'notes' => 2000] as $field => $max) {
                if (array_key_exists($field, $data)) {
                    $changes[$field] = $field === 'name' || $field === 'category'
                        ? $this->requiredText($data[$field], $field, $max)
                        : $this->nullableText($data[$field], $max);
                }
            }
            if (array_intersect(['daily_rate', 'late_fee_per_day', 'security_deposit_amount'], array_keys($data)) !== []) {
                $this->permissions->assert($role, 'finance.manage', (int) $lockedWorkspace->getKey());
            }

            foreach (['daily_rate', 'late_fee_per_day', 'security_deposit_amount'] as $field) {
                if (array_key_exists($field, $data)) {
                    $changes[$field] = $this->money($data[$field], $tenant, $lockedWorkspace, $field);
                }
            }
            if (isset($changes['daily_rate'])) {
                $this->positive($changes['daily_rate'], 'daily_rate');
            }

            if ($changes === []) {
                return $lockedAsset;
            }

            $oldStatus = $lockedAsset->status;
            $lockedAsset->forceFill([
                ...$changes,
                'revision' => (int) $lockedAsset->revision + 1,
            ])->save();

            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'asset', (int) $lockedAsset->getKey(), (int) $lockedAsset->revision,
                'updated', $oldStatus, $lockedAsset->status,
                ['changed_fields' => array_keys($changes), 'currency' => $currency],
                'rental-asset-updated-'.$lockedAsset->getKey().'-'.$lockedAsset->revision,
                (int) $lockedAsset->getKey(), null, null,
            );

            return $lockedAsset->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function transitionAsset(
        Workspace $workspace,
        Branch $branch,
        RentalAsset $asset,
        User $actor,
        array $data,
    ): RentalAsset {
        return DB::transaction(function () use ($workspace, $branch, $asset, $actor, $data): RentalAsset {
            [$tenant, $lockedWorkspace, $lockedBranch] = $this->context($workspace, $branch, $actor, true);
            $lockedAsset = RentalAsset::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey($asset->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $expectedRevision = (int) ($data['revision'] ?? 0);
            if ($expectedRevision !== (int) $lockedAsset->revision) {
                throw ValidationException::withMessages(['revision' => 'وضعیت کالا تغییر کرده است؛ صفحه را تازه‌سازی کنید.']);
            }

            $nextStatus = $this->enum($data['status'] ?? null, ['available', 'maintenance', 'retired'], 'status');
            $reason = $this->requiredText($data['reason'] ?? null, 'reason', 500);
            $condition = $this->enum(
                $data['asset_condition'] ?? $lockedAsset->asset_condition,
                ['good', 'fair', 'damaged', 'maintenance'],
                'asset_condition',
            );

            $key = $this->idempotencyKey($data['idempotency_key'] ?? null);
            $eventPayload = ['reason' => $reason, 'asset_condition' => $condition];
            if ($this->eventReplay(
                $tenant,
                $lockedWorkspace,
                $key,
                'asset',
                (int) $lockedAsset->getKey(),
                'status_changed',
                $eventPayload,
            )) {
                return $lockedAsset;
            }

            if ($lockedAsset->status === 'rented' || $lockedAsset->status === 'retired') {
                throw ValidationException::withMessages(['status' => 'کالای اجاره‌شده یا بازنشسته مستقیماً قابل تغییر وضعیت نیست.']);
            }

            if ($nextStatus === 'available' && $condition !== 'good') {
                throw ValidationException::withMessages(['asset_condition' => 'برای فعال‌کردن دوباره کالا، وضعیت سلامت باید مناسب باشد.']);
            }

            if ($nextStatus === 'available'
                && RentalMaintenanceRecord::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('branch_id', $lockedBranch->getKey())
                    ->where('rental_asset_id', $lockedAsset->getKey())
                    ->where('status', 'in_progress')
                    ->exists()) {
                throw ValidationException::withMessages(['status' => 'تا زمان تکمیل تعمیر فعال، دارایی قابل بازگردانی به وضعیت آماده اجاره نیست.']);
            }

            if (in_array($nextStatus, ['maintenance', 'retired'], true)) {
                $hasBooking = RentalBooking::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('rental_asset_id', $lockedAsset->getKey())
                    ->where('status', 'confirmed')
                    ->exists();
                $hasContract = RentalContract::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('rental_asset_id', $lockedAsset->getKey())
                    ->where('status', 'active')
                    ->exists();

                if ($hasBooking || $hasContract) {
                    throw ValidationException::withMessages(['status' => 'تا زمان لغو رزروهای آینده یا بستن قرارداد فعال، خروج کالا از چرخه مجاز نیست.']);
                }
            }

            $previous = $lockedAsset->status;
            if ($previous === $nextStatus && $lockedAsset->asset_condition === $condition) {
                return $lockedAsset;
            }

            $lockedAsset->forceFill([
                'status' => $nextStatus,
                'asset_condition' => $condition,
                'revision' => (int) $lockedAsset->revision + 1,
            ])->save();

            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'asset', (int) $lockedAsset->getKey(), (int) $lockedAsset->revision,
                'status_changed', $previous, $nextStatus,
                $eventPayload,
                $key, (int) $lockedAsset->getKey(), null, null,
            );

            return $lockedAsset->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    /**
     * Transfer an available rental asset between two active branches of the same
     * Workspace. Existing operational commitments prevent a transfer.
     *
     * @param  array<string,mixed>  $data
     */
    public function transferAsset(
        Workspace $workspace,
        Branch $branch,
        RentalAsset $asset,
        User $actor,
        array $data,
    ): RentalAsset {
        return DB::transaction(function () use ($workspace, $branch, $asset, $actor, $data): RentalAsset {
            [$tenant, $lockedWorkspace, $lockedBranch] = $this->context($workspace, $branch, $actor, true);

            $destinationId = filter_var($data['destination_branch_id'] ?? null, FILTER_VALIDATE_INT);
            if ($destinationId === false || $destinationId < 1 || $destinationId === (int) $lockedBranch->getKey()) {
                throw ValidationException::withMessages([
                    'destination_branch_id' => 'شعبه مقصد باید معتبر و متفاوت از مبدأ باشد.',
                ]);
            }

            $reason = $this->requiredText($data['reason'] ?? null, 'reason', 500);
            $key = $this->idempotencyKey($data['idempotency_key'] ?? null);
            $eventPayload = [
                'from_branch_id' => (int) $lockedBranch->getKey(),
                'to_branch_id' => $destinationId,
                'reason' => $reason,
            ];

            if ($this->eventReplay(
                $tenant,
                $lockedWorkspace,
                $key,
                'asset',
                (int) $asset->getKey(),
                'asset_transferred',
                $eventPayload,
            )) {
                return RentalAsset::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->whereKey($asset->getKey())
                    ->firstOrFail();
            }

            $lockedAsset = RentalAsset::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey($asset->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) ($data['revision'] ?? 0) !== (int) $lockedAsset->revision) {
                throw ValidationException::withMessages([
                    'revision' => 'اطلاعات دارایی هم‌زمان تغییر کرده است؛ صفحه را تازه‌سازی کنید.',
                ]);
            }

            $targetBranch = Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('status', 'active')
                ->whereKey($destinationId)
                ->firstOrFail();

            $this->financialAuthorization->assertCanAccessBranch(
                $lockedWorkspace,
                $tenant,
                $actor,
                (int) $targetBranch->getKey(),
            );

            $targetViewer = DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $targetBranch->getKey())
                ->where('user_id', $actor->getKey())
                ->where('role', 'viewer')
                ->where('status', 'active')
                ->exists();

            if ($targetViewer) {
                throw new AuthorizationException('نقش مشاهده‌گر شعبه مقصد اجازه انتقال دارایی را ندارد.');
            }

            if ($lockedAsset->status !== 'available' || $lockedAsset->asset_condition !== 'good') {
                throw ValidationException::withMessages([
                    'asset' => 'فقط دارایی آماده و سالم قابل انتقال است.',
                ]);
            }

            $hasConfirmedBooking = RentalBooking::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('rental_asset_id', $lockedAsset->getKey())
                ->where('status', 'confirmed')
                ->exists();
            $hasActiveContract = RentalContract::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('rental_asset_id', $lockedAsset->getKey())
                ->where('status', 'active')
                ->exists();
            $hasActiveMaintenance = RentalMaintenanceRecord::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('rental_asset_id', $lockedAsset->getKey())
                ->whereIn('status', ['scheduled', 'in_progress'])
                ->exists();

            if ($hasConfirmedBooking || $hasActiveContract || $hasActiveMaintenance) {
                throw ValidationException::withMessages([
                    'asset' => 'دارایی دارای رزرو تأییدشده، قرارداد فعال یا تعمیر برنامه‌ریزی‌شده است و تا تعیین تکلیف قابل انتقال نیست.',
                ]);
            }

            $fromBranchId = (int) $lockedBranch->getKey();
            $lockedAsset->forceFill([
                'branch_id' => $targetBranch->getKey(),
                'revision' => (int) $lockedAsset->revision + 1,
            ])->save();

            $this->recordEvent(
                $tenant,
                $lockedWorkspace,
                $lockedBranch,
                $actor,
                'asset',
                (int) $lockedAsset->getKey(),
                (int) $lockedAsset->revision,
                'asset_transferred',
                $lockedAsset->status,
                $lockedAsset->status,
                [
                    ...$eventPayload,
                    'from_branch_name' => (string) $lockedBranch->name,
                    'to_branch_name' => (string) $targetBranch->name,
                ],
                $key,
                (int) $lockedAsset->getKey(),
                null,
                null,
            );

            return $lockedAsset->refresh();
        });
    }

    public function createBooking(Workspace $workspace, Branch $branch, User $actor, array $data): RentalBooking
    {
        return DB::transaction(function () use ($workspace, $branch, $actor, $data): RentalBooking {
            [$tenant, $lockedWorkspace, $lockedBranch, $role, $organization] = $this->context($workspace, $branch, $actor, true);
            $this->permissions->assert($role, 'finance.manage', (int) $lockedWorkspace->getKey());
            $assetId = (int) ($data['rental_asset_id'] ?? 0);
            $start = $this->date($data['start_date'] ?? null, 'start_date');
            $end = $this->date($data['expected_return_date'] ?? null, 'expected_return_date');
            if ($start >= $end) {
                throw ValidationException::withMessages(['expected_return_date' => 'تاریخ بازگشت باید بعد از تاریخ شروع باشد.']);
            }
            $today = CarbonImmutable::now((string) $organization->timezone)->toDateString();
            if ($start < $today) {
                throw ValidationException::withMessages(['start_date' => 'تاریخ شروع رزرو نمی‌تواند در گذشته باشد.']);
            }

            $customerName = $this->requiredText($data['customer_name'] ?? null, 'customer_name', 180);
            $customerPartyId = isset($data['customer_party_id']) && $data['customer_party_id'] !== ''
                ? (int) $data['customer_party_id']
                : null;
            $customer = $customerPartyId === null
                ? null
                : DB::table('operations_parties')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('id', $customerPartyId)
                    ->where('type', 'customer')
                    ->where('status', 'active')
                    ->first(['id', 'name', 'phone', 'email']);

            if ($customerPartyId !== null && ! $customer) {
                throw ValidationException::withMessages(['customer_party_id' => 'مشتری انتخاب‌شده فعال یا متعلق به همین فضای کاری نیست.']);
            }
            if ($customer) {
                $customerName = (string) $customer->name;
            }

            $payload = [
                'rental_asset_id' => $assetId,
                'customer_party_id' => $customerPartyId,
                'customer_name' => $customerName,
                'customer_phone' => $customer?->phone ?? $this->nullableText($data['customer_phone'] ?? null, 40),
                'customer_email' => $customer?->email ?? $this->nullableText($data['customer_email'] ?? null, 190),
                'start_date' => $start,
                'expected_return_date' => $end,
                'notes' => $this->nullableText($data['notes'] ?? null, 2000),
            ];
            $idempotencyKey = $this->idempotencyKey($data['idempotency_key'] ?? null);
            $payloadHash = $this->payloadHash($payload);

            $existing = RentalBooking::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه برای رزرو دیگری استفاده شده است.']);
                }

                return $existing;
            }

            $asset = RentalAsset::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey($assetId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($asset->status, ['available', 'rented'], true)) {
                throw ValidationException::withMessages(['rental_asset_id' => 'این کالا در حال حاضر قابل رزرو نیست.']);
            }

            $overlappingBooking = RentalBooking::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('rental_asset_id', $asset->getKey())
                ->where('status', 'confirmed')
                ->whereDate('start_date', '<', $end)
                ->whereDate('expected_return_date', '>', $start)
                ->exists();
            $overlappingContract = RentalContract::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('rental_asset_id', $asset->getKey())
                ->where('status', 'active')
                ->whereDate('start_date', '<', $end)
                ->whereDate('expected_return_date', '>', $start)
                ->exists();
            $overlappingMaintenance = RentalMaintenanceRecord::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->where('rental_asset_id', $asset->getKey())
                ->whereIn('status', ['scheduled', 'in_progress'])
                ->whereDate('starts_on', '<', $end)
                ->whereDate('ends_on', '>=', $start)
                ->exists();

            if ($overlappingBooking || $overlappingContract || $overlappingMaintenance) {
                throw ValidationException::withMessages(['rental_asset_id' => 'این کالا در بازه انتخاب‌شده قبلاً رزرو، اجاره یا برای تعمیر/بازرسی برنامه‌ریزی شده است.']);
            }

            $booking = RentalBooking::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $lockedBranch->getKey(),
                'rental_asset_id' => $asset->getKey(),
                'customer_party_id' => $customerPartyId,
                'created_by' => $actor->getKey(),
                'customer_name' => $customerName,
                'customer_phone' => $payload['customer_phone'],
                'customer_email' => $payload['customer_email'],
                'start_date' => $start,
                'expected_return_date' => $end,
                'daily_rate_snapshot' => (string) $asset->daily_rate,
                'late_fee_per_day_snapshot' => (string) $asset->late_fee_per_day,
                'security_deposit_snapshot' => (string) $asset->security_deposit_amount,
                'currency' => (string) $organization->currency,
                'status' => 'confirmed',
                'notes' => $payload['notes'],
                'revision' => 1,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
            ]);

            $asset->forceFill(['revision' => (int) $asset->revision + 1])->save();
            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'booking', (int) $booking->getKey(), 1, 'created', null, 'confirmed',
                ['asset_id' => (int) $asset->getKey(), 'start_date' => $start, 'expected_return_date' => $end],
                $idempotencyKey, (int) $asset->getKey(), (int) $booking->getKey(), null,
            );
            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'asset', (int) $asset->getKey(), (int) $asset->revision, 'booking_added',
                $asset->status, $asset->status, ['booking_id' => (int) $booking->getKey()],
                'rental-booking-asset-'.$booking->getKey(),
                (int) $asset->getKey(), null, null,
            );

            return $booking->refresh();
        });
    }

    public function cancelBooking(
        Workspace $workspace,
        Branch $branch,
        RentalBooking $booking,
        User $actor,
        array $data,
    ): RentalBooking {
        return DB::transaction(function () use ($workspace, $branch, $booking, $actor, $data): RentalBooking {
            [$tenant, $lockedWorkspace, $lockedBranch] = $this->context($workspace, $branch, $actor, true);
            $lockedBooking = RentalBooking::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey($booking->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $reason = $this->requiredText($data['reason'] ?? null, 'reason', 500);
            $key = $this->idempotencyKey($data['idempotency_key'] ?? null);
            $payload = ['reason' => $reason, 'booking_id' => (int) $lockedBooking->getKey()];
            if ($this->eventReplay($tenant, $lockedWorkspace, $key, 'booking', (int) $lockedBooking->getKey(), 'cancelled', $payload)) {
                return $lockedBooking;
            }
            if ($lockedBooking->status !== 'confirmed') {
                throw ValidationException::withMessages(['booking' => 'فقط رزرو تأییدشده و تبدیل‌نشده قابل لغو است.']);
            }

            $from = $lockedBooking->status;
            $lockedBooking->forceFill([
                'status' => 'cancelled',
                'revision' => (int) $lockedBooking->revision + 1,
            ])->save();

            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'booking', (int) $lockedBooking->getKey(), (int) $lockedBooking->revision,
                'cancelled', $from, 'cancelled', $payload, $key,
                (int) $lockedBooking->rental_asset_id, (int) $lockedBooking->getKey(), null,
            );

            return $lockedBooking->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function handover(
        Workspace $workspace,
        Branch $branch,
        RentalBooking $booking,
        User $actor,
        array $data,
    ): RentalContract {
        return DB::transaction(function () use ($workspace, $branch, $booking, $actor, $data): RentalContract {
            [$tenant, $lockedWorkspace, $lockedBranch, $role, $organization] = $this->context($workspace, $branch, $actor, true);
            $this->permissions->assert($role, 'finance.manage', (int) $lockedWorkspace->getKey());
            $lockedBooking = RentalBooking::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey($booking->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $idempotencyKey = $this->idempotencyKey($data['idempotency_key'] ?? null);
            $condition = $this->enum($data['handover_condition'] ?? 'good', ['good', 'fair', 'damaged'], 'handover_condition');
            $notes = $this->nullableText($data['handover_notes'] ?? null, 2000);
            $accountId = isset($data['deposit_financial_account_id']) && $data['deposit_financial_account_id'] !== ''
                ? (int) $data['deposit_financial_account_id']
                : null;
            if ($accountId !== null && $accountId < 1) {
                throw ValidationException::withMessages(['deposit_financial_account_id' => 'حساب مالی انتخاب‌شده معتبر نیست.']);
            }
            $payload = [
                'booking_id' => (int) $lockedBooking->getKey(),
                'condition' => $condition,
                'notes' => $notes,
                'deposit_financial_account_id' => $accountId,
            ];
            $payloadHash = $this->payloadHash($payload);

            $existing = RentalContract::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('rental_booking_id', $lockedBooking->getKey())
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ((string) $existing->idempotency_key !== $idempotencyKey
                    || ! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['booking' => 'برای این رزرو قبلاً قرارداد دیگری ایجاد شده است.']);
                }

                return $existing;
            }

            if ($lockedBooking->status !== 'confirmed') {
                throw ValidationException::withMessages(['booking' => 'فقط رزرو تأییدشده قابل تحویل و تبدیل به قرارداد است.']);
            }

            $asset = RentalAsset::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey($lockedBooking->rental_asset_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($asset->status !== 'available') {
                throw ValidationException::withMessages(['rental_asset_id' => 'کالا برای تحویل آماده نیست.']);
            }

            $today = CarbonImmutable::now((string) $organization->timezone)->toDateString();
            if ($today < $lockedBooking->start_date->toDateString()
                || $today >= $lockedBooking->expected_return_date->toDateString()) {
                throw ValidationException::withMessages(['booking' => 'تحویل باید در بازه رزرو انجام شود.']);
            }

            $deposit = (string) $lockedBooking->security_deposit_snapshot;

            if (Decimal::compare($deposit, '0') > 0 && $accountId === null) {
                throw ValidationException::withMessages(['deposit_financial_account_id' => 'برای دریافت سپرده، انتخاب حساب مالی الزامی است.']);
            }

            $contractNumber = 'RNT-'.$today.'-'.$lockedBooking->getKey();
            $contract = RentalContract::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $lockedBranch->getKey(),
                'rental_asset_id' => $asset->getKey(),
                'rental_booking_id' => $lockedBooking->getKey(),
                'customer_party_id' => $lockedBooking->customer_party_id,
                'created_by' => $actor->getKey(),
                'contract_number' => $contractNumber,
                'customer_name' => $lockedBooking->customer_name,
                'customer_phone' => $lockedBooking->customer_phone,
                'customer_email' => $lockedBooking->customer_email,
                'start_date' => $today,
                'expected_return_date' => $lockedBooking->expected_return_date->toDateString(),
                'handed_over_at' => now(),
                'handover_condition' => $condition,
                'handover_notes' => $notes,
                'daily_rate_snapshot' => (string) $lockedBooking->daily_rate_snapshot,
                'late_fee_per_day_snapshot' => (string) $lockedBooking->late_fee_per_day_snapshot,
                'security_deposit_amount' => $deposit,
                'deposit_received_amount' => '0.0000',
                'deposit_applied_amount' => '0.0000',
                'deposit_refundable_amount' => '0.0000',
                'deposit_financial_account_id' => $accountId,
                'deposit_ledger_entry_id' => null,
                'settlement_ledger_entry_id' => null,
                'rental_days' => 0,
                'late_days' => 0,
                'rent_amount' => '0.0000',
                'late_fee_amount' => '0.0000',
                'damage_fee_amount' => '0.0000',
                'total_charge' => '0.0000',
                'received_amount' => '0.0000',
                'outstanding_amount' => '0.0000',
                'currency' => $lockedBooking->currency,
                'status' => 'active',
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'revision' => 1,
            ]);

            if (Decimal::compare($deposit, '0') > 0) {
                $depositEntryId = $this->financial->postDeposit(
                    $lockedWorkspace,
                    $actor,
                    (int) $lockedBranch->getKey(),
                    (int) $accountId,
                    $deposit,
                    (string) $lockedBooking->currency,
                    (int) $contract->getKey(),
                    'rental.contract.deposit.'.$contract->getKey(),
                );
                $contract->forceFill([
                    'deposit_received_amount' => $deposit,
                    'deposit_refundable_amount' => $deposit,
                    'deposit_ledger_entry_id' => $depositEntryId,
                ])->save();
            }

            $lockedBooking->forceFill([
                'status' => 'converted',
                'revision' => (int) $lockedBooking->revision + 1,
            ])->save();
            $asset->forceFill([
                'status' => 'rented',
                'revision' => (int) $asset->revision + 1,
            ])->save();

            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'booking', (int) $lockedBooking->getKey(), (int) $lockedBooking->revision,
                'converted', 'confirmed', 'converted',
                ['contract_id' => (int) $contract->getKey()], 'rental-booking-handover-'.$contract->getKey(),
                (int) $lockedBooking->rental_asset_id, (int) $lockedBooking->getKey(), null,
            );
            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'asset', (int) $asset->getKey(), (int) $asset->revision,
                'handed_over', 'available', 'rented',
                ['contract_id' => (int) $contract->getKey()], 'rental-asset-handover-'.$contract->getKey(),
                (int) $asset->getKey(), (int) $lockedBooking->getKey(), (int) $contract->getKey(),
            );
            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'contract', (int) $contract->getKey(), 1,
                'handed_over', null, 'active', $payload, $idempotencyKey,
                (int) $asset->getKey(), (int) $lockedBooking->getKey(), (int) $contract->getKey(),
            );

            return $contract->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function returnContract(
        Workspace $workspace,
        Branch $branch,
        RentalContract $contract,
        User $actor,
        array $data,
    ): RentalContract {
        return DB::transaction(function () use ($workspace, $branch, $contract, $actor, $data): RentalContract {
            [$tenant, $lockedWorkspace, $lockedBranch, $role, $organization] = $this->context($workspace, $branch, $actor, true);
            $this->permissions->assert($role, 'finance.manage', (int) $lockedWorkspace->getKey());
            $lockedContract = RentalContract::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey($contract->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $returnDate = $this->date($data['actual_return_date'] ?? null, 'actual_return_date');
            $today = CarbonImmutable::now((string) $organization->timezone)->toDateString();
            if ($returnDate > $today) {
                throw ValidationException::withMessages(['actual_return_date' => 'تاریخ بازگشت واقعی نمی‌تواند در آینده باشد.']);
            }
            $condition = $this->enum($data['return_condition'] ?? 'good', ['good', 'damaged', 'maintenance'], 'return_condition');
            $returnNotes = $this->nullableText($data['return_notes'] ?? null, 2000);
            $damage = $this->money($data['damage_fee_amount'] ?? '0', $tenant, $lockedWorkspace, 'damage_fee_amount');
            $damageReason = $this->nullableText($data['damage_reason'] ?? null, 500);
            if (Decimal::compare($damage, '0') > 0 && $damageReason === null) {
                throw ValidationException::withMessages(['damage_reason' => 'برای ثبت هزینه خسارت، شرح آن الزامی است.']);
            }
            $idempotencyKey = $this->idempotencyKey($data['idempotency_key'] ?? null);
            $payload = [
                'contract_id' => (int) $lockedContract->getKey(),
                'actual_return_date' => $returnDate,
                'return_condition' => $condition,
                'return_notes' => $returnNotes,
                'damage_fee_amount' => $damage,
                'damage_reason' => $damageReason,
            ];

            if ($this->eventReplay($tenant, $lockedWorkspace, $idempotencyKey, 'contract', (int) $lockedContract->getKey(), 'returned', $payload)) {
                return $lockedContract;
            }
            if ($lockedContract->status !== 'active') {
                throw ValidationException::withMessages(['contract' => 'این قرارداد قبلاً بسته شده یا قابل بازگشت نیست.']);
            }

            $handoverDate = CarbonImmutable::parse($lockedContract->handed_over_at)->toDateString();
            if ($returnDate < $handoverDate) {
                throw ValidationException::withMessages(['actual_return_date' => 'تاریخ بازگشت نمی‌تواند قبل از تحویل کالا باشد.']);
            }

            $rentalDays = max(1, CarbonImmutable::parse($handoverDate)->diffInDays(CarbonImmutable::parse($returnDate)));
            $lateDays = $returnDate > $lockedContract->expected_return_date->toDateString()
                ? CarbonImmutable::parse($lockedContract->expected_return_date)->diffInDays(CarbonImmutable::parse($returnDate))
                : 0;
            $rent = $this->money(
                Decimal::multiply((string) $lockedContract->daily_rate_snapshot, (string) $rentalDays),
                $tenant,
                $lockedWorkspace,
                'rent_amount',
            );
            $late = $this->money(
                Decimal::multiply((string) $lockedContract->late_fee_per_day_snapshot, (string) $lateDays),
                $tenant,
                $lockedWorkspace,
                'late_fee_amount',
            );
            $total = Decimal::add(Decimal::add($rent, $late), $damage);
            $depositReceived = (string) $lockedContract->deposit_received_amount;
            $depositApplied = Decimal::compare($depositReceived, $total) >= 0 ? $total : $depositReceived;
            $refundable = Decimal::subtract($depositReceived, $depositApplied);
            $outstanding = Decimal::subtract($total, $depositApplied);
            $penalties = Decimal::add($late, $damage);

            $journalId = $this->financial->postReturnSettlement(
                $lockedWorkspace,
                $actor,
                (int) $lockedBranch->getKey(),
                (int) $lockedContract->getKey(),
                $depositApplied,
                $outstanding,
                $rent,
                $penalties,
                (string) $lockedContract->currency,
                'rental.contract.return.'.$lockedContract->getKey(),
            );

            $oldContractStatus = $lockedContract->status;
            $lockedContract->forceFill([
                'returned_at' => CarbonImmutable::parse($returnDate)->endOfDay(),
                'return_condition' => $condition,
                'return_notes' => $returnNotes,
                'rental_days' => $rentalDays,
                'late_days' => $lateDays,
                'rent_amount' => $rent,
                'late_fee_amount' => $late,
                'damage_fee_amount' => $damage,
                'total_charge' => $total,
                'deposit_applied_amount' => $depositApplied,
                'deposit_refundable_amount' => $refundable,
                'outstanding_amount' => $outstanding,
                'settlement_ledger_entry_id' => $journalId,
                'status' => 'returned',
                'revision' => (int) $lockedContract->revision + 1,
            ])->save();

            $asset = RentalAsset::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey($lockedContract->rental_asset_id)
                ->lockForUpdate()
                ->firstOrFail();
            $assetStatus = $condition === 'good' ? 'available' : 'maintenance';
            $asset->forceFill([
                'status' => $assetStatus,
                'asset_condition' => $condition,
                'revision' => (int) $asset->revision + 1,
            ])->save();

            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'contract', (int) $lockedContract->getKey(), (int) $lockedContract->revision,
                'returned', $oldContractStatus, 'returned',
                [...$payload, 'rental_days' => $rentalDays, 'late_days' => $lateDays, 'rent_amount' => $rent,
                    'late_fee_amount' => $late, 'damage_fee_amount' => $damage,
                    'deposit_applied_amount' => $depositApplied, 'deposit_refundable_amount' => $refundable,
                    'outstanding_amount' => $outstanding, 'journal_entry_id' => $journalId],
                $idempotencyKey, (int) $lockedContract->rental_asset_id,
                (int) $lockedContract->rental_booking_id, (int) $lockedContract->getKey(),
            );
            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'asset', (int) $asset->getKey(), (int) $asset->revision,
                'returned', 'rented', $assetStatus,
                ['contract_id' => (int) $lockedContract->getKey()],
                'rental-asset-return-'.$lockedContract->getKey(),
                (int) $asset->getKey(), (int) $lockedContract->rental_booking_id, (int) $lockedContract->getKey(),
            );

            return $lockedContract->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function refundDeposit(
        Workspace $workspace,
        Branch $branch,
        RentalContract $contract,
        User $actor,
        array $data,
    ): RentalContract {
        return DB::transaction(function () use ($workspace, $branch, $contract, $actor, $data): RentalContract {
            [$tenant, $lockedWorkspace, $lockedBranch, $role] = $this->context($workspace, $branch, $actor, true);
            $this->permissions->assert($role, 'finance.manage', (int) $lockedWorkspace->getKey());
            $lockedContract = RentalContract::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey($contract->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $key = $this->idempotencyKey($data['idempotency_key'] ?? null);
            $amount = $this->money($data['amount'] ?? null, $tenant, $lockedWorkspace, 'amount');
            $accountId = (int) ($data['financial_account_id'] ?? 0);
            $note = $this->nullableText($data['note'] ?? null, 500);
            $payload = ['contract_id' => (int) $lockedContract->getKey(), 'amount' => $amount, 'account_id' => $accountId, 'note' => $note];
            $hash = $this->payloadHash($payload);

            $existing = RentalContractDepositRefund::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $key)
                ->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'شناسه استرداد برای درخواست دیگری استفاده شده است.']);
                }

                return $lockedContract;
            }

            if ($lockedContract->status !== 'returned' || Decimal::compare($lockedContract->deposit_refundable_amount, '0') <= 0) {
                throw ValidationException::withMessages(['contract' => 'برای این قرارداد سپرده قابل استردادی وجود ندارد.']);
            }
            $this->positive($amount, 'amount');
            if (Decimal::compare($amount, (string) $lockedContract->deposit_refundable_amount) > 0) {
                throw ValidationException::withMessages(['amount' => 'مبلغ استرداد از مانده سپرده بیشتر است.']);
            }

            $journalId = $this->financial->postDepositRefund(
                $lockedWorkspace, $actor, (int) $lockedBranch->getKey(), $accountId,
                (int) $lockedContract->getKey(), $amount, (string) $lockedContract->currency,
                'rental.contract.refund.'.$lockedContract->getKey().'.'.substr(hash('sha256', $key), 0, 32),
            );

            RentalContractDepositRefund::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $lockedBranch->getKey(),
                'rental_contract_id' => $lockedContract->getKey(),
                'financial_account_id' => $accountId,
                'journal_entry_id' => $journalId,
                'created_by' => $actor->getKey(),
                'amount' => $amount,
                'currency' => $lockedContract->currency,
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'note' => $note,
                'refunded_at' => now(),
            ]);

            $lockedContract->forceFill([
                'deposit_refundable_amount' => Decimal::subtract((string) $lockedContract->deposit_refundable_amount, $amount),
                'revision' => (int) $lockedContract->revision + 1,
            ])->save();

            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'contract', (int) $lockedContract->getKey(), (int) $lockedContract->revision,
                'deposit_refunded', 'returned', 'returned',
                ['amount' => $amount, 'journal_entry_id' => $journalId, 'note' => $note],
                $key, (int) $lockedContract->rental_asset_id,
                (int) $lockedContract->rental_booking_id, (int) $lockedContract->getKey(),
            );

            return $lockedContract->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function receiveBalance(
        Workspace $workspace,
        Branch $branch,
        RentalContract $contract,
        User $actor,
        array $data,
    ): RentalContract {
        return DB::transaction(function () use ($workspace, $branch, $contract, $actor, $data): RentalContract {
            [$tenant, $lockedWorkspace, $lockedBranch, $role] = $this->context($workspace, $branch, $actor, true);
            $this->permissions->assert($role, 'finance.manage', (int) $lockedWorkspace->getKey());
            $lockedContract = RentalContract::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey($contract->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $key = $this->idempotencyKey($data['idempotency_key'] ?? null);
            $amount = $this->money($data['amount'] ?? null, $tenant, $lockedWorkspace, 'amount');
            $accountId = (int) ($data['financial_account_id'] ?? 0);
            $note = $this->nullableText($data['note'] ?? null, 500);
            $payload = ['contract_id' => (int) $lockedContract->getKey(), 'amount' => $amount, 'account_id' => $accountId, 'note' => $note];
            $hash = $this->payloadHash($payload);

            $existing = RentalContractPayment::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $key)
                ->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'شناسه دریافت برای درخواست دیگری استفاده شده است.']);
                }

                return $lockedContract;
            }

            if ($lockedContract->status !== 'returned' || Decimal::compare($lockedContract->outstanding_amount, '0') <= 0) {
                throw ValidationException::withMessages(['contract' => 'مانده قابل دریافت برای این قرارداد وجود ندارد.']);
            }
            $this->positive($amount, 'amount');
            if (Decimal::compare($amount, (string) $lockedContract->outstanding_amount) > 0) {
                throw ValidationException::withMessages(['amount' => 'مبلغ دریافت از مانده قرارداد بیشتر است.']);
            }

            $journalId = $this->financial->postBalancePayment(
                $lockedWorkspace, $actor, (int) $lockedBranch->getKey(), $accountId,
                (int) $lockedContract->getKey(), $amount, (string) $lockedContract->currency,
                'rental.contract.payment.'.$lockedContract->getKey().'.'.substr(hash('sha256', $key), 0, 32),
            );

            RentalContractPayment::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $lockedBranch->getKey(),
                'rental_contract_id' => $lockedContract->getKey(),
                'financial_account_id' => $accountId,
                'journal_entry_id' => $journalId,
                'created_by' => $actor->getKey(),
                'amount' => $amount,
                'currency' => $lockedContract->currency,
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'note' => $note,
                'received_at' => now(),
            ]);

            $lockedContract->forceFill([
                'received_amount' => Decimal::add((string) $lockedContract->received_amount, $amount),
                'outstanding_amount' => Decimal::subtract((string) $lockedContract->outstanding_amount, $amount),
                'revision' => (int) $lockedContract->revision + 1,
            ])->save();

            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'contract', (int) $lockedContract->getKey(), (int) $lockedContract->revision,
                'balance_received', 'returned', 'returned',
                ['amount' => $amount, 'journal_entry_id' => $journalId, 'note' => $note],
                $key, (int) $lockedContract->rental_asset_id,
                (int) $lockedContract->rental_booking_id, (int) $lockedContract->getKey(),
            );

            return $lockedContract->refresh();
        });
    }

    /** @return array{0: Tenant, 1: Workspace, 2: Branch, 3: string, 4: object} */
    /** @param  array<string, mixed>  $data */
    public function createMaintenanceRecord(Workspace $workspace, Branch $branch, User $actor, array $data): RentalMaintenanceRecord
    {
        return DB::transaction(function () use ($workspace, $branch, $actor, $data): RentalMaintenanceRecord {
            [$tenant, $lockedWorkspace, $lockedBranch] = $this->context($workspace, $branch, $actor, true);
            $asset = RentalAsset::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey((int) ($data['rental_asset_id'] ?? 0))
                ->lockForUpdate()
                ->firstOrFail();

            if ($asset->status === 'retired') {
                throw ValidationException::withMessages(['rental_asset_id' => 'برای دارایی خارج‌شده از چرخه نمی‌توان برنامه تعمیر یا بازرسی ثبت کرد.']);
            }

            $payload = [
                'rental_asset_id' => (int) $asset->getKey(),
                'maintenance_type' => $this->enum($data['maintenance_type'] ?? null, RentalMaintenanceRecord::TYPES, 'maintenance_type'),
                'title' => $this->requiredText($data['title'] ?? null, 'title', 160),
                'priority' => $this->enum($data['priority'] ?? 'normal', ['low', 'normal', 'high'], 'priority'),
                'starts_on' => $this->date($data['starts_on'] ?? null, 'starts_on'),
                'ends_on' => $this->date($data['ends_on'] ?? null, 'ends_on'),
                'condition_before' => $this->enum($data['condition_before'] ?? $asset->asset_condition, ['good', 'fair', 'damaged', 'maintenance'], 'condition_before'),
                'external_reference' => $this->nullableText($data['external_reference'] ?? null, 120),
                'notes' => $this->nullableText($data['notes'] ?? null, 2000),
            ];
            if ($payload['starts_on'] > $payload['ends_on']) {
                throw ValidationException::withMessages(['ends_on' => 'پایان بازه نمی‌تواند پیش از شروع آن باشد.']);
            }

            $key = $this->idempotencyKey($data['idempotency_key'] ?? null);
            $hash = $this->payloadHash($payload);
            $existing = RentalMaintenanceRecord::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این شناسه قبلاً برای برنامه تعمیر یا بازرسی دیگری استفاده شده است.']);
                }

                return $existing->load('asset:id,tenant_id,workspace_id,asset_code,name');
            }

            $this->assertMaintenanceWindowAvailable($tenant, $lockedWorkspace, $lockedBranch, $asset, $payload['starts_on'], $payload['ends_on']);
            $record = RentalMaintenanceRecord::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $lockedBranch->getKey(),
                'created_by' => $actor->getKey(),
                ...$payload,
                'status' => 'scheduled',
                'asset_status_before' => null,
                'condition_after' => null,
                'completed_on' => null,
                'idempotency_key' => $key,
                'payload_hash' => $hash,
                'revision' => 1,
            ]);
            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'maintenance', (int) $record->getKey(), 1,
                'created', null, 'scheduled', $payload,
                $key, (int) $asset->getKey(), null, null,
            );

            return $record->load('asset:id,tenant_id,workspace_id,asset_code,name');
        });
    }

    /** @param  array<string, mixed>  $data */
    public function updateMaintenanceRecord(Workspace $workspace, Branch $branch, RentalMaintenanceRecord $record, User $actor, array $data): RentalMaintenanceRecord
    {
        return DB::transaction(function () use ($workspace, $branch, $record, $actor, $data): RentalMaintenanceRecord {
            [$tenant, $lockedWorkspace, $lockedBranch] = $this->context($workspace, $branch, $actor, true);
            $lockedRecord = RentalMaintenanceRecord::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey($record->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $asset = RentalAsset::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey($lockedRecord->rental_asset_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRecord->status !== 'scheduled') {
                throw ValidationException::withMessages(['status' => 'پس از شروع کار، مشخصات برنامه قابل ویرایش نیست؛ فقط وضعیت آن را ثبت کنید.']);
            }
            $changes = [];
            if (array_key_exists('title', $data)) {
                $changes['title'] = $this->requiredText($data['title'], 'title', 160);
            }
            if (array_key_exists('maintenance_type', $data)) {
                $changes['maintenance_type'] = $this->enum($data['maintenance_type'], RentalMaintenanceRecord::TYPES, 'maintenance_type');
            }
            if (array_key_exists('priority', $data)) {
                $changes['priority'] = $this->enum($data['priority'], ['low', 'normal', 'high'], 'priority');
            }
            if (array_key_exists('starts_on', $data)) {
                $changes['starts_on'] = $this->date($data['starts_on'], 'starts_on');
            }
            if (array_key_exists('ends_on', $data)) {
                $changes['ends_on'] = $this->date($data['ends_on'], 'ends_on');
            }
            if (array_key_exists('external_reference', $data)) {
                $changes['external_reference'] = $this->nullableText($data['external_reference'], 120);
            }
            if (array_key_exists('notes', $data)) {
                $changes['notes'] = $this->nullableText($data['notes'], 2000);
            }

            $startsOn = $changes['starts_on'] ?? $lockedRecord->starts_on->toDateString();
            $endsOn = $changes['ends_on'] ?? $lockedRecord->ends_on->toDateString();
            if ($startsOn > $endsOn) {
                throw ValidationException::withMessages(['ends_on' => 'پایان بازه نمی‌تواند پیش از شروع آن باشد.']);
            }

            $key = $this->idempotencyKey($data['idempotency_key'] ?? null);
            $payload = ['maintenance_record_id' => (int) $lockedRecord->getKey(), 'revision' => (int) ($data['revision'] ?? 0), 'changes' => $changes];
            if ($this->eventReplay($tenant, $lockedWorkspace, $key, 'maintenance', (int) $lockedRecord->getKey(), 'details_updated', $payload)) {
                return $lockedRecord->load('asset:id,tenant_id,workspace_id,asset_code,name');
            }
            if ((int) ($data['revision'] ?? 0) !== (int) $lockedRecord->revision) {
                throw ValidationException::withMessages(['revision' => 'برنامه تعمیر یا بازرسی تغییر کرده است؛ صفحه را تازه‌سازی کنید.']);
            }
            if ($changes === []) {
                throw ValidationException::withMessages(['details' => 'هیچ تغییری برای ثبت ارسال نشده است.']);
            }

            $this->assertMaintenanceWindowAvailable($tenant, $lockedWorkspace, $lockedBranch, $asset, $startsOn, $endsOn, (int) $lockedRecord->getKey());
            $lockedRecord->forceFill([...$changes, 'revision' => (int) $lockedRecord->revision + 1])->save();
            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'maintenance', (int) $lockedRecord->getKey(), (int) $lockedRecord->revision,
                'details_updated', 'scheduled', 'scheduled', $payload,
                $key, (int) $asset->getKey(), null, null,
            );

            return $lockedRecord->load('asset:id,tenant_id,workspace_id,asset_code,name');
        });
    }

    /** @param  array<string, mixed>  $data */
    public function transitionMaintenanceRecord(Workspace $workspace, Branch $branch, RentalMaintenanceRecord $record, User $actor, array $data): RentalMaintenanceRecord
    {
        return DB::transaction(function () use ($workspace, $branch, $record, $actor, $data): RentalMaintenanceRecord {
            [$tenant, $lockedWorkspace, $lockedBranch] = $this->context($workspace, $branch, $actor, true);
            $lockedRecord = RentalMaintenanceRecord::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey($record->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $asset = RentalAsset::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->whereKey($lockedRecord->rental_asset_id)
                ->lockForUpdate()
                ->firstOrFail();

            $nextStatus = $this->enum($data['status'] ?? null, ['in_progress', 'completed', 'cancelled'], 'status');
            $reason = $this->requiredText($data['reason'] ?? null, 'reason', 500);
            $conditionAfter = null;
            if (($data['condition_after'] ?? null) !== null && ($data['condition_after'] ?? '') !== '') {
                $conditionAfter = $this->enum($data['condition_after'], ['good', 'fair', 'damaged', 'maintenance'], 'condition_after');
            }
            $key = $this->idempotencyKey($data['idempotency_key'] ?? null);
            $payload = ['status' => $nextStatus, 'reason' => $reason, 'condition_after' => $conditionAfter];

            if ($this->eventReplay($tenant, $lockedWorkspace, $key, 'maintenance', (int) $lockedRecord->getKey(), 'status_changed', $payload)) {
                return $lockedRecord->load('asset:id,tenant_id,workspace_id,asset_code,name');
            }
            if ((int) ($data['revision'] ?? 0) !== (int) $lockedRecord->revision) {
                throw ValidationException::withMessages(['revision' => 'وضعیت برنامه تعمیر یا بازرسی تغییر کرده است؛ صفحه را تازه‌سازی کنید.']);
            }
            $allowed = ['scheduled' => ['in_progress', 'cancelled'], 'in_progress' => ['completed', 'cancelled']];
            if (! in_array($nextStatus, $allowed[$lockedRecord->status] ?? [], true)) {
                throw ValidationException::withMessages(['status' => 'انتقال وضعیت برنامه تعمیر یا بازرسی مجاز نیست.']);
            }
            if ($nextStatus === 'completed' && $conditionAfter === null) {
                throw ValidationException::withMessages(['condition_after' => 'ثبت وضعیت سلامت پس از پایان کار الزامی است.']);
            }

            if ($nextStatus === 'in_progress') {
                if (in_array($asset->status, ['rented', 'retired'], true)) {
                    throw ValidationException::withMessages(['status' => 'تا زمان آزاد شدن دارایی، شروع تعمیر یا بازرسی مجاز نیست.']);
                }
                $this->assertMaintenanceWindowAvailable($tenant, $lockedWorkspace, $lockedBranch, $asset, $lockedRecord->starts_on->toDateString(), $lockedRecord->ends_on->toDateString(), (int) $lockedRecord->getKey());
                $lockedRecord->asset_status_before = $asset->status;
                if ($asset->status === 'available') {
                    $oldAssetStatus = $asset->status;
                    $asset->forceFill(['status' => 'maintenance', 'revision' => (int) $asset->revision + 1])->save();
                    $this->recordEvent(
                        $tenant, $lockedWorkspace, $lockedBranch, $actor,
                        'asset', (int) $asset->getKey(), (int) $asset->revision,
                        'status_changed', $oldAssetStatus, 'maintenance',
                        ['reason' => 'maintenance_record_started', 'maintenance_record_id' => (int) $lockedRecord->getKey()],
                        'rental-maintenance-asset-start.'.substr(hash('sha256', $key), 0, 24),
                        (int) $asset->getKey(), null, null,
                    );
                }
            }

            if ($nextStatus === 'completed') {
                $oldCondition = (string) $asset->asset_condition;
                $oldAssetStatus = (string) $asset->status;
                $newAssetStatus = $oldAssetStatus;
                if ($lockedRecord->asset_status_before === 'available'
                    && $oldAssetStatus === 'maintenance'
                    && in_array($conditionAfter, ['good', 'fair'], true)) {
                    $newAssetStatus = 'available';
                }
                $asset->forceFill(['asset_condition' => $conditionAfter, 'status' => $newAssetStatus, 'revision' => (int) $asset->revision + 1])->save();
                $this->recordEvent(
                    $tenant, $lockedWorkspace, $lockedBranch, $actor,
                    'asset', (int) $asset->getKey(), (int) $asset->revision,
                    'maintenance_completed', $oldAssetStatus, $newAssetStatus,
                    ['maintenance_record_id' => (int) $lockedRecord->getKey(), 'condition_before' => $oldCondition, 'condition_after' => $conditionAfter],
                    'rental-maintenance-asset-complete.'.substr(hash('sha256', $key), 0, 24),
                    (int) $asset->getKey(), null, null,
                );
                $lockedRecord->completed_on = CarbonImmutable::now()->toDateString();
            }

            if ($nextStatus === 'cancelled'
                && $lockedRecord->status === 'in_progress'
                && $lockedRecord->asset_status_before === 'available'
                && $asset->status === 'maintenance') {
                $oldAssetStatus = (string) $asset->status;
                $asset->forceFill([
                    'status' => 'available',
                    'revision' => (int) $asset->revision + 1,
                ])->save();
                $this->recordEvent(
                    $tenant, $lockedWorkspace, $lockedBranch, $actor,
                    'asset', (int) $asset->getKey(), (int) $asset->revision,
                    'maintenance_cancelled', $oldAssetStatus, 'available',
                    ['maintenance_record_id' => (int) $lockedRecord->getKey()],
                    'rental-maintenance-asset-cancel.'.substr(hash('sha256', $key), 0, 24),
                    (int) $asset->getKey(), null, null,
                );
            }

            $oldRecordStatus = (string) $lockedRecord->status;
            $lockedRecord->forceFill([
                'status' => $nextStatus,
                'condition_after' => $nextStatus === 'completed' ? $conditionAfter : null,
                'revision' => (int) $lockedRecord->revision + 1,
            ])->save();
            $this->recordEvent(
                $tenant, $lockedWorkspace, $lockedBranch, $actor,
                'maintenance', (int) $lockedRecord->getKey(), (int) $lockedRecord->revision,
                'status_changed', $oldRecordStatus, $nextStatus, $payload,
                $key, (int) $asset->getKey(), null, null,
            );

            return $lockedRecord->load('asset:id,tenant_id,workspace_id,asset_code,name');
        });
    }

    private function assertMaintenanceWindowAvailable(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        RentalAsset $asset,
        string $startsOn,
        string $endsOn,
        ?int $ignoreRecordId = null,
    ): void {
        $exclusiveEnd = CarbonImmutable::parse($endsOn)->addDay()->toDateString();
        $bookingOverlap = RentalBooking::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('rental_asset_id', $asset->getKey())
            ->where('status', 'confirmed')
            ->whereDate('start_date', '<', $exclusiveEnd)
            ->whereDate('expected_return_date', '>', $startsOn)
            ->exists();
        $contractOverlap = RentalContract::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('rental_asset_id', $asset->getKey())
            ->where('status', 'active')
            ->whereDate('start_date', '<', $exclusiveEnd)
            ->whereDate('expected_return_date', '>', $startsOn)
            ->exists();
        $otherMaintenance = RentalMaintenanceRecord::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('rental_asset_id', $asset->getKey())
            ->whereIn('status', ['scheduled', 'in_progress'])
            ->when($ignoreRecordId !== null, fn ($query) => $query->where('id', '!=', $ignoreRecordId))
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn)
            ->exists();

        if ($bookingOverlap || $contractOverlap || $otherMaintenance) {
            throw ValidationException::withMessages(['starts_on' => 'بازه تعمیر یا بازرسی با رزرو، قرارداد فعال یا برنامه دیگری هم‌پوشانی دارد.']);
        }
    }

    private function context(Workspace $workspace, Branch $branch, User $actor, bool $write): array
    {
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
            throw new AuthorizationException('An active account is required to access Rental.');
        }

        if (! $lockedWorkspace->isBusiness() || $lockedWorkspace->isArchived()) {
            throw new AuthorizationException('عملیات اجاره فقط در فضای کاری تجاری فعال مجاز است.');
        }
        $this->profileAccess->assertSupportsModule($lockedWorkspace, 'rental');

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);
        $tenantMembership = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $membership || ! $tenantMembership) {
            throw new AuthorizationException('عضویت فعال در این فضای کاری لازم است.');
        }

        $role = (string) $membership->role;
        if ($write) {
            // Use the canonical assertion so the subscription quota/read-only gate
            // applies to every rental mutation, not only financial postings.
            $this->permissions->assert($role, 'rental.manage', (int) $lockedWorkspace->getKey());
        } elseif (! $this->permissions->allows($role, 'rental.view', (int) $lockedWorkspace->getKey())) {
            throw new AuthorizationException('مجوز لازم برای عملیات اجاره را ندارید.');
        }

        $branchQuery = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('status', 'active')
            ->whereKey($branch->getKey());
        if ($write) {
            $branchQuery->lockForUpdate();
        }
        $lockedBranch = $branchQuery->firstOrFail();

        $this->financialAuthorization->assertCanAccessBranch(
            $lockedWorkspace,
            $tenant,
            $actor,
            (int) $lockedBranch->getKey(),
        );

        if ($write) {
            $viewer = DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $lockedBranch->getKey())
                ->where('user_id', $actor->getKey())
                ->where('role', 'viewer')
                ->where('status', 'active')
                ->exists();

            if ($viewer) {
                throw new AuthorizationException('نقش مشاهده‌گر شعبه فقط مجاز به خواندن اطلاعات اجاره است.');
            }
        }

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $lockedWorkspace->getKey())
            ->where('status', 'active')
            ->first(['currency', 'timezone', 'currency_precision', 'rounding_mode']);

        if (! $organization) {
            throw ValidationException::withMessages(['workspace' => 'اطلاعات سازمان فعال برای اجاره کالا پیدا نشد.']);
        }

        return [$tenant, $lockedWorkspace, $lockedBranch, $role, $organization];
    }

    private function organizationCurrency(Tenant $tenant, Workspace $workspace): string
    {
        $currency = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->value('currency');

        return $this->currencyPolicy->assertCurrency((string) $currency);
    }

    private function money(mixed $value, Tenant $tenant, Workspace $workspace, string $field): string
    {
        if (! is_string($value) && ! is_int($value)) {
            throw ValidationException::withMessages([$field => 'مبلغ باید مقدار ده‌دهی دقیق باشد.']);
        }
        try {
            $organization = DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->first(['currency_precision', 'rounding_mode']);
            if (! $organization) {
                throw ValidationException::withMessages(['workspace' => 'اطلاعات مالی سازمان پیدا نشد.']);
            }

            $amount = $this->currencyPolicy->normalize(
                (string) $value,
                (int) $organization->currency_precision,
                (string) $organization->rounding_mode,
            );
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([$field => 'مبلغ واردشده معتبر نیست.']);
        }

        if (Decimal::compare($amount, '0') < 0) {
            throw ValidationException::withMessages([$field => 'مبلغ نمی‌تواند منفی باشد.']);
        }

        return $amount;
    }

    private function positive(string $amount, string $field): void
    {
        if (Decimal::compare($amount, '0') <= 0) {
            throw ValidationException::withMessages([$field => 'مبلغ باید بیشتر از صفر باشد.']);
        }
    }

    private function requiredText(mixed $value, string $field, int $max): string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '' || mb_strlen($text) > $max) {
            throw ValidationException::withMessages([$field => 'این فیلد الزامی است و طول آن از حد مجاز بیشتر نیست.']);
        }

        return $text;
    }

    private function nullableText(mixed $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) > $max) {
            throw ValidationException::withMessages(['notes' => 'متن واردشده از حد مجاز بیشتر است.']);
        }

        return $text;
    }

    private function date(mixed $value, string $field): string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            throw ValidationException::withMessages([$field => 'تاریخ معتبر نیست.']);
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        if (! $date || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([$field => 'تاریخ معتبر نیست.']);
        }

        return $value;
    }

    /** @param list<string> $allowed */
    private function enum(mixed $value, array $allowed, string $field): string
    {
        if (! is_string($value) || ! in_array($value, $allowed, true)) {
            throw ValidationException::withMessages([$field => 'مقدار انتخاب‌شده معتبر نیست.']);
        }

        return $value;
    }

    private function idempotencyKey(mixed $value): string
    {
        $key = trim((string) ($value ?? ''));
        if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $key) !== 1) {
            throw ValidationException::withMessages(['idempotency_key' => 'شناسه یکتای عملیات معتبر نیست.']);
        }

        return $key;
    }

    private function payloadHash(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * JSON columns may return object keys in database-specific order.
     * Preserve list order while sorting object keys recursively for replay checks.
     *
     * @param  array<string|int, mixed>  $payload
     * @return array<string|int, mixed>
     */
    private function canonicalizePayload(array $payload): array
    {
        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $payload[$key] = $this->canonicalizePayload($value);
            }
        }

        if (! array_is_list($payload)) {
            ksort($payload, SORT_STRING);
        }

        return $payload;
    }

    private function eventReplay(
        Tenant $tenant,
        Workspace $workspace,
        string $rawKey,
        string $aggregateType,
        int $aggregateId,
        string $eventType,
        array $payload,
    ): bool {
        $key = $this->eventIdempotencyKey($tenant, $workspace, $rawKey);
        $existing = RentalEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', $key)
            ->first();

        if (! $existing) {
            return false;
        }
        $storedPayload = (array) $existing->payload;
        $expectedPayload = array_intersect_key($storedPayload, $payload);
        if ($existing->aggregate_type !== $aggregateType
            || (int) $existing->aggregate_id !== $aggregateId
            || $existing->event_type !== $eventType
            || count($expectedPayload) !== count($payload)
            || $this->canonicalizePayload($expectedPayload) !== $this->canonicalizePayload($payload)) {
            throw ValidationException::withMessages(['idempotency_key' => 'این شناسه قبلاً برای عملیات دیگری استفاده شده است.']);
        }

        return true;
    }

    private function eventIdempotencyKey(Tenant $tenant, Workspace $workspace, string $rawKey): string
    {
        return hash('sha256', implode('|', [$tenant->getKey(), $workspace->getKey(), $rawKey]));
    }

    private function recordEvent(
        Tenant $tenant,
        Workspace $workspace,
        Branch $branch,
        User $actor,
        string $aggregateType,
        int $aggregateId,
        int $revision,
        string $eventType,
        ?string $fromStatus,
        ?string $toStatus,
        array $payload,
        string $rawKey,
        ?int $assetId,
        ?int $bookingId,
        ?int $contractId,
    ): void {
        RentalEvent::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'rental_asset_id' => $assetId,
            'rental_booking_id' => $bookingId,
            'rental_contract_id' => $contractId,
            'revision' => $revision,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'payload' => $payload,
            'idempotency_key' => $this->eventIdempotencyKey($tenant, $workspace, $rawKey),
            'actor_id' => $actor->getKey(),
            'created_at' => now(),
        ]);
    }

    private function assetResource(RentalAsset $asset, bool $canViewFinance, bool $canManage): array
    {
        return [
            'id' => (int) $asset->getKey(),
            'assetCode' => $asset->asset_code,
            'name' => $asset->name,
            'category' => $asset->category,
            'serialNumber' => $asset->serial_number,
            'dailyRate' => $canViewFinance ? (string) $asset->daily_rate : null,
            'lateFeePerDay' => $canViewFinance ? (string) $asset->late_fee_per_day : null,
            'securityDepositAmount' => $canViewFinance ? (string) $asset->security_deposit_amount : null,
            'currency' => $asset->currency,
            'status' => $asset->status,
            'condition' => $asset->asset_condition,
            'location' => $asset->location,
            'notes' => $canManage ? $asset->notes : null,
            'revision' => (int) $asset->revision,
        ];
    }

    private function bookingResource(RentalBooking $booking, bool $canViewFinance, bool $canManage): array
    {
        return [
            'id' => (int) $booking->getKey(),
            'assetId' => (int) $booking->rental_asset_id,
            'assetCode' => $booking->asset?->asset_code,
            'assetName' => $booking->asset?->name,
            'customerName' => $canManage ? $booking->customer_name : 'مشتری (اطلاعات محدود)',
            'customerPhone' => $canManage ? $booking->customer_phone : null,
            'startDate' => $booking->start_date->toDateString(),
            'expectedReturnDate' => $booking->expected_return_date->toDateString(),
            'dailyRate' => $canViewFinance ? (string) $booking->daily_rate_snapshot : null,
            'deposit' => $canViewFinance ? (string) $booking->security_deposit_snapshot : null,
            'depositRequired' => $canViewFinance ? Decimal::compare((string) $booking->security_deposit_snapshot, '0') > 0 : null,
            'currency' => $booking->currency,
            'status' => $booking->status,
            'notes' => $canManage ? $booking->notes : null,
            'revision' => (int) $booking->revision,
        ];
    }

    private function contractResource(RentalContract $contract, bool $canViewFinance, bool $canManage): array
    {
        return [
            'id' => (int) $contract->getKey(),
            'contractNumber' => $contract->contract_number,
            'assetId' => (int) $contract->rental_asset_id,
            'assetCode' => $contract->asset?->asset_code,
            'assetName' => $contract->asset?->name,
            'customerName' => $canManage ? $contract->customer_name : 'مشتری (اطلاعات محدود)',
            'customerPhone' => $canManage ? $contract->customer_phone : null,
            'startDate' => $contract->start_date->toDateString(),
            'expectedReturnDate' => $contract->expected_return_date->toDateString(),
            'returnedAt' => $contract->returned_at?->toDateString(),
            'status' => $contract->status,
            'currency' => $contract->currency,
            'depositReceived' => $canViewFinance ? (string) $contract->deposit_received_amount : null,
            'depositRefundable' => $canViewFinance ? (string) $contract->deposit_refundable_amount : null,
            'depositApplied' => $canViewFinance ? (string) $contract->deposit_applied_amount : null,
            'rentAmount' => $canViewFinance ? (string) $contract->rent_amount : null,
            'lateFeeAmount' => $canViewFinance ? (string) $contract->late_fee_amount : null,
            'damageFeeAmount' => $canViewFinance ? (string) $contract->damage_fee_amount : null,
            'totalCharge' => $canViewFinance ? (string) $contract->total_charge : null,
            'receivedAmount' => $canViewFinance ? (string) $contract->received_amount : null,
            'outstandingAmount' => $canViewFinance ? (string) $contract->outstanding_amount : null,
            'lateDays' => (int) $contract->late_days,
            'rentalDays' => (int) $contract->rental_days,
            'revision' => (int) $contract->revision,
        ];
    }

    private function maintenanceResource(RentalMaintenanceRecord $record, bool $canManage): array
    {
        return [
            'id' => (int) $record->getKey(),
            'assetId' => (int) $record->rental_asset_id,
            'assetCode' => $record->asset?->asset_code,
            'assetName' => $record->asset?->name,
            'maintenanceType' => $record->maintenance_type,
            'title' => $record->title,
            'status' => $record->status,
            'priority' => $record->priority,
            'startsOn' => $record->starts_on->toDateString(),
            'endsOn' => $record->ends_on->toDateString(),
            'conditionBefore' => $record->condition_before,
            'conditionAfter' => $record->condition_after,
            'externalReference' => $canManage ? $record->external_reference : null,
            'notes' => $canManage ? $record->notes : null,
            'completedOn' => $record->completed_on?->toDateString(),
            'revision' => (int) $record->revision,
        ];
    }
}

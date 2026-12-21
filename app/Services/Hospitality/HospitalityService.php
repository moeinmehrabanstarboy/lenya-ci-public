<?php

namespace App\Services\Hospitality;

use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\ChartOfAccounts;
use App\Services\Financial\PostFinancialJournalEntry;
use App\Services\Integrations\SmsService;
use App\Services\Integrations\WebhookService;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Workspaces\AutomaticBusinessResourceCodeGenerator;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HospitalityService
{
    private const BUSINESS_TYPES = [
        'hotel',
        'hospitality',
        'accommodation',
        'lodging',
        'guest_house',
        'guesthouse',
        'resort',
        'hotel_guesthouse',
        'هتل',
        'اقامتگاه',
        'هتل و اقامتگاه',
    ];

    private const ACTIVE_RESERVATION_STATUSES = ['confirmed', 'checked_in'];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly EntitlementService $entitlements,
        private readonly WorkspacePermission $permissions,
        private readonly ChartOfAccounts $chartOfAccounts,
        private readonly PostFinancialJournalEntry $journalEntries,
        private readonly CurrencyPolicy $currencyPolicy,
        private readonly AutomaticBusinessResourceCodeGenerator $resourceCodes,
    ) {}

    /**
     * @return array{0: object, 1: Workspace, 2: object, 3: object, 4: string, 5: bool, 6: bool}
     */
    private function context(
        int $workspaceId,
        int $branchId,
        User $actor,
        bool $write = false,
    ): array {
        $tenant = $this->currentTenant->require();
        $shouldLock = $write && DB::transactionLevel() > 0;

        $accountQuery = DB::table('users')->where('id', $actor->getKey());
        if ($write && DB::transactionLevel() > 0) {
            $accountQuery->lockForUpdate();
        }
        $account = $accountQuery->first(['disabled_at']);
        $accountIsEnabled = $account !== null && $account->disabled_at === null;
        $tenantMembershipQuery = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $tenantMembershipQuery->lockForUpdate();
        }
        $tenantMembershipIsActive = $accountIsEnabled
            && $tenantMembershipQuery->first(['user_id']) !== null;

        if (! $tenantMembershipIsActive) {
            throw new AuthorizationException('عضویت فعال در Tenant برای عملیات اقامتگاه لازم است.');
        }

        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId);

        if ($shouldLock) {
            $workspaceQuery->lockForUpdate();
        }

        $workspace = $workspaceQuery->firstOrFail();
        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $organizationQuery = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('business_type', self::BUSINESS_TYPES)
            ->where('status', 'active');
        if ($shouldLock) {
            $organizationQuery->lockForUpdate();
        }
        $organization = $organizationQuery->first();

        abort_unless($organization, 404, 'Hospitality operations are not enabled for this workspace.');

        $branchQuery = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $branchId)
            ->where('status', 'active');
        if ($shouldLock) {
            $branchQuery->lockForUpdate();
        }
        $branch = $branchQuery->first();

        abort_unless($branch, 404);

        $membershipQuery = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $membershipQuery->lockForUpdate();
        }
        $membership = $membershipQuery->first();

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در Tenant و Workspace برای عملیات اقامتگاه لازم است.');
        }

        $anyBranchMembershipQuery = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $anyBranchMembershipQuery->lockForUpdate();
        }
        $hasAnyBranchMembership = $anyBranchMembershipQuery->first(['id']) !== null;

        $branchMembershipQuery = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $branchMembershipQuery->lockForUpdate();
        }
        $branchMembership = $branchMembershipQuery->first();

        $organizationManagerQuery = DB::table('branch_memberships as membership')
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
            ->where('branches.organization_id', $organization->id);
        if ($shouldLock) {
            $organizationManagerQuery->lockForUpdate();
        }
        $organizationManager = $organizationManagerQuery->first() !== null;

        $role = (string) $membership->role;
        $workspaceWideRole = in_array($role, ['owner', 'admin', 'manager'], true)
            || (! $hasAnyBranchMembership && $this->permissions->allows($role, 'hospitality.view', (int) $workspace->getKey()));

        $canManage = $this->permissions->allows($role, 'hospitality.manage', (int) $workspace->getKey())
            || $organizationManager
            || ($branchMembership && $branchMembership->role === 'branch_manager');

        if ($write) {
            if (! $canManage) {
                throw new AuthorizationException('مجوز مدیریت عملیات اقامتگاه در این شعبه را ندارید.');
            }

            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
        } elseif (! $workspaceWideRole && ! $branchMembership && ! $organizationManager) {
            throw new AuthorizationException('برای مشاهده عملیات اقامتگاه این شعبه، عضویت شعبه‌ای فعال لازم است.');
        }

        $canManageFinance = $this->permissions->allows($role, 'finance.manage', (int) $workspace->getKey());
        $canViewFinance = $this->permissions->allows($role, 'finance.view', (int) $workspace->getKey())
            || $canManageFinance;

        return [
            $tenant,
            $workspace,
            $organization,
            $branch,
            strtoupper((string) $organization->currency),
            $canManage,
            $canManageFinance,
            $canViewFinance,
        ];
    }

    private function accessibleBranches(int $workspaceId, User $actor)
    {
        $tenant = $this->currentTenant->require();

        $accountIsEnabled = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists();
        $tenantMembershipIsActive = $accountIsEnabled && DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        if (! $tenantMembershipIsActive) {
            throw new AuthorizationException('عضویت فعال در Tenant برای مشاهده شعب اقامتگاه لازم است.');
        }

        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('business_type', self::BUSINESS_TYPES)
            ->where('status', 'active')
            ->first();

        abort_unless($organization, 404);

        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first();

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در Tenant و Workspace برای مشاهده شعب اقامتگاه لازم است.');
        }

        $branchMemberships = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->get(['branch_id', 'role']);

        $role = (string) $membership->role;
        $workspaceWideRole = in_array($role, ['owner', 'admin', 'manager'], true)
            || ($branchMemberships->isEmpty()
                && $this->permissions->allows($role, 'hospitality.view', (int) $workspace->getKey()));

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

        $query = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('organization_id', $organization->id)
            ->where('status', 'active');

        if (! $workspaceWideRole && ! $organizationManager) {
            $allowedIds = $branchMemberships->pluck('branch_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if ($allowedIds === []) {
                throw new AuthorizationException('عضویت فعال شعبه برای مشاهده عملیات اقامتگاه لازم است.');
            }

            $query->whereIn('id', $allowedIds);
        }

        return $query
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'code', 'is_main']);
    }

    public function workspaceEntryBranchId(int $workspaceId, User $actor): ?int
    {
        $branch = $this->accessibleBranches($workspaceId, $actor)->first();

        if ($branch) {
            return (int) $branch->id;
        }

        $tenant = $this->currentTenant->require();
        $hasActiveWorkspaceBranch = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('status', 'active')
            ->exists();

        // A missing accessible branch is not a setup case when active branches
        // exist but the current user has no access to them.
        abort_if($hasActiveWorkspaceBranch, 403);

        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        abort_unless(
            $this->permissions->allows($workspaceRole, 'branches.view', $workspaceId),
            403,
        );

        return null;
    }

    private function assertIdempotencyKey(string $key): void
    {
        if (preg_match('/^[A-Za-z0-9._:-]{16,64}$/', $key) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای درخواست معتبر نیست.',
            ]);
        }
    }

    private function assertDateRange(string $arrival, string $departure): int
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $arrival) !== 1
            || preg_match('/^\d{4}-\d{2}-\d{2}$/', $departure) !== 1) {
            throw ValidationException::withMessages([
                'arrival_date' => 'تاریخ ورود یا خروج معتبر نیست.',
            ]);
        }

        try {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $arrival);
            $end = CarbonImmutable::createFromFormat('!Y-m-d', $departure);
        } catch (\Throwable) {
            $start = null;
            $end = null;
        }

        if (! $start || ! $end
            || $start->format('Y-m-d') !== $arrival
            || $end->format('Y-m-d') !== $departure
            || $end->lessThanOrEqualTo($start)) {
            throw ValidationException::withMessages([
                'departure_date' => 'تاریخ خروج باید پس از تاریخ ورود باشد.',
            ]);
        }

        return (int) $start->diffInDays($end);
    }

    private function assertRateCovers(
        object $rate,
        string $arrival,
        string $departure,
        int $guestCount,
        int $roomCapacity,
    ): void {
        $nights = $this->assertDateRange($arrival, $departure);
        $lastNight = CarbonImmutable::parse($departure)->subDay()->toDateString();

        if ($nights < (int) $rate->minimum_nights) {
            throw ValidationException::withMessages([
                'departure_date' => 'مدت اقامت از حداقل شب‌های مجاز تعرفه کمتر است.',
            ]);
        }

        if ($guestCount < 1
            || $guestCount > $roomCapacity
            || $guestCount > (int) $rate->max_occupancy) {
            throw ValidationException::withMessages([
                'guest_count' => 'تعداد مهمانان از ظرفیت اتاق یا تعرفه بیشتر است.',
            ]);
        }

        if ($arrival < (string) $rate->valid_from
            || ($rate->valid_until !== null && $lastNight > (string) $rate->valid_until)) {
            throw ValidationException::withMessages([
                'rate_id' => 'تعرفه برای تمام شب‌های بازه انتخاب‌شده معتبر نیست.',
            ]);
        }
    }

    private function reservationOverlapExists(
        int $tenantId,
        int $workspaceId,
        int $branchId,
        int $roomId,
        string $arrival,
        string $departure,
        ?int $exceptReservationId = null,
    ): bool {
        return DB::table('hospitality_reservations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId)
            ->where('room_id', $roomId)
            ->whereIn('status', self::ACTIVE_RESERVATION_STATUSES)
            ->where('arrival_date', '<', $departure)
            ->where('departure_date', '>', $arrival)
            ->when($exceptReservationId !== null, fn ($query) => $query->where('id', '<>', $exceptReservationId))
            ->exists();
    }

    private function recordAudit(
        int $tenantId,
        int $workspaceId,
        User $actor,
        string $eventKey,
        string $subjectType,
        int $subjectId,
        array $metadata = [],
    ): void {
        $branchId = (int) ($metadata['branch_id'] ?? 0);

        if ($branchId < 1 || ! DB::table('branches')
            ->where('id', $branchId)
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->exists()) {
            throw new AuthorizationException('Audit branch does not belong to the active Tenant and Workspace.');
        }

        $metadata['branch_id'] = $branchId;

        AuditEvent::query()->create([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actor->getKey(),
            'event_key' => $eventKey,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }

    private function publishReservationIntegrationEvent(
        Tenant $tenant,
        Workspace $workspace,
        int $branchId,
        User $actor,
        string $eventKey,
        int $sourceId,
        array $payload,
        ?string $guestPhone = null,
    ): void {
        $payload = [
            ...$payload,
            'branch_id' => $branchId,
            'workspace_id' => (int) $workspace->getKey(),
        ];

        app(WebhookService::class)->queueEvent(
            (int) $workspace->getKey(),
            $actor,
            $eventKey,
            $sourceId,
            $payload,
            true,
        );

        $phone = trim((string) $guestPhone);
        if ($phone === '') {
            return;
        }

        $matchingParties = DB::table('operations_parties')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->whereIn('type', ['customer', 'both'])
            ->where('phone', $phone)
            ->limit(2)
            ->get(['id']);

        if ($matchingParties->count() !== 1) {
            return;
        }

        app(SmsService::class)->queueEvent(
            (int) $workspace->getKey(),
            (int) $matchingParties->first()->id,
            $actor,
            $eventKey,
            $sourceId,
            $payload,
            true,
        );
    }

    private function recordReservationEvent(
        int $tenantId,
        int $workspaceId,
        int $branchId,
        int $reservationId,
        User $actor,
        ?string $fromStatus,
        string $toStatus,
        ?string $reason,
        string $idempotencyKey,
        string $payloadHash,
    ): int {
        return (int) DB::table('hospitality_reservation_events')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'reservation_id' => $reservationId,
            'actor_user_id' => $actor->getKey(),
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'reason' => $reason,
            'idempotency_key' => $idempotencyKey,
            'payload_hash' => $payloadHash,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function recordHousekeepingEvent(
        int $tenantId,
        int $workspaceId,
        int $branchId,
        int $taskId,
        User $actor,
        ?string $fromStatus,
        string $toStatus,
        ?string $reason,
        string $idempotencyKey,
        string $payloadHash,
    ): void {
        DB::table('hospitality_housekeeping_events')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'task_id' => $taskId,
            'actor_user_id' => $actor->getKey(),
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'reason' => $reason,
            'idempotency_key' => $idempotencyKey,
            'payload_hash' => $payloadHash,
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function persistHousekeepingTask(
        int $tenantId,
        int $workspaceId,
        int $branchId,
        int $roomId,
        User $actor,
        string $taskType,
        string $title,
        ?string $description,
        string $priority,
        string $idempotencyKey,
    ): int {
        $payloadHash = hash('sha256', json_encode([
            'room_id' => $roomId,
            'task_type' => $taskType,
            'title' => $title,
            'description' => $description,
            'priority' => $priority,
            'actor_id' => $actor->getKey(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $existing = DB::table('hospitality_housekeeping_tasks')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('branch_id', $branchId)
            ->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()
            ->first();

        if ($existing) {
            if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'این کلید قبلاً برای وظیفه دیگری استفاده شده است.',
                ]);
            }

            return (int) $existing->id;
        }

        $taskId = (int) DB::table('hospitality_housekeeping_tasks')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'branch_id' => $branchId,
            'room_id' => $roomId,
            'task_type' => $taskType,
            'title' => $title,
            'description' => $description,
            'priority' => $priority,
            'status' => 'pending',
            'assignee_user_id' => null,
            'created_by' => $actor->getKey(),
            'completed_by' => null,
            'revision' => 1,
            'idempotency_key' => $idempotencyKey,
            'payload_hash' => $payloadHash,
            'completed_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $eventKey = hash('sha256', 'hospitality.task.created:'.$idempotencyKey);
        $this->recordHousekeepingEvent(
            $tenantId,
            $workspaceId,
            $branchId,
            $taskId,
            $actor,
            null,
            'pending',
            null,
            $eventKey,
            $payloadHash,
        );

        $this->recordAudit(
            $tenantId,
            $workspaceId,
            $actor,
            'hospitality.housekeeping.created',
            'hospitality_housekeeping_task',
            $taskId,
            ['branch_id' => $branchId, 'room_id' => $roomId, 'task_type' => $taskType, 'priority' => $priority],
        );

        return $taskId;
    }

    public function reservationWizardData(int $workspaceId, int $branchId, User $actor): array
    {
        [$tenant, $workspace, $organization, $branch, $currency, $canManage, $canManageFinance, $canViewFinance] =
            $this->context($workspaceId, $branchId, $actor);
        $isWorkspaceWritable = $this->entitlements
            ->writableBusinessWorkspaceIds($tenant)
            ->contains((int) $workspace->getKey());
        $canManage = $canManage && $isWorkspaceWritable;
        $canSettle = $canManageFinance && $isWorkspaceWritable;

        $financialAccounts = $canSettle
            ? DB::table('financial_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->where('currency', $currency)
                ->where(function ($query) use ($branch): void {
                    $query->whereNull('branch_id')->orWhere('branch_id', $branch->id);
                })
                ->orderBy('name')
                ->get(['id', 'name', 'currency', 'branch_id'])
                ->values()
            : collect();

        return [
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'currency' => $currency,
                'timezone' => $organization->timezone,
            ],
            'branch' => [
                'id' => (int) $branch->id,
                'name' => $branch->name,
            ],
            'canManage' => $canManage,
            'canSettle' => $canSettle,
            'canViewFinance' => $canViewFinance,
            'financialAccounts' => $financialAccounts,
        ];
    }

    public function pageData(int $workspaceId, int $branchId, User $actor): array
    {
        [$tenant, $workspace, $organization, $branch, $currency, $canManage, $canManageFinance, $canViewFinance] =
            $this->context($workspaceId, $branchId, $actor);
        $isWorkspaceWritable = $this->entitlements
            ->writableBusinessWorkspaceIds($tenant)
            ->contains((int) $workspace->getKey());
        $canManage = $canManage && $isWorkspaceWritable;
        $canManageFinance = $canManageFinance && $isWorkspaceWritable;

        $availableBranches = $this->accessibleBranches($workspaceId, $actor)
            ->map(fn (object $item): array => [
                'id' => (int) $item->id,
                'name' => $item->name,
                'code' => $item->code,
                'isMain' => (bool) $item->is_main,
                'isActive' => (int) $item->id === (int) $branch->id,
            ])
            ->values();

        $today = CarbonImmutable::now((string) $organization->timezone)->toDateString();
        $nowTimestamp = CarbonImmutable::now((string) $organization->timezone)->getTimestamp();
        $scope = fn ($query) => $query
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());

        $rooms = DB::table('hospitality_rooms')
            ->where('hospitality_rooms.tenant_id', $tenant->getKey())
            ->where('hospitality_rooms.workspace_id', $workspace->getKey())
            ->where('hospitality_rooms.branch_id', $branch->id)
            ->join('hospitality_room_types', function ($join): void {
                $join->on('hospitality_room_types.id', '=', 'hospitality_rooms.room_type_id')
                    ->on('hospitality_room_types.tenant_id', '=', 'hospitality_rooms.tenant_id')
                    ->on('hospitality_room_types.workspace_id', '=', 'hospitality_rooms.workspace_id');
            })
            ->orderBy('hospitality_rooms.room_number')
            ->get([
                'hospitality_rooms.id',
                'hospitality_rooms.room_type_id',
                'hospitality_rooms.room_number',
                'hospitality_rooms.floor',
                'hospitality_rooms.operational_status',
                'hospitality_rooms.revision',
                'hospitality_rooms.internal_note',
                'hospitality_room_types.name as room_type_name',
                'hospitality_room_types.capacity',
            ]);

        $roomTypes = $scope(DB::table('hospitality_room_types'))
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'description', 'capacity', 'bed_configuration', 'amenities', 'is_active']);

        $rates = $scope(DB::table('hospitality_room_rates'))
            ->where('branch_id', $branch->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get([
                'id',
                'room_type_id',
                'name',
                'nightly_rate',
                'currency',
                'valid_from',
                'valid_until',
                'minimum_nights',
                'max_occupancy',
            ]);

        $reservations = DB::table('hospitality_reservations')
            ->where('hospitality_reservations.tenant_id', $tenant->getKey())
            ->where('hospitality_reservations.workspace_id', $workspace->getKey())
            ->where('hospitality_reservations.branch_id', $branch->id)
            ->leftJoin('hospitality_rooms', function ($join): void {
                $join->on('hospitality_rooms.id', '=', 'hospitality_reservations.room_id')
                    ->on('hospitality_rooms.tenant_id', '=', 'hospitality_reservations.tenant_id')
                    ->on('hospitality_rooms.workspace_id', '=', 'hospitality_reservations.workspace_id')
                    ->on('hospitality_rooms.branch_id', '=', 'hospitality_reservations.branch_id');
            })
            ->leftJoin('hospitality_room_types', function ($join): void {
                $join->on('hospitality_room_types.id', '=', 'hospitality_reservations.room_type_id')
                    ->on('hospitality_room_types.tenant_id', '=', 'hospitality_reservations.tenant_id')
                    ->on('hospitality_room_types.workspace_id', '=', 'hospitality_reservations.workspace_id');
            })
            ->orderByDesc('hospitality_reservations.id')
            ->limit(200)
            ->get([
                'hospitality_reservations.id',
                'hospitality_reservations.room_id',
                'hospitality_reservations.room_type_id',
                'hospitality_reservations.rate_id',
                'hospitality_reservations.guest_name',
                'hospitality_reservations.guest_email',
                'hospitality_reservations.guest_phone',
                'hospitality_reservations.guest_count',
                'hospitality_reservations.arrival_date',
                'hospitality_reservations.departure_date',
                'hospitality_reservations.arrival_time',
                'hospitality_reservations.departure_time',
                'hospitality_reservations.status',
                'hospitality_reservations.revision',
                ...($canViewFinance ? [
                    'hospitality_reservations.nightly_rate_snapshot',
                    'hospitality_reservations.subtotal_amount',
                    'hospitality_reservations.tax_rate',
                    'hospitality_reservations.tax_amount',
                    'hospitality_reservations.total_amount',
                    'hospitality_reservations.deposit_amount',
                    'hospitality_reservations.penalty_amount',
                    'hospitality_reservations.deposit_refundable_amount',
                ] : []),
                'hospitality_reservations.currency',
                'hospitality_reservations.created_at',
                'hospitality_rooms.room_number',
                'hospitality_room_types.name as room_type_name',
            ]);

        $reservationIds = $reservations->pluck('id');
        $reservationEvents = DB::table('hospitality_reservation_events as events')
            ->leftJoin('users as actors', 'actors.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $workspace->getKey())
            ->where('events.branch_id', $branch->id)
            ->whereIn('events.reservation_id', $reservationIds)
            ->orderBy('events.occurred_at')
            ->get([
                'events.id',
                'events.reservation_id',
                'events.from_status',
                'events.to_status',
                'events.reason',
                'events.occurred_at',
                'actors.name as actor_name',
            ])
            ->groupBy('reservation_id');

        $reservationDepositRefunds = $canViewFinance
            ? DB::table('hospitality_reservation_deposit_refunds as refunds')
                ->where('refunds.tenant_id', $tenant->getKey())
                ->where('refunds.workspace_id', $workspace->getKey())
                ->leftJoin('financial_accounts as accounts', function ($join): void {
                    $join->on('accounts.id', '=', 'refunds.financial_account_id')
                        ->on('accounts.tenant_id', '=', 'refunds.tenant_id')
                        ->on('accounts.workspace_id', '=', 'refunds.workspace_id');
                })
                ->where('refunds.branch_id', $branch->id)
                ->whereIn('refunds.reservation_id', $reservationIds)
                ->orderBy('refunds.id')
                ->get([
                    'refunds.id',
                    'refunds.reservation_id',
                    'refunds.amount',
                    'refunds.currency',
                    'refunds.financial_account_id',
                    'refunds.ledger_entry_id',
                    'refunds.refunded_at',
                    'accounts.name as financial_account_name',
                ])
                ->groupBy('reservation_id')
            : collect();

        $stays = DB::table('hospitality_stays')
            ->where('hospitality_stays.tenant_id', $tenant->getKey())
            ->where('hospitality_stays.workspace_id', $workspace->getKey())
            ->where('hospitality_stays.branch_id', $branch->id)
            ->leftJoin('hospitality_reservations', function ($join): void {
                $join->on('hospitality_reservations.id', '=', 'hospitality_stays.reservation_id')
                    ->on('hospitality_reservations.tenant_id', '=', 'hospitality_stays.tenant_id')
                    ->on('hospitality_reservations.workspace_id', '=', 'hospitality_stays.workspace_id')
                    ->on('hospitality_reservations.branch_id', '=', 'hospitality_stays.branch_id');
            })
            ->leftJoin('hospitality_rooms', function ($join): void {
                $join->on('hospitality_rooms.id', '=', 'hospitality_stays.room_id')
                    ->on('hospitality_rooms.tenant_id', '=', 'hospitality_stays.tenant_id')
                    ->on('hospitality_rooms.workspace_id', '=', 'hospitality_stays.workspace_id')
                    ->on('hospitality_rooms.branch_id', '=', 'hospitality_stays.branch_id');
            })
            ->leftJoin('users as checkin_actors', 'checkin_actors.id', '=', 'hospitality_stays.checked_in_by')
            ->leftJoin('users as checkout_actors', 'checkout_actors.id', '=', 'hospitality_stays.checked_out_by')
            ->leftJoin('hospitality_folios', function ($join): void {
                $join->on('hospitality_folios.stay_id', '=', 'hospitality_stays.id')
                    ->on('hospitality_folios.tenant_id', '=', 'hospitality_stays.tenant_id')
                    ->on('hospitality_folios.workspace_id', '=', 'hospitality_stays.workspace_id')
                    ->on('hospitality_folios.branch_id', '=', 'hospitality_stays.branch_id');
            })
            ->orderByDesc('hospitality_stays.id')
            ->limit(200)
            ->get([
                'hospitality_stays.id',
                'hospitality_stays.reservation_id',
                'hospitality_stays.room_id',
                'hospitality_stays.guest_name',
                'hospitality_stays.status',
                'hospitality_stays.revision',
                'hospitality_stays.checked_in_at',
                'hospitality_stays.checked_in_by',
                'hospitality_stays.checked_out_at',
                'hospitality_stays.checked_out_by',
                'checkin_actors.name as checked_in_by_name',
                'checkout_actors.name as checked_out_by_name',
                'hospitality_reservations.arrival_date',
                'hospitality_reservations.departure_date',
                'hospitality_reservations.arrival_time',
                'hospitality_reservations.departure_time',
                'hospitality_rooms.room_number',
                'hospitality_folios.id as folio_id',
                'hospitality_folios.status as folio_status',
                'hospitality_folios.currency as folio_currency',
                ...($canViewFinance ? [
                    'hospitality_folios.total_amount as folio_total',
                    'hospitality_folios.subtotal_amount as folio_subtotal',
                    'hospitality_folios.tax_amount as folio_tax',
                    'hospitality_folios.paid_amount as folio_paid',
                    'hospitality_folios.deposit_applied as folio_deposit_applied',
                    'hospitality_reservations.deposit_amount as reservation_deposit_amount',
                    'hospitality_folios.recognized_at as folio_recognized_at',
                ] : []),
                'hospitality_folios.revision as folio_revision',
            ]);

        $folioIds = $stays->pluck('folio_id')->filter();
        $folioItems = $canViewFinance
            ? $scope(DB::table('hospitality_folio_items'))
                ->where('branch_id', $branch->id)
                ->whereIn('folio_id', $folioIds)
                ->orderBy('id')
                ->get()
                ->groupBy('folio_id')
            : collect();

        $folioPayments = $canViewFinance
            ? $scope(DB::table('hospitality_folio_payments'))
                ->where('branch_id', $branch->id)
                ->whereIn('folio_id', $folioIds)
                ->orderBy('id')
                ->get()
                ->groupBy('folio_id')
            : collect();

        $stayIds = $stays->pluck('id');
        $stayExtensions = $canViewFinance
            ? DB::table('hospitality_stay_extensions as extensions')
                ->leftJoin('users as actors', 'actors.id', '=', 'extensions.created_by')
                ->where('extensions.tenant_id', $tenant->getKey())
                ->where('extensions.workspace_id', $workspace->getKey())
                ->where('extensions.branch_id', $branch->id)
                ->whereIn('extensions.stay_id', $stayIds)
                ->orderBy('extensions.extended_at')
                ->get([
                    'extensions.id',
                    'extensions.stay_id',
                    'extensions.previous_departure_date',
                    'extensions.previous_departure_time',
                    'extensions.new_departure_date',
                    'extensions.new_departure_time',
                    ...($canViewFinance ? ['extensions.extension_amount'] : []),
                    'extensions.currency',
                    'extensions.reason',
                    'extensions.extended_at',
                    'actors.name as actor_name',
                ])
                ->groupBy('stay_id')
            : collect();

        $tasks = DB::table('hospitality_housekeeping_tasks')
            ->where('hospitality_housekeeping_tasks.tenant_id', $tenant->getKey())
            ->where('hospitality_housekeeping_tasks.workspace_id', $workspace->getKey())
            ->where('hospitality_housekeeping_tasks.branch_id', $branch->id)
            ->leftJoin('hospitality_rooms', function ($join): void {
                $join->on('hospitality_rooms.id', '=', 'hospitality_housekeeping_tasks.room_id')
                    ->on('hospitality_rooms.tenant_id', '=', 'hospitality_housekeeping_tasks.tenant_id')
                    ->on('hospitality_rooms.workspace_id', '=', 'hospitality_housekeeping_tasks.workspace_id')
                    ->on('hospitality_rooms.branch_id', '=', 'hospitality_housekeeping_tasks.branch_id');
            })
            ->orderByDesc('hospitality_housekeeping_tasks.id')
            ->limit(200)
            ->get([
                'hospitality_housekeeping_tasks.id',
                'hospitality_housekeeping_tasks.room_id',
                'hospitality_housekeeping_tasks.task_type',
                'hospitality_housekeeping_tasks.title',
                'hospitality_housekeeping_tasks.description',
                'hospitality_housekeeping_tasks.priority',
                'hospitality_housekeeping_tasks.status',
                'hospitality_housekeeping_tasks.assignee_user_id',
                'hospitality_housekeeping_tasks.revision',
                'hospitality_housekeeping_tasks.created_at',
                'hospitality_housekeeping_tasks.completed_at',
                'hospitality_rooms.room_number',
            ]);

        $taskIds = $tasks->pluck('id');
        $taskEvents = DB::table('hospitality_housekeeping_events as events')
            ->leftJoin('users as actors', 'actors.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $workspace->getKey())
            ->where('events.branch_id', $branch->id)
            ->whereIn('events.task_id', $taskIds)
            ->orderBy('events.occurred_at')
            ->orderBy('events.id')
            ->get([
                'events.id',
                'events.task_id',
                'events.from_status',
                'events.to_status',
                'events.reason',
                'events.occurred_at',
                'actors.name as actor_name',
            ])
            ->groupBy('task_id');

        $assignees = DB::table('branch_memberships as memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->join('tenant_user as tenant_memberships', function ($join): void {
                $join->on('tenant_memberships.user_id', '=', 'memberships.user_id')
                    ->on('tenant_memberships.tenant_id', '=', 'memberships.tenant_id');
            })
            ->join('workspace_user as workspace_memberships', function ($join): void {
                $join->on('workspace_memberships.user_id', '=', 'memberships.user_id')
                    ->on('workspace_memberships.tenant_id', '=', 'memberships.tenant_id')
                    ->on('workspace_memberships.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('memberships.tenant_id', $tenant->getKey())
            ->where('memberships.workspace_id', $workspace->getKey())
            ->where('memberships.branch_id', $branch->id)
            ->where('memberships.status', 'active')
            ->where('workspace_memberships.status', 'active')
            ->orderBy('users.name')
            ->get(['users.id', 'users.name'])
            ->map(fn (object $user): array => [
                'id' => (int) $user->id,
                'name' => $user->name,
            ])
            ->values();

        $formatAmount = static fn ($value): ?string => $value === null
            ? null
            : Decimal::add((string) $value, '0');

        return [
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'currency' => $currency,
                'timezone' => $organization->timezone,
            ],
            'branches' => $availableBranches,
            'branch' => ['id' => $branch->id, 'name' => $branch->name],
            'canManage' => $canManage,
            'canSettle' => $canManageFinance,
            'canViewFinance' => $canViewFinance,
            'roomTypes' => $roomTypes->values(),
            'rooms' => $rooms->values(),
            'rates' => $rates->values(),
            'reservations' => $reservations->map(fn (object $reservation): array => [
                ...(array) $reservation,
                'nightly_rate_snapshot' => $canViewFinance ? $formatAmount($reservation->nightly_rate_snapshot) : null,
                'subtotal_amount' => $canViewFinance ? $formatAmount($reservation->subtotal_amount) : null,
                'tax_rate' => $canViewFinance ? $formatAmount($reservation->tax_rate) : null,
                'tax_amount' => $canViewFinance ? $formatAmount($reservation->tax_amount) : null,
                'total_amount' => $canViewFinance ? $formatAmount($reservation->total_amount) : null,
                'deposit_amount' => $canViewFinance ? $formatAmount($reservation->deposit_amount) : null,
                'penalty_amount' => $canViewFinance ? $formatAmount($reservation->penalty_amount) : null,
                'deposit_refundable_amount' => $canViewFinance ? $formatAmount($reservation->deposit_refundable_amount) : null,
                'events' => $reservationEvents->get($reservation->id, collect())->map(fn (object $event): array => [
                    'id' => (int) $event->id,
                    'fromStatus' => $event->from_status,
                    'toStatus' => $event->to_status,
                    'reason' => $event->reason,
                    'occurredAt' => $event->occurred_at,
                ])->values(),
                'depositRefunds' => $canViewFinance
                    ? $reservationDepositRefunds->get($reservation->id, collect())->map(fn (object $refund): array => [
                        'id' => (int) $refund->id,
                        'amount' => $formatAmount($refund->amount),
                        'currency' => (string) $refund->currency,
                        'financialAccountId' => (int) $refund->financial_account_id,
                        'financialAccountName' => $refund->financial_account_name,
                        'ledgerEntryId' => (int) $refund->ledger_entry_id,
                        'refundedAt' => $refund->refunded_at,
                    ])->values()
                    : collect(),
            ])->values(),
            'stays' => $stays->map(function (object $stay) use ($organization, $nowTimestamp, $canViewFinance, $formatAmount, $folioItems, $folioPayments, $stayExtensions): array {
                $departureAt = CarbonImmutable::parse(
                    (string) $stay->departure_date.' '.(($stay->departure_time ?? null) ?: '00:00:00'),
                    (string) $organization->timezone,
                );

                $folioTotal = $canViewFinance && $stay->folio_total !== null
                    ? (string) $stay->folio_total
                    : null;
                $storedPaid = $canViewFinance && $stay->folio_paid !== null
                    ? (string) $stay->folio_paid
                    : '0.0000';
                $prepaymentToApply = $canViewFinance && $folioTotal !== null && $stay->folio_recognized_at === null
                    ? (Decimal::compare((string) $stay->reservation_deposit_amount, $folioTotal) > 0
                        ? $folioTotal
                        : (string) $stay->reservation_deposit_amount)
                    : '0.0000';
                $effectivePaid = $folioTotal !== null
                    ? Decimal::add($storedPaid, $prepaymentToApply)
                    : null;
                if ($folioTotal !== null && Decimal::compare((string) $effectivePaid, $folioTotal) > 0) {
                    $effectivePaid = $folioTotal;
                }
                $effectiveRemaining = $folioTotal !== null
                    ? Decimal::subtract($folioTotal, (string) $effectivePaid)
                    : null;
                $effectiveDepositApplied = $canViewFinance
                    ? ($stay->folio_recognized_at === null
                        ? $prepaymentToApply
                        : (string) ($stay->folio_deposit_applied ?? '0.0000'))
                    : null;

                return [
                    ...(array) $stay,
                    'departure_at' => $departureAt->toIso8601String(),
                    'remaining_seconds' => $stay->checked_out_at === null
                        ? max(0, $departureAt->getTimestamp() - $nowTimestamp)
                        : 0,
                    'elapsed_seconds' => max(
                        0,
                        ($stay->checked_out_at !== null
                            ? strtotime((string) $stay->checked_out_at)
                            : $nowTimestamp)
                            - strtotime((string) $stay->checked_in_at),
                    ),
                    'folio_total' => $canViewFinance ? $formatAmount($stay->folio_total) : null,
                    'folio_subtotal' => $canViewFinance ? $formatAmount($stay->folio_subtotal) : null,
                    'folio_tax' => $canViewFinance ? $formatAmount($stay->folio_tax) : null,
                    'folio_paid' => $canViewFinance ? $formatAmount($effectivePaid) : null,
                    'folio_deposit_applied' => $canViewFinance ? $formatAmount($effectiveDepositApplied) : null,
                    'folio_remaining' => $canViewFinance ? $formatAmount($effectiveRemaining) : null,
                    'folio_recognized_at' => $canViewFinance ? $stay->folio_recognized_at : null,
                    'folioItems' => $canViewFinance
                        ? $folioItems->get($stay->folio_id, collect())->map(function (object $item) use ($formatAmount): array {
                            $formatted = (array) $item;
                            foreach (['quantity', 'unit_amount', 'subtotal_amount', 'tax_rate', 'tax_amount', 'total_amount'] as $field) {
                                if (array_key_exists($field, $formatted)) {
                                    $formatted[$field] = $formatAmount($formatted[$field]);
                                }
                            }

                            return $formatted;
                        })->values()
                        : collect(),
                    'folioPayments' => $canViewFinance
                        ? $folioPayments->get($stay->folio_id, collect())->map(function (object $payment) use ($formatAmount): array {
                            $formatted = (array) $payment;
                            if (array_key_exists('amount', $formatted)) {
                                $formatted['amount'] = $formatAmount($formatted['amount']);
                            }

                            return $formatted;
                        })->values()
                        : collect(),
                    'extensions' => $stayExtensions->get($stay->id, collect())->map(fn (object $extension): array => [
                        'id' => (int) $extension->id,
                        'previousDepartureDate' => (string) $extension->previous_departure_date,
                        'previousDepartureTime' => $extension->previous_departure_time,
                        'newDepartureDate' => (string) $extension->new_departure_date,
                        'newDepartureTime' => $extension->new_departure_time,
                        'extensionAmount' => $canViewFinance ? $formatAmount($extension->extension_amount) : null,
                        'currency' => (string) $extension->currency,
                        'reason' => $extension->reason,
                        'extendedAt' => $extension->extended_at,
                        'actorName' => $extension->actor_name,
                    ])->values(),
                ];
            })->values(),
            'tasks' => $tasks->map(function (object $task) use ($taskEvents, $nowTimestamp): array {
                $events = $taskEvents->get($task->id, collect());
                $startedEvent = $events->first(static fn (object $event): bool => $event->to_status === 'in_progress');
                $elapsedSeconds = null;

                if ($startedEvent !== null) {
                    $endedAt = $task->completed_at !== null
                        ? strtotime((string) $task->completed_at)
                        : $nowTimestamp;
                    $elapsedSeconds = max(
                        0,
                        $endedAt - strtotime((string) $startedEvent->occurred_at),
                    );
                }

                return [
                    ...(array) $task,
                    'elapsed_seconds' => $elapsedSeconds,
                    'events' => $events->map(fn (object $event): array => [
                        'id' => (int) $event->id,
                        'fromStatus' => $event->from_status,
                        'toStatus' => $event->to_status,
                        'reason' => $event->reason,
                        'actorName' => $event->actor_name,
                        'occurredAt' => $event->occurred_at,
                    ])->values(),
                ];
            })->values(),
            'assignees' => $assignees,
            'financialAccounts' => $canViewFinance
                ? DB::table('financial_accounts')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('is_active', true)
                    ->where('currency', $currency)
                    ->where(function ($query) use ($branch): void {
                        $query->whereNull('branch_id')->orWhere('branch_id', $branch->id);
                    })
                    ->orderBy('name')
                    ->get(['id', 'name', 'currency', 'branch_id'])
                    ->values()
                : collect(),
            'incomeCategories' => $canViewFinance
                ? DB::table('financial_categories')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('type', 'income')
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->values()
                : collect(),
        ];
    }

    public function availability(
        int $workspaceId,
        int $branchId,
        User $actor,
        string $arrivalDate,
        string $departureDate,
        int $guestCount = 1,
        ?int $roomTypeId = null,
    ): array {
        [$tenant, $workspace, $organization, $branch, $currency] = $this->context(
            $workspaceId,
            $branchId,
            $actor,
        );

        $today = CarbonImmutable::now((string) $organization->timezone)->toDateString();
        $nights = $this->assertDateRange($arrivalDate, $departureDate);
        if ($arrivalDate < $today || $guestCount < 1 || $guestCount > 300) {
            throw ValidationException::withMessages([
                'availability' => 'تاریخ یا تعداد مهمان برای بررسی ظرفیت معتبر نیست.',
            ]);
        }

        $rooms = DB::table('hospitality_rooms')
            ->join('hospitality_room_types', function ($join): void {
                $join->on('hospitality_room_types.id', '=', 'hospitality_rooms.room_type_id')
                    ->on('hospitality_room_types.tenant_id', '=', 'hospitality_rooms.tenant_id')
                    ->on('hospitality_room_types.workspace_id', '=', 'hospitality_rooms.workspace_id');
            })
            ->where('hospitality_rooms.tenant_id', $tenant->getKey())
            ->where('hospitality_rooms.workspace_id', $workspace->getKey())
            ->where('hospitality_rooms.branch_id', $branch->id)
            ->whereIn('hospitality_rooms.operational_status', ['ready', 'occupied'])
            ->where('hospitality_room_types.is_active', true)
            ->where('hospitality_room_types.capacity', '>=', $guestCount)
            ->when($roomTypeId !== null, fn ($query) => $query->where('hospitality_rooms.room_type_id', $roomTypeId))
            ->orderBy('hospitality_rooms.room_number')
            ->get([
                'hospitality_rooms.id',
                'hospitality_rooms.room_type_id',
                'hospitality_rooms.room_number',
                'hospitality_rooms.floor',
                'hospitality_room_types.name as room_type_name',
                'hospitality_room_types.capacity',
            ]);

        $availableRooms = $rooms->reject(fn (object $room): bool => $this->reservationOverlapExists(
            $tenant->getKey(),
            $workspace->getKey(),
            $branch->id,
            (int) $room->id,
            $arrivalDate,
            $departureDate,
        ))->values();

        $roomTypeIds = $availableRooms->pluck('room_type_id')->unique()->values();
        $rates = DB::table('hospitality_room_rates')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->whereIn('room_type_id', $roomTypeIds)
            ->where('is_active', true)
            ->whereDate('valid_from', '<=', $arrivalDate)
            ->where(function ($query) use ($departureDate): void {
                $query->whereNull('valid_until')
                    ->orWhereDate('valid_until', '>=', CarbonImmutable::parse($departureDate)->subDay()->toDateString());
            })
            ->where('max_occupancy', '>=', $guestCount)
            ->where('minimum_nights', '<=', $nights)
            ->where('currency', $currency)
            ->orderBy('name')
            ->get([
                'id',
                'room_type_id',
                'name',
                'nightly_rate',
                'currency',
                'minimum_nights',
                'max_occupancy',
                'valid_from',
                'valid_until',
            ])
            ->groupBy('room_type_id');

        return [
            'workspace' => [
                'id' => $workspace->getKey(),
                'name' => $workspace->name,
                'currency' => $currency,
                'timezone' => $organization->timezone,
            ],
            'branch' => ['id' => (int) $branch->id, 'name' => $branch->name],
            'arrivalDate' => $arrivalDate,
            'departureDate' => $departureDate,
            'nights' => $nights,
            'guestCount' => $guestCount,
            'rooms' => $availableRooms->map(fn (object $room): array => [
                'id' => (int) $room->id,
                'roomTypeId' => (int) $room->room_type_id,
                'roomNumber' => $room->room_number,
                'floor' => $room->floor,
                'roomTypeName' => $room->room_type_name,
                'capacity' => (int) $room->capacity,
                'rates' => $rates->get($room->room_type_id, collect())->map(fn (object $rate): array => [
                    'id' => (int) $rate->id,
                    'name' => $rate->name,
                    'nightlyRate' => (string) $rate->nightly_rate,
                    'currency' => $rate->currency,
                    'minimumNights' => (int) $rate->minimum_nights,
                    'maxOccupancy' => (int) $rate->max_occupancy,
                ])->values(),
            ])->values(),
        ];
    }

    /**
     * Return nights without a free room for the requested guest count.
     * This is calendar guidance only; availability() and createReservation()
     * remain authoritative for the complete stay and final transaction.
     */
    public function calendarAvailability(
        int $workspaceId,
        int $branchId,
        User $actor,
        string $startDate,
        string $endDate,
        int $guestCount = 1,
    ): array {
        [$tenant, $workspace, , $branch] = $this->context(
            $workspaceId,
            $branchId,
            $actor,
        );

        $start = CarbonImmutable::parse($startDate, 'UTC')->startOfDay();
        $end = CarbonImmutable::parse($endDate, 'UTC')->startOfDay();

        if (
            $end->lt($start)
            || $start->diffInDays($end) > 70
            || $guestCount < 1
            || $guestCount > 300
        ) {
            throw ValidationException::withMessages([
                'calendar' => 'بازه تقویم یا تعداد مهمان برای بررسی ظرفیت معتبر نیست.',
            ]);
        }

        $rooms = DB::table('hospitality_rooms')
            ->join('hospitality_room_types', function ($join): void {
                $join->on('hospitality_room_types.id', '=', 'hospitality_rooms.room_type_id')
                    ->on('hospitality_room_types.tenant_id', '=', 'hospitality_rooms.tenant_id')
                    ->on('hospitality_room_types.workspace_id', '=', 'hospitality_rooms.workspace_id');
            })
            ->where('hospitality_rooms.tenant_id', $tenant->getKey())
            ->where('hospitality_rooms.workspace_id', $workspace->getKey())
            ->where('hospitality_rooms.branch_id', $branch->id)
            ->whereIn('hospitality_rooms.operational_status', ['ready', 'occupied'])
            ->where('hospitality_room_types.is_active', true)
            ->where('hospitality_room_types.capacity', '>=', $guestCount)
            ->orderBy('hospitality_rooms.room_number')
            ->get(['hospitality_rooms.id']);

        $roomIds = $rooms->pluck('id')->map(static fn ($id): int => (int) $id);
        $reservationsByRoom = $roomIds->isEmpty()
            ? collect()
            : DB::table('hospitality_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->whereIn('room_id', $roomIds->all())
                ->whereIn('status', self::ACTIVE_RESERVATION_STATUSES)
                ->where('arrival_date', '<=', $end->toDateString())
                ->where('departure_date', '>', $start->toDateString())
                ->get(['room_id', 'arrival_date', 'departure_date'])
                ->groupBy('room_id');

        $blockedDates = [];
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $date = $day->toDateString();
            $hasAvailableRoom = $rooms->contains(function (object $room) use ($reservationsByRoom, $date): bool {
                $roomReservations = $reservationsByRoom->get((int) $room->id, collect());

                return ! $roomReservations->contains(
                    static fn (object $reservation): bool => (string) $reservation->arrival_date <= $date
                        && (string) $reservation->departure_date > $date,
                );
            });

            if (! $hasAvailableRoom) {
                $blockedDates[] = $date;
            }
        }

        return [
            'startDate' => $start->toDateString(),
            'endDate' => $end->toDateString(),
            'guestCount' => $guestCount,
            'blockedDates' => $blockedDates,
        ];
    }

    public function createRoomType(
        int $workspaceId,
        int $branchId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, , $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $name = trim((string) $data['name']);
            $capacity = (int) $data['capacity'];

            if ($name === '' || $capacity < 1 || $capacity > 300) {
                throw ValidationException::withMessages(['room_type' => 'مشخصات نوع اتاق معتبر نیست.']);
            }

            $code = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                'workspace',
                'hospitality.room_type',
                'RT',
                'hospitality_room_types',
                'code',
            );

            $exists = DB::table('hospitality_room_types')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('code', $code)
                ->exists();

            if ($exists) {
                throw ValidationException::withMessages(['code' => 'کد نوع اتاق در این فضای کاری تکراری است.']);
            }

            $amenities = array_values(array_unique(array_filter(array_map(
                static fn (mixed $value): string => trim((string) $value),
                $data['amenities'] ?? [],
            ))));

            $id = (int) DB::table('hospitality_room_types')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'code' => $code,
                'name' => $name,
                'description' => isset($data['description']) ? trim((string) $data['description']) : null,
                'capacity' => $capacity,
                'bed_configuration' => isset($data['bed_configuration']) ? trim((string) $data['bed_configuration']) : null,
                'amenities' => json_encode($amenities, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->recordAudit($tenant->getKey(), $workspace->getKey(), $actor, 'hospitality.room_type.created', 'hospitality_room_type', $id, [
                'branch_id' => $branch->id,
                'capacity' => $capacity,
            ]);

            return $id;
        });
    }

    public function createRoom(
        int $workspaceId,
        int $branchId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, , $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $roomType = DB::table('hospitality_room_types')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) $data['room_type_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            abort_unless($roomType, 404);
            $roomNumber = trim((string) $data['room_number']);

            if ($roomNumber === '') {
                throw ValidationException::withMessages(['room_number' => 'شماره اتاق الزامی است.']);
            }

            if (DB::table('hospitality_rooms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('room_number', $roomNumber)
                ->exists()) {
                throw ValidationException::withMessages(['room_number' => 'شماره اتاق در این شعبه تکراری است.']);
            }

            $id = (int) DB::table('hospitality_rooms')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'room_type_id' => $roomType->id,
                'room_number' => $roomNumber,
                'floor' => isset($data['floor']) ? trim((string) $data['floor']) : null,
                'operational_status' => 'ready',
                'revision' => 1,
                'internal_note' => isset($data['internal_note']) ? trim((string) $data['internal_note']) : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->recordAudit($tenant->getKey(), $workspace->getKey(), $actor, 'hospitality.room.created', 'hospitality_room', $id, [
                'branch_id' => $branch->id,
                'room_type_id' => (int) $roomType->id,
            ]);

            return $id;
        });
    }

    public function createRate(
        int $workspaceId,
        int $branchId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, $organization, $branch, $currency] = $this->context($workspaceId, $branchId, $actor, true);
            $roomType = DB::table('hospitality_room_types')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', (int) $data['room_type_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            abort_unless($roomType, 404);

            $nightlyRate = trim((string) $data['nightly_rate']);
            $validFrom = (string) $data['valid_from'];
            $validUntil = $data['valid_until'] ?? null;
            $minimumNights = (int) $data['minimum_nights'];
            $maxOccupancy = (int) $data['max_occupancy'];
            if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $nightlyRate)
                || ! preg_match('/[1-9]/', $nightlyRate)
                || $minimumNights < 1
                || $minimumNights > 365
                || $maxOccupancy < 1
                || $maxOccupancy > (int) $roomType->capacity
                || ! preg_match('/^[A-Z]{3}$/', $currency)
                || $currency !== strtoupper((string) $organization->currency)) {
                throw ValidationException::withMessages(['rate' => 'نرخ یا محدودیت‌های تعرفه معتبر نیست.']);
            }

            $currencySettings = $this->currencySettings($tenant, $workspace);
            $nightlyRate = $this->normalizeCurrencyAmount($nightlyRate, $currencySettings);
            if (Decimal::compare($nightlyRate, '0') <= 0) {
                throw ValidationException::withMessages(['nightly_rate' => 'نرخ هر شب پس از گردکردن ارز باید مثبت باشد.']);
            }

            if ($validUntil !== null && $validUntil < $validFrom) {
                throw ValidationException::withMessages(['valid_until' => 'پایان اعتبار تعرفه نباید قبل از شروع آن باشد.']);
            }
            $rateValidationEnd = $validUntil !== null
                ? CarbonImmutable::parse($validUntil)->addDay()->toDateString()
                : CarbonImmutable::parse($validFrom)->addDay()->toDateString();
            $this->assertDateRange($validFrom, $rateValidationEnd);

            $name = trim((string) $data['name']);
            if ($name === '') {
                throw ValidationException::withMessages(['name' => 'نام تعرفه الزامی است.']);
            }

            $duplicateRate = DB::table('hospitality_room_rates')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('room_type_id', $roomType->id)
                ->where('name', $name)
                ->where('valid_from', $validFrom)
                ->exists();

            if ($duplicateRate) {
                throw ValidationException::withMessages(['name' => 'تعرفه‌ای با همین نام و تاریخ شروع قبلاً ثبت شده است.']);
            }

            $id = (int) DB::table('hospitality_room_rates')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'room_type_id' => $roomType->id,
                'name' => $name,
                'nightly_rate' => $nightlyRate,
                'currency' => $currency,
                'valid_from' => $validFrom,
                'valid_until' => $validUntil,
                'minimum_nights' => $minimumNights,
                'max_occupancy' => $maxOccupancy,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->recordAudit($tenant->getKey(), $workspace->getKey(), $actor, 'hospitality.rate.created', 'hospitality_room_rate', $id, [
                'branch_id' => $branch->id,
                'room_type_id' => (int) $roomType->id,
                'currency' => $currency,
            ]);

            return $id;
        });
    }

    /**
     * Return a bounded, branch-scoped operational report without guest or financial data.
     *
     * @return array<string, mixed>
     */
    public function reportData(
        int $workspaceId,
        int $branchId,
        User $actor,
        string $from,
        string $to,
    ): array {
        [$tenant, $workspace, $organization, $branch] = $this->context($workspaceId, $branchId, $actor);

        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        if ($workspaceRole === null
            || ! $this->permissions->allows((string) $workspaceRole, 'reports.view', (int) $workspace->getKey())) {
            throw new AuthorizationException('برای مشاهده گزارش عملیاتی اقامتگاه مجوز reports.view لازم است.');
        }

        $timezone = trim((string) ($organization->timezone ?? '')) ?: (string) config('app.timezone');

        try {
            $fromDate = CarbonImmutable::createFromFormat('!Y-m-d', $from, $timezone);
            $toDate = CarbonImmutable::createFromFormat('!Y-m-d', $to, $timezone);
        } catch (\Throwable) {
            $fromDate = null;
            $toDate = null;
        }

        if (! $fromDate
            || ! $toDate
            || $fromDate->format('Y-m-d') !== $from
            || $toDate->format('Y-m-d') !== $to
            || $toDate->lessThan($fromDate)
            || $fromDate->diffInDays($toDate) > 93) {
            throw ValidationException::withMessages([
                'from' => 'بازه گزارش باید معتبر، غیرمعکوس و حداکثر ۹۳ روز باشد.',
            ]);
        }

        $fromAt = $fromDate->startOfDay()->utc()->toDateTimeString();
        $toAt = $toDate->endOfDay()->utc()->toDateTimeString();
        $tenantId = (int) $tenant->getKey();
        $activeWorkspaceId = (int) $workspace->getKey();
        $activeBranchId = (int) $branch->id;

        $roomStatusCounts = DB::table('hospitality_rooms')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $activeWorkspaceId)
            ->where('branch_id', $activeBranchId)
            ->select('operational_status as status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('operational_status')
            ->orderBy('operational_status')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => mb_substr((string) $row->status, 0, 32, 'UTF-8'),
                'total' => max(0, (int) $row->total),
            ])
            ->values()
            ->all();

        $reservationStatusCounts = DB::table('hospitality_reservations')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $activeWorkspaceId)
            ->where('branch_id', $activeBranchId)
            ->whereBetween('arrival_date', [$fromDate->toDateString(), $toDate->toDateString()])
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => mb_substr((string) $row->status, 0, 32, 'UTF-8'),
                'total' => max(0, (int) $row->total),
            ])
            ->values()
            ->all();

        $arrivals = DB::table('hospitality_stays')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $activeWorkspaceId)
            ->where('branch_id', $activeBranchId)
            ->whereNotNull('checked_in_at')
            ->whereBetween('checked_in_at', [$fromAt, $toAt])
            ->count();

        $departures = DB::table('hospitality_stays')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $activeWorkspaceId)
            ->where('branch_id', $activeBranchId)
            ->whereNotNull('checked_out_at')
            ->whereBetween('checked_out_at', [$fromAt, $toAt])
            ->count();

        $housekeepingStatusCounts = DB::table('hospitality_housekeeping_tasks')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $activeWorkspaceId)
            ->where('branch_id', $activeBranchId)
            ->whereBetween('created_at', [$fromAt, $toAt])
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => mb_substr((string) $row->status, 0, 32, 'UTF-8'),
                'total' => max(0, (int) $row->total),
            ])
            ->values()
            ->all();

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'branch_name' => mb_substr((string) $branch->name, 0, 160, 'UTF-8'),
            'from' => $fromDate->toDateString(),
            'to' => $toDate->toDateString(),
            'timezone' => $timezone,
            'summary' => [
                'rooms_total' => array_sum(array_column($roomStatusCounts, 'total')),
                'scheduled_arrivals_total' => array_sum(array_column($reservationStatusCounts, 'total')),
                'actual_check_ins_total' => max(0, (int) $arrivals),
                'actual_check_outs_total' => max(0, (int) $departures),
                'housekeeping_tasks_total' => array_sum(array_column($housekeepingStatusCounts, 'total')),
            ],
            'rooms_by_operational_status' => $roomStatusCounts,
            'reservations_by_status' => $reservationStatusCounts,
            'housekeeping_tasks_by_status' => $housekeepingStatusCounts,
            'generated_at' => now()->utc()->toIso8601String(),
            'privacy' => 'Only branch-scoped operational counts are returned. Guest identities, contacts, private notes, room numbers, reservation identifiers, folio amounts, deposits and payment records are never returned.',
        ];
    }

    /**
     * Return a complete branch-scoped folio summary. Operational status counts
     * are available to Hospitality readers; amounts are restricted to finance
     * viewers and are never combined across currencies.
     *
     * @return array<string, mixed>
     */
    public function folioSummaryData(int $workspaceId, int $branchId, User $actor): array
    {
        [$tenant, $workspace, , $branch, , , , $canViewFinance] = $this->context(
            $workspaceId,
            $branchId,
            $actor,
        );

        $folios = DB::table('hospitality_folios')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id);

        $byStatus = (clone $folios)
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => mb_substr((string) $row->status, 0, 20, 'UTF-8'),
                'count' => max(0, (int) $row->total),
            ])
            ->values()
            ->all();

        $financialTotals = [];
        if ($canViewFinance) {
            $financialTotals = (clone $folios)
                ->select('currency')
                ->selectRaw('COUNT(*) AS folio_count')
                ->selectRaw('SUM(total_amount) AS billed_total')
                ->selectRaw('SUM(paid_amount) AS paid_total')
                ->selectRaw('SUM(deposit_applied) AS deposit_applied_total')
                ->selectRaw('SUM(CASE WHEN total_amount > paid_amount THEN total_amount - paid_amount ELSE 0 END) AS outstanding_total')
                ->groupBy('currency')
                ->orderBy('currency')
                ->get()
                ->filter(static fn (object $row): bool => preg_match('/^[A-Z]{3}$/', strtoupper((string) $row->currency)) === 1)
                ->map(static fn (object $row): array => [
                    'currency' => strtoupper((string) $row->currency),
                    'folio_count' => max(0, (int) $row->folio_count),
                    'billed_total' => Decimal::add('0.0000', (string) ($row->billed_total ?? '0.0000')),
                    'paid_total' => Decimal::add('0.0000', (string) ($row->paid_total ?? '0.0000')),
                    'deposit_applied_total' => Decimal::add('0.0000', (string) ($row->deposit_applied_total ?? '0.0000')),
                    'outstanding_total' => Decimal::add('0.0000', (string) ($row->outstanding_total ?? '0.0000')),
                ])
                ->values()
                ->all();
        }

        return [
            'module' => 'hospitality',
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'branch_name' => mb_substr((string) $branch->name, 0, 160, 'UTF-8'),
            'folio_count' => array_sum(array_column($byStatus, 'count')),
            'by_status' => $byStatus,
            'financial_details_available' => (bool) $canViewFinance,
            'financial_totals_by_currency' => $financialTotals,
            'financial_note' => $canViewFinance
                ? 'مبالغ به تفکیک ارز هستند. paid_total شامل پیش‌پرداخت تخصیص‌یافته است و deposit_applied_total زیرمجموعه آن است؛ این دو را با هم جمع نکنید. outstanding_total برابر مبلغ صورتحساب منهای مبلغ پرداخت‌شده است و درآمد یا سود را نشان نمی‌دهد.'
                : 'برای مشاهده مبلغ صورتحساب، پرداخت و مانده، مجوز finance.view لازم است.',
            'generated_at' => now()->utc()->toIso8601String(),
            'privacy' => 'فقط تعداد وضعیت‌ها و جمع‌های تجمیعی همان شعبه بازگردانده می‌شوند. نام و اطلاعات تماس مهمان، شماره اتاق، شناسه رزرو/فولیو، ردیف پرداخت، اطلاعات حساب و شناسه دفترکل هرگز بازگردانده نمی‌شوند.',
        ];
    }

    public function createReservation(
        int $workspaceId,
        int $branchId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, $organization, $branch, $currency] = $this->context($workspaceId, $branchId, $actor, true);
            $currencySettings = $this->currencySettings($tenant, $workspace);
            $today = CarbonImmutable::now((string) $organization->timezone)->toDateString();

            $idempotencyKey = trim((string) $data['idempotency_key']);
            $this->assertIdempotencyKey($idempotencyKey);
            $arrival = (string) $data['arrival_date'];
            $departure = (string) $data['departure_date'];
            $arrivalTime = isset($data['arrival_time']) && $data['arrival_time'] !== '' ? (string) $data['arrival_time'] : null;
            $departureTime = isset($data['departure_time']) && $data['departure_time'] !== '' ? (string) $data['departure_time'] : null;
            $guestCount = (int) $data['guest_count'];
            $roomId = (int) $data['room_id'];
            $rateId = (int) $data['rate_id'];
            $guestName = trim((string) $data['guest_name']);
            $guestEmail = isset($data['guest_email']) ? trim((string) $data['guest_email']) : '';
            $guestPhone = isset($data['guest_phone']) ? trim((string) $data['guest_phone']) : '';
            $taxRate = trim((string) ($data['tax_rate'] ?? '0.0000'));
            $depositAmount = trim((string) ($data['deposit_amount'] ?? '0.0000'));
            $depositFinancialAccountId = isset($data['deposit_financial_account_id'])
                ? (int) $data['deposit_financial_account_id']
                : null;
            $nights = $this->assertDateRange($arrival, $departure);

            if ($arrival < $today) {
                throw ValidationException::withMessages(['arrival_date' => 'تاریخ ورود نمی‌تواند در گذشته باشد.']);
            }
            if ($guestName === '' || $guestCount < 1 || $guestCount > 300) {
                throw ValidationException::withMessages(['guest_name' => 'نام و تعداد مهمان معتبر نیست.']);
            }
            if (! preg_match('/^(?:0|[1-9][0-9]{0,2})(?:\.[0-9]{1,4})?$/', $taxRate)
                || Decimal::compare($taxRate, '100.0000') > 0) {
                throw ValidationException::withMessages(['tax_rate' => 'نرخ مالیات باید بین صفر تا صد درصد باشد.']);
            }
            if (Decimal::compare($taxRate, '0') > 0) {
                $this->assertFinancePermission($workspace->getKey(), $tenant->getKey(), $actor);
            }
            if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $depositAmount)) {
                throw ValidationException::withMessages(['deposit_amount' => 'مبلغ پیش‌پرداخت معتبر نیست.']);
            }
            $rawDepositAmount = $depositAmount;
            $depositAmount = $this->normalizeCurrencyAmount($depositAmount, $currencySettings);
            if (Decimal::compare($rawDepositAmount, '0') > 0 && Decimal::compare($depositAmount, '0') <= 0) {
                throw ValidationException::withMessages(['deposit_amount' => 'پیش‌پرداخت پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.']);
            }
            if (Decimal::compare($depositAmount, '0') > 0) {
                if ($depositFinancialAccountId === null) {
                    throw ValidationException::withMessages(['deposit_financial_account_id' => 'برای دریافت پیش‌پرداخت، حساب مالی لازم است.']);
                }
                $this->assertFinancePermission($workspace->getKey(), $tenant->getKey(), $actor);
            } elseif ($depositFinancialAccountId !== null) {
                throw ValidationException::withMessages(['deposit_financial_account_id' => 'انتخاب حساب فقط همراه با مبلغ پیش‌پرداخت مجاز است.']);
            }

            $payload = [
                'actor_id' => $actor->getKey(),
                'branch_id' => $branch->id,
                'room_id' => $roomId,
                'rate_id' => $rateId,
                'guest_name' => $guestName,
                'guest_email' => $guestEmail,
                'guest_phone' => $guestPhone,
                'guest_count' => $guestCount,
                'arrival_date' => $arrival,
                'departure_date' => $departure,
                'tax_rate' => $taxRate,
                'deposit_amount' => $depositAmount,
                'deposit_financial_account_id' => $depositFinancialAccountId,
            ];
            if ($arrivalTime !== null) {
                $payload['arrival_time'] = $arrivalTime;
            }
            if ($departureTime !== null) {
                $payload['departure_time'] = $departureTime;
            }
            $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('hospitality_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals($existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای رزرو دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $room = DB::table('hospitality_rooms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $roomId)
                ->lockForUpdate()
                ->first();

            abort_unless($room, 404);
            if (! in_array($room->operational_status, ['ready', 'occupied'], true)) {
                throw ValidationException::withMessages(['room_id' => 'وضعیت عملیاتی اتاق برای رزرو بازه انتخاب‌شده مناسب نیست.']);
            }

            $roomType = DB::table('hospitality_room_types')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $room->room_type_id)
                ->where('is_active', true)
                ->first();

            abort_unless($roomType, 404);

            $rate = DB::table('hospitality_room_rates')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('room_type_id', $roomType->id)
                ->where('id', $rateId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            abort_unless($rate, 404);
            $this->assertRateCovers($rate, $arrival, $departure, $guestCount, (int) $roomType->capacity);

            if ($rate->currency !== $currency) {
                throw ValidationException::withMessages(['rate_id' => 'واحد پول تعرفه با واحد پول سازمان یکسان نیست.']);
            }

            if ($this->reservationOverlapExists(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                $roomId,
                $arrival,
                $departure,
            )) {
                throw ValidationException::withMessages(['room_id' => 'این اتاق در بازه انتخاب‌شده قبلاً رزرو شده است.']);
            }

            $nightlyRate = $this->normalizeCurrencyAmount((string) $rate->nightly_rate, $currencySettings);
            $subtotalAmount = $this->multiplyCurrencyAmounts($nightlyRate, (string) $nights, $currencySettings);
            $taxAmount = $this->percentageAmount($subtotalAmount, $taxRate, $currencySettings);
            $totalAmount = $this->normalizeCurrencyAmount(Decimal::add($subtotalAmount, $taxAmount), $currencySettings);
            if (Decimal::compare($depositAmount, $totalAmount) > 0) {
                throw ValidationException::withMessages(['deposit_amount' => 'پیش‌پرداخت نمی‌تواند از مبلغ کل رزرو بیشتر باشد.']);
            }

            $reservationId = (int) DB::table('hospitality_reservations')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'room_type_id' => $roomType->id,
                'room_id' => $room->id,
                'rate_id' => $rate->id,
                'guest_name' => $guestName,
                'guest_email' => $guestEmail !== '' ? $guestEmail : null,
                'guest_phone' => $guestPhone !== '' ? $guestPhone : null,
                'guest_count' => $guestCount,
                'arrival_date' => $arrival,
                'departure_date' => $departure,
                'arrival_time' => $arrivalTime,
                'departure_time' => $departureTime,
                'status' => 'confirmed',
                'revision' => 1,
                'nightly_rate_snapshot' => $nightlyRate,
                'minimum_nights_snapshot' => $rate->minimum_nights,
                'total_amount' => $totalAmount,
                'subtotal_amount' => $subtotalAmount,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'deposit_amount' => $depositAmount,
                'deposit_financial_account_id' => Decimal::compare($depositAmount, '0') > 0 ? $depositFinancialAccountId : null,
                'deposit_ledger_entry_id' => null,
                'penalty_amount' => '0.0000',
                'penalty_ledger_entry_id' => null,
                'deposit_refundable_amount' => '0.0000',
                'currency' => $currency,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (Decimal::compare($depositAmount, '0') > 0) {
                $cashAccountChartId = $this->financialAccountChartId(
                    $tenant,
                    $workspace,
                    $actor,
                    (int) $depositFinancialAccountId,
                    (int) $branch->id,
                    $currency,
                );
                $advanceChartId = $this->chartAccountId($tenant, $workspace, $actor, '2200');
                $depositLedgerId = $this->postJournal(
                    $workspace,
                    $actor,
                    (int) $branch->id,
                    $currency,
                    'دریافت پیش‌پرداخت رزرو #'.$reservationId,
                    hash('sha256', 'hospitality.reservation.deposit:'.$tenant->getKey().':'.$workspace->getKey().':'.$reservationId),
                    $reservationId,
                    [
                        ['chart_account_id' => $cashAccountChartId, 'side' => 'debit', 'amount' => $depositAmount],
                        ['chart_account_id' => $advanceChartId, 'side' => 'credit', 'amount' => $depositAmount],
                    ],
                );
                DB::table('hospitality_reservations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $reservationId)
                    ->update(['deposit_ledger_entry_id' => $depositLedgerId, 'updated_at' => now()]);
            }

            $eventIdempotency = hash('sha256', 'hospitality.reservation.created:'.$idempotencyKey);
            $reservationEventId = $this->recordReservationEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                $reservationId,
                $actor,
                null,
                'confirmed',
                null,
                $eventIdempotency,
                $payloadHash,
            );

            $this->recordAudit($tenant->getKey(), $workspace->getKey(), $actor, 'hospitality.reservation.created', 'hospitality_reservation', $reservationId, [
                'branch_id' => $branch->id,
                'room_id' => $room->id,
                'guest_count' => $guestCount,
                'nights' => $nights,
                'currency' => $currency,
            ]);

            $this->publishReservationIntegrationEvent(
                $tenant,
                $workspace,
                (int) $branch->id,
                $actor,
                'hospitality.reservation.confirmed',
                $reservationEventId,
                [
                    'reservation_id' => $reservationId,
                    'room_id' => (int) $room->id,
                    'guest_count' => $guestCount,
                    'arrival_date' => $arrival,
                    'departure_date' => $departure,
                    'total_amount' => $totalAmount,
                    'currency' => $currency,
                ],
                $guestPhone,
            );

            return $reservationId;
        });
    }

    public function updateReservationDates(
        int $workspaceId,
        int $branchId,
        int $reservationId,
        User $actor,
        int $expectedRevision,
        string $arrival,
        string $departure,
        string $idempotencyKey,
        ?string $arrivalTime = null,
        ?string $departureTime = null,
        ?string $reason = null,
    ): void {
        DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $reservationId,
            $actor,
            $expectedRevision,
            $arrival,
            $departure,
            $idempotencyKey,
            $arrivalTime,
            $departureTime,
            $reason,
        ): void {
            [$tenant, $workspace, $organization, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $currencySettings = $this->currencySettings($tenant, $workspace);
            $today = CarbonImmutable::now((string) $organization->timezone)->toDateString();
            $this->assertIdempotencyKey($idempotencyKey);
            $nights = $this->assertDateRange($arrival, $departure);

            $payload = [
                'actor_id' => $actor->getKey(),
                'reservation_id' => $reservationId,
                'expected_revision' => $expectedRevision,
                'arrival_date' => $arrival,
                'departure_date' => $departure,
            ];
            if ($arrivalTime !== null) {
                $payload['arrival_time'] = $arrivalTime;
            }
            if ($departureTime !== null) {
                $payload['departure_time'] = $departureTime;
            }
            if ($reason !== null && trim($reason) !== '') {
                $payload['reason'] = trim($reason);
            }
            $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

            $existingEvent = DB::table('hospitality_reservation_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent) {
                if (! hash_equals($existingEvent->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید قبلاً برای تغییر رزرو دیگری استفاده شده است.']);
                }

                return;
            }

            $reservation = DB::table('hospitality_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $reservationId)
                ->lockForUpdate()
                ->first();

            abort_unless($reservation, 404);
            if ((int) $reservation->revision !== $expectedRevision
                || ! in_array($reservation->status, ['confirmed', 'checked_in'], true)) {
                abort(409, 'رزرو تغییر کرده یا امکان تغییر تاریخ آن وجود ندارد.');
            }

            $stay = null;
            if ($reservation->status === 'checked_in') {
                $stay = DB::table('hospitality_stays')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('reservation_id', $reservationId)
                    ->whereIn('status', ['active', 'checkout_due', 'awaiting_settlement'])
                    ->lockForUpdate()
                    ->first();

                abort_unless($stay, 404);
            }

            if ($reservation->status === 'checked_in'
                || Decimal::compare((string) $reservation->tax_rate, '0') > 0
                || Decimal::compare((string) $reservation->deposit_amount, '0') > 0) {
                $this->assertFinancePermission($workspace->getKey(), $tenant->getKey(), $actor);
            }

            if ($reservation->status === 'confirmed' && $arrival < $today) {
                throw ValidationException::withMessages(['arrival_date' => 'تاریخ ورود نمی‌تواند در گذشته باشد.']);
            }

            $effectiveArrivalTime = $arrivalTime ?? ($reservation->arrival_time !== null ? (string) $reservation->arrival_time : null);
            $effectiveDepartureTime = $departureTime ?? ($reservation->departure_time !== null ? (string) $reservation->departure_time : null);
            $timezone = (string) $organization->timezone;
            $newArrivalAt = CarbonImmutable::parse($arrival.' '.($effectiveArrivalTime ?? '00:00:00'), $timezone);
            $newDepartureAt = CarbonImmutable::parse($departure.' '.($effectiveDepartureTime ?? '00:00:00'), $timezone);
            if ($newDepartureAt->lessThanOrEqualTo($newArrivalAt)) {
                throw ValidationException::withMessages(['departure_time' => 'زمان خروج باید پس از زمان ورود باشد.']);
            }

            if ($reservation->status === 'checked_in' && $arrival !== (string) $reservation->arrival_date) {
                throw ValidationException::withMessages(['arrival_date' => 'پس از پذیرش، تاریخ ورود قابل تغییر نیست.']);
            }

            if ($reservation->status === 'checked_in') {
                $currentDepartureAt = CarbonImmutable::parse(
                    (string) $reservation->departure_date.' '.(($reservation->departure_time ?? null) ?: '00:00:00'),
                    $timezone,
                );
                if ($newDepartureAt->lessThanOrEqualTo($currentDepartureAt)) {
                    throw ValidationException::withMessages(['departure_date' => 'تمدید اقامت باید زمان خروج را افزایش دهد.']);
                }
                if ($nights <= $this->assertDateRange($arrival, (string) $reservation->departure_date)) {
                    throw ValidationException::withMessages([
                        'departure_time' => 'تعرفه ساعتی خروج دیرهنگام در این شعبه تعریف نشده است؛ تمدید قابل محاسبه باید حداقل یک شب کامل اضافه کند.',
                    ]);
                }
            }

            $room = DB::table('hospitality_rooms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $reservation->room_id)
                ->lockForUpdate()
                ->first();

            abort_unless($room, 404);
            $expectedRoomStatus = $reservation->status === 'checked_in' ? 'occupied' : null;
            if ($expectedRoomStatus !== null && $room->operational_status !== $expectedRoomStatus) {
                throw ValidationException::withMessages(['room' => 'وضعیت عملیاتی اتاق با اقامت فعال سازگار نیست.']);
            }

            $roomType = DB::table('hospitality_room_types')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $reservation->room_type_id)
                ->first();
            abort_unless($roomType, 404);

            $rate = DB::table('hospitality_room_rates')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $reservation->rate_id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $rate) {
                throw ValidationException::withMessages(['rate_id' => 'تعرفه اصلی دیگر فعال نیست؛ برای تغییر بازه، تعرفه فعال معتبر لازم است.']);
            }

            $this->assertRateCovers(
                $rate,
                $arrival,
                $departure,
                (int) $reservation->guest_count,
                (int) $roomType->capacity,
            );

            if ($this->reservationOverlapExists(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                (int) $reservation->room_id,
                $arrival,
                $departure,
                $reservationId,
            )) {
                throw ValidationException::withMessages(['departure_date' => 'این بازه با رزرو دیگری هم‌پوشانی دارد.']);
            }

            $nightlyRate = $this->normalizeCurrencyAmount((string) $reservation->nightly_rate_snapshot, $currencySettings);
            $subtotalAmount = $this->multiplyCurrencyAmounts($nightlyRate, (string) $nights, $currencySettings);
            $taxRate = (string) $reservation->tax_rate;
            $taxAmount = $this->percentageAmount($subtotalAmount, $taxRate, $currencySettings);
            $totalAmount = $this->normalizeCurrencyAmount(Decimal::add($subtotalAmount, $taxAmount), $currencySettings);

            if ($reservation->status === 'checked_in') {
                $folio = DB::table('hospitality_folios')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('stay_id', $stay->id)
                    ->lockForUpdate()
                    ->first();

                if (! $folio || ! in_array($folio->status, ['open', 'partial', 'settled'], true)) {
                    throw ValidationException::withMessages(['departure_date' => 'پرونده مالی اقامت در وضعیت قابل تمدید نیست.']);
                }

                $lodgingItem = DB::table('hospitality_folio_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('folio_id', $folio->id)
                    ->where('kind', 'accommodation')
                    ->lockForUpdate()
                    ->first();

                if (! $lodgingItem) {
                    throw ValidationException::withMessages(['folio' => 'قلم اقامت پرونده پیدا نشد؛ تمدید انجام نشد.']);
                }

                $previousAccommodationTotal = (string) $lodgingItem->total_amount;
                $previousDepartureDate = (string) $reservation->departure_date;
                $previousDepartureTime = $reservation->departure_time !== null ? (string) $reservation->departure_time : null;
                $previousNights = $this->assertDateRange($arrival, $previousDepartureDate);

                DB::table('hospitality_folio_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $lodgingItem->id)
                    ->update([
                        'quantity' => (string) $nights,
                        'unit_amount' => $nightlyRate,
                        'subtotal_amount' => $subtotalAmount,
                        'tax_rate' => $taxRate,
                        'tax_amount' => $taxAmount,
                        'total_amount' => $totalAmount,
                        'updated_at' => now(),
                    ]);

                $folioTotal = '0.0000';
                $folioSubtotal = '0.0000';
                $folioTax = '0.0000';
                $folioItems = DB::table('hospitality_folio_items')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('folio_id', $folio->id)
                    ->get(['total_amount', 'subtotal_amount', 'tax_amount']);
                foreach ($folioItems as $folioItem) {
                    $folioTotal = Decimal::add($folioTotal, (string) $folioItem->total_amount);
                    $folioSubtotal = Decimal::add($folioSubtotal, (string) $folioItem->subtotal_amount);
                    $folioTax = Decimal::add($folioTax, (string) $folioItem->tax_amount);
                }

                $extensionLedgerEntryId = null;
                $nextFolioStatus = (string) $folio->status;
                $nextSettledAt = $folio->settled_at;
                $nextSettlementKey = $folio->settlement_idempotency_key;
                $nextSettlementHash = $folio->settlement_payload_hash;

                if ($folio->recognized_at !== null) {
                    $incrementSubtotal = Decimal::subtract($folioSubtotal, (string) $folio->subtotal_amount);
                    $incrementTax = Decimal::subtract($folioTax, (string) $folio->tax_amount);
                    $incrementTotal = Decimal::subtract($folioTotal, (string) $folio->total_amount);

                    if (Decimal::compare($incrementTotal, '0') <= 0) {
                        throw ValidationException::withMessages([
                            'departure_date' => 'تمدید باید مبلغ مثبت و قابل محاسبه به پرونده اضافه کند.',
                        ]);
                    }

                    $extensionLedgerEntryId = $this->recognizeFolioIncrement(
                        $tenant,
                        $workspace,
                        $branch,
                        $actor,
                        $folio,
                        $incrementSubtotal,
                        $incrementTax,
                        $incrementTotal,
                        'شناسایی هزینه تمدید اقامت #'.$folio->id,
                        $idempotencyKey,
                    );

                    $paidAmount = (string) $folio->paid_amount;
                    $isSettled = Decimal::compare($paidAmount, $folioTotal) >= 0;
                    $nextFolioStatus = $isSettled
                        ? 'settled'
                        : (Decimal::compare($paidAmount, '0') > 0 ? 'partial' : 'open');
                    $nextSettledAt = $isSettled ? ($folio->settled_at ?? now()) : null;
                    $nextSettlementKey = $isSettled ? $folio->settlement_idempotency_key : null;
                    $nextSettlementHash = $isSettled ? $folio->settlement_payload_hash : null;
                }

                DB::table('hospitality_folios')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('id', $folio->id)
                    ->update([
                        'subtotal_amount' => $folioSubtotal,
                        'tax_amount' => $folioTax,
                        'total_amount' => $folioTotal,
                        'status' => $nextFolioStatus,
                        'settled_at' => $nextSettledAt,
                        'settlement_idempotency_key' => $nextSettlementKey,
                        'settlement_payload_hash' => $nextSettlementHash,
                        'revision' => DB::raw('revision + 1'),
                        'updated_at' => now(),
                    ]);

                if ($extensionLedgerEntryId !== null) {
                    $this->recordAudit(
                        $tenant->getKey(),
                        $workspace->getKey(),
                        $actor,
                        'hospitality.folio.extension_recognized',
                        'hospitality_folio',
                        (int) $folio->id,
                        [
                            'branch_id' => (int) $branch->id,
                            'stay_id' => (int) $stay->id,
                            'ledger_entry_id' => $extensionLedgerEntryId,
                            'increment_amount' => Decimal::subtract($folioTotal, (string) $folio->total_amount),
                            'remaining_amount' => Decimal::subtract($folioTotal, (string) $folio->paid_amount),
                            'currency' => (string) $folio->currency,
                        ],
                    );
                }
            }

            DB::table('hospitality_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $reservationId)
                ->update([
                    'arrival_date' => $arrival,
                    'departure_date' => $departure,
                    'arrival_time' => $effectiveArrivalTime,
                    'departure_time' => $effectiveDepartureTime,
                    'nightly_rate_snapshot' => $nightlyRate,
                    'subtotal_amount' => $subtotalAmount,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmount,
                    'total_amount' => $totalAmount,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            if ($reservation->status === 'checked_in') {
                $extensionAmount = Decimal::subtract((string) $totalAmount, $previousAccommodationTotal);
                DB::table('hospitality_stay_extensions')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $branch->id,
                    'stay_id' => $stay->id,
                    'reservation_id' => $reservationId,
                    'previous_departure_date' => $previousDepartureDate,
                    'previous_departure_time' => $previousDepartureTime,
                    'new_departure_date' => $departure,
                    'new_departure_time' => $effectiveDepartureTime,
                    'previous_nights' => $previousNights,
                    'new_nights' => $nights,
                    'nightly_rate_snapshot' => $nightlyRate,
                    'previous_accommodation_total' => $previousAccommodationTotal,
                    'new_accommodation_total' => $totalAmount,
                    'extension_amount' => $extensionAmount,
                    'currency' => (string) $reservation->currency,
                    'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
                    'idempotency_key' => $idempotencyKey,
                    'payload_hash' => $payloadHash,
                    'created_by' => $actor->getKey(),
                    'extended_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('hospitality_stay_events')->insert([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'branch_id' => $branch->id,
                    'stay_id' => $stay->id,
                    'event_key' => 'extended',
                    'from_status' => $stay->status,
                    'to_status' => $stay->status,
                    'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
                    'actor_user_id' => $actor->getKey(),
                    'idempotency_key' => $idempotencyKey,
                    'payload_hash' => $payloadHash,
                    'occurred_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if (in_array($stay->status, ['checkout_due', 'awaiting_settlement'], true)) {
                    DB::table('hospitality_stays')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('branch_id', $branch->id)
                        ->where('id', $stay->id)
                        ->update([
                            'status' => 'active',
                            'revision' => DB::raw('revision + 1'),
                            'updated_at' => now(),
                        ]);
                }
            }

            $reservationEventId = $this->recordReservationEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                $reservationId,
                $actor,
                $reservation->status,
                $reservation->status,
                'reservation_dates_updated',
                $idempotencyKey,
                $payloadHash,
            );

            $this->recordAudit($tenant->getKey(), $workspace->getKey(), $actor, 'hospitality.reservation.dates_updated', 'hospitality_reservation', $reservationId, [
                'branch_id' => (int) $branch->id,
                'arrival_date' => $arrival,
                'departure_date' => $departure,
                'revision' => $expectedRevision + 1,
            ]);

            $this->publishReservationIntegrationEvent(
                $tenant,
                $workspace,
                (int) $branch->id,
                $actor,
                'hospitality.reservation.updated',
                $reservationEventId,
                [
                    'reservation_id' => $reservationId,
                    'arrival_date' => $arrival,
                    'departure_date' => $departure,
                    'arrival_time' => $effectiveArrivalTime,
                    'departure_time' => $effectiveDepartureTime,
                    'revision' => $expectedRevision + 1,
                ],
                (string) ($reservation->guest_phone ?? ''),
            );
        });
    }

    public function cancelReservation(
        int $workspaceId,
        int $branchId,
        int $reservationId,
        User $actor,
        int $expectedRevision,
        string $reason,
        string $penaltyAmount,
        string $idempotencyKey,
    ): void {
        DB::transaction(function () use ($workspaceId, $branchId, $reservationId, $actor, $expectedRevision, $reason, $penaltyAmount, $idempotencyKey): void {
            [$tenant, $workspace, , $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $currencySettings = $this->currencySettings($tenant, $workspace);
            $this->assertIdempotencyKey($idempotencyKey);
            $reason = trim($reason);
            $penaltyAmount = trim($penaltyAmount);

            if ($reason === '' || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages(['reason' => 'برای لغو رزرو، دلیل معتبر الزامی است.']);
            }
            if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $penaltyAmount)) {
                throw ValidationException::withMessages(['penalty_amount' => 'مبلغ جریمه لغو معتبر نیست.']);
            }
            $rawPenaltyAmount = $penaltyAmount;
            $penaltyAmount = $this->normalizeCurrencyAmount($penaltyAmount, $currencySettings);
            if (Decimal::compare($rawPenaltyAmount, '0') > 0 && Decimal::compare($penaltyAmount, '0') <= 0) {
                throw ValidationException::withMessages(['penalty_amount' => 'جریمه پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.']);
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'reservation_id' => $reservationId,
                'expected_revision' => $expectedRevision,
                'reason' => $reason,
                'penalty_amount' => $penaltyAmount,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('hospitality_reservation_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if (! hash_equals($existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای عملیات دیگری استفاده شده است.']);
                }

                return;
            }

            $reservation = DB::table('hospitality_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $reservationId)
                ->lockForUpdate()
                ->first();

            abort_unless($reservation, 404);
            if ((int) $reservation->revision !== $expectedRevision || $reservation->status !== 'confirmed') {
                abort(409, 'فقط رزرو تأییدشده با نسخه فعلی قابل لغو است.');
            }

            $depositAmount = (string) $reservation->deposit_amount;
            if (Decimal::compare($depositAmount, '0') > 0 || Decimal::compare($penaltyAmount, '0') > 0) {
                $this->assertFinancePermission($workspace->getKey(), $tenant->getKey(), $actor);
            }

            $depositAppliedToPenalty = Decimal::compare($penaltyAmount, $depositAmount) > 0
                ? $depositAmount
                : $penaltyAmount;
            $penaltyReceivable = Decimal::subtract($penaltyAmount, $depositAppliedToPenalty);

            $penaltyLedgerId = null;
            if (Decimal::compare($penaltyAmount, '0') > 0) {
                $this->assertFinancePermission($workspace->getKey(), $tenant->getKey(), $actor);
                $penaltyIncomeChartId = $this->chartAccountId($tenant, $workspace, $actor, '4100');
                $penaltyLines = [];
                if (Decimal::compare($depositAppliedToPenalty, '0') > 0) {
                    $penaltyLines[] = [
                        'chart_account_id' => $this->chartAccountId($tenant, $workspace, $actor, '2200'),
                        'side' => 'debit',
                        'amount' => $depositAppliedToPenalty,
                    ];
                }
                if (Decimal::compare($penaltyReceivable, '0') > 0) {
                    $penaltyLines[] = [
                        'chart_account_id' => $this->chartAccountId($tenant, $workspace, $actor, '1100'),
                        'side' => 'debit',
                        'amount' => $penaltyReceivable,
                    ];
                }
                $penaltyLines[] = [
                    'chart_account_id' => $penaltyIncomeChartId,
                    'side' => 'credit',
                    'amount' => $penaltyAmount,
                ];

                $penaltyLedgerId = $this->postJournal(
                    $workspace,
                    $actor,
                    (int) $branch->id,
                    (string) $reservation->currency,
                    'ثبت جریمه لغو رزرو #'.$reservationId,
                    hash('sha256', 'hospitality.reservation.penalty:'.$tenant->getKey().':'.$workspace->getKey().':'.$reservationId),
                    $reservationId,
                    $penaltyLines,
                );
            }

            $refundableAmount = Decimal::subtract($depositAmount, $depositAppliedToPenalty);
            DB::table('hospitality_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $reservationId)
                ->update([
                    'status' => 'cancelled',
                    'penalty_amount' => $penaltyAmount,
                    'penalty_ledger_entry_id' => $penaltyLedgerId,
                    'deposit_refundable_amount' => $refundableAmount,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            $reservationEventId = $this->recordReservationEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                $reservationId,
                $actor,
                'confirmed',
                'cancelled',
                $reason,
                $idempotencyKey,
                $payloadHash,
            );

            $this->recordAudit($tenant->getKey(), $workspace->getKey(), $actor, 'hospitality.reservation.cancelled', 'hospitality_reservation', $reservationId, [
                'branch_id' => (int) $branch->id,
                'has_reason' => true,
                'penalty_amount' => $penaltyAmount,
                'deposit_refundable_amount' => $refundableAmount,
                'penalty_ledger_entry_id' => $penaltyLedgerId,
            ]);

            $this->publishReservationIntegrationEvent(
                $tenant,
                $workspace,
                (int) $branch->id,
                $actor,
                'hospitality.reservation.cancelled',
                $reservationEventId,
                [
                    'reservation_id' => $reservationId,
                    'penalty_amount' => $penaltyAmount,
                    'refundable_amount' => $refundableAmount,
                    'currency' => (string) $reservation->currency,
                ],
                (string) ($reservation->guest_phone ?? ''),
            );
        });
    }

    public function refundReservationDeposit(
        int $workspaceId,
        int $branchId,
        int $reservationId,
        User $actor,
        int $financialAccountId,
        string $idempotencyKey,
    ): int {
        return DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $reservationId,
            $actor,
            $financialAccountId,
            $idempotencyKey,
        ): int {
            [$tenant, $workspace, , $branch] = $this->context(
                $workspaceId,
                $branchId,
                $actor,
                true,
            );
            $this->assertFinancePermission($workspace->getKey(), $tenant->getKey(), $actor);
            $this->assertIdempotencyKey($idempotencyKey);

            $reservation = DB::table('hospitality_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $reservationId)
                ->lockForUpdate()
                ->first();

            abort_unless($reservation, 404);

            // The refund amount is always the current server-side refundable balance.
            // It is intentionally excluded from the idempotency hash so a replay remains
            // safe after the balance has been reduced to zero by the first request.
            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'reservation_id' => $reservationId,
                'financial_account_id' => $financialAccountId,
                'currency' => (string) $reservation->currency,
                'refund_policy' => 'full_remaining_refundable_balance',
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('hospitality_reservation_deposit_refunds')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)
                    || (int) $existing->reservation_id !== $reservationId) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه برای بازپرداخت دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existing->ledger_entry_id;
            }

            if (! in_array($reservation->status, ['cancelled', 'expired'], true)) {
                throw ValidationException::withMessages([
                    'reservation' => 'بازپرداخت پیش‌پرداخت فقط پس از لغو یا انقضای رزرو مجاز است.',
                ]);
            }

            if (
                $reservation->deposit_ledger_entry_id === null
                || $reservation->deposit_financial_account_id === null
                || Decimal::compare((string) $reservation->deposit_amount, '0') <= 0
            ) {
                throw ValidationException::withMessages([
                    'reservation' => 'سند و حساب دریافت پیش‌پرداخت اولیه برای این رزرو پیدا نشد.',
                ]);
            }

            $amount = (string) $reservation->deposit_refundable_amount;
            if (Decimal::compare($amount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'reservation' => 'مانده قابل‌استردادی برای این رزرو باقی نمانده است.',
                ]);
            }

            $cashChartId = $this->financialAccountChartId(
                $tenant,
                $workspace,
                $actor,
                $financialAccountId,
                (int) $branch->id,
                (string) $reservation->currency,
            );
            $advanceChartId = $this->chartAccountId($tenant, $workspace, $actor, '2200');
            $ledgerEntryId = $this->postJournal(
                $workspace,
                $actor,
                (int) $branch->id,
                (string) $reservation->currency,
                'بازپرداخت کامل مانده پیش‌پرداخت رزرو #'.$reservationId,
                hash('sha256', 'hospitality.reservation.deposit.refund:'.$tenant->getKey().':'.$workspace->getKey().':'.$idempotencyKey),
                $reservationId,
                [
                    ['chart_account_id' => $advanceChartId, 'side' => 'debit', 'amount' => $amount],
                    ['chart_account_id' => $cashChartId, 'side' => 'credit', 'amount' => $amount],
                ],
            );

            DB::table('hospitality_reservation_deposit_refunds')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'reservation_id' => $reservationId,
                'financial_account_id' => $financialAccountId,
                'ledger_entry_id' => $ledgerEntryId,
                'amount' => $amount,
                'currency' => $reservation->currency,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'refunded_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('hospitality_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $reservationId)
                ->update([
                    'deposit_refundable_amount' => '0.0000',
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            $this->recordAudit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor,
                'hospitality.reservation.deposit_refunded',
                'hospitality_reservation',
                $reservationId,
                [
                    'branch_id' => (int) $branch->id,
                    'ledger_entry_id' => $ledgerEntryId,
                    'amount' => $amount,
                    'refunded_remaining_amount' => '0.0000',
                    'currency' => (string) $reservation->currency,
                ],
            );

            return $ledgerEntryId;
        });
    }

    public function checkIn(
        int $workspaceId,
        int $branchId,
        int $reservationId,
        User $actor,
        int $expectedRevision,
        string $idempotencyKey,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $reservationId, $actor, $expectedRevision, $idempotencyKey): int {
            [$tenant, $workspace, $organization, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertIdempotencyKey($idempotencyKey);

            $existingStay = DB::table('hospitality_stays')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('check_in_idempotency_key', $idempotencyKey)
                ->first();

            if ($existingStay) {
                if ((int) $existingStay->reservation_id !== $reservationId) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای پذیرش رزرو دیگری استفاده شده است.']);
                }

                return (int) $existingStay->id;
            }

            $reservation = DB::table('hospitality_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $reservationId)
                ->lockForUpdate()
                ->first();

            abort_unless($reservation, 404);
            if ((int) $reservation->revision !== $expectedRevision || $reservation->status !== 'confirmed') {
                abort(409, 'رزرو تغییر کرده یا آماده پذیرش نیست.');
            }

            $localNow = CarbonImmutable::now((string) $organization->timezone);
            $arrivalAt = CarbonImmutable::parse(
                (string) $reservation->arrival_date.' '.(($reservation->arrival_time ?? null) ?: '00:00:00'),
                (string) $organization->timezone,
            );
            $departureAt = CarbonImmutable::parse(
                (string) $reservation->departure_date.' '.(($reservation->departure_time ?? null) ?: '00:00:00'),
                (string) $organization->timezone,
            );
            if ($localNow->lessThan($arrivalAt) || $localNow->greaterThanOrEqualTo($departureAt)) {
                throw ValidationException::withMessages(['reservation' => 'پذیرش فقط در بازه زمانی رزرو ممکن است.']);
            }

            $room = DB::table('hospitality_rooms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $reservation->room_id)
                ->lockForUpdate()
                ->first();

            abort_unless($room, 404);
            if ($room->operational_status !== 'ready') {
                throw ValidationException::withMessages(['room' => 'اتاق تا آماده‌سازی نهایی قابل پذیرش نیست.']);
            }

            if ($this->reservationOverlapExists(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                (int) $room->id,
                (string) $reservation->arrival_date,
                (string) $reservation->departure_date,
                $reservationId,
            )) {
                throw ValidationException::withMessages(['room' => 'اتاق با رزرو دیگری تعارض دارد.']);
            }

            $stayId = (int) DB::table('hospitality_stays')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'reservation_id' => $reservationId,
                'room_id' => $room->id,
                'guest_name' => $reservation->guest_name,
                'status' => 'active',
                'revision' => 1,
                'checked_in_at' => now(),
                'checked_in_by' => $actor->getKey(),
                'checked_out_at' => null,
                'checked_out_by' => null,
                'check_in_idempotency_key' => $idempotencyKey,
                'check_out_idempotency_key' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('hospitality_stay_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'stay_id' => $stayId,
                'event_key' => 'checked_in',
                'from_status' => null,
                'to_status' => 'active',
                'reason' => null,
                'actor_user_id' => $actor->getKey(),
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => hash('sha256', json_encode([
                    'stay_id' => $stayId,
                    'reservation_id' => $reservationId,
                    'actor_id' => $actor->getKey(),
                    'event' => 'checked_in',
                ], JSON_THROW_ON_ERROR)),
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $folioId = (int) DB::table('hospitality_folios')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'stay_id' => $stayId,
                'status' => 'open',
                'currency' => $reservation->currency,
                'total_amount' => $reservation->total_amount,
                'subtotal_amount' => $reservation->subtotal_amount,
                'tax_amount' => $reservation->tax_amount,
                'paid_amount' => '0.0000',
                'deposit_applied' => '0.0000',
                'ledger_entry_id' => null,
                'settled_at' => null,
                'recognized_at' => null,
                'recognition_ledger_entry_id' => null,
                'settlement_idempotency_key' => null,
                'settlement_payload_hash' => null,
                'revision' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $nights = $this->assertDateRange(
                (string) $reservation->arrival_date,
                (string) $reservation->departure_date,
            );
            $folioItemIdempotencyKey = hash(
                'sha256',
                'hospitality.checkin.accommodation:'.$tenant->getKey().':'.$workspace->getKey().':'.$reservationId,
            );
            $folioItemPayloadHash = hash('sha256', json_encode([
                'reservation_id' => $reservationId,
                'stay_id' => $stayId,
                'folio_id' => $folioId,
                'room_id' => (int) $room->id,
                'nights' => $nights,
                'nightly_rate_snapshot' => (string) $reservation->nightly_rate_snapshot,
                'subtotal_amount' => (string) $reservation->subtotal_amount,
                'tax_rate' => (string) $reservation->tax_rate,
                'tax_amount' => (string) $reservation->tax_amount,
                'total_amount' => (string) $reservation->total_amount,
                'currency' => (string) $reservation->currency,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            DB::table('hospitality_folio_items')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'folio_id' => $folioId,
                'kind' => 'accommodation',
                'description' => 'اقامت اتاق '.$room->room_number,
                'quantity' => (string) $nights,
                'unit_amount' => $reservation->nightly_rate_snapshot,
                'subtotal_amount' => $reservation->subtotal_amount,
                'tax_rate' => $reservation->tax_rate,
                'tax_amount' => $reservation->tax_amount,
                'total_amount' => $reservation->total_amount,
                'currency' => $reservation->currency,
                'idempotency_key' => $folioItemIdempotencyKey,
                'payload_hash' => $folioItemPayloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('hospitality_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $reservationId)
                ->update([
                    'status' => 'checked_in',
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            DB::table('hospitality_rooms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $room->id)
                ->update([
                    'operational_status' => 'occupied',
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            $payloadHash = hash('sha256', json_encode([
                'reservation_id' => $reservationId,
                'stay_id' => $stayId,
                'folio_id' => $folioId,
            ], JSON_THROW_ON_ERROR));

            $reservationEventId = $this->recordReservationEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                $reservationId,
                $actor,
                'confirmed',
                'checked_in',
                null,
                $idempotencyKey,
                $payloadHash,
            );

            $this->recordAudit($tenant->getKey(), $workspace->getKey(), $actor, 'hospitality.stay.checked_in', 'hospitality_stay', $stayId, [
                'branch_id' => (int) $branch->id,
                'reservation_id' => $reservationId,
                'room_id' => (int) $room->id,
                'folio_id' => $folioId,
            ]);

            $this->publishReservationIntegrationEvent(
                $tenant,
                $workspace,
                (int) $branch->id,
                $actor,
                'hospitality.stay.checked_in',
                $stayId,
                [
                    'stay_id' => $stayId,
                    'reservation_id' => $reservationId,
                    'room_id' => (int) $room->id,
                    'folio_id' => $folioId,
                    'checked_in_at' => now()->toIso8601String(),
                ],
                (string) ($reservation->guest_phone ?? ''),
            );

            return $stayId;
        });
    }

    /**
     * Recognize an open hospitality folio and apply the reservation deposit exactly once.
     * The caller must hold the stay, reservation, room and folio row locks in that order.
     */
    private function recognizeFolio(
        Tenant $tenant,
        Workspace $workspace,
        object $branch,
        User $actor,
        object $reservation,
        object $folio,
    ): object {
        if ($folio->recognized_at !== null) {
            return $folio;
        }

        $this->assertFinancePermission($workspace->getKey(), $tenant->getKey(), $actor);

        $depositApplied = Decimal::compare(
            (string) $reservation->deposit_amount,
            (string) $folio->total_amount,
        ) > 0
            ? (string) $folio->total_amount
            : (string) $reservation->deposit_amount;
        $receivable = Decimal::subtract((string) $folio->total_amount, $depositApplied);
        $receivableAccountId = $this->chartAccountId($tenant, $workspace, $actor, '1100');
        $advanceAccountId = $this->chartAccountId($tenant, $workspace, $actor, '2200');
        $revenueAccountId = $this->chartAccountId($tenant, $workspace, $actor, '4000');
        $taxAccountId = $this->chartAccountId($tenant, $workspace, $actor, '2300');

        $recognitionLines = [];
        if (Decimal::compare($depositApplied, '0') > 0) {
            $recognitionLines[] = [
                'chart_account_id' => $advanceAccountId,
                'side' => 'debit',
                'amount' => $depositApplied,
            ];
        }
        if (Decimal::compare($receivable, '0') > 0) {
            $recognitionLines[] = [
                'chart_account_id' => $receivableAccountId,
                'side' => 'debit',
                'amount' => $receivable,
            ];
        }
        if (Decimal::compare((string) $folio->subtotal_amount, '0') > 0) {
            $recognitionLines[] = [
                'chart_account_id' => $revenueAccountId,
                'side' => 'credit',
                'amount' => (string) $folio->subtotal_amount,
            ];
        }
        if (Decimal::compare((string) $folio->tax_amount, '0') > 0) {
            $recognitionLines[] = [
                'chart_account_id' => $taxAccountId,
                'side' => 'credit',
                'amount' => (string) $folio->tax_amount,
            ];
        }

        $recognitionLedgerId = $this->postJournal(
            $workspace,
            $actor,
            (int) $branch->id,
            (string) $folio->currency,
            'شناسایی درآمد و مالیات فاکتور اقامت #'.$folio->id,
            hash('sha256', 'hospitality.folio.recognition:'.$tenant->getKey().':'.$workspace->getKey().':'.$folio->id),
            (int) $folio->id,
            $recognitionLines,
        );

        if (Decimal::compare($depositApplied, '0') > 0) {
            $paymentKey = hash(
                'sha256',
                'hospitality.folio.deposit.application:'.$tenant->getKey().':'.$workspace->getKey().':'.$folio->id,
            );

            DB::table('hospitality_folio_payments')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'folio_id' => $folio->id,
                'payment_type' => 'deposit_application',
                'amount' => $depositApplied,
                'currency' => $folio->currency,
                'financial_account_id' => null,
                'ledger_entry_id' => $recognitionLedgerId,
                'idempotency_key' => $paymentKey,
                'payload_hash' => hash('sha256', json_encode([
                    'folio_id' => (int) $folio->id,
                    'amount' => $depositApplied,
                    'recognition_ledger_entry_id' => $recognitionLedgerId,
                ], JSON_THROW_ON_ERROR)),
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $folioStatus = Decimal::compare($depositApplied, (string) $folio->total_amount) === 0
            ? 'settled'
            : (Decimal::compare($depositApplied, '0') > 0 ? 'partial' : 'open');

        DB::table('hospitality_folios')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('id', $folio->id)
            ->update([
                'paid_amount' => $depositApplied,
                'deposit_applied' => $depositApplied,
                'status' => $folioStatus,
                'recognition_ledger_entry_id' => $recognitionLedgerId,
                'recognized_at' => now(),
                'settled_at' => $folioStatus === 'settled' ? now() : null,
                'revision' => DB::raw('revision + 1'),
                'updated_at' => now(),
            ]);

        DB::table('hospitality_reservations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('id', $reservation->id)
            ->update([
                'deposit_refundable_amount' => Decimal::subtract(
                    (string) $reservation->deposit_amount,
                    $depositApplied,
                ),
                'updated_at' => now(),
            ]);

        $this->recordAudit(
            $tenant->getKey(),
            $workspace->getKey(),
            $actor,
            'hospitality.folio.recognized',
            'hospitality_folio',
            (int) $folio->id,
            [
                'branch_id' => (int) $branch->id,
                'stay_id' => (int) $folio->stay_id,
                'recognition_ledger_entry_id' => $recognitionLedgerId,
                'deposit_applied' => $depositApplied,
                'receivable_amount' => $receivable,
            ],
        );

        return DB::table('hospitality_folios')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('id', $folio->id)
            ->firstOrFail();
    }

    /**
     * Recognize only the newly added folio value after the initial folio has already
     * been recognized. Existing payments and journal entries are never rewritten.
     */
    private function recognizeFolioIncrement(
        Tenant $tenant,
        Workspace $workspace,
        object $branch,
        User $actor,
        object $folio,
        string $subtotalAmount,
        string $taxAmount,
        string $totalAmount,
        string $description,
        string $idempotencyKey,
    ): int {
        if (Decimal::compare($totalAmount, '0') <= 0
            || Decimal::compare(Decimal::add($subtotalAmount, $taxAmount), $totalAmount) !== 0) {
            throw ValidationException::withMessages([
                'folio' => 'افزایش مبلغ پرونده برای شناسایی مالی معتبر نیست.',
            ]);
        }

        $this->assertFinancePermission($workspace->getKey(), $tenant->getKey(), $actor);

        $receivableAccountId = $this->chartAccountId($tenant, $workspace, $actor, '1100');
        $revenueAccountId = $this->chartAccountId($tenant, $workspace, $actor, '4000');
        $taxAccountId = $this->chartAccountId($tenant, $workspace, $actor, '2300');

        $lines = [[
            'chart_account_id' => $receivableAccountId,
            'side' => 'debit',
            'amount' => $totalAmount,
        ]];

        if (Decimal::compare($subtotalAmount, '0') > 0) {
            $lines[] = [
                'chart_account_id' => $revenueAccountId,
                'side' => 'credit',
                'amount' => $subtotalAmount,
            ];
        }

        if (Decimal::compare($taxAmount, '0') > 0) {
            $lines[] = [
                'chart_account_id' => $taxAccountId,
                'side' => 'credit',
                'amount' => $taxAmount,
            ];
        }

        return $this->postJournal(
            $workspace,
            $actor,
            (int) $branch->id,
            (string) $folio->currency,
            $description,
            hash(
                'sha256',
                'hospitality.folio.increment:'.$tenant->getKey().':'.$workspace->getKey().':'.$folio->id.':'.$idempotencyKey,
            ),
            (int) $folio->id,
            $lines,
        );
    }

    public function checkOut(
        int $workspaceId,
        int $branchId,
        int $stayId,
        User $actor,
        int $expectedRevision,
        string $idempotencyKey,
    ): void {
        DB::transaction(function () use ($workspaceId, $branchId, $stayId, $actor, $expectedRevision, $idempotencyKey): void {
            [$tenant, $workspace, , $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertIdempotencyKey($idempotencyKey);

            $staySnapshot = DB::table('hospitality_stays')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $stayId)
                ->first();

            abort_unless($staySnapshot, 404);

            $reservation = DB::table('hospitality_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $staySnapshot->reservation_id)
                ->lockForUpdate()
                ->first();

            abort_unless($reservation, 404);

            $stay = DB::table('hospitality_stays')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $stayId)
                ->lockForUpdate()
                ->first();

            abort_unless($stay, 404);

            if ($stay->status === 'completed' && $stay->check_out_idempotency_key === $idempotencyKey) {
                return;
            }

            if (! in_array($stay->status, ['active', 'checkout_due', 'awaiting_settlement'], true)
                || (int) $stay->revision !== $expectedRevision) {
                abort(409, 'اقامت تغییر کرده یا قبلاً خروج ثبت شده است.');
            }
            if ($reservation->status !== 'checked_in') {
                throw ValidationException::withMessages([
                    'reservation' => 'رزرو اقامت فعال با وضعیت خروج سازگار نیست.',
                ]);
            }

            $room = DB::table('hospitality_rooms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $stay->room_id)
                ->lockForUpdate()
                ->first();

            abort_unless($room, 404);
            if ($room->operational_status !== 'occupied') {
                throw ValidationException::withMessages([
                    'room' => 'وضعیت عملیاتی اتاق با اقامت فعال سازگار نیست.',
                ]);
            }

            $folio = DB::table('hospitality_folios')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('stay_id', $stayId)
                ->lockForUpdate()
                ->first();

            abort_unless($folio, 404);

            if ($folio->recognized_at === null) {
                $folio = $this->recognizeFolio($tenant, $workspace, $branch, $actor, $reservation, $folio);
            }

            $remaining = Decimal::subtract((string) $folio->total_amount, (string) $folio->paid_amount);
            if ($folio->status !== 'settled' || Decimal::compare($remaining, '0') !== 0) {
                throw ValidationException::withMessages([
                    'folio' => 'پیش از ثبت خروج نهایی، تمام مانده فاکتور باید پرداخت و تسویه شود.',
                ]);
            }

            $taskKey = hash('sha256', 'hospitality.checkout.cleaning:'.$idempotencyKey);
            $taskId = $this->persistHousekeepingTask(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                (int) $room->id,
                $actor,
                'cleaning',
                'نظافت پس از خروج مهمان · اتاق '.$room->room_number,
                'اتاق پس از خروج مهمان باید نظافت و سپس بازرسی شود.',
                'normal',
                $taskKey,
            );

            $checkedOutAt = now();
            DB::table('hospitality_stays')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $stayId)
                ->update([
                    'status' => 'completed',
                    'revision' => DB::raw('revision + 1'),
                    'checked_out_at' => $checkedOutAt,
                    'checked_out_by' => $actor->getKey(),
                    'check_out_idempotency_key' => $idempotencyKey,
                    'updated_at' => $checkedOutAt,
                ]);

            DB::table('hospitality_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $reservation->id)
                ->where('status', 'checked_in')
                ->update([
                    'status' => 'completed',
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => $checkedOutAt,
                ]);

            DB::table('hospitality_rooms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $room->id)
                ->update([
                    'operational_status' => 'cleaning',
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => $checkedOutAt,
                ]);

            DB::table('hospitality_stay_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'stay_id' => $stayId,
                'event_key' => 'checked_out',
                'from_status' => $stay->status,
                'to_status' => 'completed',
                'reason' => null,
                'actor_user_id' => $actor->getKey(),
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => hash('sha256', json_encode([
                    'stay_id' => $stayId,
                    'reservation_id' => (int) $reservation->id,
                    'folio_id' => (int) $folio->id,
                    'paid_amount' => (string) $folio->paid_amount,
                    'actor_id' => $actor->getKey(),
                    'event' => 'checked_out',
                ], JSON_THROW_ON_ERROR)),
                'occurred_at' => $checkedOutAt,
                'created_at' => $checkedOutAt,
                'updated_at' => $checkedOutAt,
            ]);

            $this->recordAudit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor,
                'hospitality.stay.checked_out',
                'hospitality_stay',
                $stayId,
                [
                    'branch_id' => (int) $branch->id,
                    'room_id' => (int) $room->id,
                    'housekeeping_task_id' => $taskId,
                    'folio_id' => (int) $folio->id,
                    'recognition_ledger_entry_id' => (int) $folio->recognition_ledger_entry_id,
                    'total_amount' => (string) $folio->total_amount,
                    'paid_amount' => (string) $folio->paid_amount,
                    'remaining_amount' => $remaining,
                ],
            );

            $this->publishReservationIntegrationEvent(
                $tenant,
                $workspace,
                (int) $branch->id,
                $actor,
                'hospitality.stay.checked_out',
                $stayId,
                [
                    'stay_id' => $stayId,
                    'reservation_id' => (int) $reservation->id,
                    'folio_id' => (int) $folio->id,
                    'total_amount' => (string) $folio->total_amount,
                    'paid_amount' => (string) $folio->paid_amount,
                    'remaining_amount' => $remaining,
                    'currency' => (string) $folio->currency,
                    'checked_out_at' => $checkedOutAt->toIso8601String(),
                ],
                (string) ($reservation->guest_phone ?? ''),
            );
        });
    }

    public function addFolioItem(
        int $workspaceId,
        int $branchId,
        int $stayId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $stayId, $actor, $data): int {
            [$tenant, $workspace, , $branch] = $this->context($workspaceId, $branchId, $actor, true);

            $staySnapshot = DB::table('hospitality_stays')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $stayId)
                ->first();

            abort_unless($staySnapshot, 404);

            // Match extension/payment/checkout: reservation -> stay -> room -> folio.
            $reservation = DB::table('hospitality_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $staySnapshot->reservation_id)
                ->lockForUpdate()
                ->first();

            abort_unless($reservation, 404);
            if ($reservation->status !== 'checked_in') {
                throw ValidationException::withMessages(['reservation' => 'افزودن خدمت فقط برای رزرو پذیرش‌شده ممکن است.']);
            }

            $stay = DB::table('hospitality_stays')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $stayId)
                ->lockForUpdate()
                ->first();

            abort_unless($stay, 404);
            if (! in_array($stay->status, ['active', 'checkout_due', 'awaiting_settlement'], true)) {
                throw ValidationException::withMessages(['stay' => 'افزودن خدمت فقط برای اقامت باز ممکن است.']);
            }

            $room = DB::table('hospitality_rooms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $stay->room_id)
                ->lockForUpdate()
                ->first();

            abort_unless($room, 404);
            if ($room->operational_status !== 'occupied') {
                throw ValidationException::withMessages(['room' => 'وضعیت اتاق با اقامت باز سازگار نیست.']);
            }

            $folio = DB::table('hospitality_folios')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('stay_id', $stayId)
                ->lockForUpdate()
                ->first();

            abort_unless($folio, 404);

            $idempotencyKey = trim((string) $data['idempotency_key']);
            $this->assertIdempotencyKey($idempotencyKey);
            $description = trim((string) $data['description']);
            $quantity = trim((string) $data['quantity']);
            $unitAmount = trim((string) $data['unit_amount']);
            $taxRate = trim((string) ($data['tax_rate'] ?? '0.0000'));
            $currencySettings = $this->currencySettings($tenant, $workspace);
            $unitAmount = $this->normalizeCurrencyAmount($unitAmount, $currencySettings);
            if (Decimal::compare($unitAmount, '0') <= 0) {
                throw ValidationException::withMessages(['unit_amount' => 'قیمت خدمت پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.']);
            }
            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'stay_id' => $stayId,
                'description' => $description,
                'quantity' => $quantity,
                'unit_amount' => $unitAmount,
                'tax_rate' => $taxRate,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingItem = DB::table('hospitality_folio_items')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingItem) {
                if (! hash_equals((string) $existingItem->payload_hash, $payloadHash)
                    || (int) $existingItem->folio_id !== (int) $folio->id) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای قلم مالی دیگری استفاده شده است.']);
                }

                return (int) $existingItem->id;
            }

            if (! in_array($folio->status, ['open', 'partial', 'settled'], true)) {
                throw ValidationException::withMessages(['folio' => 'پرونده مالی در وضعیت قابل افزودن خدمت نیست.']);
            }

            if ($description === ''
                || ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $quantity)
                || ! preg_match('/[1-9]/', $quantity)
                || ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $unitAmount)
                || ! preg_match('/[1-9]/', $unitAmount)
                || ! preg_match('/^(?:0|[1-9][0-9]{0,2})(?:\\.[0-9]{1,4})?$/', $taxRate)
                || Decimal::compare($taxRate, '100.0000') > 0) {
                throw ValidationException::withMessages(['item' => 'شرح، تعداد و مبلغ خدمت باید معتبر و بزرگ‌تر از صفر باشند.']);
            }

            if (Decimal::compare($taxRate, '0') > 0) {
                $this->assertFinancePermission($workspace->getKey(), $tenant->getKey(), $actor);
            }

            $subtotalAmount = $this->multiplyCurrencyAmounts($quantity, $unitAmount, $currencySettings);
            $taxAmount = $this->percentageAmount($subtotalAmount, $taxRate, $currencySettings);
            $totalAmount = $this->normalizeCurrencyAmount(Decimal::add($subtotalAmount, $taxAmount), $currencySettings);
            $itemId = (int) DB::table('hospitality_folio_items')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'folio_id' => $folio->id,
                'kind' => 'service',
                'description' => $description,
                'quantity' => $quantity,
                'unit_amount' => $unitAmount,
                'subtotal_amount' => $subtotalAmount,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'currency' => $folio->currency,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $newSubtotal = Decimal::add((string) $folio->subtotal_amount, $subtotalAmount);
            $newTax = Decimal::add((string) $folio->tax_amount, $taxAmount);
            $newTotal = Decimal::add((string) $folio->total_amount, $totalAmount);
            $incrementLedgerEntryId = null;

            if ($folio->recognized_at !== null) {
                $incrementLedgerEntryId = $this->recognizeFolioIncrement(
                    $tenant,
                    $workspace,
                    $branch,
                    $actor,
                    $folio,
                    $subtotalAmount,
                    $taxAmount,
                    $totalAmount,
                    'شناسایی هزینه خدمت «'.$description.'» در فاکتور اقامت #'.$folio->id,
                    $idempotencyKey,
                );
            }

            $paidAmount = (string) $folio->paid_amount;
            $settled = $folio->recognized_at !== null && Decimal::compare($paidAmount, $newTotal) >= 0;
            $nextStatus = $folio->recognized_at === null
                ? 'open'
                : ($settled ? 'settled' : (Decimal::compare($paidAmount, '0') > 0 ? 'partial' : 'open'));

            DB::table('hospitality_folios')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $folio->id)
                ->update([
                    'subtotal_amount' => $newSubtotal,
                    'tax_amount' => $newTax,
                    'total_amount' => $newTotal,
                    'status' => $nextStatus,
                    'settled_at' => $settled ? ($folio->settled_at ?? now()) : null,
                    'settlement_idempotency_key' => $settled ? $folio->settlement_idempotency_key : null,
                    'settlement_payload_hash' => $settled ? $folio->settlement_payload_hash : null,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            $this->recordAudit($tenant->getKey(), $workspace->getKey(), $actor, 'hospitality.folio_item.created', 'hospitality_folio_item', $itemId, [
                'branch_id' => (int) $branch->id,
                'folio_id' => (int) $folio->id,
                'kind' => 'service',
                'increment_ledger_entry_id' => $incrementLedgerEntryId,
                'recognized' => $folio->recognized_at !== null,
                'currency' => $folio->currency,
            ]);

            return $itemId;
        });
    }

    public function settleFolio(
        int $workspaceId,
        int $branchId,
        int $folioId,
        User $actor,
        int $financialAccountId,
        string $amount,
        string $idempotencyKey,
    ): int {
        return DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $folioId,
            $actor,
            $financialAccountId,
            $amount,
            $idempotencyKey,
        ): int {
            [$tenant, $workspace, $organization, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertIdempotencyKey($idempotencyKey);
            $this->assertFinancePermission($workspace->getKey(), $tenant->getKey(), $actor);
            $amount = trim($amount);

            if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/', $amount)
                || ! preg_match('/[1-9]/', $amount)) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ پرداخت باید معتبر و بزرگ‌تر از صفر باشد.',
                ]);
            }

            $folioSnapshot = DB::table('hospitality_folios')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $folioId)
                ->first();

            abort_unless($folioSnapshot, 404);

            $staySnapshot = DB::table('hospitality_stays')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $folioSnapshot->stay_id)
                ->first();

            abort_unless($staySnapshot, 404);

            // Match checkout and extension: reservation -> stay -> room -> folio.
            $reservation = DB::table('hospitality_reservations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $staySnapshot->reservation_id)
                ->lockForUpdate()
                ->first();

            abort_unless($reservation, 404);

            $stay = DB::table('hospitality_stays')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $folioSnapshot->stay_id)
                ->lockForUpdate()
                ->first();

            abort_unless($stay && (int) $stay->reservation_id === (int) $reservation->id, 404);

            $room = DB::table('hospitality_rooms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $stay->room_id)
                ->lockForUpdate()
                ->first();

            abort_unless($room, 404);

            $folio = DB::table('hospitality_folios')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $folioId)
                ->lockForUpdate()
                ->first();

            abort_unless($folio && (int) $folio->stay_id === (int) $stay->id, 404);

            if (! in_array($stay->status, ['active', 'checkout_due', 'awaiting_settlement', 'completed'], true)) {
                throw ValidationException::withMessages([
                    'stay' => 'دریافت وجه برای وضعیت فعلی اقامت امکان‌پذیر نیست.',
                ]);
            }

            if ($stay->status !== 'completed'
                && ($reservation->status !== 'checked_in' || $room->operational_status !== 'occupied')) {
                throw ValidationException::withMessages([
                    'stay' => 'وضعیت رزرو یا اتاق با دریافت وجه اقامت سازگار نیست.',
                ]);
            }

            if ($stay->status === 'completed' && $reservation->status !== 'completed') {
                throw ValidationException::withMessages([
                    'reservation' => 'سوابق خروج و رزرو با یکدیگر سازگار نیستند.',
                ]);
            }

            $currencySettings = $this->currencySettings($tenant, $workspace);
            $rawAmount = $amount;
            $amount = $this->normalizeCurrencyAmount($amount, $currencySettings);
            if (Decimal::compare($rawAmount, '0') > 0 && Decimal::compare($amount, '0') <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ پرداخت پس از گردکردن ارز باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'folio_id' => $folioId,
                'financial_account_id' => $financialAccountId,
                'amount' => $amount,
                'currency' => (string) $folio->currency,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingPayment = DB::table('hospitality_folio_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingPayment) {
                if (! hash_equals((string) $existingPayment->payload_hash, $payloadHash)
                    || (int) $existingPayment->folio_id !== $folioId) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه برای پرداخت دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existingPayment->ledger_entry_id;
            }

            if (! in_array($folio->status, ['open', 'partial'], true)) {
                throw ValidationException::withMessages([
                    'folio' => 'فاکتور فاقد مانده قابل دریافت است.',
                ]);
            }

            if ($folio->recognized_at === null) {
                $folio = $this->recognizeFolio(
                    $tenant,
                    $workspace,
                    $branch,
                    $actor,
                    $reservation,
                    $folio,
                );
            }

            $remaining = Decimal::subtract((string) $folio->total_amount, (string) $folio->paid_amount);
            if (Decimal::compare($remaining, '0') <= 0 || Decimal::compare($amount, $remaining) > 0) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ پرداخت نمی‌تواند از مانده واقعی فاکتور بیشتر باشد.',
                ]);
            }

            $cashChartId = $this->financialAccountChartId(
                $tenant,
                $workspace,
                $actor,
                $financialAccountId,
                (int) $branch->id,
                (string) $folio->currency,
            );
            $receivableChartId = $this->chartAccountId($tenant, $workspace, $actor, '1100');
            $ledgerEntryId = $this->postJournal(
                $workspace,
                $actor,
                (int) $branch->id,
                (string) $folio->currency,
                'دریافت وجه فاکتور اقامت #'.$folioId,
                hash(
                    'sha256',
                    'hospitality.folio.payment:'.$tenant->getKey().':'.$workspace->getKey().':'.$folioId.':'.$idempotencyKey,
                ),
                $folioId,
                [
                    ['chart_account_id' => $cashChartId, 'side' => 'debit', 'amount' => $amount],
                    ['chart_account_id' => $receivableChartId, 'side' => 'credit', 'amount' => $amount],
                ],
            );

            DB::table('hospitality_folio_payments')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'folio_id' => $folioId,
                'payment_type' => 'payment',
                'amount' => $amount,
                'currency' => $folio->currency,
                'financial_account_id' => $financialAccountId,
                'ledger_entry_id' => $ledgerEntryId,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $newPaidAmount = Decimal::add((string) $folio->paid_amount, $amount);
            $settled = Decimal::compare($newPaidAmount, (string) $folio->total_amount) === 0;
            DB::table('hospitality_folios')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $folioId)
                ->update([
                    'status' => $settled ? 'settled' : 'partial',
                    'paid_amount' => $newPaidAmount,
                    'ledger_entry_id' => $ledgerEntryId,
                    'settled_at' => $settled ? now() : null,
                    'settlement_idempotency_key' => $settled ? $idempotencyKey : null,
                    'settlement_payload_hash' => $settled ? $payloadHash : null,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            $localNow = CarbonImmutable::now((string) $organization->timezone);
            $departureAt = CarbonImmutable::parse(
                (string) $reservation->departure_date.' '.(($reservation->departure_time ?? null) ?: '00:00:00'),
                (string) $organization->timezone,
            );
            $dueDate = $localNow->greaterThanOrEqualTo($departureAt);
            if ($stay->status !== 'completed') {
                $mustAwaitSettlement = ! $settled && (
                    $dueDate || in_array($stay->status, ['checkout_due', 'awaiting_settlement'], true)
                );
                $nextStayStatus = $mustAwaitSettlement
                    ? 'awaiting_settlement'
                    : (($settled && ($dueDate || $stay->status === 'checkout_due')) ? 'checkout_due' : 'active');

                if ($nextStayStatus !== $stay->status) {
                    DB::table('hospitality_stays')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('branch_id', $branch->id)
                        ->where('id', $stay->id)
                        ->update([
                            'status' => $nextStayStatus,
                            'revision' => DB::raw('revision + 1'),
                            'updated_at' => now(),
                        ]);
                }
            }

            $this->recordAudit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor,
                'hospitality.folio.payment_recorded',
                'hospitality_folio',
                $folioId,
                [
                    'branch_id' => (int) $branch->id,
                    'stay_id' => (int) $stay->id,
                    'ledger_entry_id' => $ledgerEntryId,
                    'amount' => $amount,
                    'remaining_amount' => Decimal::subtract((string) $folio->total_amount, $newPaidAmount),
                    'currency' => $folio->currency,
                    'settled' => $settled,
                ],
            );

            $paymentId = (int) DB::table('hospitality_folio_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('folio_id', $folioId)
                ->where('idempotency_key', $idempotencyKey)
                ->value('id');

            $this->publishReservationIntegrationEvent(
                $tenant,
                $workspace,
                (int) $branch->id,
                $actor,
                'hospitality.folio.payment_recorded',
                $paymentId,
                [
                    'folio_id' => $folioId,
                    'stay_id' => (int) $stay->id,
                    'ledger_entry_id' => $ledgerEntryId,
                    'amount' => $amount,
                    'paid_amount' => $newPaidAmount,
                    'remaining_amount' => Decimal::subtract((string) $folio->total_amount, $newPaidAmount),
                    'currency' => (string) $folio->currency,
                    'settled' => $settled,
                ],
                (string) ($reservation->guest_phone ?? ''),
            );

            return $ledgerEntryId;
        });
    }

    public function createHousekeepingTask(
        int $workspaceId,
        int $branchId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, , $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $roomId = (int) $data['room_id'];
            $taskType = (string) $data['task_type'];
            $priority = (string) $data['priority'];
            $title = trim((string) $data['title']);
            $description = trim((string) ($data['description'] ?? ''));
            $idempotencyKey = trim((string) $data['idempotency_key']);
            $this->assertIdempotencyKey($idempotencyKey);

            if (! in_array($taskType, ['cleaning', 'maintenance'], true)
                || ! in_array($priority, ['low', 'normal', 'high', 'urgent'], true)
                || $title === ''
                || ($taskType === 'maintenance' && $description === '')) {
                throw ValidationException::withMessages(['task' => 'مشخصات وظیفه خانه‌داری یا تعمیرات معتبر نیست.']);
            }

            $room = DB::table('hospitality_rooms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $roomId)
                ->lockForUpdate()
                ->first();

            abort_unless($room, 404);
            if ($room->operational_status === 'occupied') {
                throw ValidationException::withMessages(['room_id' => 'برای اتاق اشغال‌شده، ابتدا خروج مهمان را ثبت کنید.']);
            }

            $payloadHash = hash('sha256', json_encode([
                'room_id' => $roomId,
                'task_type' => $taskType,
                'title' => $title,
                'description' => $description !== '' ? $description : null,
                'priority' => $priority,
                'actor_id' => $actor->getKey(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existing = DB::table('hospitality_housekeeping_tasks')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید قبلاً برای وظیفه دیگری استفاده شده است.']);
                }

                return (int) $existing->id;
            }

            $activeTask = DB::table('hospitality_housekeeping_tasks')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('room_id', $roomId)
                ->whereIn('status', ['pending', 'in_progress', 'inspection'])
                ->exists();

            if ($activeTask) {
                throw ValidationException::withMessages(['room_id' => 'برای این اتاق وظیفه فعال دیگری وجود دارد.']);
            }

            $taskId = $this->persistHousekeepingTask(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                $roomId,
                $actor,
                $taskType,
                $title,
                $description !== '' ? $description : null,
                $priority,
                $idempotencyKey,
            );

            DB::table('hospitality_rooms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $roomId)
                ->update([
                    'operational_status' => $taskType === 'cleaning' ? 'cleaning' : 'out_of_service',
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            return $taskId;
        });
    }

    public function assignHousekeepingTask(
        int $workspaceId,
        int $branchId,
        int $taskId,
        User $actor,
        int $expectedRevision,
        ?int $assigneeUserId,
        string $idempotencyKey,
    ): void {
        DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $taskId,
            $actor,
            $expectedRevision,
            $assigneeUserId,
            $idempotencyKey,
        ): void {
            [$tenant, $workspace, , $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertIdempotencyKey($idempotencyKey);

            $task = DB::table('hospitality_housekeeping_tasks')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $taskId)
                ->lockForUpdate()
                ->first();

            abort_unless($task, 404);

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'task_id' => $taskId,
                'expected_revision' => $expectedRevision,
                'assignee_user_id' => $assigneeUserId,
            ], JSON_THROW_ON_ERROR));

            $existingEvent = DB::table('hospitality_housekeeping_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent) {
                if (! hash_equals((string) $existingEvent->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید برای تخصیص دیگری استفاده شده است.',
                    ]);
                }

                return;
            }

            if ((int) $task->revision !== $expectedRevision) {
                abort(409, 'وظیفه خانه‌داری توسط کاربر دیگری تغییر کرده است.');
            }

            if (! in_array($task->status, ['pending', 'in_progress', 'inspection'], true)) {
                throw ValidationException::withMessages([
                    'task' => 'تخصیص فقط برای وظایف باز قابل تغییر است.',
                ]);
            }

            if ($assigneeUserId !== null) {
                $assigneeMembership = DB::table('branch_memberships')
                    ->join('workspace_user', function ($join): void {
                        $join->on('workspace_user.user_id', '=', 'branch_memberships.user_id')
                            ->on('workspace_user.tenant_id', '=', 'branch_memberships.tenant_id')
                            ->on('workspace_user.workspace_id', '=', 'branch_memberships.workspace_id');
                    })
                    ->where('branch_memberships.tenant_id', $tenant->getKey())
                    ->where('branch_memberships.workspace_id', $workspace->getKey())
                    ->where('branch_memberships.branch_id', $branch->id)
                    ->where('branch_memberships.user_id', $assigneeUserId)
                    ->where('branch_memberships.status', 'active')
                    ->where('workspace_user.status', 'active')
                    ->exists();

                if (! $assigneeMembership) {
                    throw ValidationException::withMessages([
                        'assignee_user_id' => 'مسئول انتخاب‌شده عضو فعال همین شعبه نیست.',
                    ]);
                }
            }

            $currentAssignee = $task->assignee_user_id === null ? null : (int) $task->assignee_user_id;
            if ($currentAssignee === $assigneeUserId) {
                return;
            }

            $reason = 'assignment_changed:'.($currentAssignee ?? 'none').'->'.($assigneeUserId ?? 'none');
            DB::table('hospitality_housekeeping_tasks')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $taskId)
                ->update([
                    'assignee_user_id' => $assigneeUserId,
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => now(),
                ]);

            $this->recordHousekeepingEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                $taskId,
                $actor,
                $task->status,
                $task->status,
                $reason,
                $idempotencyKey,
                $payloadHash,
            );

            $this->recordAudit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor,
                'hospitality.housekeeping.assigned',
                'hospitality_housekeeping_task',
                $taskId,
                [
                    'branch_id' => (int) $branch->id,
                    'previous_assignee_user_id' => $currentAssignee,
                    'assignee_user_id' => $assigneeUserId,
                    'room_id' => (int) $task->room_id,
                ],
            );
        });
    }

    public function transitionHousekeepingTask(
        int $workspaceId,
        int $branchId,
        int $taskId,
        User $actor,
        int $expectedRevision,
        string $nextStatus,
        string $reason,
        string $idempotencyKey,
    ): void {
        DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $taskId,
            $actor,
            $expectedRevision,
            $nextStatus,
            $reason,
            $idempotencyKey,
        ): void {
            [$tenant, $workspace, , $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertIdempotencyKey($idempotencyKey);
            $reason = trim($reason);

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'task_id' => $taskId,
                'expected_revision' => $expectedRevision,
                'next_status' => $nextStatus,
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            $existingEvent = DB::table('hospitality_housekeeping_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent) {
                if (! hash_equals($existingEvent->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'این کلید برای تغییر وظیفه دیگری استفاده شده است.']);
                }

                return;
            }

            $task = DB::table('hospitality_housekeeping_tasks')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $taskId)
                ->lockForUpdate()
                ->first();

            abort_unless($task, 404);
            if ((int) $task->revision !== $expectedRevision) {
                abort(409, 'وظیفه توسط کاربر دیگری تغییر کرده است.');
            }

            $allowed = [
                'pending' => ['in_progress'],
                'in_progress' => ['inspection'],
                'inspection' => ['completed'],
            ];

            if (! in_array($nextStatus, $allowed[$task->status] ?? [], true)) {
                throw ValidationException::withMessages(['status' => 'انتقال وضعیت انتخاب‌شده مجاز نیست.']);
            }

            if ($nextStatus === 'completed' && $reason === '') {
                throw ValidationException::withMessages(['reason' => 'نتیجه بازرسی برای تکمیل وظیفه الزامی است.']);
            }

            $room = DB::table('hospitality_rooms')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $task->room_id)
                ->lockForUpdate()
                ->first();

            abort_unless($room, 404);
            $occurredAt = now();

            DB::table('hospitality_housekeeping_tasks')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $taskId)
                ->update([
                    'status' => $nextStatus,
                    'revision' => DB::raw('revision + 1'),
                    'completed_by' => $nextStatus === 'completed' ? $actor->getKey() : null,
                    'completed_at' => $nextStatus === 'completed' ? $occurredAt : null,
                    'updated_at' => $occurredAt,
                ]);

            $this->recordHousekeepingEvent(
                $tenant->getKey(),
                $workspace->getKey(),
                $branch->id,
                $taskId,
                $actor,
                $task->status,
                $nextStatus,
                $reason !== '' ? $reason : null,
                $idempotencyKey,
                $payloadHash,
            );

            if ($nextStatus === 'completed') {
                $otherActiveTasks = DB::table('hospitality_housekeeping_tasks')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branch->id)
                    ->where('room_id', $room->id)
                    ->where('id', '<>', $taskId)
                    ->whereIn('status', ['pending', 'in_progress', 'inspection'])
                    ->exists();

                if (! $otherActiveTasks && $room->operational_status !== 'occupied') {
                    DB::table('hospitality_rooms')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('branch_id', $branch->id)
                        ->where('id', $room->id)
                        ->update([
                            'operational_status' => 'ready',
                            'revision' => DB::raw('revision + 1'),
                            'updated_at' => $occurredAt,
                        ]);
                }
            }

            $this->recordAudit($tenant->getKey(), $workspace->getKey(), $actor, 'hospitality.housekeeping.status_changed', 'hospitality_housekeeping_task', $taskId, [
                'branch_id' => (int) $branch->id,
                'from_status' => $task->status,
                'to_status' => $nextStatus,
                'room_id' => (int) $room->id,
            ]);
        });
    }

    /**
     * @return array{currency: string, precision: int, rounding_mode: string}
     */
    private function currencySettings(Tenant $tenant, Workspace $workspace): array
    {
        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['currency', 'currency_precision', 'rounding_mode']);

        if (! $organization) {
            throw ValidationException::withMessages([
                'workspace' => 'سیاست گردکردن ارز سازمان یافت نشد.',
            ]);
        }

        return [
            'currency' => strtoupper((string) $organization->currency),
            'precision' => $this->currencyPolicy->precision(
                (string) $organization->currency,
                isset($organization->currency_precision) ? (int) $organization->currency_precision : null,
            ),
            'rounding_mode' => (string) ($organization->rounding_mode ?? 'half_up'),
        ];
    }

    private function normalizeCurrencyAmount(string $amount, array $settings): string
    {
        return $this->currencyPolicy->normalize(
            $amount,
            $settings['precision'],
            $settings['rounding_mode'],
        );
    }

    private function multiplyIntegerStrings(string $left, string $right): string
    {
        $left = ltrim($left, '0') ?: '0';
        $right = ltrim($right, '0') ?: '0';
        if ($left === '0' || $right === '0') {
            return '0';
        }

        $leftDigits = str_split($left);
        $rightDigits = str_split($right);
        $product = array_fill(0, count($leftDigits) + count($rightDigits), 0);

        for ($i = count($leftDigits) - 1; $i >= 0; $i--) {
            for ($j = count($rightDigits) - 1; $j >= 0; $j--) {
                $product[$i + $j + 1] += (int) $leftDigits[$i] * (int) $rightDigits[$j];
            }
        }

        for ($i = count($product) - 1; $i > 0; $i--) {
            $product[$i - 1] += intdiv($product[$i], 10);
            $product[$i] %= 10;
        }

        return ltrim(implode('', $product), '0') ?: '0';
    }

    private function roundedProductAmount(string $left, string $right, array $settings, int $scaleDigits): string
    {
        foreach ([$left, $right] as $input) {
            if (! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $input)) {
                throw ValidationException::withMessages(['amount' => 'مبلغ واردشده معتبر نیست.']);
            }
        }

        [$leftWhole, $leftFraction] = array_pad(explode('.', $left, 2), 2, '');
        [$rightWhole, $rightFraction] = array_pad(explode('.', $right, 2), 2, '');
        $leftDigits = ltrim($leftWhole.str_pad($leftFraction, 4, '0'), '0') ?: '0';
        $rightDigits = ltrim($rightWhole.str_pad($rightFraction, 4, '0'), '0') ?: '0';
        $digits = $this->multiplyIntegerStrings($leftDigits, $rightDigits);
        $precision = $settings['precision'];
        $discardedDigits = $scaleDigits - $precision;

        $quotient = strlen($digits) > $discardedDigits
            ? substr($digits, 0, -$discardedDigits)
            : '0';
        $remainder = str_pad(
            strlen($digits) > $discardedDigits ? substr($digits, -$discardedDigits) : $digits,
            $discardedDigits,
            '0',
            STR_PAD_LEFT,
        );

        $firstDiscarded = (int) $remainder[0];
        $tailNonZero = trim(substr($remainder, 1), '0') !== '';
        $lastKept = (int) substr($quotient, -1);
        $hasRemainder = trim($remainder, '0') !== '';
        $increment = match ($settings['rounding_mode']) {
            'down' => false,
            'up' => $hasRemainder,
            'half_even' => $firstDiscarded > 5
                || ($firstDiscarded === 5 && ($tailNonZero || ($lastKept % 2) === 1)),
            default => $firstDiscarded >= 5,
        };

        if ($increment) {
            $quotient = $this->incrementIntegerString($quotient);
        }

        $scaled = str_pad(
            $quotient.str_repeat('0', 4 - $precision),
            5,
            '0',
            STR_PAD_LEFT,
        );
        if (strlen($scaled) > 20) {
            throw new \InvalidArgumentException('Hospitality amount exceeds DECIMAL(20,4) range.');
        }

        return substr($scaled, 0, -4).'.'.substr($scaled, -4);
    }

    private function incrementIntegerString(string $value): string
    {
        $digits = str_split($value);
        for ($index = count($digits) - 1; $index >= 0; $index--) {
            if ($digits[$index] !== '9') {
                $digits[$index] = (string) ((int) $digits[$index] + 1);

                return implode('', $digits);
            }
            $digits[$index] = '0';
        }

        return '1'.implode('', $digits);
    }

    private function multiplyCurrencyAmounts(string $left, string $right, array $settings): string
    {
        return $this->roundedProductAmount($left, $right, $settings, 8);
    }

    private function percentageAmount(string $amount, string $rate, array $settings): string
    {
        // Inputs have four decimal places; dividing the exact product by 100
        // adds two more discarded digits before currency rounding.
        return $this->roundedProductAmount($amount, $rate, $settings, 10);
    }

    private function chartAccountId(Tenant $tenant, Workspace $workspace, User $actor, string $code): int
    {
        $this->chartOfAccounts->ensure($workspace, $actor);
        $id = $this->chartOfAccounts->idForCode(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $code,
        );

        if ($id < 1) {
            throw ValidationException::withMessages(['accounting' => 'حساب موردنیاز در سرفصل‌های مالی یافت نشد.']);
        }

        return $id;
    }

    private function financialAccountChartId(
        object $tenant,
        Workspace $workspace,
        User $actor,
        int $financialAccountId,
        int $branchId,
        string $currency,
    ): int {
        $account = DB::table('financial_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $financialAccountId)
            ->where('is_active', true)
            ->where('currency', $currency)
            ->where(function ($query) use ($branchId): void {
                $query->whereNull('branch_id')->orWhere('branch_id', $branchId);
            })
            ->lockForUpdate()
            ->first();

        if (! $account) {
            throw ValidationException::withMessages([
                'financial_account_id' => 'حساب دریافت وجه فعال، هم‌ارز و متعلق به همین شعبه انتخاب کنید.',
            ]);
        }

        $this->chartOfAccounts->ensure($workspace, $actor);
        $chartId = $this->chartOfAccounts->idForFinancialAccount(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            $financialAccountId,
        );

        if ($chartId < 1) {
            throw ValidationException::withMessages(['financial_account_id' => 'حساب انتخاب‌شده به سرفصل دفترکل متصل نیست.']);
        }

        return $chartId;
    }

    private function postJournal(
        Workspace $workspace,
        User $actor,
        int $branchId,
        string $currency,
        string $description,
        string $idempotencyKey,
        int $sourceId,
        array $lines,
    ): int {
        return $this->journalEntries->execute($workspace, $actor, [
            'currency' => $currency,
            'idempotency_key' => $idempotencyKey,
            'occurred_at' => now()->toDateTimeString(),
            'description' => $description,
            'branch_id' => $branchId,
            'source_type' => 'hospitality',
            'source_id' => $sourceId,
            'lines' => $lines,
        ]);
    }

    public function assertFinancePermission(int $workspaceId, int $tenantId, User $actor): void
    {
        $role = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        if (! $this->permissions->allows($role, 'finance.manage', $workspaceId)) {
            throw new AuthorizationException('برای تسویه پرونده مهمان، مجوز مدیریت مالی فضای کاری لازم است.');
        }
    }
}

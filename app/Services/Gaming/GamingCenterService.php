<?php

namespace App\Services\Gaming;

use App\Models\User;
use App\Models\AuditEvent;
use Carbon\CarbonImmutable;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Financial\RecordFinancialTransaction;
use App\Support\Operations\Decimal;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GamingCenterService
{
    private const BUSINESS_TYPES = [
        'gaming',
        'gaming_center',
        'game_net',
        'game-net',
        'گیم نت',
        'گیم‌نت',
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly EntitlementService $entitlements,
        private readonly WorkspacePermission $permissions,
        private readonly RecordAuditEvent $auditEvents,
        private readonly RecordFinancialTransaction $financialTransactions,
    ) {
    }

    private function context(int $workspaceId, int $branchId, User $actor, bool $write = false): array
    {
        $tenant = $this->currentTenant->require();
        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId);

        if ($write) {
            $workspaceQuery->lockForUpdate();
        }

        $workspace = $workspaceQuery->firstOrFail();
        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('business_type', self::BUSINESS_TYPES)
            ->where('status', 'active')
            ->first();

        abort_unless($organization, 404, 'Gaming center operations are not enabled for this workspace.');

        $branch = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $branchId)
            ->where('status', 'active')
            ->first();

        abort_unless($branch, 404);

        $tenantMembershipExists = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->exists();

        $membership = $tenantMembershipExists
            ? DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first()
            : null;

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در Tenant و Workspace برای عملیات گیم‌نت لازم است.');
        }

        $hasAnyBranchMembership = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->exists();

        $hasBranchManagerAssignment = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('role', 'branch_manager')
            ->where('status', 'active')
            ->exists();

        $workspaceWideRole = in_array($membership->role, ['owner', 'admin', 'manager'], true)
            || (! $hasAnyBranchMembership
                && ! $hasBranchManagerAssignment
                && $this->permissions->allows($membership->role, 'gaming.view'));
        $branchMembership = DB::table('branch_memberships')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first();

        $organizationManager = DB::table('branch_memberships as branch_membership')
            ->join('branches', function ($join): void {
                $join->on('branches.id', '=', 'branch_membership.branch_id')
                    ->on('branches.tenant_id', '=', 'branch_membership.tenant_id')
                    ->on('branches.workspace_id', '=', 'branch_membership.workspace_id');
            })
            ->where('branch_membership.tenant_id', $tenant->getKey())
            ->where('branch_membership.workspace_id', $workspace->getKey())
            ->where('branch_membership.user_id', $actor->getKey())
            ->where('branch_membership.role', 'organization_manager')
            ->where('branch_membership.status', 'active')
            ->where('branches.organization_id', $organization->id)
            ->exists();

        if ($write) {
            $workspaceCanManage = $this->permissions->allows($membership->role, 'gaming.manage');
            $branchCanManage = $organizationManager
                || ($branchMembership && $branchMembership->role === 'branch_manager');

            if (! $workspaceCanManage && ! $branchCanManage) {
                throw new AuthorizationException('مجوز مدیریت عملیات گیم‌نت در این شعبه را ندارید.');
            }

            $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace);
        } else {
            if (! $workspaceWideRole && ! $branchMembership && ! $organizationManager) {
                throw new AuthorizationException('برای مشاهده عملیات گیم‌نت این شعبه، عضویت شعبه‌ای فعال لازم است.');
            }
        }

        return [$tenant, $workspace, $branch];
    }

    public function createTariff(
        int $workspaceId,
        int $branchId,
        User $actor,
        array $data,
    ): int {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);

            $code = strtoupper(trim((string) $data['code']));
            $name = trim((string) $data['name']);
            $deviceType = strtolower(trim((string) $data['device_type']));
            $rateAmount = trim((string) $data['rate_amount']);
            $unitMinutes = (int) $data['billing_unit_minutes'];
            $minimumUnits = (int) $data['minimum_units'];
            $currency = strtoupper(trim((string) $data['currency']));
            $organizationCurrency = strtoupper((string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('currency'));

            if (preg_match('/^[A-Z0-9._-]{2,40}$/', $code) !== 1
                || $name === ''
                || preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $deviceType) !== 1
                || ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $rateAmount)
                || ! preg_match('/[1-9]/', $rateAmount)
                || $unitMinutes < 1
                || $unitMinutes > 1440
                || $minimumUnits < 1
                || $minimumUnits > 1000
                || ! preg_match('/^[A-Z]{3}$/', $currency)
                || $currency !== $organizationCurrency) {
                throw ValidationException::withMessages([
                    'tariff' => 'مشخصات تعرفه یا واحد پول با تنظیمات سازمان معتبر نیست.',
                ]);
            }

            $duplicate = DB::table('gaming_tariffs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('code', $code)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => 'کد تعرفه در این شعبه تکراری است.',
                ]);
            }

            $id = (int) DB::table('gaming_tariffs')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'code' => $code,
                'name' => $name,
                'device_type' => $deviceType,
                'rate_amount' => $rateAmount,
                'currency' => $currency,
                'billing_unit_minutes' => $unitMinutes,
                'minimum_units' => $minimumUnits,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'actor_user_id' => $actor->getKey(),
                'event_key' => 'gaming.tariff.created',
                'subject_type' => 'gaming_tariff',
                'subject_id' => $id,
                'metadata' => [
                    'branch_id' => $branch->id,
                    'device_type' => $deviceType,
                    'currency' => $currency,
                    'billing_unit_minutes' => $unitMinutes,
                    'minimum_units' => $minimumUnits,
                ],
                'occurred_at' => now(),
            ]);

            return $id;
        });
    }

    private function assertFinancePermission(int $workspaceId, int $tenantId, User $actor): void
    {
        $role = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');

        if (! $this->permissions->allows($role, 'finance.manage')) {
            throw new AuthorizationException('برای تسویه نشست، مجوز مدیریت مالی فضای کاری لازم است.');
        }
    }

    public function pageData(int $workspaceId, int $branchId, User $actor): array
    {
        [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor);

        $stations = DB::table('gaming_stations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->orderBy('code')
            ->get();

        $recentSessions = DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->orderByDesc('id')
            ->limit(100)
            ->get();
        $activeSessions = DB::table('gaming_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->id)
            ->where('status', 'active')
            ->get();
        $sessions = $recentSessions->concat($activeSessions)->unique('id')->values();

        $stationEvents = DB::table('gaming_station_events as events')
            ->leftJoin('users as actors', 'actors.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $workspace->getKey())
            ->where('events.branch_id', $branch->id)
            ->orderByDesc('events.occurred_at')
            ->limit(100)
            ->get([
                'events.id',
                'events.station_id',
                'events.from_status',
                'events.to_status',
                'events.reason',
                'events.occurred_at',
                'actors.name as actor_name',
            ]);

        $sessionEvents = DB::table('gaming_session_events as events')
            ->leftJoin('users as actors', 'actors.id', '=', 'events.actor_user_id')
            ->where('events.tenant_id', $tenant->getKey())
            ->where('events.workspace_id', $workspace->getKey())
            ->where('events.branch_id', $branch->id)
            ->orderByDesc('events.occurred_at')
            ->limit(100)
            ->get([
                'events.id',
                'events.session_id',
                'events.from_status',
                'events.to_status',
                'events.reason',
                'events.occurred_at',
                'actors.name as actor_name',
            ]);

        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $workspaceRole = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->value('role');
        $canViewFinance = $this->permissions->allows($workspaceRole, 'finance.view');
        $canSettle = $this->permissions->allows($workspaceRole, 'finance.manage');

        $tariffs = DB::table('gaming_tariffs')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('is_active', true)
            ->where(function ($query) use ($branch): void {
                $query->whereNull('branch_id')->orWhere('branch_id', $branch->id);
            })
            ->orderBy('device_type')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'device_type', 'rate_amount', 'currency', 'billing_unit_minutes', 'minimum_units', 'branch_id']);

        $sessionPayments = DB::table('gaming_session_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('session_id', $sessions->pluck('id'))
            ->get()
            ->keyBy('session_id');

        $accounts = $canViewFinance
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
        $incomeCategories = $canViewFinance
            ? DB::table('financial_categories')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('type', 'income')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->values()
            : collect();

        $now = now()->getTimestamp();
        $activeByStation = $sessions
            ->where('status', 'active')
            ->keyBy('station_id');

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name, 'currency' => $currency],
            'tariffs' => $tariffs->values(),
            'canSettle' => $canSettle,
            'financialAccounts' => $accounts,
            'incomeCategories' => $incomeCategories,
            'branch' => ['id' => $branch->id, 'name' => $branch->name],
            'stations' => $stations->map(fn (object $station): array => [
                'id' => (int) $station->id,
                'code' => $station->code,
                'name' => $station->name,
                'deviceType' => $station->device_type,
                'capacity' => (int) $station->capacity,
                'status' => $station->status,
                'revision' => (int) $station->revision,
                'activeSession' => isset($activeByStation[$station->id])
                    ? $this->sessionPayload($activeByStation[$station->id], $now)
                    : null,
            ])->values(),
            'sessions' => $sessions->map(function (object $session) use ($now, $sessionPayments): array {
                $payload = $this->sessionPayload($session, $now);
                $payment = $sessionPayments->get($session->id);
                $payload['payment'] = $payment ? [
                    'amount' => (string) $payment->amount,
                    'currency' => $payment->currency,
                    'paidAt' => $payment->paid_at,
                    'ledgerEntryId' => (int) $payment->ledger_entry_id,
                ] : null;

                return $payload;
            })->values(),
            'stationEvents' => $stationEvents->map(fn (object $event): array => [
                'id' => (int) $event->id,
                'stationId' => (int) $event->station_id,
                'fromStatus' => $event->from_status,
                'toStatus' => $event->to_status,
                'reason' => $event->reason,
                'actorName' => $event->actor_name,
                'occurredAt' => $event->occurred_at,
            ])->values(),
            'sessionEvents' => $sessionEvents->map(fn (object $event): array => [
                'id' => (int) $event->id,
                'sessionId' => (int) $event->session_id,
                'fromStatus' => $event->from_status,
                'toStatus' => $event->to_status,
                'reason' => $event->reason,
                'actorName' => $event->actor_name,
                'occurredAt' => $event->occurred_at,
            ])->values(),
        ];
    }

    public function createStation(int $workspaceId, int $branchId, User $actor, array $data): int
    {
        return DB::transaction(function () use ($workspaceId, $branchId, $actor, $data): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);

            $code = strtoupper(trim((string) $data['code']));
            $name = trim((string) $data['name']);
            $deviceType = strtolower(trim((string) $data['device_type']));
            $capacity = (int) $data['capacity'];

            if (preg_match('/^[A-Z0-9._-]{2,32}$/', $code) !== 1
                || $name === ''
                || preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $deviceType) !== 1
                || $capacity < 1
                || $capacity > 50) {
                throw ValidationException::withMessages([
                    'station' => 'اطلاعات ایستگاه معتبر نیست.',
                ]);
            }

            if (DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('code', $code)
                ->exists()) {
                throw ValidationException::withMessages([
                    'code' => 'این کد ایستگاه در این شعبه قبلاً ثبت شده است.',
                ]);
            }

            $id = (int) DB::table('gaming_stations')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'code' => $code,
                'name' => $name,
                'device_type' => $deviceType,
                'capacity' => $capacity,
                'status' => 'available',
                'revision' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'gaming.station.created',
                $id,
                ['device_type' => $deviceType, 'capacity' => $capacity],
            );

            return $id;
        });
    }

    public function transitionStationStatus(
        int $workspaceId,
        int $branchId,
        int $stationId,
        User $actor,
        int $expectedRevision,
        string $nextStatus,
        string $reason,
        string $idempotencyKey,
    ): void {
        DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $stationId,
            $actor,
            $expectedRevision,
            $nextStatus,
            $reason,
            $idempotencyKey,
        ): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);

            $this->assertIdempotencyKey($idempotencyKey);
            $reason = trim($reason);

            if ($reason === '' || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages([
                    'reason' => 'برای تغییر وضعیت ایستگاه، دلیل معتبر الزامی است.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'station_id' => $stationId,
                'expected_revision' => $expectedRevision,
                'next_status' => $nextStatus,
                'reason' => $reason,
            ], JSON_THROW_ON_ERROR));

            $existingEvent = DB::table('gaming_station_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent) {
                if (! hash_equals($existingEvent->payload_hash, $payloadHash)
                    || (int) $existingEvent->station_id !== $stationId) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای تغییر وضعیت دیگری استفاده شده است.',
                    ]);
                }

                return;
            }

            $station = DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $stationId)
                ->lockForUpdate()
                ->first();

            abort_unless($station, 404);

            $tariff = DB::table('gaming_tariffs')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $tariffId)
                ->where('is_active', true)
                ->where(function ($query) use ($branch): void {
                    $query->whereNull('branch_id')->orWhere('branch_id', $branch->id);
                })
                ->lockForUpdate()
                ->first();

            if (! $tariff || $tariff->device_type !== $station->device_type) {
                throw ValidationException::withMessages([
                    'tariff_id' => 'تعرفه فعال و سازگار با نوع ایستگاه انتخاب کنید.',
                ]);
            }

            $organizationCurrency = strtoupper((string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('currency'));
            if ($tariff->currency !== $organizationCurrency) {
                throw ValidationException::withMessages([
                    'tariff_id' => 'واحد پول تعرفه با واحد پول سازمان یکسان نیست.',
                ]);
            }

            if ((int) $station->revision !== $expectedRevision) {
                abort(409, 'وضعیت ایستگاه توسط کاربر دیگری تغییر کرده است؛ اطلاعات را تازه‌سازی کنید.');
            }

            $hasActiveSession = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('station_id', $station->id)
                ->where('status', 'active')
                ->exists();

            if ($hasActiveSession) {
                throw ValidationException::withMessages([
                    'station_id' => 'تا پایان نشست فعال، تغییر وضعیت عملیاتی ایستگاه مجاز نیست.',
                ]);
            }

            $allowedTransitions = match ($station->status) {
                'available' => ['needs_review'],
                'needs_review' => ['available', 'out_of_service'],
                'out_of_service' => ['available'],
                default => [],
            };

            if (! in_array($nextStatus, $allowedTransitions, true)) {
                throw ValidationException::withMessages([
                    'status' => 'انتقال وضعیت انتخاب‌شده برای این ایستگاه مجاز نیست.',
                ]);
            }

            $occurredAt = now();

            DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $station->id)
                ->update([
                    'status' => $nextStatus,
                    'revision' => (int) $station->revision + 1,
                    'updated_at' => $occurredAt,
                ]);

            DB::table('gaming_station_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'station_id' => $station->id,
                'actor_user_id' => $actor->getKey(),
                'from_status' => $station->status,
                'to_status' => $nextStatus,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'reason' => $reason,
                'occurred_at' => $occurredAt,
                'created_at' => $occurredAt,
                'updated_at' => $occurredAt,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'gaming.station.status_changed',
                (int) $station->id,
                [
                    'before' => $station->status,
                    'after' => $nextStatus,
                    'has_reason' => true,
                ],
            );
        });
    }

    public function startSession(
        int $workspaceId,
        int $branchId,
        int $stationId,
        int $tariffId,
        User $actor,
        string $idempotencyKey,
    ): int {
        return DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $stationId,
            $tariffId,
            $actor,
            $idempotencyKey,
        ): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);

            $this->assertIdempotencyKey($idempotencyKey);
            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'station_id' => $stationId,
                'tariff_id' => $tariffId,
            ], JSON_THROW_ON_ERROR));

            $existing = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('start_idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals($existing->start_payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای شروع نشست دیگری استفاده شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            if (DB::table('gaming_session_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->exists()) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'این کلید قبلاً برای رویداد دیگری استفاده شده است.',
                ]);
            }

            $station = DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $stationId)
                ->lockForUpdate()
                ->first();

            abort_unless($station, 404);

            if ($station->status !== 'available') {
                throw ValidationException::withMessages([
                    'station_id' => 'این ایستگاه در حال حاضر آماده شروع نشست نیست.',
                ]);
            }

            $activeSession = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('station_id', $station->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if ($activeSession) {
                throw ValidationException::withMessages([
                    'station_id' => 'برای این ایستگاه نشست فعال وجود دارد.',
                ]);
            }

            $startedAt = now();
            $sessionId = (int) DB::table('gaming_sessions')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'station_id' => $station->id,
                'tariff_id' => $tariff->id,
                'rate_snapshot' => $tariff->rate_amount,
                'currency_snapshot' => $tariff->currency,
                'billing_unit_minutes_snapshot' => $tariff->billing_unit_minutes,
                'minimum_units_snapshot' => $tariff->minimum_units,
                'charge_amount' => null,
                'created_by' => $actor->getKey(),
                'status' => 'active',
                'revision' => 1,
                'active_station_key' => $station->id,
                'start_idempotency_key' => $idempotencyKey,
                'start_payload_hash' => $payloadHash,
                'started_at' => $startedAt,
                'ended_at' => null,
                'duration_seconds' => null,
                'end_idempotency_key' => null,
                'end_payload_hash' => null,
                'created_at' => $startedAt,
                'updated_at' => $startedAt,
            ]);

            DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $station->id)
                ->update([
                    'status' => 'busy',
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => $startedAt,
                ]);

            DB::table('gaming_session_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'session_id' => $sessionId,
                'actor_user_id' => $actor->getKey(),
                'from_status' => null,
                'to_status' => 'active',
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'reason' => null,
                'occurred_at' => $startedAt,
                'created_at' => $startedAt,
                'updated_at' => $startedAt,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'gaming.session.started',
                $sessionId,
                [
                    'station_id' => (int) $station->id,
                    'device_type' => $station->device_type,
                ],
            );

            return $sessionId;
        });
    }

    public function endSession(
        int $workspaceId,
        int $branchId,
        int $sessionId,
        User $actor,
        int $expectedRevision,
        string $idempotencyKey,
    ): void {
        DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $sessionId,
            $actor,
            $expectedRevision,
            $idempotencyKey,
        ): void {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);

            $this->assertIdempotencyKey($idempotencyKey);
            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'session_id' => $sessionId,
                'expected_revision' => $expectedRevision,
            ], JSON_THROW_ON_ERROR));

            $existingEvent = DB::table('gaming_session_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingEvent) {
                if (! hash_equals($existingEvent->payload_hash, $payloadHash)
                    || $existingEvent->to_status !== 'completed') {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای درخواست متفاوتی استفاده شده است.',
                    ]);
                }

                return;
            }

            $session = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $sessionId)
                ->lockForUpdate()
                ->first();

            abort_unless($session, 404);

            if ($session->status !== 'active' || (int) $session->revision !== $expectedRevision) {
                abort(409, 'نشست توسط کاربر دیگری تغییر کرده است؛ اطلاعات را تازه‌سازی کنید.');
            }

            $station = DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $session->station_id)
                ->lockForUpdate()
                ->first();

            abort_unless($station, 404);

            if ((int) $session->active_station_key !== (int) $station->id) {
                throw ValidationException::withMessages([
                    'station_id' => 'ارتباط نشست فعال با ایستگاه معتبر نیست.',
                ]);
            }

            if ($station->status !== 'busy') {
                throw ValidationException::withMessages([
                    'station_id' => 'وضعیت ایستگاه با نشست فعال سازگار نیست.',
                ]);
            }

            $endedAt = now();
            $startedAt = CarbonImmutable::parse((string) $session->started_at, config('app.timezone'));
            $duration = max(0, $endedAt->getTimestamp() - $startedAt->getTimestamp());
            $chargeAmount = null;
            if ($session->rate_snapshot !== null
                && $session->billing_unit_minutes_snapshot !== null
                && $session->minimum_units_snapshot !== null) {
                $unitSeconds = max(60, (int) $session->billing_unit_minutes_snapshot * 60);
                $billableUnits = max(
                    (int) $session->minimum_units_snapshot,
                    (int) ceil($duration / $unitSeconds),
                );
                $chargeAmount = Decimal::multiply((string) $session->rate_snapshot, (string) $billableUnits);
            }

            DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $session->id)
                ->update([
                    'status' => 'completed',
                    'active_station_key' => null,
                    'revision' => (int) $session->revision + 1,
                    'end_idempotency_key' => $idempotencyKey,
                    'end_payload_hash' => $payloadHash,
                    'ended_at' => $endedAt,
                    'duration_seconds' => $duration,
                    'charge_amount' => $chargeAmount,
                    'updated_at' => $endedAt,
                ]);

            DB::table('gaming_stations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $station->id)
                ->update([
                    'status' => 'available',
                    'revision' => DB::raw('revision + 1'),
                    'updated_at' => $endedAt,
                ]);

            DB::table('gaming_session_events')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'session_id' => $session->id,
                'actor_user_id' => $actor->getKey(),
                'from_status' => 'active',
                'to_status' => 'completed',
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'reason' => null,
                'occurred_at' => $endedAt,
                'created_at' => $endedAt,
                'updated_at' => $endedAt,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'gaming.session.ended',
                (int) $session->id,
                ['duration_seconds' => $duration],
            );
        });
    }

    public function settleSession(
        int $workspaceId,
        int $branchId,
        int $sessionId,
        User $actor,
        int $financialAccountId,
        int $incomeCategoryId,
        string $idempotencyKey,
    ): int {
        return DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $sessionId,
            $actor,
            $financialAccountId,
            $incomeCategoryId,
            $idempotencyKey,
        ): int {
            [$tenant, $workspace, $branch] = $this->context($workspaceId, $branchId, $actor, true);
            $this->assertFinancePermission($workspace->getKey(), $tenant->getKey(), $actor);
            $this->assertIdempotencyKey($idempotencyKey);

            $session = DB::table('gaming_sessions')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branch->id)
                ->where('id', $sessionId)
                ->lockForUpdate()
                ->first();

            abort_unless($session, 404);
            if ($session->status !== 'completed' || $session->charge_amount === null) {
                throw ValidationException::withMessages([
                    'session' => 'برای تسویه، نشست پایان‌یافته با تعرفه معتبر لازم است.',
                ]);
            }

            $existing = DB::table('gaming_session_payments')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('session_id', $sessionId)
                ->lockForUpdate()
                ->first();

            $payloadHash = hash('sha256', json_encode([
                'actor_id' => $actor->getKey(),
                'session_id' => $sessionId,
                'amount' => (string) $session->charge_amount,
                'currency' => (string) $session->currency_snapshot,
                'financial_account_id' => $financialAccountId,
                'category_id' => $incomeCategoryId,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            if ($existing) {
                if (! hash_equals($existing->payload_hash, $payloadHash)
                    || $existing->idempotency_key !== $idempotencyKey) {
                    throw ValidationException::withMessages([
                        'session' => 'این نشست قبلاً با اطلاعات مالی دیگری تسویه شده است.',
                    ]);
                }

                return (int) $existing->ledger_entry_id;
            }

            $entry = $this->financialTransactions->execute($workspace, $actor, [
                'type' => 'income',
                'amount' => (string) $session->charge_amount,
                'currency' => (string) $session->currency_snapshot,
                'financial_account_id' => $financialAccountId,
                'category_id' => $incomeCategoryId,
                'branch_id' => $branch->id,
                'description' => 'تسویه نشست گیم‌نت #'.$session->id,
                'occurred_at' => now(),
                'idempotency_key' => hash('sha256', 'gaming.session.settlement:'.$tenant->getKey().':'.$workspace->getKey().':'.$session->id),
            ]);

            DB::table('gaming_session_payments')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'session_id' => $session->id,
                'financial_account_id' => $financialAccountId,
                'category_id' => $incomeCategoryId,
                'ledger_entry_id' => $entry->getKey(),
                'amount' => $session->charge_amount,
                'currency' => $session->currency_snapshot,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'created_by' => $actor->getKey(),
                'paid_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'actor_user_id' => $actor->getKey(),
                'event_key' => 'gaming.session.settled',
                'subject_type' => 'gaming_session',
                'subject_id' => $session->id,
                'metadata' => [
                    'ledger_entry_id' => $entry->getKey(),
                    'amount' => (string) $session->charge_amount,
                    'currency' => (string) $session->currency_snapshot,
                ],
                'occurred_at' => now(),
            ]);

            return (int) $entry->getKey();
        });
    }

    private function sessionPayload(object $session, int $now): array
    {
        $startedAt = strtotime((string) $session->started_at);
        $elapsed = $session->status === 'active'
            ? max(0, $now - $startedAt)
            : (int) ($session->duration_seconds ?? 0);

        return [
            'id' => (int) $session->id,
            'stationId' => (int) $session->station_id,
            'status' => $session->status,
            'revision' => (int) $session->revision,
            'startedAt' => CarbonImmutable::parse((string) $session->started_at, config('app.timezone'))
                ->utc()
                ->toIso8601String(),
            'endedAt' => $session->ended_at === null
                ? null
                : CarbonImmutable::parse((string) $session->ended_at, config('app.timezone'))
                    ->utc()
                    ->toIso8601String(),
            'elapsedSeconds' => $elapsed,
            'durationSeconds' => $session->duration_seconds === null
                ? null
                : (int) $session->duration_seconds,
            'tariffId' => $session->tariff_id === null ? null : (int) $session->tariff_id,
            'chargeAmount' => $session->charge_amount === null ? null : (string) $session->charge_amount,
            'currency' => $session->currency_snapshot,
        ];
    }

    private function assertIdempotencyKey(string $key): void
    {
        if (preg_match('/^[A-Za-z0-9._:-]{16,64}$/', $key) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای درخواست معتبر نیست.',
            ]);
        }
    }
}

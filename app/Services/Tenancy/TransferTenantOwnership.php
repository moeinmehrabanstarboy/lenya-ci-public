<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\TenantOwnershipTransferNotification;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Throwable;
use Illuminate\Validation\ValidationException;

class TransferTenantOwnership
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    public function pageData(User $actor): array
    {
        $tenant = $this->currentTenant->require();

        $actorMembership = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->first(['role']);

        abort_unless($actorMembership, 403);

        $ownerCount = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('role', 'owner')
            ->count();

        $canRequest = $actorMembership->role === 'owner' && $ownerCount === 1;

        // Only the current owner needs the member picker. Avoid disclosing
        // every Tenant member's contact details to ordinary members.
        $members = $canRequest
            ? DB::table('tenant_user as memberships')
                ->join('users', 'users.id', '=', 'memberships.user_id')
                ->where('memberships.tenant_id', $tenant->getKey())
                ->where('memberships.role', '<>', 'owner')
                ->whereNotNull('users.email_verified_at')
                ->orderBy('users.name')
                ->get([
                    'memberships.user_id',
                    'users.name',
                ])
                ->map(fn (object $member): array => [
                    'id' => (int) $member->user_id,
                    'name' => (string) $member->name,
                ])->values()
            : collect();

        // A pending transfer is visible only to its sender and intended recipient.
        $transfer = DB::table('tenant_ownership_transfers as transfers')
            ->join('users as from_users', 'from_users.id', '=', 'transfers.from_user_id')
            ->join('users as to_users', 'to_users.id', '=', 'transfers.to_user_id')
            ->where('transfers.tenant_id', $tenant->getKey())
            ->where('transfers.status', 'pending')
            ->where('transfers.expires_at', '>', now())
            ->where(function ($query) use ($actor): void {
                $query->where('transfers.from_user_id', $actor->getKey())
                    ->orWhere('transfers.to_user_id', $actor->getKey());
            })
            ->orderByDesc('transfers.id')
            ->first([
                'transfers.id',
                'transfers.from_user_id',
                'transfers.to_user_id',
                'transfers.expires_at',
                'from_users.name as from_name',
                'to_users.name as to_name',
            ]);

        return [
            'tenant' => [
                'id' => (int) $tenant->getKey(),
                'name' => (string) $tenant->name,
            ],
            'members' => $members,
            'ownerCount' => $ownerCount,
            'canRequest' => $canRequest,
            'pendingTransfer' => $transfer ? [
                'id' => (int) $transfer->id,
                'fromUserId' => (int) $transfer->from_user_id,
                'toUserId' => (int) $transfer->to_user_id,
                'fromName' => (string) $transfer->from_name,
                'toName' => (string) $transfer->to_name,
                'expiresAt' => (string) $transfer->expires_at,
                'canAccept' => (int) $transfer->to_user_id === (int) $actor->getKey(),
                'canCancel' => (int) $transfer->from_user_id === (int) $actor->getKey(),
            ] : null,
        ];
    }

    public function request(
        User $actor,
        int $targetUserId,
        string $password,
        string $idempotencyKey,
    ): int {
        $tenant = $this->currentTenant->require();
        $this->assertPassword($actor, $password);
        $this->assertIdempotencyKey($idempotencyKey);

        if ($targetUserId === (int) $actor->getKey()) {
            throw ValidationException::withMessages([
                'target_user_id' => 'مالک فعلی نمی‌تواند خودش را به‌عنوان مالک جدید انتخاب کند.',
            ]);
        }

        $shouldNotifyRecipient = false;

        $transferId = DB::transaction(function () use ($tenant, $actor, $targetUserId, $idempotencyKey, &$shouldNotifyRecipient): int {
            $lockedTenant = Tenant::query()
                ->whereKey($tenant->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $memberships = DB::table('tenant_user')
                ->where('tenant_id', $lockedTenant->getKey())
                ->whereIn('user_id', [$actor->getKey(), $targetUserId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('user_id');

            $currentMembership = $memberships->get($actor->getKey());
            $targetMembership = $memberships->get($targetUserId);

            if (! $currentMembership || $currentMembership->role !== 'owner') {
                abort(403, 'Only the current Tenant owner can request this transfer.');
            }

            $ownerCount = DB::table('tenant_user')
                ->where('tenant_id', $lockedTenant->getKey())
                ->where('role', 'owner')
                ->count();

            if ($ownerCount !== 1) {
                throw ValidationException::withMessages([
                    'target_user_id' => 'حساب دقیقاً یک مالک فعال ندارد؛ ابتدا وضعیت مالکیت باید بررسی شود.',
                ]);
            }

            $targetUser = User::query()->find($targetUserId);

            if (! $targetMembership
                || $targetMembership->role === 'owner'
                || ! $targetUser
                || $targetUser->email_verified_at === null) {
                throw ValidationException::withMessages([
                    'target_user_id' => 'مالک جدید باید عضو همین Tenant و غیرمالک فعلی باشد.',
                ]);
            }

            $payloadHash = hash('sha256', json_encode([
                'tenant_id' => (int) $lockedTenant->getKey(),
                'from_user_id' => (int) $actor->getKey(),
                'to_user_id' => $targetUserId,
            ], JSON_THROW_ON_ERROR));

            $existingByKey = DB::table('tenant_ownership_transfers')
                ->where('tenant_id', $lockedTenant->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existingByKey) {
                if (! hash_equals((string) $existingByKey->payload_hash, $payloadHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه قبلاً برای انتقال مالکیت دیگری استفاده شده است.',
                    ]);
                }

                if ($existingByKey->status !== 'pending'
                    || now()->greaterThan($existingByKey->expires_at)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این درخواست قبلاً تعیین‌تکلیف شده یا منقضی شده است؛ درخواست تازه‌ای ثبت کنید.',
                    ]);
                }

                return (int) $existingByKey->id;
            }

            DB::table('tenant_ownership_transfers')
                ->where('tenant_id', $lockedTenant->getKey())
                ->where('status', 'pending')
                ->where('expires_at', '<=', now())
                ->update([
                    'status' => 'expired',
                    'updated_at' => now(),
                ]);

            $pending = DB::table('tenant_ownership_transfers')
                ->where('tenant_id', $lockedTenant->getKey())
                ->where('status', 'pending')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->exists();

            if ($pending) {
                throw ValidationException::withMessages([
                    'target_user_id' => 'یک درخواست انتقال مالکیت در انتظار پاسخ است.',
                ]);
            }

            $expiresAt = now()->addDays(3);

            $transferId = (int) DB::table('tenant_ownership_transfers')->insertGetId([
                'tenant_id' => $lockedTenant->getKey(),
                'from_user_id' => $actor->getKey(),
                'to_user_id' => $targetUserId,
                'status' => 'pending',
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'expires_at' => $expiresAt,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $shouldNotifyRecipient = true;

            $workspace = $this->personalWorkspace($lockedTenant);
            $this->auditEvents->execute(
                $lockedTenant,
                $workspace,
                $actor,
                'tenant.ownership_transfer.requested',
                $transferId,
                [
                    'from_user_id' => (int) $actor->getKey(),
                    'to_user_id' => $targetUserId,
                    'expires_at' => $expiresAt->toIso8601String(),
                ],
            );

            return $transferId;
        }, 3);

        if (! $shouldNotifyRecipient) {
            return $transferId;
        }

        $recipient = User::query()->findOrFail($targetUserId);
        $transfer = DB::table('tenant_ownership_transfers')
            ->where('tenant_id', $tenant->getKey())
            ->where('id', $transferId)
            ->first(['expires_at']);

        try {
            Notification::route('mail', $recipient->email)->notify(
                new TenantOwnershipTransferNotification(
                    (string) $tenant->name,
                    (string) $actor->name,
                    route('tenant-ownership.open', ['transfer' => $transferId]),
                    (string) $transfer->expires_at,
                ),
            );
        } catch (Throwable $exception) {
            DB::transaction(function () use ($tenant, $actor, $transferId): void {
                $cancelled = DB::table('tenant_ownership_transfers')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('id', $transferId)
                    ->where('status', 'pending')
                    ->update([
                        'status' => 'cancelled',
                        'cancelled_at' => now(),
                        'cancelled_by' => $actor->getKey(),
                        'updated_at' => now(),
                    ]);

                if ($cancelled > 0) {
                    $this->auditEvents->execute(
                        $tenant,
                        $this->personalWorkspace($tenant),
                        $actor,
                        'tenant.ownership_transfer.notification_failed',
                        $transferId,
                    );
                }
            });

            report($exception);

            throw ValidationException::withMessages([
                'target_user_id' => 'ارسال اطلاعیه به مالک جدید انجام نشد؛ درخواست لغو شد و می‌توانید پس از بررسی ایمیل دوباره تلاش کنید.',
            ]);
        }

        return $transferId;
    }

    public function tenantForIncomingTransfer(User $actor, int $transferId): Tenant
    {
        $transfer = DB::table('tenant_ownership_transfers')
            ->where('id', $transferId)
            ->where('to_user_id', $actor->getKey())
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->first(['tenant_id']);

        abort_unless($transfer, 404);

        $membership = DB::table('tenant_user')
            ->where('tenant_id', $transfer->tenant_id)
            ->where('user_id', $actor->getKey())
            ->first(['role']);

        abort_unless($membership && $membership->role !== 'owner', 403);

        return Tenant::query()->findOrFail((int) $transfer->tenant_id);
    }

    public function accept(User $actor, int $transferId, string $password): void
    {
        $tenant = $this->currentTenant->require();
        $this->assertPassword($actor, $password);

        DB::transaction(function () use ($tenant, $actor, $transferId): void {
            $lockedTenant = Tenant::query()
                ->whereKey($tenant->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $transfer = DB::table('tenant_ownership_transfers')
                ->where('tenant_id', $lockedTenant->getKey())
                ->where('id', $transferId)
                ->lockForUpdate()
                ->first();

            abort_unless($transfer, 404);

            if ((int) $transfer->to_user_id !== (int) $actor->getKey()) {
                abort(403, 'Only the invited Tenant owner can accept this transfer.');
            }

            if ($transfer->status !== 'pending' || now()->greaterThan($transfer->expires_at)) {
                throw ValidationException::withMessages([
                    'transfer' => 'درخواست انتقال مالکیت منقضی یا تعیین‌تکلیف شده است.',
                ]);
            }

            $memberships = DB::table('tenant_user')
                ->where('tenant_id', $lockedTenant->getKey())
                ->whereIn('user_id', [$transfer->from_user_id, $transfer->to_user_id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('user_id');

            $currentOwner = $memberships->get($transfer->from_user_id);
            $newOwner = $memberships->get($transfer->to_user_id);
            $ownerCount = DB::table('tenant_user')
                ->where('tenant_id', $lockedTenant->getKey())
                ->where('role', 'owner')
                ->count();

            if (! $currentOwner || $currentOwner->role !== 'owner'
                || ! $newOwner || $newOwner->role === 'owner'
                || $ownerCount !== 1) {
                throw ValidationException::withMessages([
                    'transfer' => 'وضعیت مالکیت یا عضویت Tenant تغییر کرده است؛ انتقال خودکار متوقف شد.',
                ]);
            }

            DB::table('tenant_user')
                ->where('tenant_id', $lockedTenant->getKey())
                ->where('user_id', $transfer->from_user_id)
                ->where('role', 'owner')
                ->update([
                    'role' => 'member',
                    'updated_at' => now(),
                ]);

            DB::table('tenant_user')
                ->where('tenant_id', $lockedTenant->getKey())
                ->where('user_id', $transfer->to_user_id)
                ->where('role', '<>', 'owner')
                ->update([
                    'role' => 'owner',
                    'updated_at' => now(),
                ]);

            DB::table('tenant_ownership_transfers')
                ->where('tenant_id', $lockedTenant->getKey())
                ->where('id', $transferId)
                ->where('status', 'pending')
                ->update([
                    'status' => 'accepted',
                    'accepted_at' => now(),
                    'accepted_by' => $actor->getKey(),
                    'updated_at' => now(),
                ]);

            $workspace = $this->personalWorkspace($lockedTenant);
            $this->auditEvents->execute(
                $lockedTenant,
                $workspace,
                $actor,
                'tenant.ownership_transfer.accepted',
                $transferId,
                [
                    'from_user_id' => (int) $transfer->from_user_id,
                    'to_user_id' => (int) $transfer->to_user_id,
                    'workspace_ownership_changed' => false,
                ],
            );
        }, 3);
    }

    public function decline(User $actor, int $transferId, string $password): void
    {
        $tenant = $this->currentTenant->require();
        $this->assertPassword($actor, $password);

        DB::transaction(function () use ($tenant, $actor, $transferId): void {
            $transfer = DB::table('tenant_ownership_transfers')
                ->where('tenant_id', $tenant->getKey())
                ->where('id', $transferId)
                ->lockForUpdate()
                ->first();

            abort_unless($transfer, 404);

            if ((int) $transfer->to_user_id !== (int) $actor->getKey()) {
                abort(403);
            }
            if ($transfer->status !== 'pending') {
                throw ValidationException::withMessages([
                    'transfer' => 'این درخواست قبلاً تعیین‌تکلیف شده است.',
                ]);
            }

            DB::table('tenant_ownership_transfers')
                ->where('tenant_id', $tenant->getKey())
                ->where('id', $transferId)
                ->where('status', 'pending')
                ->update([
                    'status' => 'declined',
                    'updated_at' => now(),
                ]);

            $workspace = $this->personalWorkspace($tenant);
            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'tenant.ownership_transfer.declined',
                $transferId,
                [
                    'from_user_id' => (int) $transfer->from_user_id,
                    'to_user_id' => (int) $transfer->to_user_id,
                ],
            );
        });
    }

    public function cancel(User $actor, int $transferId, string $password): void
    {
        $tenant = $this->currentTenant->require();
        $this->assertPassword($actor, $password);

        DB::transaction(function () use ($tenant, $actor, $transferId): void {
            $transfer = DB::table('tenant_ownership_transfers')
                ->where('tenant_id', $tenant->getKey())
                ->where('id', $transferId)
                ->lockForUpdate()
                ->first();

            abort_unless($transfer, 404);

            if ((int) $transfer->from_user_id !== (int) $actor->getKey()) {
                abort(403);
            }
            if ($transfer->status !== 'pending') {
                throw ValidationException::withMessages([
                    'transfer' => 'این درخواست قبلاً تعیین‌تکلیف شده است.',
                ]);
            }

            DB::table('tenant_ownership_transfers')
                ->where('tenant_id', $tenant->getKey())
                ->where('id', $transferId)
                ->where('status', 'pending')
                ->update([
                    'status' => 'cancelled',
                    'cancelled_at' => now(),
                    'cancelled_by' => $actor->getKey(),
                    'updated_at' => now(),
                ]);

            $workspace = $this->personalWorkspace($tenant);
            $this->auditEvents->execute(
                $tenant,
                $workspace,
                $actor,
                'tenant.ownership_transfer.cancelled',
                $transferId,
            );
        });
    }

    private function personalWorkspace(Tenant $tenant): Workspace
    {
        return Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->firstOrFail();
    }

    private function assertPassword(User $actor, string $password): void
    {
        if (! Hash::check($password, (string) $actor->getAuthPassword())) {
            throw ValidationException::withMessages([
                'password' => 'تأیید مجدد رمز عبور انجام نشد.',
            ]);
        }
    }

    private function assertIdempotencyKey(string $key): void
    {
        if (preg_match('/^[A-Za-z0-9._:-]{16,64}$/', $key) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه درخواست معتبر نیست.',
            ]);
        }
    }
}

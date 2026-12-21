<?php

namespace App\Services\FixedAssets;

use App\Models\Branch;
use App\Models\FixedAsset;
use App\Models\FixedAssetEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\DecimalAmount;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WorkspaceFixedAssetService
{
    private const TRANSITIONS = [
        'active' => ['idle', 'maintenance', 'disposed'],
        'idle' => ['active', 'maintenance', 'disposed'],
        'maintenance' => ['active', 'idle', 'disposed'],
        'disposed' => [],
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(Workspace $workspace, User $actor, array $data): FixedAsset
    {
        return DB::transaction(function () use ($workspace, $actor, $data): FixedAsset {
            [$tenant, $lockedWorkspace] = $this->lockWorkspace($workspace, $actor);
            $assetCode = strtoupper(trim((string) ($data['asset_code'] ?? '')));

            if (preg_match('/^[A-Z0-9][A-Z0-9._\\/-]{0,63}$/D', $assetCode) !== 1) {
                throw ValidationException::withMessages([
                    'asset_code' => 'شناسه دارایی فقط می‌تواند شامل حروف لاتین، عدد و . _ / - باشد.',
                ]);
            }

            $duplicateCode = FixedAsset::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('asset_code', $assetCode)
                ->exists();

            if ($duplicateCode) {
                throw ValidationException::withMessages([
                    'asset_code' => 'این شناسه قبلاً در همین فضای کاری ثبت شده است.',
                ]);
            }

            $branchId = $this->nullableId($data['branch_id'] ?? null);
            $custodianId = $this->nullableId($data['custodian_user_id'] ?? null);
            $this->assertBranchAllowed($lockedWorkspace, $tenant, $actor, $branchId);
            $this->assertCustodianAllowed($lockedWorkspace, $tenant, $custodianId, $branchId, $actor);

            $currency = strtoupper(trim((string) ($data['currency'] ?? '')));
            if (preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
                throw ValidationException::withMessages([
                    'currency' => 'واحد پول باید کد سه‌حرفی معتبر باشد.',
                ]);
            }

            $asset = FixedAsset::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'custodian_user_id' => $custodianId,
                'created_by' => $actor->getKey(),
                'asset_code' => $assetCode,
                'name' => trim((string) ($data['name'] ?? '')),
                'category' => trim((string) ($data['category'] ?? '')),
                'manufacturer' => $this->nullableText($data['manufacturer'] ?? null),
                'model' => $this->nullableText($data['model'] ?? null),
                'serial_number' => $this->nullableText($data['serial_number'] ?? null),
                'acquired_on' => $this->validDate($data['acquired_on'] ?? null, 'acquired_on'),
                'acquisition_cost' => $this->validAmount($data['acquisition_cost'] ?? null),
                'currency' => $currency,
                'source_reference' => $this->nullableText($data['source_reference'] ?? null),
                'location' => $this->nullableText($data['location'] ?? null),
                'status' => 'active',
                'notes' => $this->nullableText($data['notes'] ?? null),
                'revision' => 1,
            ]);

            $this->recordEvent($asset, $actor, 'registered', null, 'active', [
                'asset_code' => $asset->asset_code,
                'branch_id' => $asset->branch_id,
                'custodian_user_id' => $asset->custodian_user_id,
            ]);

            return $asset->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Workspace $workspace, FixedAsset $asset, User $actor, array $data): FixedAsset
    {
        return DB::transaction(function () use ($workspace, $asset, $actor, $data): FixedAsset {
            [$tenant, $lockedWorkspace] = $this->lockWorkspace($workspace, $actor);
            $lockedAsset = $this->lockAsset($lockedWorkspace, $tenant, $asset);
            $this->assertBranchAllowed($lockedWorkspace, $tenant, $actor, $this->intOrNull($lockedAsset->branch_id));

            $changes = [];
            foreach (['name', 'category', 'manufacturer', 'model', 'serial_number', 'source_reference', 'location', 'notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $value = $this->nullableText($data[$field]);
                    if ($lockedAsset->{$field} !== $value) {
                        $changes[$field] = $value;
                    }
                }
            }

            if ($changes === []) {
                return $lockedAsset;
            }

            $fromStatus = $lockedAsset->status;
            $lockedAsset->forceFill([
                ...$changes,
                'revision' => (int) $lockedAsset->revision + 1,
            ])->save();

            $this->recordEvent($lockedAsset, $actor, 'updated', $fromStatus, $lockedAsset->status, [
                'changed_fields' => array_keys($changes),
            ]);

            return $lockedAsset->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function transfer(Workspace $workspace, FixedAsset $asset, User $actor, array $data): FixedAsset
    {
        return DB::transaction(function () use ($workspace, $asset, $actor, $data): FixedAsset {
            [$tenant, $lockedWorkspace] = $this->lockWorkspace($workspace, $actor);
            $lockedAsset = $this->lockAsset($lockedWorkspace, $tenant, $asset);

            if ($lockedAsset->status === 'disposed') {
                throw ValidationException::withMessages([
                    'asset' => 'دارایی اسقاط‌شده قابل انتقال نیست.',
                ]);
            }

            $this->assertBranchAllowed($lockedWorkspace, $tenant, $actor, $this->intOrNull($lockedAsset->branch_id));
            $branchId = $this->nullableId($data['branch_id'] ?? null);
            $custodianId = $this->nullableId($data['custodian_user_id'] ?? null);
            $this->assertBranchAllowed($lockedWorkspace, $tenant, $actor, $branchId);
            $this->assertCustodianAllowed($lockedWorkspace, $tenant, $custodianId, $branchId, $actor);

            $changes = [
                'branch_id' => $branchId,
                'location' => $this->nullableText($data['location'] ?? null),
                'custodian_user_id' => $custodianId,
            ];
            $before = [
                'branch_id' => $this->intOrNull($lockedAsset->branch_id),
                'location' => $lockedAsset->location,
                'custodian_user_id' => $this->intOrNull($lockedAsset->custodian_user_id),
            ];

            if ($before === $changes) {
                return $lockedAsset;
            }

            $reason = trim((string) ($data['reason'] ?? ''));
            if ($reason === '') {
                throw ValidationException::withMessages([
                    'reason' => 'علت انتقال دارایی الزامی است.',
                ]);
            }

            $fromStatus = $lockedAsset->status;
            $lockedAsset->forceFill([
                ...$changes,
                'revision' => (int) $lockedAsset->revision + 1,
            ])->save();

            $this->recordEvent($lockedAsset, $actor, 'transferred', $fromStatus, $lockedAsset->status, [
                'before' => $before,
                'after' => $changes,
                'reason' => $reason,
            ]);

            return $lockedAsset->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    /**
     * Record a physical verification. A discrepancy is an exception signal only:
     * it never changes registered status, carrying value or ledger balances.
     *
     * @param  array<string, mixed>  $data
     */
    public function verify(Workspace $workspace, FixedAsset $asset, User $actor, array $data): FixedAsset
    {
        return DB::transaction(function () use ($workspace, $asset, $actor, $data): FixedAsset {
            [$tenant, $lockedWorkspace] = $this->lockWorkspace($workspace, $actor);
            $lockedAsset = $this->lockAsset($lockedWorkspace, $tenant, $asset);
            $this->assertBranchAllowed($lockedWorkspace, $tenant, $actor, $this->intOrNull($lockedAsset->branch_id));

            if ($lockedAsset->status === 'disposed') {
                throw ValidationException::withMessages([
                    'verification_status' => 'دارایی اسقاط‌شده در شمارش دارایی‌های فعال قابل تأیید نیست.',
                ]);
            }

            if ((int) ($data['revision'] ?? 0) !== (int) $lockedAsset->revision) {
                throw ValidationException::withMessages([
                    'revision' => 'اطلاعات دارایی هم‌زمان تغییر کرده است؛ صفحه را تازه‌سازی و دوباره بررسی کنید.',
                ]);
            }

            $result = (string) ($data['verification_status'] ?? '');
            if (! in_array($result, ['found', 'missing'], true)) {
                throw ValidationException::withMessages([
                    'verification_status' => 'نتیجه شمارش معتبر نیست.',
                ]);
            }

            $condition = $result === 'found' ? (string) ($data['observed_condition'] ?? '') : null;
            if ($result === 'found' && ! in_array($condition, ['good', 'fair', 'damaged', 'maintenance'], true)) {
                throw ValidationException::withMessages([
                    'observed_condition' => 'وضعیت مشاهده‌شده دارایی معتبر نیست.',
                ]);
            }

            $custodianId = $result === 'found'
                ? $this->nullableId($data['observed_custodian_user_id'] ?? null)
                : null;
            $this->assertCustodianAllowed(
                $lockedWorkspace,
                $tenant,
                $custodianId,
                $this->intOrNull($lockedAsset->branch_id),
                $actor,
            );

            $observedLocation = $result === 'found'
                ? $this->nullableText($data['observed_location'] ?? null)
                : null;
            $note = $this->nullableText($data['note'] ?? null);
            $verifiedAt = now();

            $lockedAsset->forceFill([
                'last_verified_at' => $verifiedAt,
                'last_verified_by' => $actor->getKey(),
                'last_verification_status' => $result,
                'last_verification_condition' => $condition,
                'last_verification_location' => $observedLocation,
                'last_verification_custodian_user_id' => $custodianId,
                'last_verification_note' => $note,
                'revision' => (int) $lockedAsset->revision + 1,
            ])->save();

            $this->recordEvent(
                $lockedAsset,
                $actor,
                'physical_verification',
                $lockedAsset->status,
                $lockedAsset->status,
                [
                    'verification_status' => $result,
                    'observed_condition' => $condition,
                    'observed_location' => $observedLocation,
                    'observed_custodian_user_id' => $custodianId,
                    'note' => $note,
                    'verified_at' => $verifiedAt->toIso8601String(),
                ],
            );

            return $lockedAsset->refresh();
        });
    }

    public function transition(Workspace $workspace, FixedAsset $asset, User $actor, array $data): FixedAsset
    {
        return DB::transaction(function () use ($workspace, $asset, $actor, $data): FixedAsset {
            [$tenant, $lockedWorkspace] = $this->lockWorkspace($workspace, $actor);
            $lockedAsset = $this->lockAsset($lockedWorkspace, $tenant, $asset);
            $this->assertBranchAllowed($lockedWorkspace, $tenant, $actor, $this->intOrNull($lockedAsset->branch_id));

            $toStatus = (string) ($data['to_status'] ?? '');
            $reason = trim((string) ($data['reason'] ?? ''));

            if (! in_array($toStatus, FixedAsset::STATUSES, true)) {
                throw ValidationException::withMessages([
                    'to_status' => 'وضعیت انتخاب‌شده معتبر نیست.',
                ]);
            }

            if ($reason === '') {
                throw ValidationException::withMessages([
                    'reason' => 'علت تغییر وضعیت الزامی است.',
                ]);
            }

            $fromStatus = $lockedAsset->status;
            if ($fromStatus === $toStatus) {
                return $lockedAsset;
            }

            if (! in_array($toStatus, self::TRANSITIONS[$fromStatus] ?? [], true)) {
                throw ValidationException::withMessages([
                    'to_status' => 'این تغییر وضعیت برای دارایی مجاز نیست.',
                ]);
            }

            $changes = [
                'status' => $toStatus,
                'revision' => (int) $lockedAsset->revision + 1,
            ];

            if ($toStatus === 'disposed') {
                $disposedAt = $this->validDate($data['disposed_at'] ?? null, 'disposed_at');
                if ($disposedAt < $lockedAsset->acquired_on->toDateString()) {
                    throw ValidationException::withMessages([
                        'disposed_at' => 'تاریخ اسقاط نمی‌تواند قبل از تاریخ خرید باشد.',
                    ]);
                }
                $changes['disposed_at'] = $disposedAt;
                $changes['disposed_reason'] = $reason;
            }

            $lockedAsset->forceFill($changes)->save();
            $this->recordEvent($lockedAsset, $actor, 'status_changed', $fromStatus, $toStatus, [
                'reason' => $reason,
                'disposed_at' => $changes['disposed_at'] ?? null,
            ]);

            return $lockedAsset->refresh();
        });
    }

    /** @return array{0: Tenant, 1: Workspace} */
    private function lockWorkspace(Workspace $workspace, User $actor): array
    {
        $tenant = $this->currentTenant->require();
        $lockedWorkspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

        return [$tenant, $lockedWorkspace];
    }

    private function lockAsset(Workspace $workspace, Tenant $tenant, FixedAsset $asset): FixedAsset
    {
        return FixedAsset::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($asset->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function assertBranchAllowed(Workspace $workspace, Tenant $tenant, User $actor, ?int $branchId): void
    {
        $branchScope = $this->authorization->branchScope($workspace, $tenant, $actor);
        $this->authorization->assertCanAccessBranch($workspace, $tenant, $actor, $branchId);

        if ($branchId === null) {
            return;
        }

        if ($branchScope !== null) {
            $viewerMembership = DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branchId)
                ->where('user_id', $actor->getKey())
                ->where('role', 'viewer')
                ->where('status', 'active')
                ->exists();

            if ($viewerMembership) {
                throw new AuthorizationException('نقش مشاهده‌گر شعبه فقط مجاز به خواندن اطلاعات دارایی است.');
            }
        }

        $exists = Branch::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('status', 'active')
            ->whereKey($branchId)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'branch_id' => 'شعبه انتخاب‌شده فعال یا متعلق به این فضای کاری نیست.',
            ]);
        }
    }

    private function assertCustodianAllowed(
        Workspace $workspace,
        Tenant $tenant,
        ?int $userId,
        ?int $branchId,
        User $actor,
    ): void {
        if ($userId === null) {
            return;
        }

        $exists = DB::table('tenant_user as tenant_members')
            ->join('workspace_user as workspace_members', function ($join): void {
                $join->on('workspace_members.tenant_id', '=', 'tenant_members.tenant_id')
                    ->on('workspace_members.user_id', '=', 'tenant_members.user_id');
            })
            ->join('users', 'users.id', '=', 'tenant_members.user_id')
            ->where('tenant_members.tenant_id', $tenant->getKey())
            ->where('tenant_members.user_id', $userId)
            ->where('tenant_members.status', 'active')
            ->where('workspace_members.workspace_id', $workspace->getKey())
            ->where('workspace_members.status', 'active')
            ->whereNull('users.disabled_at')
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'custodian_user_id' => 'مسئول انتخاب‌شده عضو فعال همین فضای کاری نیست.',
            ]);
        }

        $branchScope = $this->authorization->branchScope($workspace, $tenant, $actor);

        if ($branchScope !== null) {
            $assignedToBranch = $branchId !== null
                && in_array($branchId, $branchScope, true)
                && DB::table('branch_memberships')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('branch_id', $branchId)
                    ->where('user_id', $userId)
                    ->where('status', 'active')
                    ->exists();

            if (! $assignedToBranch) {
                throw ValidationException::withMessages([
                    'custodian_user_id' => 'مسئول باید عضو فعال شعبهٔ مقصد باشد.',
                ]);
            }
        }
    }

    private function recordEvent(
        FixedAsset $asset,
        User $actor,
        string $eventType,
        ?string $fromStatus,
        ?string $toStatus,
        array $payload,
    ): void {
        $revision = (int) $asset->revision;
        $idempotencyKey = hash('sha256', implode('|', [
            $asset->tenant_id,
            $asset->workspace_id,
            $asset->getKey(),
            $revision,
            $eventType,
        ]));

        FixedAssetEvent::query()->create([
            'tenant_id' => $asset->tenant_id,
            'workspace_id' => $asset->workspace_id,
            'fixed_asset_id' => $asset->getKey(),
            'revision' => $revision,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'payload' => $payload,
            'idempotency_key' => $idempotencyKey,
            'actor_id' => $actor->getKey(),
            'created_at' => now(),
        ]);
    }

    private function nullableId(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    private function intOrNull(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    private function nullableText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function validDate(mixed $value, string $field): string
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            throw ValidationException::withMessages([$field => 'تاریخ معتبر نیست.']);
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (! $date || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([$field => 'تاریخ معتبر نیست.']);
        }

        return $value;
    }

    private function validAmount(mixed $value): string
    {
        if (! is_string($value) && ! is_int($value)) {
            throw ValidationException::withMessages([
                'acquisition_cost' => 'بهای خرید باید مقدار ده‌دهی دقیق باشد.',
            ]);
        }

        $amount = trim((string) $value);
        if (preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/D', $amount) !== 1) {
            throw ValidationException::withMessages([
                'acquisition_cost' => 'بهای خرید نمی‌تواند منفی یا بیش از چهار رقم اعشار باشد.',
            ]);
        }

        return DecimalAmount::format($amount);
    }
}

<?php

namespace App\Services\FixedAssets;

use App\Models\Branch;
use App\Models\FixedAsset;
use App\Models\FixedAssetEvent;
use App\Models\FixedAssetStocktake;
use App\Models\FixedAssetStocktakeEvent;
use App\Models\FixedAssetStocktakeItem;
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

    /**
     * Create a branch-scoped stocktake with a point-in-time asset snapshot.
     *
     * @param  array<string, mixed>  $data
     */
    public function createStocktake(Workspace $workspace, User $actor, array $data): FixedAssetStocktake
    {
        return DB::transaction(function () use ($workspace, $actor, $data): FixedAssetStocktake {
            [$tenant, $lockedWorkspace] = $this->lockWorkspace($workspace, $actor);
            $branchId = $this->nullableId($data['branch_id'] ?? null);

            if ($branchId === null) {
                throw ValidationException::withMessages([
                    'branch_id' => 'انتخاب شعبه برای شروع شمارش الزامی است.',
                ]);
            }

            $this->assertBranchAllowed($lockedWorkspace, $tenant, $actor, $branchId);
            $branch = Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('status', 'active')
                ->whereKey($branchId)
                ->firstOrFail();

            $assets = FixedAsset::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('branch_id', $branch->getKey())
                ->where('status', '!=', 'disposed')
                ->orderBy('id')
                ->limit(5001)
                ->lockForUpdate()
                ->get(['id', 'asset_code', 'name', 'status']);

            if ($assets->isEmpty()) {
                throw ValidationException::withMessages([
                    'branch_id' => 'در این شعبه دارایی فعالی برای شمارش وجود ندارد.',
                ]);
            }

            if ($assets->count() > 5000) {
                throw ValidationException::withMessages([
                    'branch_id' => 'تعداد دارایی‌های شعبه بیش از سقف ۵۰۰۰ قلم برای یک جلسه شمارش است.',
                ]);
            }

            $title = trim((string) ($data['title'] ?? ''));
            if ($title === '') {
                throw ValidationException::withMessages(['title' => 'عنوان جلسه شمارش الزامی است.']);
            }

            $startedAt = now();
            $stocktake = FixedAssetStocktake::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branch->getKey(),
                'created_by' => $actor->getKey(),
                'title' => $title,
                'status' => 'in_progress',
                'asset_count' => $assets->count(),
                'counted_count' => 0,
                'found_count' => 0,
                'missing_count' => 0,
                'revision' => 1,
                'started_at' => $startedAt,
                'notes' => $this->nullableText($data['notes'] ?? null),
            ]);

            $rows = $assets->map(static fn (FixedAsset $asset): array => [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'stocktake_id' => $stocktake->getKey(),
                'fixed_asset_id' => $asset->getKey(),
                'asset_code_snapshot' => $asset->asset_code,
                'asset_name_snapshot' => $asset->name,
                'recorded_status_snapshot' => $asset->status,
                'result' => 'pending',
                'revision' => 1,
                'created_at' => $startedAt,
                'updated_at' => $startedAt,
            ])->all();

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('fixed_asset_stocktake_items')->insert($chunk);
            }

            $this->recordStocktakeEvent($stocktake, $actor, 'created', [
                'branch_id' => (int) $branch->getKey(),
                'asset_count' => $assets->count(),
                'title' => $title,
            ]);

            return $stocktake->refresh();
        });
    }

    /**
     * Count or recount one item in an active stocktake. Same-key retries are
     * idempotent; stale revisions and records moved out of the stocktake branch
     * are rejected. The underlying asset's status and accounting value are untouched.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordStocktakeItem(
        Workspace $workspace,
        FixedAssetStocktake $stocktake,
        FixedAssetStocktakeItem $item,
        User $actor,
        array $data,
    ): FixedAssetStocktakeItem {
        return DB::transaction(function () use ($workspace, $stocktake, $item, $actor, $data): FixedAssetStocktakeItem {
            [$tenant, $lockedWorkspace] = $this->lockWorkspace($workspace, $actor);
            $lockedSession = FixedAssetStocktake::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($stocktake->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSession->status !== 'in_progress') {
                throw ValidationException::withMessages([
                    'stocktake' => 'فقط جلسه شمارش در حال انجام قابل ویرایش است.',
                ]);
            }

            $this->assertBranchAllowed($lockedWorkspace, $tenant, $actor, (int) $lockedSession->branch_id);
            $lockedItem = FixedAssetStocktakeItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('stocktake_id', $lockedSession->getKey())
                ->whereKey($item->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $result = (string) ($data['result'] ?? '');
            if (! in_array($result, ['found', 'missing'], true)) {
                throw ValidationException::withMessages(['result' => 'نتیجه شمارش معتبر نیست.']);
            }

            $condition = $result === 'found' ? (string) ($data['observed_condition'] ?? '') : null;
            if ($result === 'found' && ! in_array($condition, ['good', 'fair', 'damaged', 'maintenance'], true)) {
                throw ValidationException::withMessages(['observed_condition' => 'وضعیت مشاهده‌شده معتبر نیست.']);
            }

            $custodianId = $result === 'found'
                ? $this->nullableId($data['observed_custodian_user_id'] ?? null)
                : null;
            $location = $result === 'found' ? $this->nullableText($data['observed_location'] ?? null) : null;
            $note = $this->nullableText($data['notes'] ?? null);
            $requestPayload = [
                'item_id' => (int) $lockedItem->getKey(),
                'result' => $result,
                'observed_condition' => $condition,
                'observed_custodian_user_id' => $custodianId,
                'observed_location' => $location,
                'notes' => $note,
            ];
            $requestHash = hash('sha256', json_encode(
                $requestPayload,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ));
            $clientKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $clientKey) !== 1) {
                throw ValidationException::withMessages(['idempotency_key' => 'کلید تکرار درخواست معتبر نیست.']);
            }
            $eventKey = hash('sha256', implode('|', [
                $tenant->getKey(),
                $lockedWorkspace->getKey(),
                $lockedSession->getKey(),
                $lockedItem->getKey(),
                $clientKey,
            ]));

            $existingEvent = FixedAssetStocktakeEvent::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $eventKey)
                ->first();

            if ($existingEvent) {
                $existingPayload = $existingEvent->payload ?? [];
                if ((int) ($existingPayload['item_id'] ?? 0) !== (int) $lockedItem->getKey()
                    || ! hash_equals((string) ($existingPayload['request_hash'] ?? ''), $requestHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای محتوای متفاوتی استفاده شده است.',
                    ]);
                }

                return $lockedItem->refresh();
            }

            if ((int) ($data['revision'] ?? 0) !== (int) $lockedItem->revision) {
                throw ValidationException::withMessages([
                    'revision' => 'این قلم هم‌زمان شمارش شده است؛ فهرست را تازه‌سازی کنید.',
                ]);
            }

            $asset = FixedAsset::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($lockedItem->fixed_asset_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $asset->branch_id !== (int) $lockedSession->branch_id || $asset->status === 'disposed') {
                throw ValidationException::withMessages([
                    'item' => 'دارایی پس از شروع شمارش جابه‌جا یا اسقاط شده است؛ جلسه را برای بررسی مدیر موجودی متوقف کنید.',
                ]);
            }

            $this->assertCustodianAllowed(
                $lockedWorkspace,
                $tenant,
                $custodianId,
                (int) $lockedSession->branch_id,
                $actor,
            );

            $requiresReview = $result === 'missing' || in_array($condition, ['damaged', 'maintenance'], true);
            $countedAt = now();
            $lockedItem->forceFill([
                'result' => $result,
                'resolution_status' => $requiresReview ? 'open' : 'not_required',
                'resolution_action' => null,
                'resolution_reference' => null,
                'resolution_note' => null,
                'resolution_revision' => (int) $lockedItem->resolution_revision + 1,
                'resolved_by' => null,
                'resolved_at' => null,
                'observed_condition' => $condition,
                'observed_location' => $location,
                'observed_custodian_user_id' => $custodianId,
                'notes' => $note,
                'revision' => (int) $lockedItem->revision + 1,
                'counted_by' => $actor->getKey(),
                'counted_at' => $countedAt,
            ])->save();

            $asset->forceFill([
                'last_verified_at' => $countedAt,
                'last_verified_by' => $actor->getKey(),
                'last_verification_status' => $result,
                'last_verification_condition' => $condition,
                'last_verification_location' => $location,
                'last_verification_custodian_user_id' => $custodianId,
                'last_verification_note' => $note,
                'revision' => (int) $asset->revision + 1,
            ])->save();
            $this->recordEvent($asset, $actor, 'physical_verification', $asset->status, $asset->status, [
                ...$requestPayload,
                'stocktake_id' => (int) $lockedSession->getKey(),
                'verified_at' => $countedAt->toIso8601String(),
            ]);

            $countedCount = FixedAssetStocktakeItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('stocktake_id', $lockedSession->getKey())
                ->where('result', '!=', 'pending')
                ->count();
            $foundCount = FixedAssetStocktakeItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('stocktake_id', $lockedSession->getKey())
                ->where('result', 'found')
                ->count();
            $missingCount = FixedAssetStocktakeItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('stocktake_id', $lockedSession->getKey())
                ->where('result', 'missing')
                ->count();

            $lockedSession->forceFill([
                'counted_count' => $countedCount,
                'found_count' => $foundCount,
                'missing_count' => $missingCount,
                'revision' => (int) $lockedSession->revision + 1,
            ])->save();

            $this->recordStocktakeEvent($lockedSession, $actor, 'item_counted', [
                'item_id' => (int) $lockedItem->getKey(),
                'asset_id' => (int) $asset->getKey(),
                'result' => $result,
                'request_hash' => $requestHash,
                'counted_count' => $countedCount,
                'found_count' => $foundCount,
                'missing_count' => $missingCount,
            ], $eventKey);

            return $lockedItem->refresh();
        });
    }

    /**
     * Resolve a counted discrepancy as an auditable management decision only.
     * This never changes the underlying fixed-asset status or accounting balances.
     *
     * @param  array<string,mixed>  $data
     */
    /**
     * Resolve a counted discrepancy as an auditable management decision only.
     * This never changes the underlying fixed-asset status or accounting balances.
     *
     * @param  array<string,mixed>  $data
     */
    public function resolveStocktakeItem(
        Workspace $workspace,
        FixedAssetStocktake $stocktake,
        FixedAssetStocktakeItem $item,
        User $actor,
        array $data,
    ): FixedAssetStocktakeItem {
        return DB::transaction(function () use ($workspace, $stocktake, $item, $actor, $data): FixedAssetStocktakeItem {
            [$tenant, $lockedWorkspace] = $this->lockWorkspace($workspace, $actor);
            $lockedSession = FixedAssetStocktake::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($stocktake->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSession->status !== 'in_progress') {
                throw ValidationException::withMessages([
                    'stocktake' => 'فقط جلسه شمارش در حال انجام قابل تعیین تکلیف است.',
                ]);
            }

            $this->assertBranchAllowed($lockedWorkspace, $tenant, $actor, (int) $lockedSession->branch_id);
            $lockedItem = FixedAssetStocktakeItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('stocktake_id', $lockedSession->getKey())
                ->whereKey($item->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedItem->result === 'pending') {
                throw ValidationException::withMessages([
                    'item' => 'ابتدا باید نتیجه شمارش این قلم ثبت شود.',
                ]);
            }

            $action = (string) ($data['resolution_action'] ?? '');
            $allowedActions = [
                'asset_located',
                'transfer_reference_recorded',
                'maintenance_reference_recorded',
                'disposal_documentation_recorded',
                'no_change_required',
            ];
            if (! in_array($action, $allowedActions, true)) {
                throw ValidationException::withMessages([
                    'resolution_action' => 'اقدام تعیین تکلیف معتبر نیست.',
                ]);
            }

            $reference = $this->nullableText($data['resolution_reference'] ?? null);
            $note = trim((string) ($data['resolution_note'] ?? ''));
            if ($note === '') {
                throw ValidationException::withMessages([
                    'resolution_note' => 'شرح بررسی و تصمیم الزامی است.',
                ]);
            }
            if (in_array($action, [
                'transfer_reference_recorded',
                'maintenance_reference_recorded',
                'disposal_documentation_recorded',
            ], true) && $reference === null) {
                throw ValidationException::withMessages([
                    'resolution_reference' => 'برای اقدام انتخاب‌شده، مرجع مستند الزامی است.',
                ]);
            }

            $clientKey = trim((string) ($data['idempotency_key'] ?? ''));
            if (preg_match('/^[A-Za-z0-9._:-]{16,100}$/D', $clientKey) !== 1) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'کلید تکرار درخواست معتبر نیست.',
                ]);
            }
            $payload = [
                'item_id' => (int) $lockedItem->getKey(),
                'resolution_action' => $action,
                'resolution_reference' => $reference,
                'resolution_note' => $note,
            ];
            $requestHash = hash('sha256', json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ));
            $eventKey = hash('sha256', implode('|', [
                $tenant->getKey(),
                $lockedWorkspace->getKey(),
                $lockedSession->getKey(),
                $lockedItem->getKey(),
                'resolution',
                $clientKey,
            ]));

            // Check idempotency before checking the post-update state/revision.
            // A retry after a successful response must return the original result.
            $existingEvent = FixedAssetStocktakeEvent::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('idempotency_key', $eventKey)
                ->first();

            if ($existingEvent) {
                $existingPayload = $existingEvent->payload ?? [];
                if (! hash_equals((string) ($existingPayload['request_hash'] ?? ''), $requestHash)) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید قبلاً برای محتوای متفاوتی استفاده شده است.',
                    ]);
                }

                return $lockedItem->refresh();
            }

            if ($lockedItem->resolution_status !== 'open') {
                throw ValidationException::withMessages([
                    'resolution' => 'این مغایرت در وضعیت قابل تعیین تکلیف نیست.',
                ]);
            }
            if ((int) ($data['revision'] ?? 0) !== (int) $lockedItem->resolution_revision) {
                throw ValidationException::withMessages([
                    'revision' => 'اطلاعات تعیین تکلیف هم‌زمان تغییر کرده است؛ فهرست را تازه‌سازی کنید.',
                ]);
            }

            $resolvedAt = now();
            $lockedItem->forceFill([
                'resolution_status' => 'resolved',
                'resolution_action' => $action,
                'resolution_reference' => $reference,
                'resolution_note' => $note,
                'resolution_revision' => (int) $lockedItem->resolution_revision + 1,
                'resolved_by' => $actor->getKey(),
                'resolved_at' => $resolvedAt,
            ])->save();

            $lockedSession->forceFill([
                'revision' => (int) $lockedSession->revision + 1,
            ])->save();

            $this->recordStocktakeEvent($lockedSession, $actor, 'item_discrepancy_resolved', [
                ...$payload,
                'request_hash' => $requestHash,
                'resolved_at' => $resolvedAt->toIso8601String(),
            ], $eventKey);

            return $lockedItem->refresh();
        });
    }

    public function completeStocktake(
        Workspace $workspace,
        FixedAssetStocktake $stocktake,
        User $actor,
    ): FixedAssetStocktake {
        return DB::transaction(function () use ($workspace, $stocktake, $actor): FixedAssetStocktake {
            [$tenant, $lockedWorkspace] = $this->lockWorkspace($workspace, $actor);
            $lockedSession = FixedAssetStocktake::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($stocktake->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertBranchAllowed($lockedWorkspace, $tenant, $actor, (int) $lockedSession->branch_id);
            if ($lockedSession->status !== 'in_progress') {
                throw ValidationException::withMessages(['stocktake' => 'این جلسه شمارش قابل بستن نیست.']);
            }

            $pendingCount = FixedAssetStocktakeItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('stocktake_id', $lockedSession->getKey())
                ->where('result', 'pending')
                ->count();

            if ($pendingCount > 0) {
                throw ValidationException::withMessages([
                    'stocktake' => sprintf('هنوز %d قلم شمارش نشده است.', $pendingCount),
                ]);
            }

            $openReviewCount = FixedAssetStocktakeItem::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('stocktake_id', $lockedSession->getKey())
                ->where('resolution_status', 'open')
                ->count();

            if ($openReviewCount > 0) {
                throw ValidationException::withMessages([
                    'stocktake' => sprintf('هنوز %d مغایرت تعیین تکلیف نشده است.', $openReviewCount),
                ]);
            }

            $lockedSession->forceFill([
                'status' => 'completed',
                'completed_at' => now(),
                'revision' => (int) $lockedSession->revision + 1,
            ])->save();

            $this->recordStocktakeEvent($lockedSession, $actor, 'completed', [
                'asset_count' => (int) $lockedSession->asset_count,
                'found_count' => (int) $lockedSession->found_count,
                'missing_count' => (int) $lockedSession->missing_count,
            ]);

            return $lockedSession->refresh();
        });
    }

    public function cancelStocktake(
        Workspace $workspace,
        FixedAssetStocktake $stocktake,
        User $actor,
        string $reason,
    ): FixedAssetStocktake {
        return DB::transaction(function () use ($workspace, $stocktake, $actor, $reason): FixedAssetStocktake {
            [$tenant, $lockedWorkspace] = $this->lockWorkspace($workspace, $actor);
            $lockedSession = FixedAssetStocktake::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($stocktake->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertBranchAllowed($lockedWorkspace, $tenant, $actor, (int) $lockedSession->branch_id);
            if ($lockedSession->status !== 'in_progress') {
                throw ValidationException::withMessages(['stocktake' => 'فقط جلسه در حال انجام قابل لغو است.']);
            }

            $reason = trim($reason);
            if ($reason === '') {
                throw ValidationException::withMessages(['reason' => 'دلیل لغو جلسه الزامی است.']);
            }

            $lockedSession->forceFill([
                'status' => 'cancelled',
                'completed_at' => now(),
                'revision' => (int) $lockedSession->revision + 1,
            ])->save();

            $this->recordStocktakeEvent($lockedSession, $actor, 'cancelled', ['reason' => $reason]);

            return $lockedSession->refresh();
        });
    }

    private function recordStocktakeEvent(
        FixedAssetStocktake $stocktake,
        User $actor,
        string $eventType,
        array $payload,
        ?string $idempotencyKey = null,
    ): void {
        FixedAssetStocktakeEvent::query()->create([
            'tenant_id' => $stocktake->tenant_id,
            'workspace_id' => $stocktake->workspace_id,
            'stocktake_id' => $stocktake->getKey(),
            'revision' => (int) $stocktake->revision,
            'event_type' => $eventType,
            'payload' => $payload,
            'idempotency_key' => $idempotencyKey ?? hash('sha256', implode('|', [
                $stocktake->tenant_id,
                $stocktake->workspace_id,
                $stocktake->getKey(),
                $stocktake->revision,
                $eventType,
            ])),
            'actor_id' => $actor->getKey(),
            'created_at' => now(),
        ]);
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

<?php

namespace App\Services\DataExchange;

use App\Jobs\PrepareDataImportJob;
use App\Jobs\ProcessDataImportJob;
use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Operations\SharedOperationsService;
use App\Services\Storage\TenantStorageQuotaService;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceWideAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class DataImportService
{
    private const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

    public const RECOVERY_ERROR = 'پردازش قبلی متوقف شد؛ سیستم اجرای مجدد آن را در صف قرار داد.';

    public static function assertUploadSize(UploadedFile $file): void
    {
        $fileSize = $file->getSize();

        if (! is_int($fileSize) || $fileSize < 1 || $fileSize > self::MAX_UPLOAD_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'فایل ورودی باید بزرگ‌تر از صفر و حداکثر ۱۰ مگابایت باشد.',
            ]);
        }
    }

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly ImportAdapterRegistry $adapters,
        private readonly SpreadsheetReader $reader,
        private readonly SpreadsheetWriter $writer,
        private readonly SharedOperationsService $operations,
        private readonly WorkspaceWideAccess $workspaceWideAccess,
        private readonly TenantStorageQuotaService $storageQuota,
    ) {}

    private function context(int $workspaceId, User $actor, bool $write = true): array
    {
        $tenant = $this->currentTenant->require();
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId)
            ->firstOrFail();

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $tenantMember = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists()
            && DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->exists();

        $membership = $tenantMember
            ? DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first()
            : null;

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در این فضای کاری لازم است.');
        }

        $role = (string) $membership->role;
        $this->permissions->assert(
            $role,
            $write ? 'operations.manage' : 'operations.view',
            (int) $workspace->getKey(),
        );
        $this->workspaceWideAccess->assert(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $actor->getKey(),
            $role,
        );

        return [$tenant, $workspace];
    }

    private function canUseAdapter(ImportAdapter $adapter, string $role, int $workspaceId): bool
    {
        return ! ($adapter instanceof PermissionAwareImportAdapter)
            || $this->permissions->allows($role, $adapter->requiredPermission(), $workspaceId);
    }

    private function assertAdapterPermission(
        ImportAdapter $adapter,
        Tenant $tenant,
        Workspace $workspace,
        User $actor,
    ): void {
        if (! ($adapter instanceof PermissionAwareImportAdapter)) {
            return;
        }

        $membershipQuery = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');

        if (DB::transactionLevel() > 0) {
            $membershipQuery->lockForUpdate();
        }

        $membership = $membershipQuery->first(['role']);

        if (! $membership || ! $this->canUseAdapter(
            $adapter,
            (string) $membership->role,
            (int) $workspace->getKey(),
        )) {
            throw new AuthorizationException('برای ورود این منبع، مجوز مدیریت مالی Workspace لازم است.');
        }
    }

    private function roleFor(Tenant $tenant, Workspace $workspace, User $actor, bool $lock = false): ?string
    {
        $query = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');

        if ($lock && DB::transactionLevel() > 0) {
            $query->lockForUpdate();
        }

        $role = $query->value('role');

        return is_string($role) && $role !== '' ? $role : null;
    }

    private function filteredResourceCatalog(Tenant $tenant, Workspace $workspace, User $actor): array
    {
        $role = $this->roleFor($tenant, $workspace, $actor);
        if ($role === null) {
            return [];
        }

        return array_filter(
            $this->adapters->catalog(),
            fn (array $resource, string $key): bool => $this->canUseAdapter(
                $this->adapters->get($key),
                $role,
                (int) $workspace->getKey(),
            ),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** @return list<string> */
    private function unavailableAdapterKeys(Tenant $tenant, Workspace $workspace, User $actor): array
    {
        $role = $this->roleFor($tenant, $workspace, $actor);
        if ($role === null) {
            return array_keys($this->adapters->catalog());
        }

        $unavailable = [];
        foreach ($this->adapters->catalog() as $key => $resource) {
            if (! $this->canUseAdapter(
                $this->adapters->get($key),
                $role,
                (int) $workspace->getKey(),
            )) {
                $unavailable[] = $key;
            }
        }

        return $unavailable;
    }

    private function audit(int $tenantId, int $workspaceId, ?int $actorId, string $event, int $subjectId, array $metadata = []): void
    {
        AuditEvent::query()->create([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actorId,
            'event_key' => $event,
            'subject_type' => 'data_import',
            'subject_id' => $subjectId,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }

    public function resourceCatalog(): array
    {
        return $this->adapters->catalog();
    }

    /**
     * @return array{selected:int, eligible:int, unsafe:int}
     */
    public function previewExpired(int $retentionDays = 90, int $batchSize = 100): array
    {
        $retentionDays = min(3650, max(30, $retentionDays));
        $batchSize = min(500, max(1, $batchSize));
        $cutoff = now()->subDays($retentionDays);

        $candidates = DB::table('data_imports')
            ->whereNotNull('file_path')
            ->where(function ($query) use ($cutoff): void {
                $query->where('status', 'pruning')
                    ->orWhere(function ($eligible) use ($cutoff): void {
                        $eligible->whereIn('status', ['uploaded', 'validated', 'failed', 'completed', 'completed_errors'])
                            ->where(function ($age) use ($cutoff): void {
                                $age->where(function ($completed) use ($cutoff): void {
                                    $completed->whereNotNull('completed_at')
                                        ->where('completed_at', '<=', $cutoff);
                                })->orWhere(function ($updated) use ($cutoff): void {
                                    $updated->whereNull('completed_at')
                                        ->where('updated_at', '<=', $cutoff);
                                });
                            });
                    });
            })
            ->orderBy('id')
            ->limit($batchSize)
            ->get(['id', 'tenant_id', 'workspace_id', 'disk', 'file_path']);

        $eligible = 0;
        $unsafe = 0;

        foreach ($candidates as $candidate) {
            $expectedFilePattern = '#^data-exchange/'.(int) $candidate->tenant_id.'/'.(int) $candidate->workspace_id.'/imports/[a-f0-9]{32}\\.(?:csv|xlsx)$#D';
            if ((string) $candidate->disk !== 'local' || preg_match($expectedFilePattern, (string) $candidate->file_path) !== 1) {
                $unsafe++;

                continue;
            }

            $eligible++;
        }

        return [
            'selected' => $candidates->count(),
            'eligible' => $eligible,
            'unsafe' => $unsafe,
        ];
    }

    public function pruneExpired(int $retentionDays = 90, int $batchSize = 100): int
    {
        $retentionDays = min(3650, max(30, $retentionDays));
        $batchSize = min(500, max(1, $batchSize));
        $cutoff = now()->subDays($retentionDays);

        $candidates = DB::table('data_imports')
            ->whereNotNull('file_path')
            ->where(function ($query) use ($cutoff): void {
                $query->where('status', 'pruning')
                    ->orWhere(function ($eligible) use ($cutoff): void {
                        $eligible->whereIn('status', ['uploaded', 'validated', 'failed', 'completed', 'completed_errors'])
                            ->where(function ($age) use ($cutoff): void {
                                $age->where(function ($completed) use ($cutoff): void {
                                    $completed->whereNotNull('completed_at')
                                        ->where('completed_at', '<=', $cutoff);
                                })->orWhere(function ($updated) use ($cutoff): void {
                                    $updated->whereNull('completed_at')
                                        ->where('updated_at', '<=', $cutoff);
                                });
                            });
                    });
            })
            ->orderBy('id')
            ->limit($batchSize)
            ->get(['id', 'tenant_id', 'workspace_id', 'disk', 'file_path']);

        $pruned = 0;

        foreach ($candidates as $candidate) {
            $claimed = DB::transaction(function () use ($candidate, $cutoff): ?object {
                $import = DB::table('data_imports')
                    ->where('tenant_id', $candidate->tenant_id)
                    ->where('workspace_id', $candidate->workspace_id)
                    ->where('id', $candidate->id)
                    ->lockForUpdate()
                    ->first();

                if (! $import || $import->file_path === null) {
                    return null;
                }

                if ($import->status !== 'pruning') {
                    if (! in_array($import->status, ['uploaded', 'validated', 'failed', 'completed', 'completed_errors'], true)) {
                        return null;
                    }

                    $age = $import->completed_at !== null
                        ? Carbon::parse($import->completed_at)
                        : Carbon::parse($import->updated_at);

                    if ($age->greaterThan($cutoff)) {
                        return null;
                    }

                    $updated = DB::table('data_imports')
                        ->where('tenant_id', $import->tenant_id)
                        ->where('workspace_id', $import->workspace_id)
                        ->where('id', $import->id)
                        ->where('status', $import->status)
                        ->whereNotNull('file_path')
                        ->update([
                            'status' => 'pruning',
                            'processing_at' => null,
                            'processing_token' => null,
                            'updated_at' => now(),
                        ]);

                    if ($updated !== 1) {
                        return null;
                    }
                }

                return DB::table('data_imports')
                    ->where('tenant_id', $candidate->tenant_id)
                    ->where('workspace_id', $candidate->workspace_id)
                    ->where('id', $candidate->id)
                    ->where('status', 'pruning')
                    ->first();
            });

            if (! $claimed) {
                continue;
            }

            $relative = (string) $claimed->file_path;
            $expectedPrefix = 'data-exchange/'.$claimed->tenant_id.'/'.$claimed->workspace_id.'/imports/';

            $expectedFilePattern = '#^data-exchange/'.(int) $claimed->tenant_id.'/'.(int) $claimed->workspace_id.'/imports/[a-f0-9]{32}\\.(?:csv|xlsx)$#D';
            if ((string) $claimed->disk !== 'local'
                || preg_match($expectedFilePattern, $relative) !== 1) {
                DB::table('data_imports')
                    ->where('tenant_id', $claimed->tenant_id)
                    ->where('workspace_id', $claimed->workspace_id)
                    ->where('id', $claimed->id)
                    ->where('status', 'pruning')
                    ->update([
                        'status' => 'failed',
                        'error_message' => 'پاک‌سازی خودکار فایل به‌دلیل ناسازگاری مسیر ذخیره متوقف شد؛ بررسی دستی لازم است.',
                        'updated_at' => now(),
                    ]);

                $this->audit(
                    (int) $claimed->tenant_id,
                    (int) $claimed->workspace_id,
                    null,
                    'data.import.cleanup_skipped',
                    (int) $claimed->id,
                    ['reason' => 'stored_path_outside_workspace_import_directory'],
                );

                continue;
            }

            try {
                $disk = Storage::disk('local');
                if ($disk->exists($relative) && ! $disk->delete($relative)) {
                    throw new \RuntimeException('Unable to delete the expired import source file.');
                }

                $errorReportPath = $expectedPrefix.(int) $claimed->id.'-errors.csv';
                if ($disk->exists($errorReportPath) && ! $disk->delete($errorReportPath)) {
                    throw new \RuntimeException('Unable to delete the expired import error report.');
                }

                do {
                    $rowIds = DB::table('data_import_rows')
                        ->where('tenant_id', $claimed->tenant_id)
                        ->where('workspace_id', $claimed->workspace_id)
                        ->where('import_id', $claimed->id)
                        ->orderBy('id')
                        ->limit(1000)
                        ->pluck('id');

                    if ($rowIds->isEmpty()) {
                        break;
                    }

                    DB::table('data_import_rows')
                        ->where('tenant_id', $claimed->tenant_id)
                        ->where('workspace_id', $claimed->workspace_id)
                        ->where('import_id', $claimed->id)
                        ->whereIn('id', $rowIds)
                        ->delete();
                } while ($rowIds->count() === 1000);

                $updated = DB::table('data_imports')
                    ->where('tenant_id', $claimed->tenant_id)
                    ->where('workspace_id', $claimed->workspace_id)
                    ->where('id', $claimed->id)
                    ->where('status', 'pruning')
                    ->where('file_path', $relative)
                    ->update([
                        'status' => 'expired',
                        'file_path' => null,
                        'column_mapping' => null,
                        'options' => null,
                        'processing_at' => null,
                        'processing_token' => null,
                        'updated_at' => now(),
                    ]);

                if ($updated !== 1) {
                    continue;
                }

                $this->storageQuota->releaseStoredFile(
                    (int) $claimed->tenant_id,
                    'data_import',
                    (int) $claimed->id,
                );

                $this->audit(
                    (int) $claimed->tenant_id,
                    (int) $claimed->workspace_id,
                    null,
                    'data.import.expired',
                    (int) $claimed->id,
                    ['retention_days' => $retentionDays, 'resource_key' => $claimed->resource_key],
                );

                $pruned++;
            } catch (Throwable $exception) {
                report($exception);
                // Keep the row in "pruning" with its original path so the next
                // scheduled run can safely resume file and row cleanup.
            }
        }

        return $pruned;
    }

    public function dashboard(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $scope = fn ($query) => $query->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey());

        $importsQuery = $scope(DB::table('data_imports'));
        $unavailableImportKeys = $this->unavailableAdapterKeys($tenant, $workspace, $actor);
        if ($unavailableImportKeys !== []) {
            $importsQuery->whereNotIn('resource_key', $unavailableImportKeys);
        }

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'resources' => $this->filteredResourceCatalog($tenant, $workspace, $actor),
            'imports' => $importsQuery
                ->orderByDesc('id')
                ->paginate(15, [
                    'id', 'resource_key', 'format', 'original_name', 'status', 'rows_total',
                    'rows_valid', 'rows_imported', 'rows_rejected', 'rows_skipped',
                    'created_at', 'completed_at', 'error_message',
                ])
                ->withQueryString(),
            'exports' => $scope(DB::table('data_exports'))->orderByDesc('id')->paginate(15)->withQueryString(),
        ];
    }

    public function upload(int $workspaceId, User $actor, UploadedFile $file, string $resourceKey, string $idempotencyKey): int
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
        $adapter = $this->adapters->get($resourceKey);
        $this->assertAdapterPermission($adapter, $tenant, $workspace, $actor);
        $extension = strtolower((string) $file->getClientOriginalExtension());

        $format = match ($extension) {
            'csv', 'txt' => 'csv',
            'xlsx' => 'xlsx',
            default => throw ValidationException::withMessages(['file' => 'فقط فایل CSV و XLSX پشتیبانی می‌شود.']),
        };

        if (! preg_match('/^[A-Za-z0-9._:-]{16,120}$/', $idempotencyKey)) {
            throw ValidationException::withMessages(['idempotency_key' => 'کلید تکرارنشدن عملیات معتبر نیست.']);
        }

        self::assertUploadSize($file);

        $temporaryPath = $file->getRealPath();
        if (! is_string($temporaryPath) || ! is_file($temporaryPath)) {
            throw ValidationException::withMessages(['file' => 'فایل بارگذاری‌شده قابل خواندن نیست.']);
        }

        $hash = hash_file('sha256', $temporaryPath);
        if (! is_string($hash)) {
            throw ValidationException::withMessages(['file' => 'امکان محاسبه اثرانگشت فایل وجود ندارد.']);
        }

        $existing = DB::table('data_imports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing) {
            if (! hash_equals((string) $existing->file_sha256, $hash) || $existing->resource_key !== $resourceKey) {
                throw ValidationException::withMessages(['idempotency_key' => 'این کلید قبلاً برای فایل یا نوع اطلاعات دیگری استفاده شده است.']);
            }

            return (int) $existing->id;
        }

        $sameFile = DB::table('data_imports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('file_sha256', $hash)
            ->whereNotIn('status', ['failed', 'expired'])
            ->first();

        if ($sameFile) {
            throw ValidationException::withMessages(['file' => 'این فایل قبلاً در همین Workspace وارد شده است. از پرونده قبلی ادامه دهید.']);
        }

        $disk = 'local';
        $directory = 'data-exchange/'.$tenant->getKey().'/'.$workspace->getKey().'/imports';
        $fileName = bin2hex(random_bytes(16)).'.'.$format;
        $expectedPath = $directory.'/'.$fileName;
        $fileSize = (int) $file->getSize();
        $reservationId = $this->storageQuota->reserve(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $actor->getKey(),
            $disk,
            $expectedPath,
            $fileSize,
        );

        try {
            $storedPath = Storage::disk($disk)->putFileAs($directory, $file, $fileName);
            if (! is_string($storedPath) || $storedPath !== $expectedPath) {
                throw ValidationException::withMessages(['file' => 'ذخیره امن فایل ناموفق بود.']);
            }

            $storedSize = (int) Storage::disk($disk)->size($storedPath);
            if ($storedSize < 1 || $storedSize !== $fileSize) {
                throw ValidationException::withMessages(['file' => 'اندازه فایل ذخیره‌شده قابل تأیید نیست.']);
            }
        } catch (Throwable $exception) {
            $this->storageQuota->releaseReservation($reservationId);
            throw $exception;
        }

        try {
            $result = DB::transaction(function () use ($tenant, $workspace, $adapter, $format, $disk, $storedPath, $storedSize, $file, $hash, $idempotencyKey, $resourceKey, $actor, $reservationId): array {
                // Lock the workspace row so concurrent uploads cannot both pass
                // the same-file and idempotency checks before inserting.
                $workspaceLock = DB::table('workspaces')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('id', $workspace->getKey())
                    ->lockForUpdate()
                    ->first(['id']);

                if (! $workspaceLock) {
                    throw new AuthorizationException('فضای کاری برای بارگذاری Import دیگر معتبر نیست.');
                }

                app(EntitlementService::class)
                    ->assertCanWriteBusinessWorkspace($tenant, $workspace, true);
                $this->assertAdapterPermission($adapter, $tenant, $workspace, $actor);

                $existing = DB::table('data_imports')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing) {
                    if (! hash_equals((string) $existing->file_sha256, $hash)
                        || $existing->resource_key !== $resourceKey) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'این کلید قبلاً برای فایل یا نوع اطلاعات دیگری استفاده شده است.',
                        ]);
                    }

                    return ['id' => (int) $existing->id, 'created' => false];
                }

                $sameFile = DB::table('data_imports')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('file_sha256', $hash)
                    ->whereNotIn('status', ['failed', 'expired'])
                    ->first();

                if ($sameFile) {
                    throw ValidationException::withMessages([
                        'file' => 'این فایل هم‌زمان در همین Workspace بارگذاری شده است. از پرونده قبلی ادامه دهید.',
                    ]);
                }

                $id = (int) DB::table('data_imports')->insertGetId([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'resource_key' => $adapter->key(),
                    'format' => $format,
                    'disk' => $disk,
                    'file_path' => $storedPath,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 180),
                    'file_sha256' => $hash,
                    'status' => 'uploaded',
                    'idempotency_key' => $idempotencyKey,
                    'created_by' => $actor->getKey(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $this->storageQuota->commitReservation(
                    $reservationId,
                    'data_import',
                    $id,
                    $storedSize,
                );

                $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'data.import.uploaded', $id, [
                    'resource_key' => $resourceKey,
                    'format' => $format,
                    'file_sha256' => $hash,
                    'size_bytes' => $file->getSize(),
                ]);

                return ['id' => $id, 'created' => true];
            });

            if (! $result['created']) {
                Storage::disk($disk)->delete($storedPath);
                $this->storageQuota->releaseReservation($reservationId);
            }

            return (int) $result['id'];
        } catch (QueryException $exception) {
            Storage::disk($disk)->delete($storedPath);
            $this->storageQuota->releaseReservation($reservationId);

            // Do not depend on database-specific unique-index error text.
            // If another transaction won the same idempotency key, return its row.
            $concurrentImport = DB::table('data_imports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($concurrentImport) {
                if (! hash_equals((string) $concurrentImport->file_sha256, $hash)
                    || $concurrentImport->resource_key !== $resourceKey) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این کلید هم‌زمان برای فایل یا نوع اطلاعات دیگری ثبت شده است.',
                    ]);
                }

                return (int) $concurrentImport->id;
            }

            throw $exception;
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($storedPath);
            $this->storageQuota->releaseReservation($reservationId);
            throw $exception;
        }
    }

    public function apiStatus(int $workspaceId, int $importId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $import = DB::table('data_imports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $importId)
            ->first([
                'id', 'resource_key', 'format', 'original_name', 'status',
                'rows_total', 'rows_valid', 'rows_imported', 'rows_rejected',
                'rows_skipped', 'error_message', 'created_at', 'validated_at', 'completed_at',
            ]);

        abort_unless($import, 404);
        $this->assertAdapterPermission($this->adapters->get((string) $import->resource_key), $tenant, $workspace, $actor);

        return ['data' => $import];
    }

    public function apiPreview(int $workspaceId, int $importId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $import = DB::table('data_imports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $importId)
            ->first([
                'id', 'resource_key', 'format', 'status', 'file_path', 'disk',
                'column_mapping', 'options',
            ]);

        abort_unless($import, 404);
        $this->assertAdapterPermission($this->adapters->get((string) $import->resource_key), $tenant, $workspace, $actor);
        if ($import->status === 'expired' || $import->status === 'pruning' || $import->file_path === null) {
            abort(410, 'فایل منبع این Import پس از پایان دوره نگهداری پاک شده است.');
        }

        $expectedFilePattern = '#^data-exchange/'.(int) $tenant->getKey().'/'.(int) $workspace->getKey().'/imports/[a-f0-9]{32}\\.(?:csv|xlsx)$#D';
        if ((string) $import->disk !== 'local' || preg_match($expectedFilePattern, (string) $import->file_path) !== 1) {
            throw ValidationException::withMessages(['file' => 'مسیر فایل منبع معتبر نیست.']);
        }

        $filePath = Storage::disk('local')->path($import->file_path);
        if (! is_file($filePath)) {
            $latest = DB::table('data_imports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $importId)
                ->first(['status', 'file_path']);

            if (! $latest || in_array($latest->status, ['expired', 'pruning'], true) || $latest->file_path === null) {
                abort(410, 'فایل منبع این Import پس از پایان دوره نگهداری پاک شده است.');
            }

            throw ValidationException::withMessages(['file' => 'فایل Import در فضای ذخیره‌سازی پیدا نشد.']);
        }

        $adapter = $this->adapters->get((string) $import->resource_key);
        try {
            $preview = $this->reader->preview($filePath, (string) $import->format);
        } catch (ValidationException $exception) {
            $latest = DB::table('data_imports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $importId)
                ->first(['status', 'file_path']);

            if (! $latest || in_array($latest->status, ['expired', 'pruning'], true) || $latest->file_path === null) {
                abort(410, 'فایل منبع این Import پس از پایان دوره نگهداری پاک شده است.');
            }

            throw $exception;
        }
        $options = is_array($import->options)
            ? $import->options
            : (json_decode((string) $import->options, true) ?: []);
        $mapping = is_array($import->column_mapping)
            ? $import->column_mapping
            : (json_decode((string) $import->column_mapping, true) ?: []);

        return [
            'data' => [
                'id' => (int) $import->id,
                'resource_key' => $import->resource_key,
                'status' => $import->status,
                'headers' => $preview['headers'],
                'sample_rows' => $preview['sample'],
                'fields' => $adapter->fields(),
                'required_fields' => $adapter->requiredFields(),
                'mapping' => $mapping,
                'duplicate_policy' => $options['duplicate_policy'] ?? 'reject',
            ],
        ];
    }

    public function show(int $workspaceId, int $importId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $import = DB::table('data_imports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $importId)
            ->first();

        abort_unless($import, 404);
        $this->assertAdapterPermission($this->adapters->get((string) $import->resource_key), $tenant, $workspace, $actor);

        $sourceExpired = in_array($import->status, ['expired', 'pruning'], true) || $import->file_path === null;
        $preview = null;

        if (! $sourceExpired) {
            $expectedFilePattern = '#^data-exchange/'.(int) $tenant->getKey().'/'.(int) $workspace->getKey().'/imports/[a-f0-9]{32}\\.(?:csv|xlsx)$#D';
            if ((string) $import->disk !== 'local' || preg_match($expectedFilePattern, (string) $import->file_path) !== 1) {
                throw ValidationException::withMessages(['file' => 'مسیر فایل منبع معتبر نیست.']);
            }

            $filePath = Storage::disk('local')->path($import->file_path);
            if (! is_file($filePath)) {
                $latest = DB::table('data_imports')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $importId)
                    ->first(['status', 'file_path']);

                if (! $latest || in_array($latest->status, ['expired', 'pruning'], true) || $latest->file_path === null) {
                    $sourceExpired = true;
                } else {
                    throw ValidationException::withMessages(['file' => 'فایل Import در فضای ذخیره‌سازی پیدا نشد.']);
                }
            } else {
                try {
                    $preview = $this->reader->preview($filePath, (string) $import->format);
                } catch (ValidationException $exception) {
                    $latest = DB::table('data_imports')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $importId)
                        ->first(['status', 'file_path']);

                    if (! $latest || in_array($latest->status, ['expired', 'pruning'], true) || $latest->file_path === null) {
                        $sourceExpired = true;
                    } else {
                        throw $exception;
                    }
                }
            }
        }

        $safeImport = collect((array) $import)
            ->only([
                'id', 'resource_key', 'format', 'original_name', 'status',
                'rows_total', 'rows_valid', 'rows_imported', 'rows_rejected',
                'rows_skipped', 'error_message', 'created_at', 'validated_at', 'completed_at',
            ])
            ->all();

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'import' => $safeImport,
            'preview' => $preview,
            'resource' => $this->adapters->catalog()[$import->resource_key] ?? null,
            'rows' => $sourceExpired
                ? collect()
                : DB::table('data_import_rows')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('import_id', $importId)
                    ->orderBy('row_number')
                    ->limit(100)
                    ->get(['id', 'row_number', 'source_data', 'errors', 'status']),
            'mapping' => is_array($import->column_mapping) ? $import->column_mapping : (json_decode((string) $import->column_mapping, true) ?: []),
            'options' => is_array($import->options) ? $import->options : (json_decode((string) $import->options, true) ?: []),
        ];
    }

    public function updateMapping(int $workspaceId, int $importId, User $actor, array $mapping, string $duplicatePolicy): void
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
        $import = DB::table('data_imports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $importId)
            ->first();

        abort_unless($import, 404);
        if (! in_array($import->status, ['uploaded', 'validated', 'failed'], true)) {
            throw ValidationException::withMessages(['import' => 'نگاشت فقط پیش از تأیید نهایی قابل تغییر است.']);
        }

        $adapter = $this->adapters->get((string) $import->resource_key);
        $this->assertAdapterPermission($adapter, $tenant, $workspace, $actor);
        $headers = $this->reader->preview(
            Storage::disk($import->disk)->path($import->file_path),
            (string) $import->format,
        )['headers'];

        $unknownFields = array_diff(array_keys($mapping), array_keys($adapter->fields()));
        if ($unknownFields !== []) {
            throw ValidationException::withMessages(['mapping' => 'یکی از فیلدهای مقصد پشتیبانی نمی‌شود.']);
        }

        foreach ($adapter->requiredFields() as $required) {
            if (! filled($mapping[$required] ?? null)) {
                throw ValidationException::withMessages(['mapping' => 'نگاشت فیلد الزامی «'.$adapter->fields()[$required].'» مشخص نشده است.']);
            }
        }

        foreach ($mapping as $field => $column) {
            if (! in_array((string) $column, $headers, true)) {
                throw ValidationException::withMessages(['mapping' => 'یکی از ستون‌های انتخاب‌شده در فایل وجود ندارد.']);
            }
        }

        if (! in_array($duplicatePolicy, ['skip', 'update', 'reject'], true)) {
            throw ValidationException::withMessages(['duplicate_policy' => 'سیاست داده تکراری معتبر نیست.']);
        }

        DB::transaction(function () use ($tenant, $workspace, $actor, $importId, $mapping, $duplicatePolicy): void {
            app(EntitlementService::class)
                ->assertCanWriteBusinessWorkspace($tenant, $workspace, true);

            $lockedImport = DB::table('data_imports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $importId)
                ->lockForUpdate()
                ->first();

            if (! $lockedImport || ! in_array($lockedImport->status, ['uploaded', 'validated', 'failed'], true)) {
                throw ValidationException::withMessages([
                    'import' => 'وضعیت Import تغییر کرده است؛ صفحه را تازه‌سازی کنید.',
                ]);
            }

            $this->assertAdapterPermission(
                $this->adapters->get((string) $lockedImport->resource_key),
                $tenant,
                $workspace,
                $actor,
            );

            $updated = DB::table('data_imports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $importId)
                ->whereIn('status', ['uploaded', 'validated', 'failed'])
                ->update([
                    'column_mapping' => json_encode($mapping, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'options' => json_encode(['duplicate_policy' => $duplicatePolicy], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'status' => 'validating',
                    'rows_total' => 0,
                    'rows_valid' => 0,
                    'rows_imported' => 0,
                    'rows_rejected' => 0,
                    'rows_skipped' => 0,
                    'validated_at' => null,
                    'completed_at' => null,
                    'processing_at' => null,
                    'processing_token' => null,
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                throw ValidationException::withMessages([
                    'import' => 'Import هم‌زمان تغییر کرده است؛ دوباره تلاش کنید.',
                ]);
            }

            DB::table('data_import_rows')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('import_id', $importId)
                ->delete();
        });

        Bus::dispatch(new PrepareDataImportJob($importId));
        $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'data.import.mapping_saved', $importId, [
            'resource_key' => $import->resource_key,
            'duplicate_policy' => $duplicatePolicy,
        ]);
    }

    private function claimImport(int $importId, string $expectedStatus): ?object
    {
        return DB::transaction(function () use ($importId, $expectedStatus): ?object {
            $import = DB::table('data_imports')
                ->where('id', $importId)
                ->lockForUpdate()
                ->first();

            if (! $import || $import->status !== $expectedStatus) {
                return null;
            }

            if ($import->processing_at !== null
                && now()->lessThan(Carbon::parse($import->processing_at)->addHour())) {
                return null;
            }

            $processingToken = bin2hex(random_bytes(32));
            $claimed = DB::table('data_imports')
                ->where('tenant_id', $import->tenant_id)
                ->where('workspace_id', $import->workspace_id)
                ->where('id', $importId)
                ->where('status', $expectedStatus)
                ->update([
                    'processing_at' => now(),
                    'processing_token' => $processingToken,
                    'error_message' => null,
                    'updated_at' => now(),
                ]);

            if ($claimed !== 1) {
                return null;
            }

            return DB::table('data_imports')
                ->where('tenant_id', $import->tenant_id)
                ->where('workspace_id', $import->workspace_id)
                ->where('id', $importId)
                ->first();
        });
    }

    private function hasImportLease(
        object $tenant,
        Workspace $workspace,
        int $importId,
        string $expectedStatus,
        string $processingToken,
    ): bool {
        return DB::table('data_imports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $importId)
            ->where('status', $expectedStatus)
            ->where('processing_token', $processingToken)
            ->exists();
    }

    private function touchImportLease(
        object $tenant,
        Workspace $workspace,
        int $importId,
        string $expectedStatus,
        string $processingToken,
    ): bool {
        $query = DB::table('data_imports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $importId)
            ->where('status', $expectedStatus)
            ->where('processing_token', $processingToken);

        $query->update([
            'processing_at' => now(),
            'updated_at' => now(),
        ]);

        // Some database drivers report zero changed rows when the timestamp
        // has the same precision/value; the fencing token is the ownership fact.
        return $query->exists();
    }

    private function storePreparedRows(
        object $tenant,
        Workspace $workspace,
        int $importId,
        string $processingToken,
        array $batch,
    ): bool {
        return DB::transaction(function () use ($tenant, $workspace, $importId, $processingToken, $batch): bool {
            $lockedImport = DB::table('data_imports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $importId)
                ->lockForUpdate()
                ->first();

            if (! $lockedImport
                || $lockedImport->status !== 'validating'
                || ! hash_equals($processingToken, (string) $lockedImport->processing_token)) {
                return false;
            }

            DB::table('data_import_rows')->upsert(
                $batch,
                ['tenant_id', 'workspace_id', 'import_id', 'row_number'],
                ['source_data', 'group_key', 'errors', 'status', 'resource_type', 'resource_id', 'updated_at'],
            );

            return $this->touchImportLease($tenant, $workspace, $importId, 'validating', $processingToken);
        });
    }

    public function prepare(int $importId): void
    {
        $previousTenant = $this->currentTenant->get();

        $import = $this->claimImport($importId, 'validating');
        if (! $import || ! is_string($import->processing_token) || $import->processing_token === '') {
            return;
        }

        $processingToken = $import->processing_token;
        try {
            [$tenant, $workspace, $actor] = $this->jobContext($import);
        } catch (Throwable $exception) {
            $this->markFailed($importId, $processingToken);
            if ($exception instanceof AuthorizationException) {
                return;
            }

            throw $exception;
        }

        $this->currentTenant->set($tenant);

        try {
            $adapter = $this->adapters->get((string) $import->resource_key);
            $this->assertAdapterPermission($adapter, $tenant, $workspace, $actor);
            $mapping = json_decode((string) $import->column_mapping, true) ?: [];
            $expectedFilePattern = '#^data-exchange/'.(int) $tenant->getKey().'/'.(int) $workspace->getKey().'/imports/[a-f0-9]{32}\\.(?:csv|xlsx)$#D';
            if ((string) $import->disk !== 'local' || preg_match($expectedFilePattern, (string) $import->file_path) !== 1) {
                throw ValidationException::withMessages(['file' => 'مسیر فایل منبع معتبر نیست.']);
            }

            $headersGenerator = $this->reader->rows(
                Storage::disk('local')->path($import->file_path),
                (string) $import->format,
            );
            $headers = $headersGenerator->current();
            if (! is_array($headers)) {
                throw ValidationException::withMessages(['file' => 'سطر عنوان فایل پیدا نشد.']);
            }

            $headerMap = array_flip(array_map(static fn ($value): string => trim((string) $value), $headers));
            $headersGenerator->next();

            $total = 0;
            $valid = 0;
            $rejected = 0;
            $batch = [];
            while ($headersGenerator->valid()) {
                $values = $headersGenerator->current();
                $headersGenerator->next();

                $mapped = [];
                foreach ($mapping as $field => $column) {
                    $position = $headerMap[$column] ?? null;
                    $mapped[$field] = $position === null ? '' : trim((string) ($values[$position] ?? ''));
                }

                if (count(array_filter($mapped, static fn ($value): bool => trim((string) $value) !== '')) === 0) {
                    continue;
                }

                $total++;
                $errors = $adapter->validateRow($mapped, (int) $tenant->getKey(), (int) $workspace->getKey());
                $duplicate = $errors === [] ? $adapter->findDuplicate((int) $tenant->getKey(), (int) $workspace->getKey(), $mapped) : null;
                if ($errors === []) {
                    $valid++;
                    $status = $duplicate ? 'duplicate' : 'valid';
                } else {
                    $rejected++;
                    $status = 'invalid';
                }

                $groupKey = $adapter instanceof BatchImportAdapter
                    ? $adapter->groupKey($mapped)
                    : null;

                $batch[] = [
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'import_id' => $importId,
                    'row_number' => $total + 1,
                    'group_key' => $groupKey,
                    'source_data' => json_encode($mapped, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'errors' => $errors === [] ? null : json_encode($errors, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'status' => $status,
                    'resource_type' => $duplicate ? 'duplicate' : null,
                    'resource_id' => $duplicate?->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                if (count($batch) >= 500) {
                    if (! $this->storePreparedRows($tenant, $workspace, $importId, $processingToken, $batch)) {
                        return;
                    }

                    $batch = [];
                }
            }

            if ($batch !== [] && ! $this->storePreparedRows($tenant, $workspace, $importId, $processingToken, $batch)) {
                return;
            }

            $completed = DB::transaction(function () use ($tenant, $workspace, $actor, $importId, $processingToken, $total, $valid, $rejected): bool {
                $lockedImport = DB::table('data_imports')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $importId)
                    ->lockForUpdate()
                    ->first();

                if (! $lockedImport
                    || $lockedImport->status !== 'validating'
                    || ! hash_equals($processingToken, (string) $lockedImport->processing_token)) {
                    return false;
                }

                $updated = DB::table('data_imports')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $importId)
                    ->where('status', 'validating')
                    ->where('processing_token', $processingToken)
                    ->update([
                        'status' => 'validated',
                        'rows_total' => $total,
                        'rows_valid' => $valid,
                        'rows_rejected' => $rejected,
                        'validated_at' => now(),
                        'processing_at' => null,
                        'processing_token' => null,
                        'updated_at' => now(),
                    ]);

                if ($updated !== 1) {
                    return false;
                }

                $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'data.import.dry_run_completed', $importId, [
                    'rows_total' => $total,
                    'rows_valid' => $valid,
                    'rows_rejected' => $rejected,
                ]);

                return true;
            });

            if (! $completed) {
                return;
            }
        } catch (Throwable $exception) {
            if ($exception instanceof AuthorizationException) {
                $this->markFailed($importId, $processingToken);
                return;
            }

            $released = DB::table('data_imports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $importId)
                ->where('status', 'validating')
                ->where('processing_token', $processingToken)
                ->update([
                    'processing_at' => null,
                    'processing_token' => null,
                    'updated_at' => now(),
                ]);

            if ($released !== 1) {
                return;
            }

            throw $exception;
        } finally {
            $this->currentTenant->set($previousTenant);
        }
    }

    public function confirm(int $workspaceId, int $importId, User $actor): void
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
        $import = DB::table('data_imports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $importId)
            ->lockForUpdate()
            ->first();

        abort_unless($import, 404);
        $this->assertAdapterPermission($this->adapters->get((string) $import->resource_key), $tenant, $workspace, $actor);
        if ($import->status !== 'validated' || (int) $import->rows_valid < 1) {
            throw ValidationException::withMessages(['import' => 'ابتدا Dry Run را کامل کنید و حداقل یک ردیف معتبر داشته باشید.']);
        }

        DB::transaction(function () use ($importId, $tenant, $workspace, $actor): void {
            app(EntitlementService::class)
                ->assertCanWriteBusinessWorkspace($tenant, $workspace, true);

            $locked = DB::table('data_imports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $importId)
                ->lockForUpdate()
                ->first();

            if (! $locked || $locked->status !== 'validated' || (int) $locked->rows_valid < 1) {
                throw ValidationException::withMessages(['import' => 'این Import قبلاً تأیید شده یا آماده پردازش نیست.']);
            }

            $this->assertAdapterPermission(
                $this->adapters->get((string) $locked->resource_key),
                $tenant,
                $workspace,
                $actor,
            );

            DB::table('data_imports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $importId)
                ->where('status', 'validated')
                ->update([
                    'status' => 'processing',
                    'processing_at' => null,
                    'processing_token' => null,
                    'updated_at' => now(),
                ]);

            Bus::dispatch(new ProcessDataImportJob($importId));
            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'data.import.confirmed', $importId);
        });
    }

    public function process(int $importId): void
    {
        $previousTenant = $this->currentTenant->get();

        $import = $this->claimImport($importId, 'processing');
        if (! $import || ! is_string($import->processing_token) || $import->processing_token === '') {
            return;
        }

        $processingToken = $import->processing_token;
        $leaseLost = false;
        try {
            [$tenant, $workspace, $actor] = $this->jobContext($import);
        } catch (Throwable $exception) {
            $this->markFailed($importId, $processingToken);
            if ($exception instanceof AuthorizationException) {
                return;
            }

            throw $exception;
        }

        $this->currentTenant->set($tenant);

        try {
            $adapter = $this->adapters->get((string) $import->resource_key);
            $this->assertAdapterPermission($adapter, $tenant, $workspace, $actor);
            $options = json_decode((string) $import->options, true) ?: [];
            $policy = (string) ($options['duplicate_policy'] ?? 'reject');

            if ($adapter instanceof BatchImportAdapter) {
                $this->processGroupedImportRows(
                    $tenant,
                    $workspace,
                    $actor,
                    $importId,
                    $adapter,
                    $policy,
                    $processingToken,
                    $leaseLost,
                );
            }

            if (! $leaseLost) {
                DB::table('data_import_rows')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('import_id', $importId)
                    ->whereNull('group_key')
                    ->whereIn('status', ['valid', 'duplicate'])
                    ->orderBy('id')
                    ->chunkById(250, function ($rows) use ($tenant, $workspace, $actor, $importId, $adapter, $policy, $processingToken, &$leaseLost): bool {
                    foreach ($rows as $item) {
                        $owned = DB::transaction(function () use ($tenant, $workspace, $actor, $importId, $adapter, $policy, $item, $processingToken): bool {
                            app(EntitlementService::class)
                                ->assertCanWriteBusinessWorkspace($tenant, $workspace, true);

                            $lockedImport = DB::table('data_imports')
                                ->where('tenant_id', $tenant->getKey())
                                ->where('workspace_id', $workspace->getKey())
                                ->where('id', $importId)
                                ->lockForUpdate()
                                ->first();

                            if (! $lockedImport
                                || $lockedImport->status !== 'processing'
                                || ! hash_equals($processingToken, (string) $lockedImport->processing_token)) {
                                return false;
                            }

                            $this->assertAdapterPermission($adapter, $tenant, $workspace, $actor);

                            $row = DB::table('data_import_rows')
                                ->where('tenant_id', $tenant->getKey())
                                ->where('workspace_id', $workspace->getKey())
                                ->where('import_id', $importId)
                                ->where('id', $item->id)
                                ->lockForUpdate()
                                ->first();

                            if (! $row || ! in_array($row->status, ['valid', 'duplicate'], true)) {
                                return true;
                            }

                            $mapped = json_decode((string) $row->source_data, true) ?: [];
                            $errors = $adapter->validateRow($mapped, (int) $tenant->getKey(), (int) $workspace->getKey());
                            if ($errors !== []) {
                                DB::table('data_import_rows')
                                    ->where('tenant_id', $tenant->getKey())
                                    ->where('workspace_id', $workspace->getKey())
                                    ->where('import_id', $importId)
                                    ->where('id', $row->id)
                                    ->update([
                                        'status' => 'rejected',
                                        'errors' => json_encode($errors, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                                        'updated_at' => now(),
                                    ]);

                                return true;
                            }

                            $duplicate = $adapter->findDuplicate((int) $tenant->getKey(), (int) $workspace->getKey(), $mapped);
                            $idempotency = 'data-import:'.$importId.':row:'.$row->row_number;
                            $result = $adapter->importRow(
                                $this->operations,
                                (int) $workspace->getKey(),
                                $actor,
                                $mapped,
                                $duplicate,
                                $policy,
                                $idempotency,
                            );

                            DB::table('data_import_rows')
                                ->where('tenant_id', $tenant->getKey())
                                ->where('workspace_id', $workspace->getKey())
                                ->where('import_id', $importId)
                                ->where('id', $row->id)
                                ->update([
                                    'status' => $result['status'],
                                    'resource_type' => $adapter->key(),
                                    'resource_id' => $result['resource_id'],
                                    'errors' => $result['errors'] === [] ? null : json_encode($result['errors'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                                    'updated_at' => now(),
                                ]);

                            return true;
                        });

                        if (! $owned) {
                            $leaseLost = true;

                            return false;
                        }
                    }

                    if (! $this->touchImportLease($tenant, $workspace, $importId, 'processing', $processingToken)) {
                        $leaseLost = true;

                        return false;
                    }

                        return true;
                    });
            }

            if ($leaseLost || ! $this->hasImportLease($tenant, $workspace, $importId, 'processing', $processingToken)) {
                return;
            }

            DB::transaction(function () use ($tenant, $workspace, $actor, $importId, $processingToken): void {
                $lockedImport = DB::table('data_imports')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $importId)
                    ->lockForUpdate()
                    ->first();

                if (! $lockedImport
                    || $lockedImport->status !== 'processing'
                    || ! hash_equals($processingToken, (string) $lockedImport->processing_token)) {
                    return;
                }

                $remainingRows = DB::table('data_import_rows')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('import_id', $importId)
                    ->whereIn('status', ['valid', 'duplicate'])
                    ->exists();

                if ($remainingRows) {
                    return;
                }

                $scope = DB::table('data_import_rows')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('import_id', $importId);
                $imported = (clone $scope)->where('status', 'imported')->count();
                $rejected = (clone $scope)->whereIn('status', ['invalid', 'rejected'])->count();
                $skipped = (clone $scope)->where('status', 'skipped')->count();

                $completed = DB::table('data_imports')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $importId)
                    ->where('status', 'processing')
                    ->where('processing_token', $processingToken)
                    ->update([
                        'status' => $rejected > 0 || $skipped > 0 ? 'completed_errors' : 'completed',
                        'rows_imported' => $imported,
                        'rows_rejected' => $rejected,
                        'rows_skipped' => $skipped,
                        'completed_at' => now(),
                        'processing_at' => null,
                        'processing_token' => null,
                        'updated_at' => now(),
                    ]);

                if ($completed !== 1) {
                    return;
                }

                $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'data.import.completed', $importId, [
                    'rows_imported' => $imported,
                    'rows_rejected' => $rejected,
                    'rows_skipped' => $skipped,
                ]);
            });
        } catch (Throwable $exception) {
            if ($exception instanceof AuthorizationException) {
                $this->markFailed($importId, $processingToken);
                return;
            }

            $released = DB::table('data_imports')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $importId)
                ->where('status', 'processing')
                ->where('processing_token', $processingToken)
                ->update([
                    'processing_at' => null,
                    'processing_token' => null,
                    'updated_at' => now(),
                ]);

            if ($released !== 1) {
                return;
            }

            throw $exception;
        } finally {
            $this->currentTenant->set($previousTenant);
        }
    }

    /**
     * Process grouped order-import rows as a single document transaction.
     * Legacy rows without group_key continue through the original per-row path.
     */
    private function processGroupedImportRows(
        Tenant $tenant,
        Workspace $workspace,
        User $actor,
        int $importId,
        BatchImportAdapter $adapter,
        string $policy,
        string $processingToken,
        bool &$leaseLost,
    ): void {
        do {
            $groupKeys = DB::table('data_import_rows')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('import_id', $importId)
                ->whereNotNull('group_key')
                ->whereIn('status', ['valid', 'duplicate'])
                ->select('group_key')
                ->groupBy('group_key')
                ->orderByRaw('MIN(id)')
                ->limit(100)
                ->pluck('group_key');

            if ($groupKeys->isEmpty()) {
                break;
            }

            foreach ($groupKeys as $groupKey) {
                $owned = DB::transaction(function () use (
                    $tenant,
                    $workspace,
                    $actor,
                    $importId,
                    $adapter,
                    $policy,
                    $processingToken,
                    $groupKey,
                ): bool {
                    app(EntitlementService::class)
                        ->assertCanWriteBusinessWorkspace($tenant, $workspace, true);

                    $lockedImport = DB::table('data_imports')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('id', $importId)
                        ->lockForUpdate()
                        ->first();

                    if (! $lockedImport
                        || $lockedImport->status !== 'processing'
                        || ! hash_equals($processingToken, (string) $lockedImport->processing_token)) {
                        return false;
                    }

                    $this->assertAdapterPermission($adapter, $tenant, $workspace, $actor);

                    $groupScope = DB::table('data_import_rows')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $workspace->getKey())
                        ->where('import_id', $importId)
                        ->where('group_key', $groupKey)
                        ->whereIn('status', ['valid', 'duplicate', 'invalid']);

                    if ((clone $groupScope)->count() > 100) {
                        $groupScope
                            ->whereIn('status', ['valid', 'duplicate'])
                            ->update([
                                'status' => 'rejected',
                                'errors' => json_encode([
                                    'group' => ['هر سفارش واردشده حداکثر می‌تواند ۱۰۰ قلم داشته باشد؛ کل گروه رد شد.'],
                                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                                'updated_at' => now(),
                            ]);

                        return true;
                    }

                    $rows = $groupScope
                        ->orderBy('row_number')
                        ->lockForUpdate()
                        ->get();

                    $pendingRows = $rows->whereIn('status', ['valid', 'duplicate'])->values();
                    if ($pendingRows->isEmpty()) {
                        return true;
                    }

                    $containsInvalidSibling = $rows->contains(
                        static fn (object $row): bool => $row->status === 'invalid',
                    );

                    $mappedRows = [];
                    $errorsByRow = [];
                    foreach ($pendingRows as $row) {
                        $mapped = json_decode((string) $row->source_data, true) ?: [];
                        $rowErrors = $adapter->validateRow(
                            $mapped,
                            (int) $tenant->getKey(),
                            (int) $workspace->getKey(),
                        );
                        $mappedRows[] = $mapped;
                        $errorsByRow[(int) $row->id] = $rowErrors;
                    }

                    $groupErrors = $adapter->validateGroup(
                        $mappedRows,
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                    );

                    $hasRowErrors = collect($errorsByRow)->contains(
                        static fn (array $errors): bool => $errors !== [],
                    );

                    if ($containsInvalidSibling || $hasRowErrors || $groupErrors !== []) {
                        $fallback = $containsInvalidSibling
                            ? ['group' => ['حداقل یک قلم این سفارش در Dry Run نامعتبر بوده است؛ برای جلوگیری از ایجاد سفارش ناقص، کل سفارش رد شد.']]
                            : $groupErrors;

                        foreach ($pendingRows as $row) {
                            $rowErrors = $errorsByRow[(int) $row->id] ?? [];
                            if ($rowErrors === []) {
                                $rowErrors = $fallback !== []
                                    ? $fallback
                                    : ['group' => ['یکی از اقلام سفارش در زمان تأیید نامعتبر شده است؛ کل سفارش رد شد.']];
                            }

                            DB::table('data_import_rows')
                                ->where('tenant_id', $tenant->getKey())
                                ->where('workspace_id', $workspace->getKey())
                                ->where('import_id', $importId)
                                ->where('id', $row->id)
                                ->whereIn('status', ['valid', 'duplicate'])
                                ->update([
                                    'status' => 'rejected',
                                    'errors' => json_encode($rowErrors, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                                    'updated_at' => now(),
                                ]);
                        }

                        return true;
                    }

                    $duplicate = $adapter->findDuplicate(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        $mappedRows[0],
                    );
                    $idempotencyKey = hash('sha256', 'data-import:'.$importId.':group:'.(string) $groupKey);
                    $result = $adapter->importGroup(
                        $this->operations,
                        (int) $workspace->getKey(),
                        $actor,
                        $mappedRows,
                        $duplicate,
                        $policy,
                        $idempotencyKey,
                    );

                    foreach ($pendingRows as $row) {
                        DB::table('data_import_rows')
                            ->where('tenant_id', $tenant->getKey())
                            ->where('workspace_id', $workspace->getKey())
                            ->where('import_id', $importId)
                            ->where('id', $row->id)
                            ->whereIn('status', ['valid', 'duplicate'])
                            ->update([
                                'status' => $result['status'],
                                'resource_type' => $adapter->key(),
                                'resource_id' => $result['resource_id'],
                                'errors' => $result['errors'] === []
                                    ? null
                                    : json_encode($result['errors'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                                'updated_at' => now(),
                            ]);
                    }

                    return true;
                }, attempts: 1);

                if (! $owned) {
                    $leaseLost = true;

                    return;
                }
            }

            if (! $this->touchImportLease($tenant, $workspace, $importId, 'processing', $processingToken)) {
                $leaseLost = true;

                return;
            }
        } while (! $leaseLost);
    }

    public function errorReport(int $workspaceId, int $importId, User $actor): string
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $import = DB::table('data_imports')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $importId)
            ->first(['id', 'status', 'file_path']);

        abort_unless($import, 404);
        $this->assertAdapterPermission($this->adapters->get((string) $import->resource_key), $tenant, $workspace, $actor);
        if (in_array($import->status, ['expired', 'pruning'], true) || $import->file_path === null) {
            throw ValidationException::withMessages(['download' => 'داده اصلی گزارش این Import پس از پایان دوره نگهداری پاک شده است.']);
        }
        if (! in_array($import->status, ['failed', 'completed', 'completed_errors'], true)) {
            throw ValidationException::withMessages(['download' => 'گزارش خطا پس از پایان پردازش Import در دسترس است.']);
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'lenya-import-errors-');
        if (! is_string($temporaryPath)) {
            throw ValidationException::withMessages(['download' => 'ساخت گزارش خطا ممکن نشد.']);
        }

        $relative = 'data-exchange/'.$tenant->getKey().'/'.$workspace->getKey().'/imports/'.$importId.'-errors.csv';
        $stored = false;

        try {
            $rows = (static function () use ($tenant, $workspace, $importId): \Generator {
                $cursor = DB::table('data_import_rows')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('import_id', $importId)
                    ->whereIn('status', ['invalid', 'rejected'])
                    ->orderBy('row_number')
                    ->cursor();

                foreach ($cursor as $row) {
                    $errors = json_decode((string) $row->errors, true) ?: [];
                    yield [
                        (string) $row->row_number,
                        (string) $row->status,
                        json_encode($errors, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        (string) $row->source_data,
                    ];
                }
            })();

            $this->writer->writeCsv(
                ['ردیف', 'وضعیت', 'خطا', 'داده اصلی'],
                $rows,
                $temporaryPath,
            );

            return DB::transaction(function () use ($tenant, $workspace, $actor, $importId, $import, $temporaryPath, $relative, &$stored): string {
                $locked = DB::table('data_imports')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $importId)
                    ->lockForUpdate()
                    ->first(['id', 'status', 'file_path']);

                if (! $locked
                    || in_array($locked->status, ['expired', 'pruning'], true)
                    || $locked->file_path === null
                    || $locked->file_path !== $import->file_path) {
                    throw ValidationException::withMessages([
                        'download' => 'دوره نگهداری این Import آغاز شده است؛ گزارش خطا دیگر در دسترس نیست.',
                    ]);
                }

                $stream = fopen($temporaryPath, 'rb');
                if ($stream === false) {
                    throw ValidationException::withMessages(['download' => 'خواندن فایل موقت گزارش خطا ناموفق بود.']);
                }

                try {
                    if (! Storage::disk('local')->put($relative, $stream)) {
                        throw ValidationException::withMessages(['download' => 'ذخیره گزارش خطا ناموفق بود.']);
                    }
                    $stored = true;
                } finally {
                    fclose($stream);
                }

                $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'data.import.error_report_downloaded', $importId);

                return Storage::disk('local')->path($relative);
            });
        } catch (Throwable $exception) {
            if ($stored) {
                Storage::disk('local')->delete($relative);
            }

            throw $exception;
        } finally {
            @unlink($temporaryPath);
        }
    }

    public function markFailed(int $importId, ?string $processingToken = null): void
    {
        DB::transaction(function () use ($importId, $processingToken): void {
            $query = DB::table('data_imports')
                ->where('id', $importId)
                ->whereIn('status', ['validating', 'processing']);

            if ($processingToken !== null) {
                $query->where('processing_token', $processingToken);
            } else {
                $query->whereNull('processing_token');
            }

            $import = $query->lockForUpdate()->first();

            if (! $import || ($processingToken === null && (string) $import->error_message === self::RECOVERY_ERROR)) {
                return;
            }

            $update = DB::table('data_imports')
                ->where('tenant_id', $import->tenant_id)
                ->where('workspace_id', $import->workspace_id)
                ->where('id', $importId)
                ->whereIn('status', ['validating', 'processing']);

            if ($processingToken !== null) {
                $update->where('processing_token', $processingToken);
            } else {
                $update->whereNull('processing_token');
            }

            $changed = $update->update([
                'status' => 'failed',
                'processing_at' => null,
                'processing_token' => null,
                'error_message' => 'پردازش فایل با خطا متوقف شد. فایل و نگاشت را بررسی و در صورت نیاز دوباره اعتبارسنجی کنید.',
                'updated_at' => now(),
            ]);

            if ($changed !== 1) {
                return;
            }

            $this->audit(
                (int) $import->tenant_id,
                (int) $import->workspace_id,
                (int) $import->created_by,
                'data.import.failed',
                $importId,
            );
        });
    }

    private function jobContext(object $import): array
    {
        $tenant = Tenant::query()->find((int) $import->tenant_id);
        if (! $tenant) {
            throw new AuthorizationException('فضای کاری یا مالک Import دیگر معتبر نیست.');
        }

        $previousTenant = $this->currentTenant->get();
        $this->currentTenant->set($tenant);

        try {
            $workspace = Workspace::query()
                ->where('tenant_id', (int) $import->tenant_id)
                ->whereKey((int) $import->workspace_id)
                ->first();
            $actor = User::query()->find((int) $import->created_by);

            if (! $workspace || ! $actor || ! $workspace->isBusiness() || $workspace->isArchived()) {
                throw new AuthorizationException('فضای کاری یا مالک Import دیگر معتبر نیست.');
            }

            $hasEnabledAccount = DB::table('users')
                ->where('id', $actor->getKey())
                ->whereNull('disabled_at')
                ->exists();
            $hasTenant = $hasEnabledAccount && DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->exists();
            $membership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->first();

            if (! $hasTenant || ! $membership) {
                throw new AuthorizationException('عضویت مالک Import دیگر فعال نیست.');
            }

            $role = (string) $membership->role;
            $this->permissions->assert($role, 'operations.manage', (int) $workspace->getKey());
            $this->workspaceWideAccess->assert(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                $role,
            );

            return [$tenant, $workspace, $actor];
        } finally {
            $this->currentTenant->set($previousTenant);
        }
    }
}

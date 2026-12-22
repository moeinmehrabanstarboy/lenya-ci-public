<?php

namespace App\Services\Storage;

use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class TenantStorageQuotaService
{
    private const DEFAULT_PLAN_QUOTAS = [
        'personal' => 200 * 1024 * 1024,
        'start' => 300 * 1024 * 1024,
        'growth_3' => 500 * 1024 * 1024,
        'professional' => 1024 * 1024 * 1024,
        'enterprise' => null,
        'business' => 300 * 1024 * 1024,
        'growth' => 500 * 1024 * 1024,
    ];

    private const SOURCE_TYPES = [
        'ai_knowledge_source',
        'data_import',
        'project_accounting_document',
        'mission_evidence',
    ];

    public function quotaBytesForPlan(Plan $plan): ?int
    {
        if (! Schema::hasTable('plan_storage_quotas')) {
            return null;
        }

        $quota = DB::table('plan_storage_quotas')
            ->where('plan_id', $plan->getKey())
            ->first(['quota_bytes']);

        if ($quota !== null) {
            return $quota->quota_bytes === null ? null : max(0, (int) $quota->quota_bytes);
        }

        // Plans can be provisioned by seeders after the quota migration has run.
        // Keep canonical tiers usable even when an older/custom seeder omitted the row.
        return array_key_exists($plan->code, self::DEFAULT_PLAN_QUOTAS)
            ? self::DEFAULT_PLAN_QUOTAS[$plan->code]
            : null;
    }

    public function quotaBytesForTenant(int $tenantId, ?Plan $plan): ?int
    {
        if ($plan?->code === 'enterprise' && Schema::hasTable('tenant_storage_quotas')) {
            $override = DB::table('tenant_storage_quotas')
                ->where('tenant_id', $tenantId)
                ->value('quota_bytes');

            if ($override !== null) {
                return max(0, (int) $override);
            }
        }

        return $plan ? $this->quotaBytesForPlan($plan) : null;
    }

    /**
     * @return array{planCode:string|null,limitBytes:int|null,usedBytes:int,remainingBytes:int|null,percentUsed:int|null,configured:bool}
     */
    public function snapshot(int $tenantId): array
    {
        $plan = $this->effectivePlan($tenantId);
        $limit = $this->quotaBytesForTenant($tenantId, $plan);
        $used = Schema::hasTable('tenant_storage_files')
            ? $this->usedBytes($tenantId)
            : 0;

        return [
            'planCode' => $plan?->code,
            'limitBytes' => $limit,
            'usedBytes' => $used,
            'remainingBytes' => $limit === null ? null : max(0, $limit - $used),
            'percentUsed' => $limit === null || $limit < 1
                ? null
                : min(100, (int) ceil(($used / $limit) * 100)),
            'configured' => $limit !== null && $limit > 0,
        ];
    }

    /**
     * Reserve capacity before writing a private workspace file.
     *
     * @throws ValidationException
     */
    public function reserve(
        int $tenantId,
        int $workspaceId,
        int $createdBy,
        string $disk,
        string $path,
        int $sizeBytes,
    ): int {
        if (! Schema::hasTable('plan_storage_quotas') || ! Schema::hasTable('tenant_storage_files')) {
            throw ValidationException::withMessages([
                'file' => 'سامانه سهمیه ذخیره‌سازی در حال آماده‌سازی است؛ پس از تکمیل مهاجرت دوباره تلاش کنید.',
            ]);
        }

        if ($sizeBytes < 1 || $disk !== 'local'
            || ! $this->isApplicationUploadPath($tenantId, $workspaceId, $path)) {
            throw ValidationException::withMessages([
                'file' => 'مشخصات فایل برای ذخیره امن معتبر نیست.',
            ]);
        }

        return DB::transaction(function () use (
            $tenantId,
            $workspaceId,
            $createdBy,
            $disk,
            $path,
            $sizeBytes,
        ): int {
            $this->assertEnabledWorkspaceActor($tenantId, $workspaceId, $createdBy);
            $this->cleanupExpiredReservations($tenantId);

            $tenant = DB::table('tenants')
                ->where('id', $tenantId)
                ->lockForUpdate()
                ->first();

            if ($tenant === null) {
                throw ValidationException::withMessages([
                    'file' => 'حساب کاری برای ذخیره فایل معتبر نیست.',
                ]);
            }

            $workspaceExists = DB::table('workspaces')
                ->where('tenant_id', $tenantId)
                ->where('id', $workspaceId)
                ->exists();

            if (! $workspaceExists) {
                throw ValidationException::withMessages([
                    'file' => 'فضای کاری مقصد به این حساب تعلق ندارد یا دیگر در دسترس نیست.',
                ]);
            }

            $plan = $this->effectivePlan($tenantId, true);
            $limit = $this->quotaBytesForTenant($tenantId, $plan);

            if ($limit === null || $limit < 1) {
                $message = $plan?->code === 'enterprise'
                    ? 'ظرفیت ذخیره‌سازی پلن سازمانی هنوز توسط مدیر لنیا تنظیم نشده است.'
                    : 'ظرفیت ذخیره‌سازی این اشتراک هنوز تنظیم نشده است؛ برای ادامه با پشتیبانی لنیا تماس بگیرید.';

                throw ValidationException::withMessages(['file' => $message]);
            }

            $used = $this->usedBytes($tenantId);
            if ($used + $sizeBytes > $limit) {
                throw ValidationException::withMessages([
                    'file' => sprintf(
                        'فضای ذخیره‌سازی پلن کافی نیست؛ %s از %s مصرف شده و فایل جدید به %s فضا نیاز دارد.',
                        $this->formatBytes($used),
                        $this->formatBytes($limit),
                        $this->formatBytes($sizeBytes),
                    ),
                    'storage' => sprintf(
                        'فضای باقی‌مانده: %s. فایل‌های قبلی حذف نمی‌شوند؛ برای ادامه فایل‌های غیرضروری را مدیریت یا پلن را ارتقا دهید.',
                        $this->formatBytes(max(0, $limit - $used)),
                    ),
                ]);
            }

            return (int) DB::table('tenant_storage_files')->insertGetId([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'created_by' => $createdBy,
                'source_type' => 'reservation',
                'source_id' => null,
                'disk' => $disk,
                'path' => $path,
                'size_bytes' => $sizeBytes,
                'status' => 'reserved',
                'reservation_expires_at' => now()->addMinutes(30),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);
    }

    public function commitReservation(
        int $reservationId,
        string $sourceType,
        int $sourceId,
        ?int $actualSizeBytes = null,
    ): void {
        if (! in_array($sourceType, self::SOURCE_TYPES, true) || $sourceId < 1) {
            throw new RuntimeException('Unsupported tenant storage source type.');
        }

        DB::transaction(function () use ($reservationId, $sourceType, $sourceId, $actualSizeBytes): void {
            $candidate = DB::table('tenant_storage_files')
                ->where('id', $reservationId)
                ->where('status', 'reserved')
                ->first(['tenant_id', 'workspace_id', 'created_by', 'size_bytes']);

            if ($candidate === null) {
                throw new RuntimeException('The tenant storage reservation is no longer available.');
            }

            $this->assertEnabledWorkspaceActor(
                (int) $candidate->tenant_id,
                (int) $candidate->workspace_id,
                (int) $candidate->created_by,
            );

            DB::table('tenants')
                ->where('id', $candidate->tenant_id)
                ->lockForUpdate()
                ->first();

            $reservation = DB::table('tenant_storage_files')
                ->where('id', $reservationId)
                ->where('status', 'reserved')
                ->where('reservation_expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($reservation === null) {
                throw new RuntimeException('The tenant storage reservation has expired.');
            }

            if (! $this->matchesSourceTypePath(
                (int) $reservation->tenant_id,
                (int) $reservation->workspace_id,
                $sourceType,
                (string) $reservation->path,
            )) {
                throw new RuntimeException('The tenant storage source type does not match the reserved file path.');
            }

            $storedSize = $actualSizeBytes ?? (int) $reservation->size_bytes;
            if ($storedSize < 1 || $storedSize > (int) $reservation->size_bytes) {
                throw new RuntimeException('The persisted file size does not match its reserved storage capacity.');
            }

            $updated = DB::table('tenant_storage_files')
                ->where('id', $reservationId)
                ->where('status', 'reserved')
                ->update([
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'size_bytes' => $storedSize,
                    'status' => 'stored',
                    'reservation_expires_at' => null,
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                throw new RuntimeException('The tenant storage reservation could not be committed.');
            }
        }, 3);
    }

    public function releaseReservation(int $reservationId): void
    {
        if (! Schema::hasTable('tenant_storage_files')) {
            return;
        }

        DB::table('tenant_storage_files')
            ->where('id', $reservationId)
            ->where('status', 'reserved')
            ->delete();
    }

    public function releaseStoredFile(
        int $tenantId,
        string $sourceType,
        int $sourceId,
        ?string $path = null,
    ): void {
        if (! Schema::hasTable('tenant_storage_files')) {
            return;
        }

        $query = DB::table('tenant_storage_files')
            ->where('tenant_id', $tenantId)
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->where('status', 'stored');

        if ($path !== null) {
            $query->where('path', $path);
        }

        $query->delete();
    }

    private function assertEnabledWorkspaceActor(int $tenantId, int $workspaceId, int $userId): void
    {
        $account = DB::table('users')
            ->where('id', $userId)
            ->lockForUpdate()
            ->first(['id', 'disabled_at']);

        if (! $account || $account->disabled_at !== null) {
            throw new AuthorizationException('An enabled account is required to reserve or commit workspace storage.');
        }

        $tenantMembership = DB::table('tenant_user')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->lockForUpdate()
            ->first(['id']);

        if (! $tenantMembership) {
            throw new AuthorizationException('An active Tenant membership is required to reserve or commit workspace storage.');
        }

        $workspace = DB::table('workspaces')
            ->where('tenant_id', $tenantId)
            ->where('id', $workspaceId)
            ->whereNull('archived_at')
            ->lockForUpdate()
            ->first(['id']);

        if (! $workspace) {
            throw new AuthorizationException('An active Workspace is required to reserve or commit workspace storage.');
        }

        $workspaceMembership = DB::table('workspace_user')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->lockForUpdate()
            ->first(['id']);

        if (! $workspaceMembership) {
            throw new AuthorizationException('An active Workspace membership is required to reserve or commit workspace storage.');
        }
    }

    private function effectivePlan(int $tenantId, bool $lock = false): ?Plan
    {
        $subscriptionQuery = Subscription::withoutGlobalScopes()
            ->with('plan')
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->where('starts_at', '<=', now())
            ->where(function ($query): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
            });

        if ($lock) {
            $subscriptionQuery->lockForUpdate();
        }

        $subscription = $subscriptionQuery->first();
        if ($subscription?->plan !== null) {
            return $subscription->plan;
        }

        return Plan::query()->where('code', 'personal')->first();
    }

    private function usedBytes(int $tenantId): int
    {
        return (int) DB::table('tenant_storage_files')
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['stored', 'reserved'])
            ->sum('size_bytes');
    }

    private function cleanupExpiredReservations(int $tenantId): void
    {
        DB::transaction(function () use ($tenantId): void {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();

            $expired = DB::table('tenant_storage_files')
                ->where('tenant_id', $tenantId)
                ->where('status', 'reserved')
                ->where('reservation_expires_at', '<=', now())
                ->orderBy('id')
                ->limit(100)
                ->get(['id', 'workspace_id', 'disk', 'path']);

            $disk = Storage::disk('local');
            foreach ($expired as $reservation) {
                $validPath = $reservation->disk === 'local'
                    && $this->isApplicationUploadPath(
                        $tenantId,
                        (int) $reservation->workspace_id,
                        (string) $reservation->path,
                    );

                if (! $validPath) {
                    DB::table('tenant_storage_files')
                        ->where('id', $reservation->id)
                        ->where('status', 'reserved')
                        ->update([
                            'reservation_expires_at' => now()->addMinutes(30),
                            'updated_at' => now(),
                        ]);

                    continue;
                }

                if ($disk->exists($reservation->path) && ! $disk->delete($reservation->path)) {
                    // A failed physical cleanup must never turn into free quota.
                    // Keep the reservation counted and retry during a later upload.
                    DB::table('tenant_storage_files')
                        ->where('id', $reservation->id)
                        ->where('status', 'reserved')
                        ->update([
                            'reservation_expires_at' => now()->addMinutes(30),
                            'updated_at' => now(),
                        ]);

                    continue;
                }

                DB::table('tenant_storage_files')
                    ->where('id', $reservation->id)
                    ->where('status', 'reserved')
                    ->delete();
            }
        }, 3);
    }

    private function matchesSourceTypePath(
        int $tenantId,
        int $workspaceId,
        string $sourceType,
        string $path,
    ): bool {
        return match ($sourceType) {
            'ai_knowledge_source' => str_starts_with(
                $path,
                'ai-knowledge/'.$tenantId.'/'.$workspaceId.'/',
            ),
            'data_import' => str_starts_with(
                $path,
                'data-exchange/'.$tenantId.'/'.$workspaceId.'/imports/',
            ),
            'project_accounting_document' => str_starts_with(
                $path,
                'tenants/'.$tenantId.'/workspaces/'.$workspaceId.'/projects/',
            ),
            'mission_evidence' => str_starts_with(
                $path,
                'platform-missions/evidence/'.$tenantId.'/'.$workspaceId.'/',
            ),
            default => false,
        };
    }

    private function isApplicationUploadPath(int $tenantId, int $workspaceId, string $path): bool
    {
        if ($tenantId < 1 || $workspaceId < 1 || str_contains($path, '..') || str_contains($path, '\\')) {
            return false;
        }

        $aiPattern = '#^ai-knowledge/'.$tenantId.'/'.$workspaceId.'/[a-f0-9-]{36}\.(?:txt|md|csv|pdf|png|jpe?g|webp|tiff?)\.enc$#iD';
        $importPattern = '#^data-exchange/'.$tenantId.'/'.$workspaceId.'/imports/[a-f0-9]{32}\.(?:csv|xlsx)$#D';
        $missionPattern = '#^platform-missions/evidence/'.$tenantId.'/'.$workspaceId.'/[a-f0-9-]{36}\.enc$#iD';
        $projectPattern = '#^tenants/'.$tenantId.'/workspaces/'.$workspaceId
            .'/projects/[1-9][0-9]*/[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}'
            .'\.(?:pdf|jpe?g|png|docx|xlsx)$#iD';

        return preg_match($aiPattern, $path) === 1
            || preg_match($importPattern, $path) === 1
            || preg_match($projectPattern, $path) === 1
            || preg_match($missionPattern, $path) === 1;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024 * 1024) {
            return number_format($bytes / (1024 * 1024 * 1024), 2, '.', '').' گیگابایت';
        }

        return number_format($bytes / (1024 * 1024), 1, '.', '').' مگابایت';
    }
}

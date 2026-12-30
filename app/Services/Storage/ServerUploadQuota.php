<?php

namespace App\Services\Storage;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;

final class ServerUploadQuota
{
    private const LOCK_ROW_ID = 1;

    private const DEFAULT_LIMIT_BYTES = 209715200; // 200 MiB.

    /**
     * Return the total server upload usage tracked by persisted file records.
     *
     * @return array{limit_bytes:int,used_bytes:int,available_bytes:int,used_percent:float}
     */
    public function usage(): array
    {
        $limit = $this->limitBytes();
        $projectBytes = Schema::hasTable('project_accounting_documents')
            ? (int) DB::table('project_accounting_documents')->sum('size_bytes')
            : 0;
        $growthBytes = Schema::hasTable('growth_media_assets')
            ? (int) DB::table('growth_media_assets')->sum('size_bytes')
            : 0;
        $workspaceBrandBytes = Schema::hasTable('workspace_brand_assets')
            ? (int) DB::table('workspace_brand_assets')->sum('size_bytes')
            : 0;
        $used = max(0, $projectBytes) + max(0, $growthBytes) + max(0, $workspaceBrandBytes);
        $available = max(0, $limit - $used);

        return [
            'limit_bytes' => $limit,
            'used_bytes' => $used,
            'available_bytes' => $available,
            'used_percent' => $limit > 0
                ? round(min(100, ($used / $limit) * 100), 1)
                : 100.0,
        ];
    }

    /**
     * Reserve the shared upload-capacity lock and reject files that exceed
     * the remaining server allowance. Call only inside the same DB transaction
     * that persists the uploaded file metadata.
     */
    public function assertCanStore(int $incomingBytes, string $errorKey = 'file'): void
    {
        if ($incomingBytes < 1) {
            throw ValidationException::withMessages([
                $errorKey => 'فایل بارگذاری‌شده خالی یا نامعتبر است.',
            ]);
        }

        $this->lockForMutation();
        $usage = $this->usage();

        if ($incomingBytes > $usage['available_bytes']) {
            $limitMiB = (int) round($usage['limit_bytes'] / 1048576);
            $usedMiB = round($usage['used_bytes'] / 1048576, 1);

            throw ValidationException::withMessages([
                $errorKey => sprintf(
                    'ظرفیت مشترک بارگذاری سرور %d مگابایت است و اکنون %s مگابایت آن مصرف شده؛ فضای کافی برای این فایل باقی نمانده است.',
                    $limitMiB,
                    number_format($usedMiB, 1, '.', ''),
                ),
            ]);
        }
    }

    /**
     * Serialize uploads and deletions so the persisted usage snapshot cannot
     * race another file mutation.
     */

    public function lockForMutation(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Server upload quota mutations require an active database transaction.');
        }

        if (! Schema::hasTable('server_upload_quota_locks')) {
            throw new RuntimeException('The server upload quota lock table is missing; uploads are disabled until migrations are repaired.');
        }

        // Recreate the singleton sentinel if a partial restore or interrupted
        // maintenance removed its row. insertOrIgnore is atomic under concurrent requests.
        DB::table('server_upload_quota_locks')->insertOrIgnore([
            'id' => self::LOCK_ROW_ID,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $lock = DB::table('server_upload_quota_locks')
            ->where('id', self::LOCK_ROW_ID)
            ->lockForUpdate()
            ->first();

        if ($lock === null) {
            throw new RuntimeException('The server upload quota lock row is missing; uploads are disabled until migrations are repaired.');
        }
    }

    private function limitBytes(): int
    {
        $configured = config('upload.server_quota_bytes', self::DEFAULT_LIMIT_BYTES);
        $limit = filter_var($configured, FILTER_VALIDATE_INT);

        if ($limit === false || $limit < 1) {
            throw new RuntimeException('The server upload quota must be configured as a positive byte count.');
        }

        return $limit;
    }
}

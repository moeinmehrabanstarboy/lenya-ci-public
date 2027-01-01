<?php

namespace App\Console\Commands;

use App\Models\PlatformMissionAuditEvent;
use App\Models\UserMissionProgress;
use App\Services\Storage\TenantStorageQuotaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class PurgeExpiredPlatformMissionEvidence extends Command
{
    protected $signature = 'platform-missions:purge-expired-evidence {--limit=500} {--dry-run : Inspect expired evidence without deleting files or changing records} {--force : Confirm permanent evidence deletion after retention approval}';

    protected $description = 'Permanently remove private mission evidence after its approved retention period';

    public function handle(): int
    {
        $limit = max(1, min(2000, (int) $this->option('limit')));
        $candidates = UserMissionProgress::query()
            ->whereIn('status', ['completed', 'rejected'])
            ->whereNotNull('evidence_retention_until')
            ->where('evidence_retention_until', '<=', now())
            ->whereNull('evidence_purged_at')
            ->where(function ($query): void {
                $query->whereNotNull('evidence_path')->orWhereNotNull('evidence_text');
            })
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'user_id', 'platform_mission_id', 'evidence_path']);

        if ($this->option('dry-run')) {
            $eligible = 0;
            $unsafe = 0;

            foreach ($candidates as $candidate) {
                $path = $candidate->evidence_path;
                if ($path !== null
                    && (! Str::startsWith($path, 'platform-missions/evidence/') || str_contains($path, '..'))) {
                    $unsafe++;

                    continue;
                }

                $tenantId = DB::table('tenants')
                    ->where('personal_owner_id', (int) $candidate->user_id)
                    ->value('id');

                if ($tenantId !== null) {
                    $storedEvidenceFiles = DB::table('tenant_storage_files')
                        ->where('tenant_id', (int) $tenantId)
                        ->where('source_type', 'mission_evidence')
                        ->where('source_id', $candidate->getKey())
                        ->where('status', 'stored')
                        ->get(['disk', 'path']);

                    $hasUnsafeStorageReference = $storedEvidenceFiles->contains(
                        static fn (object $storedFile): bool => $storedFile->disk !== 'local'
                            || ! Str::startsWith((string) $storedFile->path, 'platform-missions/evidence/')
                            || str_contains((string) $storedFile->path, '..'),
                    );

                    if ($hasUnsafeStorageReference) {
                        $unsafe++;

                        continue;
                    }
                }

                $eligible++;
            }

            $this->info(sprintf(
                'Dry run: inspected %d expired mission evidence record(s); %d eligible, %d skipped because of unsafe storage metadata. No files or records were changed.',
                $candidates->count(),
                $eligible,
                $unsafe,
            ));

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            $this->warn('Permanent evidence deletion requires explicit retention approval. Run --dry-run first, then pass --force to confirm. No files or records were changed.');

            return self::FAILURE;
        }

        $purged = 0;
        foreach ($candidates as $candidate) {
            $didPurge = DB::transaction(function () use ($candidate): bool {
                $progress = UserMissionProgress::query()
                    ->whereKey($candidate->getKey())
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $progress
                    || ! in_array($progress->status, ['completed', 'rejected'], true)
                    || $progress->evidence_purged_at !== null
                    || $progress->evidence_retention_until === null
                    || $progress->evidence_retention_until->isFuture()
                ) {
                    return false;
                }

                $tenantId = DB::table('tenants')
                    ->where('personal_owner_id', (int) $progress->user_id)
                    ->value('id');

                $path = $progress->evidence_path;
                $disk = Storage::disk('local');

                if ($path !== null) {
                    if (! Str::startsWith($path, 'platform-missions/evidence/') || str_contains($path, '..')) {
                        return false;
                    }
                }

                if ($tenantId !== null) {
                    $storedEvidenceFiles = DB::table('tenant_storage_files')
                        ->where('tenant_id', (int) $tenantId)
                        ->where('source_type', 'mission_evidence')
                        ->where('source_id', $progress->getKey())
                        ->where('status', 'stored')
                        ->get(['disk', 'path']);

                    foreach ($storedEvidenceFiles as $storedFile) {
                        $storedPath = (string) $storedFile->path;
                        if (
                            $storedFile->disk !== 'local'
                            || ! Str::startsWith($storedPath, 'platform-missions/evidence/')
                            || str_contains($storedPath, '..')
                        ) {
                            return false;
                        }

                        if ($disk->exists($storedPath) && ! $disk->delete($storedPath)) {
                            return false;
                        }
                    }
                }

                if (
                    $path !== null
                    && $disk->exists($path)
                    && ! $disk->delete($path)
                ) {
                    return false;
                }

                $progress->forceFill([
                    'evidence_text' => null,
                    'evidence_path' => null,
                    'evidence_original_name' => null,
                    'evidence_mime_type' => null,
                    'evidence_size_bytes' => null,
                    'evidence_purged_at' => now(),
                ])->save();

                if ($tenantId !== null) {
                    app(TenantStorageQuotaService::class)->releaseStoredFile(
                        (int) $tenantId,
                        'mission_evidence',
                        (int) $progress->getKey(),
                    );
                }

                PlatformMissionAuditEvent::query()->create([
                    'subject_user_id' => $progress->user_id,
                    'event_key' => 'mission.evidence_purged',
                    'subject_type' => UserMissionProgress::class,
                    'subject_id' => $progress->getKey(),
                    'metadata' => [
                        'mission_id' => $progress->platform_mission_id,
                        'had_file' => $path !== null,
                    ],
                    'occurred_at' => now(),
                ]);

                return true;
            }, 3);

            if ($didPurge) {
                $purged++;
            }
        }

        $this->info("Purged {$purged} expired mission evidence file(s).");

        return self::SUCCESS;
    }
}

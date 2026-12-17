<?php

namespace App\\Console\\Commands;

use App\\Models\\PlatformMissionAuditEvent;
use App\\Models\\UserMissionProgress;
use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Storage;
use Illuminate\\Support\\Str;

final class PurgeExpiredPlatformMissionEvidence extends Command
{
    protected $signature = 'platform-missions:purge-expired-evidence {--limit=500}';

    protected $description = 'Permanently remove private mission evidence after its approved retention period';

    public function handle(): int
    {
        $limit = max(1, min(2000, (int) $this->option('limit')));
        $candidates = UserMissionProgress::query()
            ->whereNotNull('evidence_path')
            ->whereNotNull('evidence_retention_until')
            ->where('evidence_retention_until', '<=', now())
            ->whereNull('evidence_purged_at')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'user_id', 'platform_mission_id', 'evidence_path']);

        $purged = 0;
        foreach ($candidates as $candidate) {
            $path = (string) $candidate->evidence_path;
            if (! Str::startsWith($path, 'platform-missions/evidence/') || str_contains($path, '..')) {
                continue;
            }

            $deleted = ! Storage::disk('local')->exists($path)
                || Storage::disk('local')->delete($path);
            if (! $deleted) {
                continue;
            }

            $didPurge = DB::transaction(function () use ($candidate, $path): bool {
                $progress = UserMissionProgress::query()
                    ->whereKey($candidate->getKey())
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $progress
                    || $progress->evidence_path !== $path
                    || $progress->evidence_purged_at !== null
                    || $progress->evidence_retention_until === null
                    || $progress->evidence_retention_until->isFuture()
                ) {
                    return false;
                }

                $progress->forceFill([
                    'evidence_path' => null,
                    'evidence_original_name' => null,
                    'evidence_mime_type' => null,
                    'evidence_size_bytes' => null,
                    'evidence_purged_at' => now(),
                ])->save();

                PlatformMissionAuditEvent::query()->create([
                    'subject_user_id' => $progress->user_id,
                    'event_key' => 'mission.evidence_purged',
                    'subject_type' => UserMissionProgress::class,
                    'subject_id' => $progress->getKey(),
                    'metadata' => ['mission_id' => $progress->platform_mission_id],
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

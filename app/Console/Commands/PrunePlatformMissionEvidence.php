<?php

namespace App\Console\Commands;

use App\Models\PlatformMissionAuditEvent;
use App\Models\UserMissionProgress;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

final class PrunePlatformMissionEvidence extends Command
{
    protected $signature = 'platform-missions:purge-expired-evidence {--limit=500}';

    protected $description = 'Purge private mission evidence after its configured retention period';

    public function handle(): int
    {
        $ids = UserMissionProgress::query()
            ->whereNotNull('evidence_path')
            ->whereNotNull('evidence_retention_until')
            ->where('evidence_retention_until', '<=', now())
            ->orderBy('id')
            ->limit(max(1, min(1000, (int) $this->option('limit'))))
            ->pluck('id');

        $purged = 0;
        foreach ($ids as $id) {
            $path = DB::transaction(function () use ($id): ?string {
                $progress = UserMissionProgress::query()->whereKey($id)->lockForUpdate()->first();
                if (! $progress || ! $progress->evidence_path || ! $progress->evidence_retention_until?->isPast()) {
                    return null;
                }

                $path = $progress->evidence_path;
                if (! str_starts_with($path, 'platform-missions/evidence/') || str_contains($path, '..')) {
                    return null;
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
                    'metadata' => ['retention_expired' => true],
                    'occurred_at' => now(),
                ]);

                return $path;
            }, 3);

            if ($path !== null) {
                if (! Storage::disk('local')->delete($path)) {
                    Log::warning('platform_missions.evidence_file_purge_failed', [
                        'progress_id' => $id,
                    ]);
                } else {
                    $purged++;
                }
            }
        }

        $this->info("Purged {$purged} mission evidence file(s).");

        return self::SUCCESS;
    }
}

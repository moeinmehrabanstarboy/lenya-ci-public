<?php

namespace App\Services\PlatformAdmin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class RecordRetentionRunStatus
{
    public function start(
        string $jobKey,
        bool $dryRun,
        ?int $retentionDays,
        int $batchLimit,
    ): ?int {
        if (! Schema::hasTable('platform_retention_status')) {
            return null;
        }

        return DB::transaction(function () use ($jobKey, $dryRun, $retentionDays, $batchLimit): int {
            $now = now();

            DB::table('platform_retention_status')->insertOrIgnore([
                'job_key' => $jobKey,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $run = DB::table('platform_retention_status')
                ->where('job_key', $jobKey)
                ->lockForUpdate()
                ->first(['id', 'last_run_status', 'updated_at']);

            if (! $run) {
                throw new \RuntimeException('Could not initialize platform retention status.');
            }

            if ($run->last_run_status === 'running'
                && $run->updated_at !== null
                && \Illuminate\Support\Carbon::parse((string) $run->updated_at)
                    ->greaterThan($now->copy()->subMinutes(30))) {
                throw new \RuntimeException('A retention run is already active.');
            }

            DB::table('platform_retention_status')
                ->where('id', $run->id)
                ->update([
                    'last_run_status' => 'running',
                    'last_run_mode' => $dryRun ? 'dry_run' : 'execute',
                    'last_run_started_at' => $now,
                    'last_run_finished_at' => null,
                    'last_run_selected_count' => 0,
                    'last_run_eligible_count' => 0,
                    'last_run_affected_count' => 0,
                    'last_run_failure_type' => null,
                    'retention_days' => $retentionDays,
                    'batch_limit' => $batchLimit,
                    'updated_at' => $now,
                ]);

            return (int) $run->id;
        }, attempts: 1);
    }

    public function heartbeat(?int $runId): void
    {
        if ($runId === null) {
            return;
        }

        DB::table('platform_retention_status')
            ->where('id', $runId)
            ->where('last_run_status', 'running')
            ->update(['updated_at' => now()]);
    }

    public function complete(
        ?int $runId,
        int $selectedCount,
        int $eligibleCount,
        int $affectedCount,
    ): void {
        if ($runId === null) {
            return;
        }

        $now = now();
        DB::table('platform_retention_status')
            ->where('id', $runId)
            ->update([
                'last_run_status' => 'succeeded',
                'last_run_finished_at' => $now,
                'last_run_selected_count' => max(0, $selectedCount),
                'last_run_eligible_count' => max(0, $eligibleCount),
                'last_run_affected_count' => max(0, $affectedCount),
                'last_run_failure_type' => null,
                'last_success_at' => $now,
                'last_success_selected_count' => max(0, $selectedCount),
                'last_success_eligible_count' => max(0, $eligibleCount),
                'last_success_affected_count' => max(0, $affectedCount),
                'updated_at' => $now,
            ]);
    }

    public function fail(
        ?int $runId,
        Throwable $exception,
        int $selectedCount = 0,
        int $eligibleCount = 0,
        int $affectedCount = 0,
    ): void {
        if ($runId === null) {
            return;
        }

        // Store the exception type only. Messages may contain paths, tokens or
        // provider payload fragments and must not enter platform-wide metrics.
        $failureType = mb_substr($exception::class, 0, 190, 'UTF-8');
        $now = now();

        DB::table('platform_retention_status')
            ->where('id', $runId)
            ->update([
                'last_run_status' => 'failed',
                'last_run_finished_at' => $now,
                'last_run_selected_count' => max(0, $selectedCount),
                'last_run_eligible_count' => max(0, $eligibleCount),
                'last_run_affected_count' => max(0, $affectedCount),
                'last_run_failure_type' => $failureType,
                'last_failure_at' => $now,
                'last_failure_type' => $failureType,
                'updated_at' => $now,
            ]);
    }
}

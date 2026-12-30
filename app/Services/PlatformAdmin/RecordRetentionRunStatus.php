<?php

namespace App\Services\PlatformAdmin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

final class RecordRetentionRunStatus
{
    public function start(
        string $jobKey,
        bool $dryRun,
        ?int $retentionDays,
        int $batchLimit,
    ): ?string {
        if (! Schema::hasTable('platform_retention_status')) {
            return null;
        }

        return DB::transaction(function () use ($jobKey, $dryRun, $retentionDays, $batchLimit): string {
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

            $runToken = (string) Str::uuid();

            DB::table('platform_retention_status')
                ->where('id', $run->id)
                ->update([
                    'run_token' => $runToken,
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

            return $runToken;
        }, attempts: 1);
    }

    public function heartbeat(?string $runToken): void
    {
        if ($runToken === null) {
            return;
        }

        $updated = DB::table('platform_retention_status')
            ->where('run_token', $runToken)
            ->where('last_run_status', 'running')
            ->update(['updated_at' => now()]);

        // MySQL may report zero changed rows when two heartbeats land
        // in the same DATETIME second. Confirm ownership separately before
        // treating that as a stale-worker condition.
        if ($updated !== 1 && ! DB::table('platform_retention_status')
            ->where('run_token', $runToken)
            ->where('last_run_status', 'running')
            ->exists()) {
            throw new \RuntimeException('The retention run lease is no longer owned by this worker.');
        }
    }

    public function complete(
        ?string $runToken,
        int $selectedCount,
        int $eligibleCount,
        int $affectedCount,
    ): void {
        if ($runToken === null) {
            return;
        }

        $now = now();
        DB::table('platform_retention_status')
            ->where('run_token', $runToken)
            ->where('last_run_status', 'running')
            ->update([
                'run_token' => null,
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
        ?string $runToken,
        Throwable $exception,
        int $selectedCount = 0,
        int $eligibleCount = 0,
        int $affectedCount = 0,
    ): void {
        if ($runToken === null) {
            return;
        }

        // Store the exception type only. Messages may contain paths, tokens or
        // provider payload fragments and must not enter platform-wide metrics.
        $failureType = mb_substr($exception::class, 0, 190, 'UTF-8');
        $now = now();

        DB::table('platform_retention_status')
            ->where('run_token', $runToken)
            ->where('last_run_status', 'running')
            ->update([
                'run_token' => null,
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

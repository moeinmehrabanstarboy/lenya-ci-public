<?php

namespace Tests\Feature\PlatformAdmin;

use App\Services\PlatformAdmin\RecordRetentionRunStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class RetentionRunStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_retention_run_status_keeps_last_success_and_records_failure_type_without_exception_message(): void
    {
        $recorder = app(RecordRetentionRunStatus::class);

        $successfulRunId = $recorder->start(
            'growth_tracking_events',
            true,
            365,
            1000,
        );

        $this->assertNotNull($successfulRunId);

        $recorder->complete(
            $successfulRunId,
            selectedCount: 9,
            eligibleCount: 7,
            affectedCount: 0,
        );

        $successful = DB::table('platform_retention_status')
            ->where('job_key', 'growth_tracking_events')
            ->first();

        $this->assertSame('succeeded', $successful->last_run_status);
        $this->assertSame('dry_run', $successful->last_run_mode);
        $this->assertSame(9, (int) $successful->last_success_selected_count);
        $this->assertSame(7, (int) $successful->last_success_eligible_count);
        $this->assertSame(0, (int) $successful->last_success_affected_count);
        $this->assertNotNull($successful->last_success_at);

        $failedRunId = $recorder->start(
            'growth_tracking_events',
            false,
            365,
            1000,
        );

        $recorder->fail(
            $failedRunId,
            new \RuntimeException('Sensitive path /private/storage/growth-media/tokenized-secret'),
            selectedCount: 4,
            eligibleCount: 3,
            affectedCount: 1,
        );

        $latest = DB::table('platform_retention_status')
            ->where('job_key', 'growth_tracking_events')
            ->first();

        $this->assertSame('failed', $latest->last_run_status);
        $this->assertSame('execute', $latest->last_run_mode);
        $this->assertSame(4, (int) $latest->last_run_selected_count);
        $this->assertSame(3, (int) $latest->last_run_eligible_count);
        $this->assertSame(1, (int) $latest->last_run_affected_count);
        $this->assertSame(\RuntimeException::class, $latest->last_run_failure_type);
        $this->assertSame(\RuntimeException::class, $latest->last_failure_type);
        $this->assertNotNull($latest->last_failure_at);

        // Last known good run remains available after the latest attempt fails.
        $this->assertSame($successful->last_success_at, $latest->last_success_at);
        $this->assertSame(9, (int) $latest->last_success_selected_count);
        $this->assertSame(7, (int) $latest->last_success_eligible_count);
        $this->assertSame(0, (int) $latest->last_success_affected_count);

        $this->assertArrayNotHasKey('last_failure_message', (array) $latest);
        $this->assertStringNotContainsString('tokenized-secret', json_encode((array) $latest));
    }
    public function test_start_rejects_overlapping_retention_run_within_thirty_minute_lease(): void
    {
        $recorder = app(RecordRetentionRunStatus::class);
        $runId = $recorder->start('growth_tracking_events', true, 365, 1000);
        $this->assertNotNull($runId);

        $startedAt = DB::table('platform_retention_status')
            ->where('job_key', 'growth_tracking_events')
            ->value('last_run_started_at');

        try {
            $recorder->start('growth_tracking_events', false, 365, 1000);
            $this->fail('A second retention process must not overlap an active run.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('A retention run is already active.', $exception->getMessage());
        }

        $stored = DB::table('platform_retention_status')
            ->where('job_key', 'growth_tracking_events')
            ->first();
        $this->assertSame('running', $stored->last_run_status);
        $this->assertSame('dry_run', $stored->last_run_mode);
        $this->assertSame($startedAt, $stored->last_run_started_at);
    }

    public function test_start_can_reclaim_a_retention_run_older_than_thirty_minutes(): void
    {
        $recorder = app(RecordRetentionRunStatus::class);
        $runId = $recorder->start('growth_media_assets', false, 365, 1000);
        $this->assertNotNull($runId);

        DB::table('platform_retention_status')
            ->where('job_key', 'growth_media_assets')
            ->update(['updated_at' => now()->subMinutes(31)]);

        $reclaimedRunId = $recorder->start('growth_media_assets', true, 365, 500);
        $this->assertNotSame($runId, $reclaimedRunId);

        $stored = DB::table('platform_retention_status')
            ->where('job_key', 'growth_media_assets')
            ->first();
        $this->assertSame('running', $stored->last_run_status);
        $this->assertSame('dry_run', $stored->last_run_mode);
        $this->assertSame(500, (int) $stored->batch_limit);
        $this->assertTrue(
            \Illuminate\Support\Carbon::parse((string) $stored->last_run_started_at)->greaterThan(now()->subMinutes(1)),
        );
    }

    public function test_heartbeat_keeps_a_long_retention_run_active_without_resetting_its_start_time(): void
    {
        $recorder = app(RecordRetentionRunStatus::class);
        $runId = $recorder->start('growth_tracking_events', false, 365, 1000);
        $this->assertNotNull($runId);

        $startedAt = DB::table('platform_retention_status')
            ->where('job_key', 'growth_tracking_events')
            ->value('last_run_started_at');

        DB::table('platform_retention_status')
            ->where('run_token', $runId)
            ->update(['updated_at' => now()->subMinutes(31)]);

        $recorder->heartbeat($runId);
        // Same-second heartbeat may not change DATETIME on MySQL; ownership
        // must remain valid even when the database reports zero changed rows.
        $recorder->heartbeat($runId);

        $stored = DB::table('platform_retention_status')
            ->where('run_token', $runId)
            ->first();
        $this->assertSame('running', $stored->last_run_status);
        $this->assertSame($startedAt, $stored->last_run_started_at);
        $this->assertTrue(
            \Illuminate\Support\Carbon::parse((string) $stored->updated_at)->greaterThan(now()->subMinutes(1)),
        );

        try {
            $recorder->start('growth_tracking_events', true, 365, 500);
            $this->fail('A heartbeat must keep the original retention run protected from stale-run reclamation.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('A retention run is already active.', $exception->getMessage());
        }
    }


    public function test_stale_worker_token_cannot_mutate_a_reclaimed_retention_run(): void
    {
        $recorder = app(RecordRetentionRunStatus::class);
        $oldToken = $recorder->start('growth_tracking_events', false, 365, 1000);
        $this->assertNotNull($oldToken);

        DB::table('platform_retention_status')
            ->where('job_key', 'growth_tracking_events')
            ->update(['updated_at' => now()->subMinutes(31)]);

        $newToken = $recorder->start('growth_tracking_events', true, 180, 500);
        $this->assertNotNull($newToken);
        $this->assertNotSame($oldToken, $newToken);

        try {
            $recorder->heartbeat($oldToken);
            $this->fail('A stale retention worker must lose its lease and stop before further side effects.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(
                'The retention run lease is no longer owned by this worker.',
                $exception->getMessage(),
            );
        }

        $recorder->complete(
            $oldToken,
            selectedCount: 900,
            eligibleCount: 800,
            affectedCount: 700,
        );
        $recorder->fail(
            $oldToken,
            new \RuntimeException('A stale worker must not overwrite the current run.'),
            selectedCount: 999,
            eligibleCount: 999,
            affectedCount: 999,
        );

        $stored = DB::table('platform_retention_status')
            ->where('job_key', 'growth_tracking_events')
            ->first();
        $this->assertSame($newToken, $stored->run_token);
        $this->assertSame('running', $stored->last_run_status);
        $this->assertSame('dry_run', $stored->last_run_mode);
        $this->assertSame(180, (int) $stored->retention_days);
        $this->assertSame(500, (int) $stored->batch_limit);
        $this->assertSame(0, (int) $stored->last_run_selected_count);
        $this->assertSame(0, (int) $stored->last_run_eligible_count);
        $this->assertSame(0, (int) $stored->last_run_affected_count);
        $this->assertNull($stored->last_run_finished_at);
        $this->assertNull($stored->last_run_failure_type);

        $recorder->heartbeat($newToken);
        $recorder->complete(
            $newToken,
            selectedCount: 12,
            eligibleCount: 10,
            affectedCount: 0,
        );

        $completed = DB::table('platform_retention_status')
            ->where('job_key', 'growth_tracking_events')
            ->first();
        $this->assertNull($completed->run_token);
        $this->assertSame('succeeded', $completed->last_run_status);
        $this->assertSame(12, (int) $completed->last_success_selected_count);
    }


}

<?php

namespace Tests\Feature\Queue;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class QueueAfterCommitDispatchTest extends TestCase
{
    use DatabaseMigrations;

    public function test_database_jobs_are_dispatched_only_after_commit_and_discarded_on_rollback(): void
    {
        config([
            'queue.default' => 'database',
            'queue.connections.database.after_commit' => true,
        ]);

        $this->assertDatabaseCount('jobs', 0);

        DB::transaction(function (): void {
            dispatch(new QueueAfterCommitProbeJob());

            $this->assertDatabaseCount('jobs', 0);
        });

        $this->assertDatabaseCount('jobs', 1);

        try {
            DB::transaction(function (): void {
                dispatch(new QueueAfterCommitProbeJob());

                $this->assertDatabaseCount('jobs', 1);

                throw new RuntimeException('Roll back the transaction and its queued job.');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Roll back the transaction and its queued job.', $exception->getMessage());
        }

        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_all_supported_async_queue_drivers_default_to_after_commit_dispatch(): void
    {
        foreach (['database', 'beanstalkd', 'sqs', 'redis'] as $connection) {
            $this->assertTrue(
                config("queue.connections.{$connection}.after_commit"),
                "Queue connection [{$connection}] must defer jobs until the transaction commits.",
            );
        }
    }
}

final class QueueAfterCommitProbeJob implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        // The test observes the database queue row; no worker execution is needed.
    }
}

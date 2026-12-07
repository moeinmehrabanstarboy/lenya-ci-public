<?php

namespace Tests\Feature\Queue;

use App\Jobs\ApplySmsDeliveryReportJob;
use App\Jobs\CreateDataExportJob;
use App\Jobs\SendSmsJob;
use App\Jobs\SendWebhookDeliveryJob;
use App\Jobs\ProcessDataImportJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class QueueAfterCommitDispatchTest extends TestCase
{
    public function test_database_jobs_are_dispatched_only_after_commit_and_discarded_on_rollback(): void
    {
        config([
            'queue.default' => 'database',
            'queue.connections.database.after_commit' => true,
        ]);

        if (! Schema::hasTable('jobs')) {
            $this->artisan('migrate', ['--force' => true]);
        }

        DB::table('jobs')->delete();

        try {
            $this->assertDatabaseCount('jobs', 0);

            DB::transaction(function (): void {
                dispatch(new QueueAfterCommitProbeJob);

                $this->assertDatabaseCount('jobs', 0);
            });

            $this->assertDatabaseCount('jobs', 1);

            try {
                DB::transaction(function (): void {
                    dispatch(new QueueAfterCommitProbeJob);

                    $this->assertDatabaseCount('jobs', 1);

                    throw new RuntimeException('Roll back the transaction and its queued job.');
                });
            } catch (RuntimeException $exception) {
                $this->assertSame('Roll back the transaction and its queued job.', $exception->getMessage());
            }

            $this->assertDatabaseCount('jobs', 1);
        } finally {
            DB::table('jobs')->delete();
        }
    }

    public function test_async_reservation_expiry_exceeds_the_longest_supported_job_timeout(): void
    {
        $longestJobTimeout = max(
            (new CreateDataExportJob(1))->timeout,
            (new ProcessDataImportJob(1))->timeout,
        );

        foreach (['database', 'beanstalkd', 'redis'] as $connection) {
            $this->assertGreaterThan(
                $longestJobTimeout,
                config("queue.connections.{$connection}.retry_after"),
                "Queue connection [{$connection}] must keep a job reserved longer than its maximum execution timeout.",
            );
        }
    }

    public function test_financial_due_reminders_run_frequently_enough_for_workspace_local_timezones(): void
    {
        $event = collect(Schedule::events())->first(
            static fn ($scheduled): bool => str_contains(
                (string) $scheduled->command,
                'financial:send-due-reminders',
            ),
        );

        $this->assertNotNull($event);
        $this->assertSame('*/15 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(14, $event->expiresAt);
    }

    public function test_recovery_dispatches_do_not_enqueue_duplicate_delivery_jobs_for_the_same_record(): void
    {
        config([
            'queue.default' => 'database',
            'queue.connections.database.after_commit' => true,
            'cache.default' => 'array',
        ]);

        if (! Schema::hasTable('jobs')) {
            $this->artisan('migrate', ['--force' => true]);
        }

        DB::table('jobs')->delete();

        try {
            SendSmsJob::dispatch(701);
            SendSmsJob::dispatch(701);
            SendSmsJob::dispatch(702);

            SendWebhookDeliveryJob::dispatch(801);
            SendWebhookDeliveryJob::dispatch(801);
            SendWebhookDeliveryJob::dispatch(802);

            ApplySmsDeliveryReportJob::dispatch('provider-message-901');
            ApplySmsDeliveryReportJob::dispatch('provider-message-901');
            ApplySmsDeliveryReportJob::dispatch('provider-message-902');

            $this->assertSame(
                6,
                DB::table('jobs')->count(),
                'A duplicate active delivery job must be suppressed while different records remain independently dispatchable.',
            );
        } finally {
            DB::table('jobs')->delete();
        }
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

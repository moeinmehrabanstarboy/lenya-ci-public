<?php

namespace Tests\Feature\PlatformAdmin;

use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PrunePlatformIntelligenceEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_counts_expired_events_without_deleting_them_and_records_the_run(): void
    {
        $this->createEvent(now()->subDays(181));
        $this->createEvent(now()->subDays(182));
        $this->createEvent(now()->subDays(10));

        $exitCode = Artisan::call('intelligence:prune-events', [
            '--days' => '180',
            '--batch' => '100',
            '--dry-run' => true,
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertDatabaseCount('platform_intelligence_events', 3);

        $run = DB::table('platform_retention_status')
            ->where('job_key', 'platform_intelligence_events')
            ->first();

        $this->assertNotNull($run);
        $this->assertSame('succeeded', $run->last_run_status);
        $this->assertSame('dry_run', $run->last_run_mode);
        $this->assertSame(180, (int) $run->retention_days);
        $this->assertSame(100, (int) $run->batch_limit);
        $this->assertSame(2, (int) $run->last_run_selected_count);
        $this->assertSame(2, (int) $run->last_run_eligible_count);
        $this->assertSame(0, (int) $run->last_run_affected_count);
        $this->assertNull($run->run_token);
    }

    public function test_execute_prunes_expired_events_in_batches_and_preserves_recent_events(): void
    {
        $expiredCount = 104;
        for ($index = 0; $index < $expiredCount; $index++) {
            $this->createEvent(now()->subDays(181)->subSeconds($index));
        }
        $this->createEvent(now()->subDays(10));

        $exitCode = Artisan::call('intelligence:prune-events', [
            '--days' => '180',
            '--batch' => '100',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertDatabaseCount('platform_intelligence_events', 1);
        $this->assertSame(
            1,
            DB::table('platform_intelligence_events')
                ->where('occurred_at', '>', now()->subDays(11))
                ->count(),
        );

        $run = DB::table('platform_retention_status')
            ->where('job_key', 'platform_intelligence_events')
            ->first();

        $this->assertNotNull($run);
        $this->assertSame('succeeded', $run->last_run_status);
        $this->assertSame('execute', $run->last_run_mode);
        $this->assertSame($expiredCount, (int) $run->last_run_selected_count);
        $this->assertSame($expiredCount, (int) $run->last_run_eligible_count);
        $this->assertSame($expiredCount, (int) $run->last_run_affected_count);
        $this->assertNull($run->run_token);
    }

    private function createEvent(DateTimeInterface $occurredAt): void
    {
        DB::table('platform_intelligence_events')->insert([
            'event_uuid' => (string) Str::uuid(),
            'event_name' => 'module.viewed',
            'source' => 'web',
            'occurred_at' => $occurredAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PlatformAdmin\PlatformAdminCapacityMetrics;
use App\Services\PlatformAdmin\RecordRetentionRunStatus;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Str;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class PlatformAdminCapacityMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_capacity_metrics_report_multi_limited_and_unsubscribed_tenants_without_double_counting(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();

        $subscription = $tenant->subscription()->firstOrFail();
        $subscription->update([
            'plan_id' => $growth->getKey(),
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'ends_at' => null,
        ]);
        app(CurrentTenant::class)->set($tenant);

        $createWorkspace = app(CreateBusinessWorkspace::class);
        $firstWorkspace = $createWorkspace->execute(
            $owner,
            ['name' => 'Capacity branch one'],
            ['name' => 'Capacity organization one', 'business_type' => 'retail'],
        );
        $secondWorkspace = $createWorkspace->execute(
            $owner,
            ['name' => 'Capacity branch two'],
            ['name' => 'Capacity organization two', 'business_type' => 'retail'],
        );

        $metrics = app(PlatformAdminCapacityMetrics::class)->overview();
        $capacity = $metrics['workspace_capacity'];

        $this->assertSame(1, $capacity['tenants_with_business_workspaces']);
        $this->assertSame(1, $capacity['configured_tenants']);
        $this->assertSame(0, $capacity['unconfigured_tenants']);
        $this->assertSame(2, $capacity['total_business_workspaces']);
        $this->assertSame(2, $capacity['within_base_plan_capacity']);
        $this->assertSame(0, $capacity['over_quota_workspaces']);
        $this->assertSame(0, $capacity['tenants_over_quota']);
        $this->assertSame(2, $capacity['by_plan']['growth']['workspaces']);
        $this->assertSame(2, $capacity['by_plan']['growth']['within_capacity']);
        $this->assertSame(0, $capacity['by_plan']['growth']['over_quota']);

        // Model a legacy tenant whose existing workspaces exceed its current base plan.
        $subscription->update(['plan_id' => $businessPlan->getKey()]);
        $metrics = app(PlatformAdminCapacityMetrics::class)->overview();
        $capacity = $metrics['workspace_capacity'];

        $this->assertSame(1, $capacity['tenants_with_business_workspaces']);
        $this->assertSame(1, $capacity['configured_tenants']);
        $this->assertSame(2, $capacity['total_business_workspaces']);
        $this->assertSame(1, $capacity['within_base_plan_capacity']);
        $this->assertSame(1, $capacity['over_quota_workspaces']);
        $this->assertSame(1, $capacity['tenants_over_quota']);
        $this->assertSame(2, $capacity['by_plan']['business']['workspaces']);
        $this->assertSame(1, $capacity['by_plan']['business']['within_capacity']);
        $this->assertSame(1, $capacity['by_plan']['business']['over_quota']);

        // Expired subscriptions remain visible as unassigned capacity, rather than disappearing.
        $subscription->update([
            'status' => 'expired',
            'ends_at' => now()->subMinute(),
        ]);
        $metrics = app(PlatformAdminCapacityMetrics::class)->overview();
        $capacity = $metrics['workspace_capacity'];

        $this->assertSame(1, $capacity['tenants_with_business_workspaces']);
        $this->assertSame(1, $capacity['tenants_without_active_subscription']);
        $this->assertSame(0, $capacity['configured_tenants']);
        $this->assertSame(0, $capacity['unconfigured_tenants']);
        $this->assertSame(2, $capacity['total_business_workspaces']);
        $this->assertSame(0, $capacity['within_base_plan_capacity']);
        $this->assertSame(0, $capacity['over_quota_workspaces']);
        $this->assertSame((int) $firstWorkspace->getKey(), (int) DB::table('workspaces')
            ->where('tenant_id', $tenant->getKey())
            ->where('name', 'Capacity branch one')
            ->value('id'));
        $this->assertSame((int) $secondWorkspace->getKey(), (int) DB::table('workspaces')
            ->where('tenant_id', $tenant->getKey())
            ->where('name', 'Capacity branch two')
            ->value('id'));
    }

    public function test_platform_capacity_reports_payment_health_as_currency_separated_aggregates_only(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'Billing metrics tenant',
            'created_by' => $owner->getKey(),
        ]);
        $plan = Plan::query()->where('code', 'business')->firstOrFail();

        Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'stripe',
            'status' => 'paid',
            'amount' => 1299,
            'tax_amount' => 99,
            'currency' => 'EUR',
            'billing_interval' => 'month',
            'paid_at' => now()->subDay(),
        ]);

        Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'status' => 'pending',
            'amount' => 250000,
            'tax_amount' => 0,
            'currency' => 'IRR',
            'billing_interval' => 'month',
        ]);
        $pendingId = (int) DB::table('payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('provider', 'vandar')
            ->where('status', 'pending')
            ->value('id');
        DB::table('payments')->where('id', $pendingId)->update([
            'provider_withdrawal_id' => 'vandar-withdrawal-health-fixture',
            'created_at' => now()->subMinutes(45),
        ]);

        Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'status' => 'gateway_unknown',
            'amount' => 250000,
            'tax_amount' => 0,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'created_at' => now()->subMinutes(40),
            'updated_at' => now()->subMinutes(40),
        ]);

        $gatewayUnknownId = (int) DB::table('payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('provider', 'vandar')
            ->where('status', 'gateway_unknown')
            ->value('id');
        DB::table('payments')->where('id', $gatewayUnknownId)->update([
            'created_at' => now()->subMinutes(45),
            'updated_at' => now()->subMinutes(45),
        ]);

        Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'status' => 'canceled',
            'amount' => 250000,
            'tax_amount' => 0,
            'currency' => 'IRR',
            'billing_interval' => 'month',
            'tax_snapshot' => [
                'vandar_cancel_requested' => true,
                'vandar_cancel_requested_at' => now()->subMinutes(31)->toIso8601String(),
                'vandar_track_id' => 'vandar-cancel-health-fixture',
            ],
        ]);

        // A terminal canceled payment without the durable cancellation-request marker
        // is not part of the reconciliation backlog.
        Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'status' => 'canceled',
            'amount' => 250000,
            'tax_amount' => 0,
            'currency' => 'IRR',
            'billing_interval' => 'month',
        ]);

        Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'stripe',
            'status' => 'failed',
            'amount' => 500,
            'tax_amount' => 0,
            'currency' => 'USD',
            'billing_interval' => 'month',
        ]);

        Payment::query()->create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->getKey(),
            'provider' => 'vandar',
            'status' => 'refund_failed',
            'amount' => 250000,
            'tax_amount' => 0,
            'currency' => 'IRR',
            'billing_interval' => 'month',
        ]);

        $webhookNow = now();
        DB::table('payment_webhook_events')->insert([
            [
                'provider' => 'stripe',
                'event_id' => 'evt-unprocessed-old',
                'event_type' => 'invoice.paid',
                'processed_at' => null,
                'created_at' => $webhookNow->copy()->subMinutes(20),
                'updated_at' => $webhookNow->copy()->subMinutes(20),
            ],
            [
                'provider' => 'stripe',
                'event_id' => 'evt-unprocessed-recent',
                'event_type' => 'customer.subscription.updated',
                'processed_at' => null,
                'created_at' => $webhookNow->copy()->subMinutes(5),
                'updated_at' => $webhookNow->copy()->subMinutes(5),
            ],
            [
                'provider' => 'stripe',
                'event_id' => 'evt-already-processed',
                'event_type' => 'invoice.payment_failed',
                'processed_at' => $webhookNow->copy()->subMinutes(40),
                'created_at' => $webhookNow->copy()->subMinutes(45),
                'updated_at' => $webhookNow->copy()->subMinutes(40),
            ],
        ]);

        $metrics = app(PlatformAdminCapacityMetrics::class)->overview();
        $payments = $metrics['payments'];

        $this->assertSame(1, $payments['pending_older_than_30m']);
        $this->assertSame(1, $payments['gateway_unknown_older_than_30m']);
        $this->assertSame(2, $payments['vandar_withdrawals_awaiting_reconciliation']);
        $this->assertSame(1, $payments['failed_last_30d']);
        $this->assertSame(1, $payments['refund_review']);
        $this->assertNotNull($payments['last_paid_at']);
        $this->assertSame(1, $payments['unprocessed_webhook_events_older_than_15m']);
        $this->assertSame([
            ['provider' => 'stripe', 'event_count' => 2],
        ], $payments['unprocessed_webhook_events_by_provider']);

        $groups = collect($payments['by_provider_currency_status'])
            ->keyBy(fn (array $row): string => $row['provider'].'|'.$row['currency'].'|'.$row['status']);

        $this->assertSame('1299', $groups['stripe|EUR|paid']['total_amount_minor']);
        $this->assertSame('99', $groups['stripe|EUR|paid']['total_tax_minor']);
        $this->assertSame('250000', $groups['vandar|IRR|pending']['total_amount_minor']);
        $this->assertSame('250000', $groups['vandar|IRR|refund_failed']['total_amount_minor']);
        $this->assertSame('250000', $groups['vandar|IRR|gateway_unknown']['total_amount_minor']);
        $this->assertSame('500000', $groups['vandar|IRR|canceled']['total_amount_minor']);
        $this->assertCount(6, $groups);

        $this->assertSame([
            'pending_older_than_30m',
            'gateway_unknown_older_than_30m',
            'vandar_withdrawals_awaiting_reconciliation',
            'failed_last_30d',
            'refund_review',
            'last_paid_at',
            'by_provider_currency_status',
            'unprocessed_webhook_events_older_than_15m',
            'unprocessed_webhook_events_by_provider',
        ], array_keys($payments));
        foreach ($payments['by_provider_currency_status'] as $group) {
            $this->assertArrayNotHasKey('tenant_id', $group);
            $this->assertArrayNotHasKey('payment_id', $group);
            $this->assertArrayNotHasKey('provider_payment_id', $group);
            $this->assertArrayNotHasKey('invoice_number', $group);
        }
        foreach ($payments['unprocessed_webhook_events_by_provider'] as $group) {
            $this->assertArrayNotHasKey('event_id', $group);
            $this->assertArrayNotHasKey('event_type', $group);
            $this->assertArrayNotHasKey('tenant_id', $group);
        }
    }

    public function test_growth_retention_overview_marks_running_jobs_with_missing_heartbeat_as_stale(): void
    {
        $recorder = app(RecordRetentionRunStatus::class);
        $runToken = $recorder->start('platform_intelligence_events', false, 180, 500);
        $run = DB::table('platform_retention_status')
            ->where('job_key', 'platform_intelligence_events')
            ->firstOrFail();

        $this->assertSame($runToken, $run->run_token);

        DB::table('platform_retention_status')
            ->where('id', $run->id)
            ->update(['updated_at' => null]);

        $metrics = app(PlatformAdminCapacityMetrics::class)->overview();

        $this->assertSame('running', $metrics['retention_runs']['intelligence']['last_run_status']);
        $this->assertTrue($metrics['retention_runs']['intelligence']['is_stale']);
        $this->assertNull(DB::table('platform_retention_status')
            ->where('id', $run->id)
            ->value('updated_at'), 'Reading platform metrics must not mutate retention worker state.');
    }

    public function test_growth_retention_overview_reports_aggregate_cutoff_counts_without_private_identifiers(): void
    {
        config(['growth.tracking.retention_days' => 365]);
        $this->travelTo(now()->startOfSecond());

        $now = now();
        DB::table('growth_tracking_events')->insert([
            [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'page_view',
                'visitor_key' => hash('sha256', 'retention-old-visitor'),
                'occurred_at' => $now->copy()->subDays(366),
                'created_at' => $now->copy()->subDays(366),
                'updated_at' => $now->copy()->subDays(366),
            ],
            [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'page_view',
                'visitor_key' => hash('sha256', 'retention-boundary-visitor'),
                'occurred_at' => $now->copy()->subDays(365),
                'created_at' => $now->copy()->subDays(365),
                'updated_at' => $now->copy()->subDays(365),
            ],
            [
                'event_uuid' => (string) Str::uuid(),
                'event_name' => 'page_view',
                'visitor_key' => hash('sha256', 'retention-recent-visitor'),
                'occurred_at' => $now->copy()->subDays(10),
                'created_at' => $now->copy()->subDays(10),
                'updated_at' => $now->copy()->subDays(10),
            ],
        ]);

        DB::table('growth_media_assets')->insert([
            [
                'disk' => 'local',
                'path' => 'growth/media/retention-expired.png',
                'original_name' => 'retention-expired.png',
                'mime_type' => 'image/png',
                'size_bytes' => 100,
                'sha256' => hash('sha256', 'expired-media'),
                'retention_until' => $now->copy()->subDay(),
                'created_at' => $now->copy()->subYear(),
                'updated_at' => $now->copy()->subYear(),
            ],
            [
                'disk' => 'local',
                'path' => 'growth/media/retention-boundary.png',
                'original_name' => 'retention-boundary.png',
                'mime_type' => 'image/png',
                'size_bytes' => 120,
                'sha256' => hash('sha256', 'boundary-media'),
                'retention_until' => $now,
                'created_at' => $now->copy()->subYear(),
                'updated_at' => $now->copy()->subYear(),
            ],
            [
                'disk' => 'local',
                'path' => 'growth/media/retention-no-expiry.png',
                'original_name' => 'retention-no-expiry.png',
                'mime_type' => 'image/png',
                'size_bytes' => 140,
                'sha256' => hash('sha256', 'no-expiry-media'),
                'retention_until' => null,
                'created_at' => $now->copy()->subMonth(),
                'updated_at' => $now->copy()->subMonth(),
            ],
        ]);

        $retentionRuns = app(RecordRetentionRunStatus::class);
        $trackingRun = $retentionRuns->start('growth_tracking_events', true, 365, 1000);
        $retentionRuns->complete($trackingRun, 1, 1, 0);

        $mediaRun = $retentionRuns->start('growth_media_assets', false, null, 100);
        $retentionRuns->fail(
            $mediaRun,
            new \RuntimeException('Private media path must not be exposed in platform dashboard.'),
            3,
            1,
            0,
        );

        $intelligenceRun = $retentionRuns->start('platform_intelligence_events', false, 180, 500);
        $retentionRuns->complete($intelligenceRun, 12, 12, 12);

        $metrics = app(PlatformAdminCapacityMetrics::class)->overview();
        $growth = $metrics['growth_retention'];

        $this->assertSame(365, $growth['tracking']['retention_days']);
        $this->assertSame(3, $growth['tracking']['total_events']);
        $this->assertSame(1, $growth['tracking']['expired_events']);
        $this->assertSame($now->copy()->subDays(365)->toIso8601String(), $growth['tracking']['cutoff_at']);
        $this->assertSame(3, $growth['media']['total_assets']);
        $this->assertSame(2, $growth['media']['expired_by_policy_date']);

        $this->assertSame([
            'retention_days',
            'cutoff_at',
            'total_events',
            'expired_events',
        ], array_keys($growth['tracking']));
        $this->assertSame([
            'total_assets',
            'expired_by_policy_date',
        ], array_keys($growth['media']));
        $this->assertArrayNotHasKey('tenant_id', $growth);
        $this->assertArrayNotHasKey('visitor_key', $growth['tracking']);
        $this->assertArrayNotHasKey('path', $growth['media']);
        $this->assertArrayNotHasKey('sha256', $growth['media']);

        $trackingRunSummary = $metrics['retention_runs']['tracking'];
        $this->assertSame('succeeded', $trackingRunSummary['last_run_status']);
        $this->assertSame('dry_run', $trackingRunSummary['last_run_mode']);
        $this->assertSame(0, $trackingRunSummary['last_run_affected_count']);
        $this->assertNotNull($trackingRunSummary['last_success_at']);

        $mediaRunSummary = $metrics['retention_runs']['media'];
        $this->assertSame('failed', $mediaRunSummary['last_run_status']);
        $this->assertSame('RuntimeException', $mediaRunSummary['last_failure_type']);
        $this->assertSame(3, $mediaRunSummary['last_run_selected_count']);
        $this->assertArrayNotHasKey('last_failure_message', $mediaRunSummary);
        $this->assertArrayNotHasKey('path', $mediaRunSummary);

        $intelligenceRunSummary = $metrics['retention_runs']['intelligence'];
        $this->assertSame('succeeded', $intelligenceRunSummary['last_run_status']);
        $this->assertSame('execute', $intelligenceRunSummary['last_run_mode']);
        $this->assertSame(12, $intelligenceRunSummary['last_run_selected_count']);
        $this->assertSame(12, $intelligenceRunSummary['last_run_affected_count']);
        $this->assertNotNull($intelligenceRunSummary['last_success_at']);
        $this->assertArrayNotHasKey('last_failure_message', $intelligenceRunSummary);

        $this->travelBack();
    }

    public function test_growth_retention_overview_marks_stale_running_jobs_without_mutating_them(): void
    {
        $recorder = app(RecordRetentionRunStatus::class);
        $staleRunToken = $recorder->start('growth_tracking_events', false, 365, 1000);
        $staleRun = DB::table('platform_retention_status')
            ->where('job_key', 'growth_tracking_events')
            ->firstOrFail();
        $this->assertSame($staleRunToken, $staleRun->run_token);

        DB::table('platform_retention_status')
            ->where('id', $staleRun->id)
            ->update([
                'last_run_started_at' => now()->subMinutes(31),
                'updated_at' => now()->subMinutes(31),
            ]);

        $freshRunToken = $recorder->start('growth_media_assets', true, null, 100);
        $freshRun = DB::table('platform_retention_status')
            ->where('job_key', 'growth_media_assets')
            ->firstOrFail();
        $this->assertSame($freshRunToken, $freshRun->run_token);

        // A long-running process with an old start time but a recent heartbeat
        // is healthy and must not be reported as stale.
        DB::table('platform_retention_status')
            ->where('id', $freshRun->id)
            ->update(['last_run_started_at' => now()->subMinutes(45)]);
        $recorder->heartbeat($freshRunToken);

        $metrics = app(PlatformAdminCapacityMetrics::class)->overview();
        $this->assertSame('running', $metrics['retention_runs']['tracking']['last_run_status']);
        $this->assertTrue($metrics['retention_runs']['tracking']['is_stale']);
        $this->assertSame('running', $metrics['retention_runs']['media']['last_run_status']);
        $this->assertFalse($metrics['retention_runs']['media']['is_stale']);

        $this->assertDatabaseHas('platform_retention_status', [
            'id' => $staleRun->id,
            'last_run_status' => 'running',
        ]);
        $this->assertDatabaseHas('platform_retention_status', [
            'id' => $freshRun->id,
            'last_run_status' => 'running',
        ]);
    }

    public function test_platform_capacity_reports_database_queue_and_failed_jobs_as_safe_aggregates(): void
    {
        config([
            'queue.default' => 'database',
            'queue.failed.driver' => 'database-uuids',
        ]);

        $now = now()->getTimestamp();
        DB::table('jobs')->insert([
            [
                'queue' => 'default',
                'payload' => '{"tenant_id":17,"secret":"must-not-be-returned"}',
                'attempts' => 0,
                'reserved_at' => null,
                'available_at' => $now - 1200,
                'created_at' => $now - 1500,
            ],
            [
                'queue' => 'default',
                'payload' => '{"private":"queued"}',
                'attempts' => 0,
                'reserved_at' => null,
                'available_at' => $now - 60,
                'created_at' => $now - 120,
            ],
            [
                'queue' => 'default',
                'payload' => '{"private":"reserved"}',
                'attempts' => 1,
                'reserved_at' => $now - 300,
                'available_at' => $now - 900,
                'created_at' => $now - 1200,
            ],
            [
                'queue' => 'default',
                'payload' => '{"private":"delayed"}',
                'attempts' => 0,
                'reserved_at' => null,
                'available_at' => $now + 300,
                'created_at' => $now,
            ],
        ]);

        // Reuse the exact stored timestamp; avoid a wall-clock race in the assertion.
        $lastFailedAt = now()->subHour()->startOfSecond();

        DB::table('failed_jobs')->insert([
            [
                'uuid' => (string) Str::uuid(),
                'connection' => 'database',
                'queue' => 'default',
                'payload' => '{"secret":"failed-payload-secret"}',
                'exception' => 'SensitiveException with customer data',
                'failed_at' => $lastFailedAt,
            ],
            [
                'uuid' => (string) Str::uuid(),
                'connection' => 'database',
                'queue' => 'default',
                'payload' => '{"secret":"old-failed-payload"}',
                'exception' => 'OldSensitiveException',
                'failed_at' => now()->subDays(2),
            ],
        ]);

        $queue = app(PlatformAdminCapacityMetrics::class)->overview()['queue'];

        $this->assertSame('database', $queue['driver']);
        $this->assertTrue($queue['database_queue_available']);
        $this->assertSame(2, $queue['pending_jobs']);
        $this->assertSame(1, $queue['pending_older_than_15m']);
        $this->assertSame(1, $queue['reserved_jobs']);
        $this->assertSame(1, $queue['delayed_jobs']);
        $this->assertTrue($queue['failed_jobs_available']);
        $this->assertSame(2, $queue['failed_jobs_total']);
        $this->assertSame(1, $queue['failed_last_24h']);
        $this->assertSame($lastFailedAt->toDateTimeString(), $queue['last_failed_at']);
        $this->assertStringNotContainsString('must-not-be-returned', json_encode($queue));
        $this->assertStringNotContainsString('failed-payload-secret', json_encode($queue));
        $this->assertStringNotContainsString('SensitiveException', json_encode($queue));
        $this->assertArrayNotHasKey('payload', $queue);
        $this->assertArrayNotHasKey('exception', $queue);
        $this->assertArrayNotHasKey('tenant_id', $queue);
    }

    public function test_platform_capacity_uses_configured_database_queue_and_failed_job_tables(): void
    {
        config([
            'database.connections.queue_metrics_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        Schema::connection('queue_metrics_test')->create('queue_metrics_jobs', function ($table): void {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedSmallInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        Schema::connection('queue_metrics_test')->create('queue_metrics_failed_jobs', function ($table): void {
            $table->id();
            $table->string('uuid')->unique();
            $table->string('connection');
            $table->string('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });

        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => 'queue_metrics_test',
            'queue.connections.database.table' => 'queue_metrics_jobs',
            'queue.failed.driver' => 'database-uuids',
            'queue.failed.database' => 'queue_metrics_test',
            'queue.failed.table' => 'queue_metrics_failed_jobs',
        ]);

        $now = now()->getTimestamp();
        DB::connection('queue_metrics_test')->table('queue_metrics_jobs')->insert([
            'queue' => 'default',
            'payload' => '{"secret":"custom-queue-payload"}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $now - 1200,
            'created_at' => $now - 1200,
        ]);
        DB::connection('queue_metrics_test')->table('queue_metrics_failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{"secret":"custom-failed-payload"}',
            'exception' => 'PrivateCustomQueueException',
            'failed_at' => now()->subMinutes(20),
        ]);

        $queue = app(PlatformAdminCapacityMetrics::class)->overview()['queue'];

        $this->assertTrue($queue['database_queue_available']);
        $this->assertSame(1, $queue['pending_jobs']);
        $this->assertSame(1, $queue['pending_older_than_15m']);
        $this->assertTrue($queue['failed_jobs_available']);
        $this->assertSame(1, $queue['failed_jobs_total']);
        $this->assertSame(1, $queue['failed_last_24h']);
        $this->assertStringNotContainsString('custom-queue-payload', json_encode($queue));
        $this->assertStringNotContainsString('PrivateCustomQueueException', json_encode($queue));
    }

    public function test_platform_capacity_fails_closed_for_unconfigured_queue_connections(): void
    {
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => 'queue_connection_that_does_not_exist',
            'queue.failed.driver' => 'database-uuids',
            'queue.failed.database' => 'failed_connection_that_does_not_exist',
        ]);

        $queue = app(PlatformAdminCapacityMetrics::class)->overview()['queue'];

        $this->assertFalse($queue['database_queue_available']);
        $this->assertNull($queue['pending_jobs']);
        $this->assertNull($queue['pending_older_than_15m']);
        $this->assertNull($queue['reserved_jobs']);
        $this->assertNull($queue['delayed_jobs']);
        $this->assertFalse($queue['failed_jobs_available']);
        $this->assertNull($queue['failed_jobs_total']);
        $this->assertNull($queue['failed_last_24h']);
        $this->assertNull($queue['last_failed_at']);
    }

    public function test_platform_capacity_does_not_report_external_queue_as_an_empty_database_queue(): void
    {
        config(['queue.default' => 'redis']);

        $queue = app(PlatformAdminCapacityMetrics::class)->overview()['queue'];

        $this->assertSame('redis', $queue['driver']);
        $this->assertFalse($queue['database_queue_available']);
        $this->assertNull($queue['pending_jobs']);
        $this->assertNull($queue['pending_older_than_15m']);
        $this->assertNull($queue['reserved_jobs']);
        $this->assertNull($queue['delayed_jobs']);
    }

    public function test_platform_capacity_metrics_include_stored_and_reserved_tenant_storage(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growth->getKey(),
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'ends_at' => null,
        ]);

        $workspace = $tenant->personalWorkspace()->firstOrFail();
        $base = [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'created_by' => $owner->getKey(),
            'source_type' => 'ai_knowledge_source',
            'source_id' => null,
            'disk' => 'local',
            'created_at' => now(),
            'updated_at' => now(),
        ];

        DB::table('tenant_storage_files')->insert([
            ...$base,
            'path' => 'ai-knowledge/'.$tenant->getKey().'/'.$workspace->getKey().'/capacity-stored.txt.enc',
            'size_bytes' => 500000000,
            'status' => 'stored',
        ]);
        DB::table('tenant_storage_files')->insert([
            ...$base,
            'path' => 'ai-knowledge/'.$tenant->getKey().'/'.$workspace->getKey().'/capacity-reserved.txt.enc',
            'size_bytes' => 100000000,
            'status' => 'reserved',
            'reservation_expires_at' => now()->addMinutes(15),
        ]);

        $metrics = app(PlatformAdminCapacityMetrics::class)->overview();

        $this->assertSame(1, $metrics['subscriptions']['active']);
        $this->assertSame(1, $metrics['workspace_memberships']);
        $this->assertSame(600000000, $metrics['storage']['total_used_bytes']);
        $this->assertSame(600000000, $metrics['storage']['metered_used_bytes']);
        $this->assertSame(524288000, $metrics['storage']['configured_quota_bytes']);
        $this->assertSame(1, $metrics['storage']['over_quota_tenants']);
        $this->assertSame(1, $metrics['storage']['tenants_with_usage']);
        $this->assertGreaterThan(100, $metrics['storage']['percent_used']);
    }

    public function test_capacity_aggregations_remain_per_tenant_for_legacy_duplicate_subscription_rows(): void
    {
        $connection = 'legacy_capacity_metrics';
        config([
            "database.connections.{$connection}" => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        $schema = Schema::connection($connection);
        $schema->create('tenants', fn ($table) => $table->id());
        $schema->create('plans', function ($table): void {
            $table->id();
            $table->string('code');
        });
        $schema->create('subscriptions', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('plan_id');
            $table->string('status', 30);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
        });
        $schema->create('workspaces', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('type', 30);
        });
        $schema->create('plan_entitlements', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->string('feature_key', 100);
            $table->text('value');
        });
        $schema->create('tenant_storage_files', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('status', 30);
            $table->unsignedBigInteger('size_bytes');
        });

        $schema->getConnection()->table('tenants')->insert([['id' => 1], ['id' => 2]]);
        $schema->getConnection()->table('plans')->insert([
            ['id' => 1, 'code' => 'growth'],
            ['id' => 2, 'code' => 'business'],
        ]);
        $now = now();
        $schema->getConnection()->table('subscriptions')->insert([
            ['id' => 1, 'tenant_id' => 1, 'plan_id' => 1, 'status' => 'active', 'starts_at' => $now->copy()->subDays(2), 'ends_at' => null, 'cancel_at_period_end' => false],
            ['id' => 2, 'tenant_id' => 1, 'plan_id' => 2, 'status' => 'active', 'starts_at' => $now->copy()->subHours(2), 'ends_at' => null, 'cancel_at_period_end' => false],
            ['id' => 3, 'tenant_id' => 2, 'plan_id' => 1, 'status' => 'active', 'starts_at' => $now->copy()->subDays(2), 'ends_at' => null, 'cancel_at_period_end' => false],
            ['id' => 4, 'tenant_id' => 2, 'plan_id' => 2, 'status' => 'active', 'starts_at' => $now->copy()->subHours(2), 'ends_at' => null, 'cancel_at_period_end' => false],
        ]);
        $schema->getConnection()->table('workspaces')->insert([
            ['id' => 1, 'tenant_id' => 1, 'type' => 'business'],
        ]);
        $schema->getConnection()->table('plan_entitlements')->insert([
            ['id' => 1, 'plan_id' => 1, 'feature_key' => 'business_workspaces', 'value' => '{"mode":"limited","limit":3}'],
            ['id' => 2, 'plan_id' => 2, 'feature_key' => 'business_workspaces', 'value' => '{"mode":"limited","limit":1}'],
        ]);
        $schema->getConnection()->table('tenant_storage_files')->insert([
            ['tenant_id' => 1, 'status' => 'stored', 'size_bytes' => 500000000],
            ['tenant_id' => 1, 'status' => 'reserved', 'size_bytes' => 100000000],
            ['tenant_id' => 2, 'status' => 'stored', 'size_bytes' => 1000000],
        ]);

        $originalDefault = config('database.default');
        DB::setDefaultConnection($connection);
        config(['database.default' => $connection]);
        Schema::clearResolvedInstance('db.schema');

        try {
            $this->assertTrue(Schema::hasTable('subscriptions'));
            $this->assertTrue(Schema::hasTable('plan_entitlements'));

            $metrics = app(PlatformAdminCapacityMetrics::class)->overview();

            $this->assertSame(4, $metrics['subscriptions']['active']);
            $this->assertSame(2, $metrics['workspace_capacity']['tenants_with_multiple_active_subscriptions']);
            $this->assertSame(1, $metrics['workspace_capacity']['tenants_with_business_workspaces']);
            $this->assertSame(1, $metrics['workspace_capacity']['total_business_workspaces']);
            $this->assertSame(1, $metrics['workspace_capacity']['configured_tenants']);
            $this->assertSame(1, $metrics['workspace_capacity']['by_plan']['business']['tenants']);
            $this->assertSame(601000000, $metrics['storage']['total_used_bytes']);
            $this->assertSame(601000000, $metrics['storage']['metered_used_bytes']);
            $this->assertSame(629145600, $metrics['storage']['configured_quota_bytes']);
            $this->assertSame(1, $metrics['storage']['over_quota_tenants']);
        } finally {
            DB::setDefaultConnection($originalDefault);
            config(['database.default' => $originalDefault]);
            Schema::clearResolvedInstance('db.schema');
            DB::disconnect($connection);
        }
    }

    public function test_platform_queue_metrics_report_external_drivers_as_unavailable_not_empty(): void
    {
        config(['queue.default' => 'sync']);

        $queue = app(PlatformAdminCapacityMetrics::class)->overview()['queue'];

        $this->assertSame('sync', $queue['driver']);
        $this->assertFalse($queue['database_queue_available']);
        $this->assertNull($queue['pending_jobs']);
        $this->assertNull($queue['pending_older_than_15m']);
        $this->assertNull($queue['reserved_jobs']);
        $this->assertNull($queue['delayed_jobs']);
    }


}

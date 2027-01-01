<?php

namespace Tests\Feature\Integrations;

use App\Models\Plan;
use App\Models\User;
use App\Services\Integrations\WorkspaceIntegrationHealthService;
use Illuminate\Auth\Access\AuthorizationException;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class WorkspaceIntegrationHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_integration_health_reports_queue_and_configuration_without_secrets(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Integration health scope');
        config([
            'services.api_webhooks.allowed_hosts' => ['hooks.partner.example'],
            'services.sms.enabled' => true,
            'services.sms.provider' => 'generic_http',
            'services.sms.api_url' => 'https://sms.partner.example/v1/send',
            'services.sms.allowed_hosts' => ['sms.partner.example'],
            'services.sms.api_key' => 'test-only-fake-api-key',
            'services.sms.idempotency_supported' => false,
            'services.sms.sender_id' => 'LENYA-TEST',
            'mail.default' => 'log',
        ]);

        DB::table('sms_workspace_settings')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sender_id' => 'LENYA-TEST',
            'enabled' => true,
            'transactional_enabled' => true,
            'marketing_enabled' => false,
            'daily_message_limit' => 40,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $endpointId = (int) DB::table('api_webhook_endpoints')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'Health test endpoint',
            'url' => 'https://hooks.partner.example/events',
            'signing_secret_encrypted' => Crypt::encryptString('never-expose-this-signing-secret'),
            'events' => json_encode(['sale.posted'], JSON_THROW_ON_ERROR),
            'is_active' => true,
            'max_attempts' => 6,
            'timeout_seconds' => 10,
            'last_success_at' => now()->subMinutes(5),
            'created_by' => $owner->getKey(),
            'created_at' => now()->subDay(),
            'updated_at' => now(),
        ]);

        $baseDelivery = [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'endpoint_id' => $endpointId,
            'event_key' => 'sale.posted',
            'payload' => json_encode(['event' => 'sale.posted'], JSON_THROW_ON_ERROR),
            'attempts' => 1,
            'manual_retry_count' => 0,
            'created_at' => now()->subMinutes(30),
            'updated_at' => now()->subMinutes(30),
        ];

        DB::table('api_webhook_deliveries')->insert([
            ...$baseDelivery,
            'idempotency_key' => 'health-webhook-queued-0001',
            'status' => 'queued',
            'next_attempt_at' => now(),
        ]);
        DB::table('api_webhook_deliveries')->insert([
            ...$baseDelivery,
            'idempotency_key' => 'health-webhook-sending-0001',
            'status' => 'sending',
            'sending_at' => now()->subMinutes(20),
        ]);
        DB::table('api_webhook_deliveries')->insert([
            ...$baseDelivery,
            'idempotency_key' => 'health-webhook-retry-0001',
            'status' => 'retrying',
            'next_attempt_at' => now()->subMinute(),
        ]);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه سلامت کانال فروش',
            'status' => 'active',
        ]);
        $baseCommerceOperation = [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'provider' => 'test_marketplace',
            'operation_type' => 'inventory.publish',
            'payload_hash' => hash('sha256', 'health-test-payload'),
            'payload_ciphertext' => Crypt::encryptString('health-test-payload'),
            'requested_by' => $owner->getKey(),
            'created_at' => now()->subMinutes(30),
            'updated_at' => now()->subMinutes(30),
        ];
        DB::table('commerce_channel_operations')->insert([
            ...$baseCommerceOperation,
            'idempotency_key' => 'health-commerce-queued-0001',
            'status' => 'queued',
            'attempt_count' => 0,
            'available_at' => now()->subMinute(),
        ]);
        DB::table('commerce_channel_operations')->insert([
            ...$baseCommerceOperation,
            'idempotency_key' => 'health-commerce-retrying-0001',
            'status' => 'retrying',
            'attempt_count' => 2,
            'available_at' => now()->addMinutes(5),
            'error_code' => 'temporary_provider_error',
        ]);
        DB::table('commerce_channel_operations')->insert([
            ...$baseCommerceOperation,
            'idempotency_key' => 'health-commerce-stale-0001',
            'status' => 'processing',
            'attempt_count' => 1,
            'available_at' => now()->subMinutes(30),
            'processing_at' => now()->subMinutes(20),
            'processing_token' => str_repeat('a', 48),
        ]);
        DB::table('commerce_channel_operations')->insert([
            ...$baseCommerceOperation,
            'idempotency_key' => 'health-commerce-failed-0001',
            'status' => 'failed',
            'attempt_count' => 3,
            'processed_at' => now()->subMinutes(10),
            'error_code' => 'provider_rejected',
        ]);

        $baseReservationOperation = [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'provider' => 'test_reservations',
            'operation_type' => 'availability.push',
            'payload_hash' => hash('sha256', 'health-reservation-payload'),
            'payload_ciphertext' => Crypt::encryptString('health-reservation-payload'),
            'requested_by' => $owner->getKey(),
            'created_at' => now()->subMinutes(30),
            'updated_at' => now()->subMinutes(30),
        ];
        DB::table('reservation_channel_operations')->insert([
            ...$baseReservationOperation,
            'idempotency_key' => 'health-reservation-queued-0001',
            'status' => 'queued',
            'attempt_count' => 0,
            'available_at' => now()->subMinute(),
        ]);
        DB::table('reservation_channel_operations')->insert([
            ...$baseReservationOperation,
            'idempotency_key' => 'health-reservation-retrying-001',
            'status' => 'retrying',
            'attempt_count' => 2,
            'available_at' => now()->addMinutes(5),
            'error_code' => 'temporary_provider_error',
        ]);
        DB::table('reservation_channel_operations')->insert([
            ...$baseReservationOperation,
            'idempotency_key' => 'health-reservation-stale-0001',
            'status' => 'processing',
            'attempt_count' => 1,
            'available_at' => now()->subMinutes(30),
            'processing_at' => now()->subMinutes(20),
            'processing_token' => str_repeat('r', 48),
        ]);
        DB::table('reservation_channel_operations')->insert([
            ...$baseReservationOperation,
            'idempotency_key' => 'health-reservation-failed-0001',
            'status' => 'failed',
            'attempt_count' => 3,
            'processed_at' => now()->subMinutes(10),
            'error_code' => 'provider_rejected',
        ]);

        $baseSms = [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'party_id' => null,
            'category' => 'transactional',
            'recipient_phone_encrypted' => Crypt::encryptString('+989120000000'),
            'body_encrypted' => Crypt::encryptString('health message body'),
            'attempts' => 1,
            'created_by' => $owner->getKey(),
            'created_at' => now()->subMinutes(90),
            'updated_at' => now()->subMinutes(90),
        ];

        DB::table('sms_messages')->insert([
            ...$baseSms,
            'idempotency_key' => 'health-sms-queued-0001',
            'status' => 'queued',
        ]);
        DB::table('sms_messages')->insert([
            ...$baseSms,
            'idempotency_key' => 'health-sms-sending-0001',
            'status' => 'sending',
            'sending_at' => now()->subMinutes(20),
        ]);
        DB::table('sms_messages')->insert([
            ...$baseSms,
            'idempotency_key' => 'health-sms-retrying-0001',
            'status' => 'retrying',
        ]);
        DB::table('sms_messages')->insert([
            ...$baseSms,
            'idempotency_key' => 'health-sms-unknown-0001',
            'status' => 'unknown',
        ]);

        $health = app(WorkspaceIntegrationHealthService::class)->dashboard(
            (int) $workspace->getKey(),
            $owner,
        );

        $this->assertSame(1, $health['webhooks']['endpoint_count']);
        $this->assertSame(1, $health['webhooks']['active_endpoints']);
        $this->assertTrue($health['webhooks']['delivery_verified']);
        $this->assertSame(3, $health['webhooks']['deliveries_30d']);
        $this->assertSame(1, $health['webhooks']['queue']['stale_queued']);
        $this->assertSame(1, $health['webhooks']['queue']['stale_sending']);
        $this->assertSame(1, $health['webhooks']['queue']['retry_due']);
        $this->assertSame([], $health['reservation_channels']);
        $this->assertSame([], $health['commerce_channels']);
        $commerceStatuses = collect($health['commerce_operations']['by_status'])->keyBy('status');
        $this->assertSame(1, $commerceStatuses['queued']['count']);
        $this->assertSame(1, $commerceStatuses['retrying']['count']);
        $this->assertSame(1, $commerceStatuses['processing']['count']);
        $this->assertSame(1, $commerceStatuses['failed']['count']);
        $this->assertSame(1, $health['commerce_operations']['queued_due']);
        $this->assertSame(0, $health['commerce_operations']['retrying_due']);
        $this->assertSame(1, $health['commerce_operations']['stale_processing']);
        $this->assertSame(1, $health['commerce_operations']['failed_24h']);
        $reservationStatuses = collect($health['reservation_operations']['by_status'])->keyBy('status');
        $this->assertSame(1, $reservationStatuses['queued']['count']);
        $this->assertSame(1, $reservationStatuses['retrying']['count']);
        $this->assertSame(1, $reservationStatuses['processing']['count']);
        $this->assertSame(1, $reservationStatuses['failed']['count']);
        $this->assertSame(1, $health['reservation_operations']['queued_due']);
        $this->assertSame(0, $health['reservation_operations']['retrying_due']);
        $this->assertSame(1, $health['reservation_operations']['stale_processing']);
        $this->assertSame(1, $health['reservation_operations']['failed_24h']);
        $this->assertArrayNotHasKey('payload_ciphertext', $health['reservation_operations']);
        $this->assertArrayNotHasKey('external_reference', $health['reservation_operations']);
        $this->assertArrayNotHasKey('payload_ciphertext', $health['commerce_operations']);
        $this->assertArrayNotHasKey('external_reference', $health['commerce_operations']);

        $this->assertTrue($health['sms']['environment_enabled']);
        $this->assertTrue($health['sms']['environment_configured']);
        $this->assertTrue($health['sms']['workspace_enabled']);
        $this->assertTrue($health['sms']['sender_configured']);
        $this->assertSame(40, $health['sms']['daily_message_limit']);
        $this->assertSame(4, $health['sms']['messages_30d']);
        $this->assertSame(1, $health['sms']['queue']['stale_queued']);
        $this->assertSame(1, $health['sms']['queue']['stale_sending']);
        $this->assertSame(1, $health['sms']['queue']['stale_retrying']);
        $this->assertSame(1, $health['sms']['queue']['unknown_outcome']);
        $this->assertFalse($health['sms']['idempotency_supported']);
        $this->assertSame(1, $health['sms']['queue']['unknown_outcome']);
        $this->assertFalse($health['sms']['idempotency_supported']);

        $this->assertFalse($health['email']['configuration_present']);
        $this->assertFalse($health['email']['delivery_verified']);
        $this->assertSame('non_delivery_transport', $health['email']['status']);
        $this->assertTrue($health['recovery']['scheduler_declared']);
        $this->assertTrue($health['recovery']['reservation_scheduler_declared']);
        $this->assertSame('everyFiveMinutes', $health['recovery']['reservation_declared_cadence']);
        $this->assertTrue($health['recovery']['commerce_scheduler_declared']);
        $this->assertSame('everyFiveMinutes', $health['recovery']['commerce_declared_cadence']);
        $this->assertFalse($health['recovery']['runtime_verified']);

        $this->assertArrayNotHasKey('api_key', $health['sms']);
        $this->assertArrayNotHasKey('url', $health['webhooks']);
        $this->assertArrayNotHasKey('endpoint_url', $health['webhooks']);
        $this->assertArrayNotHasKey('signing_secret', $health['webhooks']);
        $this->assertArrayNotHasKey('recipient_phone', $health['sms']);
        $this->assertArrayNotHasKey('body', $health['sms']);
    }

    public function test_workspace_member_without_integrations_view_cannot_read_health_or_trigger_provider_probes(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Integration health authorization');
        $member = User::factory()->create();

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            app(WorkspaceIntegrationHealthService::class)->dashboard(
                (int) $workspace->getKey(),
                $member,
            );
            $this->fail('A member without integrations.view must not read connection health.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $member->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
        }
    }

    public function test_health_distinguishes_provider_configuration_from_verified_email_or_sms_delivery(): void
    {
        [$owner, , $workspace] = $this->business('Integration configuration checks');

        config([
            'services.sms.enabled' => true,
            'services.sms.provider' => 'generic_http',
            'services.sms.api_url' => 'https://unapproved.partner.example/send',
            'services.sms.allowed_hosts' => ['approved.partner.example'],
            'services.sms.api_key' => 'test-only-config-value',
            'mail.default' => 'smtp',
            'mail.from.address' => 'noreply@example.test',
            'mail.mailers.smtp' => [
                'transport' => 'smtp',
                'host' => 'smtp.example.test',
                'port' => 587,
            ],
        ]);

        $health = app(WorkspaceIntegrationHealthService::class)->dashboard(
            (int) $workspace->getKey(),
            $owner,
        );

        $this->assertFalse($health['sms']['environment_configured']);
        $this->assertSame('https_host_not_allowlisted', $health['sms']['configuration_issue']);
        $this->assertFalse($health['sms']['delivery_verified']);

        $this->assertTrue($health['email']['configuration_present']);
        $this->assertSame('configured_not_verified', $health['email']['status']);
        $this->assertFalse($health['email']['delivery_verified']);
    }

    public function test_email_failover_reports_configured_delivery_and_log_fallback_without_secrets(): void
    {
        [$owner, , $workspace] = $this->business('Failover mailer health');

        config([
            'mail.default' => 'failover',
            'mail.from.address' => 'noreply@example.test',
            'mail.mailers.failover' => [
                'transport' => 'failover',
                'mailers' => ['smtp', 'log'],
            ],
            'mail.mailers.smtp' => [
                'transport' => 'smtp',
                'host' => 'smtp.example.test',
                'port' => 587,
                'username' => 'smtp-user-private',
                'password' => 'smtp-password-private',
            ],
            'mail.mailers.log' => ['transport' => 'log'],
        ]);

        $health = app(WorkspaceIntegrationHealthService::class)->dashboard(
            (int) $workspace->getKey(),
            $owner,
        );
        $email = $health['email'];

        $this->assertTrue($email['configuration_present']);
        $this->assertSame('configured_not_verified', $email['status']);
        $this->assertSame('failover', $email['transport']);
        $this->assertSame(['smtp', 'log'], $email['child_transports']);
        $this->assertSame(['log'], $email['development_fallbacks']);
        $this->assertSame([], $email['incomplete_transports']);
        $this->assertFalse($email['delivery_verified']);
        $this->assertArrayNotHasKey('host', $email);
        $this->assertArrayNotHasKey('username', $email);
        $this->assertArrayNotHasKey('password', $email);
        $this->assertStringNotContainsString('smtp-password-private', json_encode($email, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('smtp-user-private', json_encode($email, JSON_THROW_ON_ERROR));
    }

    public function test_log_only_failover_is_not_reported_as_a_delivery_provider_and_smtp_url_port_is_resolved(): void
    {
        [$owner, , $workspace] = $this->business('Log fallback mailer health');

        config([
            'mail.default' => 'failover',
            'mail.from.address' => 'noreply@example.test',
            'mail.mailers.failover' => [
                'transport' => 'failover',
                'mailers' => ['log'],
            ],
            'mail.mailers.log' => ['transport' => 'log'],
        ]);

        $logOnly = app(WorkspaceIntegrationHealthService::class)->dashboard(
            (int) $workspace->getKey(),
            $owner,
        )['email'];

        $this->assertFalse($logOnly['configuration_present']);
        $this->assertSame('non_delivery_transport', $logOnly['status']);
        $this->assertSame(['log'], $logOnly['development_fallbacks']);
        $this->assertFalse($logOnly['delivery_verified']);

        config([
            'mail.default' => 'smtp',
            'mail.from.address' => 'noreply@example.test',
            'mail.mailers.smtp' => [
                'transport' => 'smtp',
                'url' => 'smtp://smtp.example.test:587',
                'host' => '',
                'port' => null,
            ],
        ]);

        $urlConfigured = app(WorkspaceIntegrationHealthService::class)->dashboard(
            (int) $workspace->getKey(),
            $owner,
        )['email'];

        $this->assertTrue($urlConfigured['configuration_present']);
        $this->assertSame('configured_not_verified', $urlConfigured['status']);
        $this->assertFalse($urlConfigured['delivery_verified']);
    }

    public function test_workspace_health_counts_do_not_include_other_workspaces_or_tenants(): void
    {
        [$owner, $tenant, $workspace] = $this->business('First health workspace');
        [$otherOwner, $otherTenant, $otherWorkspace] = $this->business('Second health workspace');

        DB::table('api_webhook_endpoints')->insert([
            'tenant_id' => $otherTenant->getKey(),
            'workspace_id' => $otherWorkspace->getKey(),
            'name' => 'Other workspace endpoint',
            'url' => 'https://hooks.other.example/events',
            'signing_secret_encrypted' => Crypt::encryptString('other-workspace-secret'),
            'events' => json_encode(['sale.posted'], JSON_THROW_ON_ERROR),
            'is_active' => true,
            'max_attempts' => 6,
            'timeout_seconds' => 10,
            'created_by' => $otherOwner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        $health = app(WorkspaceIntegrationHealthService::class)->dashboard(
            (int) $workspace->getKey(),
            $owner,
        );

        $this->assertSame(0, $health['webhooks']['endpoint_count']);
        $this->assertSame(0, $health['webhooks']['active_endpoints']);
        $this->assertSame(0, $health['webhooks']['deliveries_30d']);
    }

    /**
     * @return array{0: User, 1: \App\Models\Tenant, 2: \App\Models\Workspace}
     */
    private function business(string $name): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' organization', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }
}

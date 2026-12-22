<?php

namespace Tests\Feature\Integrations;

use App\Jobs\PrepareDataImportJob;
use App\Jobs\ProcessDataImportJob;
use App\Jobs\SendSmsJob;
use App\Jobs\SendWebhookDeliveryJob;
use App\Models\Plan;
use App\Models\User;
use App\Services\DataExchange\DataImportService;
use App\Services\Integrations\SmsService;
use App\Services\Integrations\WebhookService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CustomerIntegrationFailureStateTest extends TestCase
{
    use RefreshDatabase;

    private function business(string $name): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' سازمان', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function smsMessage(int $tenantId, int $workspaceId, string $status): int
    {
        return (int) DB::table('sms_messages')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'category' => 'transactional',
            'recipient_phone_encrypted' => encrypt('+989120000000'),
            'body_encrypted' => encrypt('Test message'),
            'status' => $status,
            'idempotency_key' => 'failure-state:sms:'.bin2hex(random_bytes(8)),
            'attempts' => $status === 'retrying' ? 4 : 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function webhookDelivery(User $owner, int $tenantId, int $workspaceId, string $status): int
    {
        $endpointId = (int) DB::table('api_webhook_endpoints')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'name' => 'Failure state endpoint',
            'url' => 'https://trusted.example.test/events',
            'signing_secret_encrypted' => encrypt('test-webhook-signing-secret'),
            'events' => json_encode(['sale.posted'], JSON_THROW_ON_ERROR),
            'is_active' => true,
            'max_attempts' => 6,
            'timeout_seconds' => 10,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('api_webhook_deliveries')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'endpoint_id' => $endpointId,
            'event_key' => 'sale.posted',
            'idempotency_key' => 'failure-state:webhook:'.bin2hex(random_bytes(8)),
            'payload' => json_encode(['sale_id' => 1], JSON_THROW_ON_ERROR),
            'status' => $status,
            'attempts' => $status === 'retrying' ? 6 : 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function importRecord(User $owner, int $tenantId, int $workspaceId, string $status): int
    {
        return (int) DB::table('data_imports')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'resource_key' => 'parties',
            'format' => 'csv',
            'file_path' => 'data-exchange/'.$tenantId.'/'.$workspaceId.'/imports/test.csv',
            'original_name' => 'test.csv',
            'file_sha256' => hash('sha256', 'failure-state-import-'.$status),
            'status' => $status,
            'idempotency_key' => 'failure-state:import:'.bin2hex(random_bytes(8)),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_late_sms_failed_job_cannot_downgrade_a_delivered_message(): void
    {
        [, $tenant, $workspace] = $this->business('SMS failure state');
        $deliveredId = $this->smsMessage($tenant->getKey(), $workspace->getKey(), 'delivered');
        $retryingId = $this->smsMessage($tenant->getKey(), $workspace->getKey(), 'retrying');

        app(SmsService::class)->markFailed($deliveredId, 'late failed callback');
        app(SmsService::class)->markFailed($retryingId, 'provider retry exhausted');

        $this->assertSame(
            'delivered',
            DB::table('sms_messages')->where('id', $deliveredId)->value('status'),
        );
        $this->assertSame(
            'failed',
            DB::table('sms_messages')->where('id', $retryingId)->value('status'),
        );
    }

    public function test_late_webhook_failed_job_cannot_downgrade_a_delivered_delivery(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Webhook failure state');
        $deliveredId = $this->webhookDelivery($owner, $tenant->getKey(), $workspace->getKey(), 'delivered');
        $retryingId = $this->webhookDelivery($owner, $tenant->getKey(), $workspace->getKey(), 'retrying');

        app(WebhookService::class)->markFailed($deliveredId);
        app(WebhookService::class)->markFailed($retryingId);

        $this->assertSame(
            'delivered',
            DB::table('api_webhook_deliveries')->where('id', $deliveredId)->value('status'),
        );
        $this->assertSame(
            'failed',
            DB::table('api_webhook_deliveries')->where('id', $retryingId)->value('status'),
        );
    }

    public function test_late_import_failed_job_cannot_downgrade_a_completed_import(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Import failure state');
        $completedId = $this->importRecord($owner, $tenant->getKey(), $workspace->getKey(), 'completed');
        $processingId = $this->importRecord($owner, $tenant->getKey(), $workspace->getKey(), 'processing');

        app(DataImportService::class)->markFailed($completedId);
        app(DataImportService::class)->markFailed($processingId);

        $this->assertSame(
            'completed',
            DB::table('data_imports')->where('id', $completedId)->value('status'),
        );
        $this->assertSame(
            'failed',
            DB::table('data_imports')->where('id', $processingId)->value('status'),
        );
    }

    public function test_stale_sms_webhook_and_import_workers_are_requeued_without_replaying_fresh_workers(): void
    {
        config(['services.sms.idempotency_supported' => true]);
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Stuck integration recovery');
        $workspaceId = (int) $workspace->getKey();
        $tenantId = (int) $tenant->getKey();

        $staleSmsId = $this->smsMessage($tenantId, $workspaceId, 'sending');
        $freshSmsId = $this->smsMessage($tenantId, $workspaceId, 'sending');
        DB::table('sms_messages')->whereIn('id', [$staleSmsId, $freshSmsId])->update([
            'sending_at' => now()->subMinutes(20),
            'updated_at' => now()->subMinutes(20),
        ]);
        DB::table('sms_messages')->where('id', $freshSmsId)->update([
            'sending_at' => now()->subMinutes(5),
            'updated_at' => now()->subMinutes(5),
        ]);

        $staleQueuedSmsId = $this->smsMessage($tenantId, $workspaceId, 'queued');
        $freshQueuedSmsId = $this->smsMessage($tenantId, $workspaceId, 'queued');
        $staleQueuedUpdatedAt = now()->subMinutes(20)->format('Y-m-d H:i:s');
        $freshQueuedUpdatedAt = now()->subMinutes(5)->format('Y-m-d H:i:s');
        DB::table('sms_messages')->where('id', $staleQueuedSmsId)->update([
            'updated_at' => $staleQueuedUpdatedAt,
        ]);
        DB::table('sms_messages')->where('id', $freshQueuedSmsId)->update([
            'updated_at' => $freshQueuedUpdatedAt,
        ]);

        $staleRetryingSmsId = $this->smsMessage($tenantId, $workspaceId, 'retrying');
        $freshRetryingSmsId = $this->smsMessage($tenantId, $workspaceId, 'retrying');
        DB::table('sms_messages')->where('id', $staleRetryingSmsId)->update([
            'updated_at' => now()->subMinutes(90),
        ]);
        DB::table('sms_messages')->where('id', $freshRetryingSmsId)->update([
            'updated_at' => now()->subMinutes(40),
        ]);

        $staleWebhookId = $this->webhookDelivery($owner, $tenantId, $workspaceId, 'sending');
        $staleManualRetryWebhookId = $this->webhookDelivery($owner, $tenantId, $workspaceId, 'retrying');
        $futureRetryWebhookId = $this->webhookDelivery($owner, $tenantId, $workspaceId, 'retrying');
        $freshWebhookId = $this->webhookDelivery($owner, $tenantId, $workspaceId, 'sending');
        $futureWebhookDueAt = now()->addMinutes(30)->format('Y-m-d H:i:s');
        DB::table('api_webhook_deliveries')->where('id', $staleManualRetryWebhookId)->update([
            'attempts' => 1,
            'manual_retry_count' => 2,
            'next_attempt_at' => now()->subMinute(),
            'updated_at' => now()->subMinutes(20),
        ]);
        DB::table('api_webhook_deliveries')->where('id', $futureRetryWebhookId)->update([
            'attempts' => 1,
            'manual_retry_count' => 1,
            'next_attempt_at' => $futureWebhookDueAt,
            'updated_at' => now()->subMinutes(20),
        ]);
        DB::table('api_webhook_deliveries')->whereIn('id', [$staleWebhookId, $freshWebhookId])->update([
            'sending_at' => now()->subMinutes(20),
            'updated_at' => now()->subMinutes(20),
        ]);
        DB::table('api_webhook_deliveries')->where('id', $freshWebhookId)->update([
            'sending_at' => now()->subMinutes(5),
            'updated_at' => now()->subMinutes(5),
        ]);

        $staleImportId = $this->importRecord($owner, $tenantId, $workspaceId, 'processing');
        $freshImportId = $this->importRecord($owner, $tenantId, $workspaceId, 'processing');
        $staleValidationId = $this->importRecord($owner, $tenantId, $workspaceId, 'validating');
        $freshValidationId = $this->importRecord($owner, $tenantId, $workspaceId, 'validating');
        DB::table('data_imports')->whereIn('id', [$staleImportId, $freshImportId])->update([
            'processing_at' => now()->subHours(2),
            'processing_token' => 'stale-worker-token',
            'updated_at' => now()->subHours(2),
        ]);
        DB::table('data_imports')->whereIn('id', [$staleValidationId, $freshValidationId])->update([
            'processing_at' => now()->subHours(2),
            'processing_token' => 'stale-validation-token',
            'updated_at' => now()->subHours(2),
        ]);
        DB::table('data_imports')->where('id', $freshValidationId)->update([
            'processing_at' => now()->subMinutes(10),
            'processing_token' => 'fresh-validation-token',
            'updated_at' => now()->subMinutes(10),
        ]);
        DB::table('data_imports')->where('id', $freshImportId)->update([
            'processing_at' => now()->subMinutes(10),
            'processing_token' => 'fresh-worker-token',
            'updated_at' => now()->subMinutes(10),
        ]);

        $this->artisan('integrations:recover-stuck-deliveries')
            ->assertExitCode(0);

        Bus::assertDispatched(SendSmsJob::class, fn (SendSmsJob $job): bool => $job->messageId === $staleSmsId);
        Bus::assertNotDispatched(SendSmsJob::class, fn (SendSmsJob $job): bool => $job->messageId === $freshSmsId);
        Bus::assertDispatched(SendSmsJob::class, fn (SendSmsJob $job): bool => $job->messageId === $staleQueuedSmsId);
        Bus::assertNotDispatched(SendSmsJob::class, fn (SendSmsJob $job): bool => $job->messageId === $freshQueuedSmsId);
        Bus::assertDispatched(SendSmsJob::class, fn (SendSmsJob $job): bool => $job->messageId === $staleRetryingSmsId);
        Bus::assertNotDispatched(SendSmsJob::class, fn (SendSmsJob $job): bool => $job->messageId === $freshRetryingSmsId);
        Bus::assertDispatched(
            SendWebhookDeliveryJob::class,
            fn (SendWebhookDeliveryJob $job): bool => $job->deliveryId === $staleWebhookId && $job->generation === 0,
        );
        Bus::assertDispatched(
            SendWebhookDeliveryJob::class,
            fn (SendWebhookDeliveryJob $job): bool => $job->deliveryId === $staleManualRetryWebhookId && $job->generation === 2,
        );
        Bus::assertNotDispatched(
            SendWebhookDeliveryJob::class,
            fn (SendWebhookDeliveryJob $job): bool => $job->deliveryId === $futureRetryWebhookId,
        );
        Bus::assertNotDispatched(SendWebhookDeliveryJob::class, fn (SendWebhookDeliveryJob $job): bool => $job->deliveryId === $freshWebhookId);
        Bus::assertDispatched(ProcessDataImportJob::class, fn (ProcessDataImportJob $job): bool => $job->importId === $staleImportId);
        Bus::assertNotDispatched(ProcessDataImportJob::class, fn (ProcessDataImportJob $job): bool => $job->importId === $freshImportId);
        Bus::assertDispatched(PrepareDataImportJob::class, fn (PrepareDataImportJob $job): bool => $job->importId === $staleValidationId);
        Bus::assertNotDispatched(PrepareDataImportJob::class, fn (PrepareDataImportJob $job): bool => $job->importId === $freshValidationId);

        $this->assertDatabaseHas('sms_messages', [
            'id' => $staleSmsId,
            'status' => 'retrying',
            'sending_at' => null,
        ]);
        $this->assertDatabaseHas('sms_messages', [
            'id' => $staleQueuedSmsId,
            'status' => 'queued',
            'sending_at' => null,
        ]);
        $this->assertDatabaseHas('sms_messages', [
            'id' => $freshQueuedSmsId,
            'status' => 'queued',
        ]);
        $this->assertSame(
            $staleQueuedUpdatedAt,
            DB::table('sms_messages')->where('id', $staleQueuedSmsId)->value('updated_at'),
        );
        $this->assertSame(
            $freshQueuedUpdatedAt,
            DB::table('sms_messages')->where('id', $freshQueuedSmsId)->value('updated_at'),
        );
        $this->assertDatabaseHas('sms_messages', [
            'id' => $staleRetryingSmsId,
            'status' => 'retrying',
            'sending_at' => null,
        ]);
        $this->assertDatabaseHas('sms_messages', [
            'id' => $freshRetryingSmsId,
            'status' => 'retrying',
        ]);
        $this->assertDatabaseHas('api_webhook_deliveries', [
            'id' => $staleWebhookId,
            'status' => 'retrying',
            'sending_at' => null,
        ]);
        $this->assertDatabaseHas('api_webhook_deliveries', [
            'id' => $futureRetryWebhookId,
            'status' => 'retrying',
            'attempts' => 1,
            'manual_retry_count' => 1,
            'next_attempt_at' => $futureWebhookDueAt,
        ]);
        $this->assertDatabaseHas('data_imports', [
            'id' => $staleImportId,
            'status' => 'processing',
            'processing_at' => null,
            'processing_token' => null,
        ]);
    }
    public function test_stale_sms_attempts_are_quarantined_when_provider_idempotency_is_not_enabled(): void
    {
        config(['services.sms.idempotency_supported' => false]);
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Uncertain SMS outcome recovery');
        $tenantId = (int) $tenant->getKey();
        $workspaceId = (int) $workspace->getKey();

        $sendingId = $this->smsMessage($tenantId, $workspaceId, 'sending');
        DB::table('sms_messages')->where('id', $sendingId)->update([
            'sending_at' => now()->subMinutes(20),
            'updated_at' => now()->subMinutes(20),
        ]);

        $retryingId = $this->smsMessage($tenantId, $workspaceId, 'retrying');
        DB::table('sms_messages')->where('id', $retryingId)->update([
            'updated_at' => now()->subMinutes(90),
        ]);

        $freshSendingId = $this->smsMessage($tenantId, $workspaceId, 'sending');
        DB::table('sms_messages')->where('id', $freshSendingId)->update([
            'sending_at' => now()->subMinutes(5),
            'updated_at' => now()->subMinutes(5),
        ]);

        $this->artisan('integrations:recover-stuck-deliveries')
            ->assertExitCode(0);

        Bus::assertNotDispatched(SendSmsJob::class);

        foreach ([$sendingId, $retryingId] as $messageId) {
            $this->assertDatabaseHas('sms_messages', [
                'id' => $messageId,
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'status' => 'unknown',
                'sending_at' => null,
            ]);
            $this->assertDatabaseHas('audit_events', [
                'tenant_id' => $tenantId,
                'workspace_id' => $workspaceId,
                'event_key' => 'sms.message.outcome_unknown',
                'subject_id' => $messageId,
            ]);
        }

        $this->assertDatabaseHas('sms_messages', [
            'id' => $freshSendingId,
            'status' => 'sending',
        ]);
    }

}

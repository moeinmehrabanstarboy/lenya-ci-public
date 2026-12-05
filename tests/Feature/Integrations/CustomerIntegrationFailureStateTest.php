<?php

namespace Tests\Feature\Integrations;

use App\Models\Plan;
use App\Models\User;
use App\Services\DataExchange\DataImportService;
use App\Services\Integrations\SmsService;
use App\Services\Integrations\WebhookService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}

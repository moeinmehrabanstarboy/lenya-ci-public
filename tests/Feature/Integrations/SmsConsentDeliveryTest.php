<?php

namespace Tests\Feature\Integrations;

use App\Jobs\ApplySmsDeliveryReportJob;
use App\Models\Plan;
use App\Models\User;
use App\Services\Integrations\SmsProvider;
use App\Services\Integrations\SmsProviderException;
use App\Services\Integrations\SmsService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SmsConsentDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function queuedMessage(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'SMS consent delivery'],
            ['name' => 'SMS consent delivery organization', 'business_type' => 'retail'],
        );

        app(CurrentTenant::class)->set($tenant);
        config(['services.sms.enabled' => true]);

        DB::table('sms_workspace_settings')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'sender_id' => 'LENYA',
            'enabled' => true,
            'transactional_enabled' => true,
            'marketing_enabled' => true,
            'daily_message_limit' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $partyId = app(SharedOperationsService::class)->storeParty(
            $workspace->getKey(),
            $owner,
            [
                'name' => 'SMS consent party',
                'type' => 'customer',
                'phone' => '+989120000000',
            ],
        );

        DB::table('sms_consents')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'party_id' => $partyId,
            'category' => 'transactional',
            'status' => 'granted',
            'source' => 'workspace_admin',
            'recorded_by' => $owner->getKey(),
            'granted_at' => now(),
            'revoked_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Insert an already-queued message directly so this test exercises delivery
        // policy without invoking the synchronous queue driver.
        $messageId = (int) DB::table('sms_messages')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'party_id' => $partyId,
            'category' => 'transactional',
            'recipient_phone_encrypted' => Crypt::encryptString('+989120000000'),
            'body_encrypted' => Crypt::encryptString('پیام آزمایشی'),
            'status' => 'queued',
            'idempotency_key' => 'sms-consent-'.Str::uuid(),
            'attempts' => 0,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$owner, $tenant, $workspace, $partyId, $messageId];
    }

    private function provider(): object
    {
        return new class implements SmsProvider
        {
            public int $calls = 0;

            public function send(string $recipient, string $sender, string $message, string $idempotencyKey): array
            {
                $this->calls++;

                return [
                    'provider_message_id' => 'sms-consent-provider-'.$this->calls,
                    'status_code' => 200,
                ];
            }
        };
    }

    private function recordConsent(int $tenantId, int $workspaceId, int $partyId, int $actorId, string $status): void
    {
        DB::table('sms_consents')->insert([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'party_id' => $partyId,
            'category' => 'transactional',
            'status' => $status,
            'source' => 'workspace_admin',
            'recorded_by' => $actorId,
            'granted_at' => $status === 'granted' ? now() : null,
            'revoked_at' => $status === 'revoked' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_ambiguous_provider_result_is_quarantined_when_idempotency_is_not_confirmed(): void
    {
        [$owner, $tenant, $workspace, , $messageId] = $this->queuedMessage();
        config(['services.sms.idempotency_supported' => false]);
        Bus::fake();

        $provider = new class implements SmsProvider
        {
            public int $calls = 0;

            public function send(string $recipient, string $sender, string $message, string $idempotencyKey): array
            {
                $this->calls++;

                throw new SmsProviderException(
                    'Provider response was lost after dispatch.',
                    true,
                    'provider_connection_failed',
                    outcomeUnknown: true,
                );
            }
        };

        $this->app->instance(SmsProvider::class, $provider);
        app(SmsService::class)->deliver($messageId);

        $this->assertSame(1, $provider->calls);
        $this->assertDatabaseHas('sms_messages', [
            'id' => $messageId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'unknown',
            'sending_at' => null,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'sms.message.outcome_unknown',
            'subject_id' => $messageId,
        ]);
        Bus::assertNotDispatched(\App\Jobs\SendSmsJob::class);
    }

    public function test_ambiguous_provider_result_can_retry_when_idempotency_is_explicitly_enabled(): void
    {
        [$owner, $tenant, $workspace, , $messageId] = $this->queuedMessage();
        config(['services.sms.idempotency_supported' => true]);

        $provider = new class implements SmsProvider
        {
            public function send(string $recipient, string $sender, string $message, string $idempotencyKey): array
            {
                throw new SmsProviderException(
                    'Provider response was lost after dispatch.',
                    true,
                    'provider_connection_failed',
                    outcomeUnknown: true,
                );
            }
        };

        $this->app->instance(SmsProvider::class, $provider);

        try {
            app(SmsService::class)->deliver($messageId);
            $this->fail('An ambiguous provider exception must be rethrown for the queue retry.');
        } catch (SmsProviderException $exception) {
            $this->assertSame('provider_connection_failed', $exception->errorCode);
        }

        $this->assertDatabaseHas('sms_messages', [
            'id' => $messageId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'retrying',
            'sending_at' => null,
        ]);
    }

    public function test_successful_provider_response_without_message_id_requires_manual_review(): void
    {
        [$owner, $tenant, $workspace, , $messageId] = $this->queuedMessage();
        config(['services.sms.idempotency_supported' => true]);

        $provider = new class implements SmsProvider
        {
            public function send(string $recipient, string $sender, string $message, string $idempotencyKey): array
            {
                return [
                    'provider_message_id' => null,
                    'status_code' => 202,
                ];
            }
        };

        $this->app->instance(SmsProvider::class, $provider);
        app(SmsService::class)->deliver($messageId);

        $this->assertDatabaseHas('sms_messages', [
            'id' => $messageId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'unknown',
            'provider_status_code' => 202,
            'provider_message_id' => null,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'sms.message.outcome_unknown',
            'subject_id' => $messageId,
        ]);
    }

    public function test_workspace_manager_can_manually_resolve_unknown_sms_without_resending(): void
    {
        [$owner, $tenant, $workspace, , $messageId] = $this->queuedMessage();
        $providerMessageId = 'sms-manual-resolution-001';

        DB::table('sms_messages')->where('id', $messageId)->update([
            'status' => 'unknown',
            'sending_at' => null,
            'last_error' => 'نتیجه ارسال نامشخص است.',
            'updated_at' => now(),
        ]);

        Bus::fake();

        $this->actingAs($owner)
            ->patch('/workspaces/'.$workspace->getKey().'/sms/messages/'.$messageId.'/outcome', [
                'resolution' => 'delivered',
                'provider_message_id' => $providerMessageId,
                'reason' => 'تحویل پیام در پنل Provider بررسی و تأیید شد.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('sms_messages', [
            'id' => $messageId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'delivered',
            'provider_message_id' => $providerMessageId,
        ]);
        $this->assertNotNull(DB::table('sms_messages')->where('id', $messageId)->value('delivered_at'));
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'sms.message.outcome_manually_resolved',
            'subject_id' => $messageId,
        ]);
        Bus::assertNotDispatched(\App\Jobs\SendSmsJob::class);
    }

    public function test_revoked_consent_after_queueing_suppresses_delivery(): void
    {
        [$owner, $tenant, $workspace, $partyId, $messageId] = $this->queuedMessage();
        $provider = $this->provider();
        $this->app->instance(SmsProvider::class, $provider);
        $sms = app(SmsService::class);

        $this->recordConsent(
            $tenant->getKey(),
            $workspace->getKey(),
            $partyId,
            $owner->getKey(),
            'revoked',
        );

        $sms->deliver($messageId);

        $this->assertSame(0, $provider->calls);
        $this->assertDatabaseHas('sms_messages', [
            'id' => $messageId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'failed',
            'sending_at' => null,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'sms.message.suppressed',
            'subject_id' => $messageId,
        ]);
    }

    public function test_latest_granted_consent_allows_delivery_after_an_earlier_revocation(): void
    {
        [$owner, $tenant, $workspace, $partyId, $messageId] = $this->queuedMessage();
        $provider = $this->provider();
        $this->app->instance(SmsProvider::class, $provider);
        $sms = app(SmsService::class);

        $this->recordConsent(
            $tenant->getKey(),
            $workspace->getKey(),
            $partyId,
            $owner->getKey(),
            'revoked',
        );
        $this->recordConsent(
            $tenant->getKey(),
            $workspace->getKey(),
            $partyId,
            $owner->getKey(),
            'granted',
        );

        $sms->deliver($messageId);

        $this->assertSame(1, $provider->calls);
        $this->assertDatabaseHas('sms_messages', [
            'id' => $messageId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'sent',
            'provider_status_code' => 200,
        ]);
    }

    public function test_daily_sms_limit_resets_at_workspace_local_midnight(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-06 19:59:00', 'UTC'));

        try {
            [$owner, $tenant, $workspace, $partyId] = $this->queuedMessage();
            DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->update(['timezone' => 'Asia/Tehran']);
            DB::table('sms_workspace_settings')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->update(['daily_message_limit' => 1]);

            Bus::fake();
            Carbon::setTestNow(Carbon::parse('2026-12-06 20:31:00', 'UTC'));

            $messageId = app(SmsService::class)->queueMessage(
                $workspace->getKey(),
                $partyId,
                $owner,
                'transactional',
                'پیامک روز جدید',
                'sms-workspace-local-day-0001',
                null,
                'financial.receivable.due_reminder',
            );

            $this->assertGreaterThan(0, $messageId);
            $this->assertDatabaseCount('sms_messages', 2);
            $this->assertDatabaseHas('sms_messages', [
                'id' => $messageId,
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'status' => 'queued',
                'idempotency_key' => 'sms-workspace-local-day-0001',
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_sms_delivery_callback_requires_a_valid_signature_and_is_idempotent(): void
    {
        [, $tenant, $workspace, , $messageId] = $this->queuedMessage();
        $providerMessageId = 'sms-callback-provider-001';
        $secret = 'sms-callback-test-secret';
        config(['services.sms.delivery_secret' => $secret]);

        DB::table('sms_messages')->where('id', $messageId)->update([
            'status' => 'unknown',
            'provider_message_id' => $providerMessageId,
            'sent_at' => now(),
            'updated_at' => now(),
        ]);

        $payload = [
            'message_id' => $providerMessageId,
            'status' => 'delivered',
            'status_code' => 200,
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

        $this->postJson('/api/v1/sms/delivery-report', $payload, [
            'X-Sms-Timestamp' => $timestamp,
            'X-Sms-Signature' => str_repeat('0', 64),
        ])->assertUnauthorized()->assertJsonPath('error.code', 'invalid_signature');

        $this->assertDatabaseHas('sms_messages', [
            'id' => $messageId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'unknown',
        ]);

        $this->postJson('/api/v1/sms/delivery-report', $payload, [
            'X-Sms-Timestamp' => $timestamp,
            'X-Sms-Signature' => $signature,
        ])->assertOk()->assertJsonPath('data.accepted', true);

        $this->assertDatabaseHas('sms_messages', [
            'id' => $messageId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'delivered',
            'provider_status_code' => 200,
        ]);

        $this->postJson('/api/v1/sms/delivery-report', $payload, [
            'X-Sms-Timestamp' => $timestamp,
            'X-Sms-Signature' => $signature,
        ])->assertOk();

        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'sms.message.delivered')
            ->where('subject_id', $messageId)
            ->count());

        $lateFailure = [
            'message_id' => $providerMessageId,
            'status' => 'failed',
            'status_code' => 503,
        ];
        $lateFailureBody = json_encode($lateFailure, JSON_THROW_ON_ERROR);
        $lateFailureTimestamp = (string) (time() + 1);
        $lateFailureSignature = hash_hmac(
            'sha256',
            $lateFailureTimestamp.'.'.$lateFailureBody,
            $secret,
        );

        $this->postJson('/api/v1/sms/delivery-report', $lateFailure, [
            'X-Sms-Timestamp' => $lateFailureTimestamp,
            'X-Sms-Signature' => $lateFailureSignature,
        ])->assertOk()->assertJsonPath('data.accepted', true);

        $this->assertDatabaseHas('sms_messages', [
            'id' => $messageId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'delivered',
            'provider_status_code' => 200,
        ]);
        $this->assertDatabaseHas('sms_delivery_reports', [
            'provider_message_id' => $providerMessageId,
            'status' => 'delivered',
        ]);
        $this->assertSame(1, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'sms.message.delivered')
            ->where('subject_id', $messageId)
            ->count());
    }

    public function test_provider_message_id_collision_cannot_cross_workspace_sms_messages(): void
    {
        [, $tenantA, $workspaceA, , $messageA] = $this->queuedMessage();
        [, $tenantB, $workspaceB, , $messageB] = $this->queuedMessage();
        $providerMessageId = 'sms-shared-provider-id-collision-001';
        config(['services.sms.idempotency_supported' => true]);

        $provider = new class($providerMessageId) implements SmsProvider
        {
            public function __construct(private readonly string $providerMessageId) {}

            public function send(string $recipient, string $sender, string $message, string $idempotencyKey): array
            {
                return [
                    'provider_message_id' => $this->providerMessageId,
                    'status_code' => 200,
                ];
            }
        };
        $this->app->instance(SmsProvider::class, $provider);

        $sms = app(SmsService::class);
        app(CurrentTenant::class)->set($tenantA);
        $sms->deliver($messageA);

        $this->assertDatabaseHas('sms_messages', [
            'tenant_id' => $tenantA->getKey(),
            'workspace_id' => $workspaceA->getKey(),
            'id' => $messageA,
            'status' => 'sent',
            'provider_message_id' => $providerMessageId,
        ]);

        try {
            DB::table('sms_messages')
                ->where('tenant_id', $tenantB->getKey())
                ->where('workspace_id', $workspaceB->getKey())
                ->where('id', $messageB)
                ->update(['provider_message_id' => $providerMessageId]);
            $this->fail('The database must reject a Provider ID already assigned to another Workspace.');
        } catch (QueryException) {
            // The global unique index is the final cross-Workspace boundary.
        }

        app(CurrentTenant::class)->set($tenantB);
        $sms->deliver($messageB);

        $this->assertDatabaseHas('sms_messages', [
            'tenant_id' => $tenantB->getKey(),
            'workspace_id' => $workspaceB->getKey(),
            'id' => $messageB,
            'status' => 'unknown',
            'provider_message_id' => null,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenantB->getKey(),
            'workspace_id' => $workspaceB->getKey(),
            'event_key' => 'sms.message.outcome_unknown',
            'subject_id' => $messageB,
        ]);

        Bus::fake();
        app(CurrentTenant::class)->set($tenantA);
        $sms->recordDeliveryReport($providerMessageId, true, 200);

        $this->assertDatabaseHas('sms_messages', [
            'tenant_id' => $tenantA->getKey(),
            'workspace_id' => $workspaceA->getKey(),
            'id' => $messageA,
            'status' => 'delivered',
            'provider_message_id' => $providerMessageId,
        ]);
        $this->assertDatabaseHas('sms_messages', [
            'tenant_id' => $tenantB->getKey(),
            'workspace_id' => $workspaceB->getKey(),
            'id' => $messageB,
            'status' => 'unknown',
            'provider_message_id' => null,
        ]);
        $this->assertNotNull(DB::table('sms_delivery_reports')
            ->where('provider_message_id', $providerMessageId)
            ->value('applied_at'));
        Bus::assertDispatched(ApplySmsDeliveryReportJob::class);
    }

}

<?php

namespace Tests\Feature\Integrations;

use App\Models\Plan;
use App\Models\User;
use App\Services\Integrations\ApiTokenService;
use App\Services\Integrations\WebhookService;
use App\Services\Integrations\WebhookUrlPolicy;
use App\Services\Subscriptions\ChangeSubscriptionPlan;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WebhookDeliveryQueueTest extends TestCase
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

    private function endpoint(User $owner, int $tenantId, int $workspaceId, array $events): int
    {
        return (int) DB::table('api_webhook_endpoints')->insertGetId([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'name' => 'Endpoint آزمایشی',
            'url' => 'https://trusted.example.test/events',
            'signing_secret_encrypted' => Crypt::encryptString('test-webhook-signing-secret'),
            'events' => json_encode($events, JSON_THROW_ON_ERROR),
            'is_active' => true,
            'max_attempts' => 6,
            'timeout_seconds' => 10,
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_endpoint_creation_is_rejected_for_an_over_quota_workspace_after_downgrade(): void
    {
        [$owner, $tenant, $firstWorkspace] = $this->business('Webhook downgrade first workspace');
        $readOnlyWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Webhook downgrade over quota'],
            ['name' => 'Webhook downgrade over quota organization', 'business_type' => 'retail'],
        );

        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();
        app(ChangeSubscriptionPlan::class)->execute($tenant, $businessPlan->getKey(), $owner, [$firstWorkspace->getKey()]);
        app(CurrentTenant::class)->set($tenant);

        $this->expectException(AuthorizationException::class);

        app(WebhookService::class)->createEndpoint(
            (int) $readOnlyWorkspace->getKey(),
            $owner,
            [
                'name' => 'Blocked endpoint',
                'url' => 'https://trusted.example.test/events',
                'events' => ['sale.posted'],
                'max_attempts' => 6,
                'timeout_seconds' => 10,
            ],
        );
    }

    public function test_duplicate_webhook_delivery_key_is_persisted_only_once(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Webhook deduplication');
        $endpointId = $this->endpoint($owner, $tenant->getKey(), $workspace->getKey(), ['sale.posted']);
        $idempotencyKey = 'webhook:'.$endpointId.':sale.posted:9001';
        $row = [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'endpoint_id' => $endpointId,
            'event_key' => 'sale.posted',
            'idempotency_key' => $idempotencyKey,
            'payload' => json_encode([
                'id' => 'test-event-9001',
                'event' => 'sale.posted',
                'data' => ['sale_id' => 9001],
            ], JSON_THROW_ON_ERROR),
            'status' => 'queued',
            'attempts' => 0,
            'manual_retry_count' => 0,
            'next_attempt_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $first = DB::table('api_webhook_deliveries')->insertOrIgnore($row);
        $second = DB::table('api_webhook_deliveries')->insertOrIgnore($row);

        $this->assertSame(1, $first);
        $this->assertSame(0, $second);
        $this->assertSame(
            1,
            DB::table('api_webhook_deliveries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('idempotency_key', $idempotencyKey)
                ->count(),
        );
    }

    public function test_queue_event_encrypts_sensitive_payload_data_at_rest(): void
    {
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Webhook encrypted payload');
        $this->endpoint($owner, $tenant->getKey(), $workspace->getKey(), ['sale.posted']);

        $queued = app(WebhookService::class)->queueEvent(
            $workspace->getKey(),
            $owner,
            'sale.posted',
            9011,
            [
                'party_name' => 'طرف‌حساب محرمانه',
                'amount' => '1200000.0000',
            ],
        );

        $this->assertCount(1, $queued);
        $delivery = DB::table('api_webhook_deliveries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $queued[0])
            ->first();

        $this->assertNotNull($delivery);
        $this->assertSame(
            ['encrypted' => true],
            json_decode((string) $delivery->payload, true, 512, JSON_THROW_ON_ERROR),
        );
        $this->assertNotNull($delivery->payload_ciphertext);
        $this->assertStringNotContainsString('طرف‌حساب محرمانه', (string) $delivery->payload);
        $this->assertStringNotContainsString('طرف‌حساب محرمانه', (string) $delivery->payload_ciphertext);

        $decryptedPayload = Crypt::decryptString((string) $delivery->payload_ciphertext);
        $decodedPayload = json_decode($decryptedPayload, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('طرف‌حساب محرمانه', $decodedPayload['data']['party_name']);
        $this->assertSame('1200000.0000', $decodedPayload['data']['amount']);
    }

    public function test_unsubscribed_event_does_not_create_delivery(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Webhook event allowlist');
        $this->endpoint($owner, $tenant->getKey(), $workspace->getKey(), ['sale.returned']);

        $queued = app(WebhookService::class)->queueEvent(
            $workspace->getKey(),
            $owner,
            'sale.posted',
            9002,
            ['sale_id' => 9002],
            true,
        );

        $this->assertSame([], $queued);
        $this->assertSame(0, DB::table('api_webhook_deliveries')->count());
    }

    public function test_event_cannot_be_queued_through_another_tenant_workspace(): void
    {
        [$owner, $tenantA, $workspaceA] = $this->business('Webhook tenant A');
        [, , $workspaceB] = $this->business('Webhook tenant B');
        app(CurrentTenant::class)->set($tenantA);

        $this->expectException(ModelNotFoundException::class);

        app(WebhookService::class)->queueEvent(
            $workspaceB->getKey(),
            $owner,
            'sale.posted',
            9003,
            ['sale_id' => 9003],
            true,
        );
    }

    public function test_manual_retry_is_limited_to_three_requests_per_failed_delivery(): void
    {
        Bus::fake();

        [$owner, $tenant, $workspace] = $this->business('Webhook manual retry limit');
        $workspaceId = (int) $workspace->getKey();
        $endpointId = $this->endpoint(
            $owner,
            (int) $tenant->getKey(),
            $workspaceId,
            ['sale.posted'],
        );

        $deliveryId = (int) DB::table('api_webhook_deliveries')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'endpoint_id' => $endpointId,
            'event_key' => 'sale.posted',
            'idempotency_key' => 'webhook:manual-retry:'.$endpointId.':9004',
            'payload' => json_encode([
                'id' => 'test-event-9004',
                'event' => 'sale.posted',
                'data' => ['sale_id' => 9004],
            ], JSON_THROW_ON_ERROR),
            'status' => 'failed',
            'attempts' => 6,
            'manual_retry_count' => 0,
            'last_error' => 'Remote endpoint unavailable',
            'next_attempt_at' => null,
            'sending_at' => null,
            'delivered_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $webhooks = app(WebhookService::class);

        for ($retry = 1; $retry <= 3; $retry++) {
            if ($retry > 1) {
                DB::table('api_webhook_deliveries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspaceId)
                    ->where('id', $deliveryId)
                    ->update(['status' => 'failed', 'updated_at' => now()]);
            }

            $webhooks->retry($workspaceId, $deliveryId, $owner);

            $this->assertDatabaseHas('api_webhook_deliveries', [
                'id' => $deliveryId,
                'status' => 'queued',
                'attempts' => 0,
                'manual_retry_count' => $retry,
                'last_error' => null,
            ]);
        }

        DB::table('api_webhook_deliveries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('id', $deliveryId)
            ->update(['status' => 'failed', 'updated_at' => now()]);

        try {
            $webhooks->retry($workspaceId, $deliveryId, $owner);
            $this->fail('A fourth manual retry must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('delivery', $exception->errors());
        }

        $this->assertDatabaseHas('api_webhook_deliveries', [
            'id' => $deliveryId,
            'status' => 'failed',
            'manual_retry_count' => 3,
        ]);
        $this->assertSame(
            3,
            DB::table('audit_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('event_key', 'webhook.delivery.retry_requested')
                ->where('subject_id', $deliveryId)
                ->count(),
        );
    }

    public function test_delivery_sends_a_timestamped_hmac_signature_for_the_exact_json_body(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Webhook signature verification');
        $workspaceId = (int) $workspace->getKey();
        $endpointId = $this->endpoint($owner, (int) $tenant->getKey(), $workspaceId, ['sale.posted']);
        $idempotencyKey = 'webhook:signature:'.$endpointId.':9005';
        $payload = [
            'id' => 'test-event-9005',
            'event' => 'sale.posted',
            'data' => ['sale_id' => 9005, 'amount' => '12.5000'],
        ];

        $deliveryId = (int) DB::table('api_webhook_deliveries')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'endpoint_id' => $endpointId,
            'event_key' => 'sale.posted',
            'idempotency_key' => $idempotencyKey,
            'payload' => json_encode(['encrypted' => true], JSON_THROW_ON_ERROR),
            'payload_ciphertext' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
            'status' => 'queued',
            'attempts' => 0,
            'manual_retry_count' => 0,
            'next_attempt_at' => '2000-01-01 00:00:00',
            'sending_at' => null,
            'delivered_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $policy = \Mockery::mock(WebhookUrlPolicy::class);
        $policy->shouldReceive('resolve')
            ->once()
            ->with('https://trusted.example.test/events')
            ->andReturn([
                'url' => 'https://trusted.example.test/events',
                'host' => 'trusted.example.test',
                'ip' => '93.184.216.34',
                'port' => 443,
            ]);
        $this->app->instance(WebhookUrlPolicy::class, $policy);

        Http::fake(
            static fn (ClientRequest $request) => Http::response(['accepted' => true], 202),
        );

        app(WebhookService::class)->deliver($deliveryId);

        $recorded = Http::recorded();
        $delivery = DB::table('api_webhook_deliveries')->where('id', $deliveryId)->first();

        $this->assertCount(
            1,
            $recorded,
            'Expected one outbound request; delivery status: '.($delivery->status ?? 'missing')
                .'; last error: '.($delivery->last_error ?? 'none'),
        );

        /** @var ClientRequest $request */
        $request = $recorded->first()[0];
        $this->assertSame('https://trusted.example.test/events', $request->url());

        $timestampHeader = $request->header('X-Lenya-Timestamp');
        $signatureHeader = $request->header('X-Lenya-Signature');
        $timestamp = is_array($timestampHeader) ? (string) ($timestampHeader[0] ?? '') : (string) $timestampHeader;
        $signature = is_array($signatureHeader) ? (string) ($signatureHeader[0] ?? '') : (string) $signatureHeader;
        $deliveries = (array) $request->header('X-Lenya-Delivery');
        $body = $request->body();
        $expected = 'sha256='.hash_hmac(
            'sha256',
            $timestamp.'.'.$body,
            'test-webhook-signing-secret',
        );

        $this->assertContains($idempotencyKey, $deliveries);
        $this->assertTrue($request->hasHeader('X-Lenya-Event'));
        $this->assertNotSame('', $timestamp);
        $this->assertSame($expected, $signature);
        $this->assertEquals([
            'id' => 'test-event-9005',
            'event' => 'sale.posted',
            'data' => ['sale_id' => 9005, 'amount' => '12.5000'],
        ], json_decode($body, true));

        $this->assertDatabaseHas('api_webhook_deliveries', [
            'id' => $deliveryId,
            'status' => 'delivered',
            'response_status' => 202,
        ]);
    }

    public function test_stale_worker_response_cannot_overwrite_a_newer_delivery_attempt(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Webhook stale worker fencing');
        $workspaceId = (int) $workspace->getKey();
        $endpointId = $this->endpoint($owner, (int) $tenant->getKey(), $workspaceId, ['sale.posted']);
        $deliveryId = (int) DB::table('api_webhook_deliveries')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'endpoint_id' => $endpointId,
            'event_key' => 'sale.posted',
            'idempotency_key' => 'webhook:stale-worker:'.$endpointId.':9007',
            'payload' => json_encode([
                'id' => 'test-event-9007',
                'event' => 'sale.posted',
                'data' => ['sale_id' => 9007],
            ], JSON_THROW_ON_ERROR),
            'status' => 'queued',
            'attempts' => 0,
            'manual_retry_count' => 0,
            'next_attempt_at' => now(),
            'sending_at' => null,
            'delivered_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $policy = \Mockery::mock(WebhookUrlPolicy::class);
        $policy->shouldReceive('resolve')
            ->once()
            ->andReturn([
                'url' => 'https://trusted.example.test/events',
                'host' => 'trusted.example.test',
                'ip' => '93.184.216.34',
                'port' => 443,
            ]);
        $this->app->instance(WebhookUrlPolicy::class, $policy);

        Http::fake(static function (ClientRequest $request) use ($deliveryId, $tenant, $workspaceId) {
            DB::table('api_webhook_deliveries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspaceId)
                ->where('id', $deliveryId)
                ->update([
                    'status' => 'sending',
                    'attempts' => 2,
                    'sending_at' => now(),
                    'response_status' => null,
                    'last_error' => null,
                    'updated_at' => now(),
                ]);

            return Http::response(['accepted' => true], 202);
        });

        app(WebhookService::class)->deliver($deliveryId);

        $delivery = DB::table('api_webhook_deliveries')->where('id', $deliveryId)->first();

        $this->assertSame('sending', $delivery->status);
        $this->assertSame(2, (int) $delivery->attempts);
        $this->assertNull($delivery->response_status);
        $this->assertNull($delivery->delivered_at);
        $this->assertNotNull($delivery->sending_at);
    }

    public function test_retryable_webhook_responses_apply_the_first_backoff_window(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Webhook retry backoff');
        $workspaceId = (int) $workspace->getKey();
        $endpointId = $this->endpoint($owner, (int) $tenant->getKey(), $workspaceId, ['sale.posted']);
        $deliveryId = (int) DB::table('api_webhook_deliveries')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'endpoint_id' => $endpointId,
            'event_key' => 'sale.posted',
            'idempotency_key' => 'webhook:backoff:'.$endpointId.':9006',
            'payload' => json_encode([
                'id' => 'test-event-9006',
                'event' => 'sale.posted',
                'data' => ['sale_id' => 9006],
            ], JSON_THROW_ON_ERROR),
            'status' => 'queued',
            'attempts' => 0,
            'manual_retry_count' => 0,
            'next_attempt_at' => now(),
            'sending_at' => null,
            'delivered_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $policy = \Mockery::mock(WebhookUrlPolicy::class);
        $policy->shouldReceive('resolve')
            ->once()
            ->andReturn([
                'url' => 'https://trusted.example.test/events',
                'host' => 'trusted.example.test',
                'ip' => '93.184.216.34',
                'port' => 443,
            ]);
        $this->app->instance(WebhookUrlPolicy::class, $policy);
        Http::fake([
            'https://trusted.example.test/events' => Http::response(['temporary' => true], 503),
        ]);

        $before = now();
        try {
            app(WebhookService::class)->deliver($deliveryId);
            $this->fail('A retryable HTTP response must be retried by the queue.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Webhook target returned a retryable HTTP status.', $exception->getMessage());
        }

        $delivery = DB::table('api_webhook_deliveries')->where('id', $deliveryId)->first();
        $this->assertSame('retrying', $delivery->status);
        $this->assertSame(1, (int) $delivery->attempts);
        $this->assertSame(503, (int) $delivery->response_status);
        $this->assertNotNull($delivery->next_attempt_at);
        $this->assertSame(
            60,
            (int) Carbon::parse($delivery->updated_at)->diffInSeconds(
                Carbon::parse($delivery->next_attempt_at),
            ),
        );
        $this->assertSame('Remote endpoint returned HTTP 503', $delivery->last_error);
    }

    public function test_stale_job_from_before_manual_retry_cannot_claim_or_overwrite_new_generation(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Webhook retry generation fencing');
        $endpointId = $this->endpoint($owner, $tenant->getKey(), $workspace->getKey(), ['sale.posted']);
        $deliveryId = (int) DB::table('api_webhook_deliveries')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'endpoint_id' => $endpointId,
            'event_key' => 'sale.posted',
            'idempotency_key' => 'webhook:generation:'.$endpointId.':9010',
            'payload' => json_encode(['id' => 'generation-event', 'event' => 'sale.posted', 'data' => []], JSON_THROW_ON_ERROR),
            'status' => 'queued',
            'attempts' => 0,
            'manual_retry_count' => 1,
            'next_attempt_at' => now()->subMinute(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Http::fake();
        app(WebhookService::class)->deliver($deliveryId, 0);

        Http::assertNothingSent();
        $this->assertDatabaseHas('api_webhook_deliveries', [
            'id' => $deliveryId,
            'status' => 'queued',
            'attempts' => 0,
            'manual_retry_count' => 1,
        ]);
    }

    public function test_stale_failed_callback_cannot_mark_a_new_manual_retry_generation_failed(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Webhook failed callback generation fencing');
        $endpointId = $this->endpoint($owner, $tenant->getKey(), $workspace->getKey(), ['sale.posted']);
        $deliveryId = (int) DB::table('api_webhook_deliveries')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'endpoint_id' => $endpointId,
            'event_key' => 'sale.posted',
            'idempotency_key' => 'webhook:failed-generation:'.$endpointId.':9011',
            'payload' => json_encode(['id' => 'generation-failed-event', 'event' => 'sale.posted', 'data' => []], JSON_THROW_ON_ERROR),
            'status' => 'queued',
            'attempts' => 6,
            'manual_retry_count' => 1,
            'next_attempt_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(WebhookService::class)->markFailed($deliveryId, 0);

        $this->assertDatabaseHas('api_webhook_deliveries', [
            'id' => $deliveryId,
            'status' => 'queued',
            'manual_retry_count' => 1,
        ]);
    }

    public function test_endpoint_creation_rejects_disabled_actor_before_dns_resolution(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Webhook disabled owner');

        $owner->forceFill(['disabled_at' => now()])->save();

        $urlPolicy = \Mockery::mock(WebhookUrlPolicy::class);
        $urlPolicy->shouldNotReceive('resolve');
        $this->app->instance(WebhookUrlPolicy::class, $urlPolicy);

        try {
            app(WebhookService::class)->createEndpoint(
                (int) $workspace->getKey(),
                $owner,
                [
                    'name' => 'Blocked endpoint',
                    'url' => 'https://trusted.example.test/events',
                    'events' => ['sale.posted'],
                    'max_attempts' => 6,
                    'timeout_seconds' => 10,
                ],
            );

            $this->fail('A disabled account must not create a Webhook Endpoint.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('api_webhook_endpoints', 0);
        }
    }


    public function test_api_webhook_creation_rejects_a_token_revoked_during_url_resolution(): void
    {
        [$owner, $tenant, $workspace] = $this->business('Webhook token revocation race');
        $token = app(ApiTokenService::class)->create(
            (int) $workspace->getKey(),
            $owner,
            'Webhook revocation race',
            ['webhooks:manage'],
            null,
        );

        $urlPolicy = \\Mockery::mock(WebhookUrlPolicy::class);
        $urlPolicy->shouldReceive('resolve')
            ->once()
            ->andReturnUsing(function (string $url) use ($token): array {
                DB::table('api_tokens')
                    ->where('id', $token['record_id'])
                    ->update([
                        'revoked_at' => now(),
                        'updated_at' => now(),
                    ]);

                return [
                    'url' => $url,
                    'host' => 'trusted.example.test',
                    'ip' => '203.0.113.10',
                    'port' => 443,
                ];
            });
        $this->app->instance(WebhookUrlPolicy::class, $urlPolicy);

        $this->postJson(
            '/api/v1/workspaces/'.$workspace->getKey().'/webhooks',
            [
                'name' => 'Must not be persisted',
                'url' => 'https://trusted.example.test/events',
                'events' => ['sale.posted'],
                'max_attempts' => 6,
                'timeout_seconds' => 10,
            ],
            ['Authorization' => 'Bearer '.$token['token']],
        )->assertForbidden();

        $this->assertNotNull(DB::table('api_tokens')
            ->where('id', $token['record_id'])
            ->value('revoked_at'));
        $this->assertDatabaseCount('api_webhook_endpoints', 0);
    }


}

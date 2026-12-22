<?php

namespace App\Services\Integrations;

use App\Jobs\SendWebhookDeliveryJob;
use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceWideAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class WebhookService
{
    public const EVENTS = [
        'sale.posted',
        'sale.returned',
        'purchase.received',
        'financial.receivable.payment_recorded',
        'financial.payable.payment_recorded',
        'financial.receivable.due_reminder',
        'financial.payable.due_reminder',
        'hospitality.reservation.confirmed',
        'hospitality.reservation.cancelled',
        'hospitality.reservation.updated',
        'hospitality.stay.checked_in',
        'hospitality.stay.checked_out',
        'hospitality.folio.payment_recorded',
        'loyalty.member.enrolled',
        'loyalty.member.reactivated',
        'loyalty.member.deactivated',
        'loyalty.points.earned',
        'loyalty.points.redeemed',
        'loyalty.return.adjusted',
    ];

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly WebhookUrlPolicy $urlPolicy,
        private readonly WorkspaceWideAccess $workspaceWideAccess,
    ) {}

    private function context(int $workspaceId, ?User $actor, bool $write = false, bool $trustedOperation = false): array
    {
        $tenant = $this->currentTenant->require();
        $shouldLock = $write && DB::transactionLevel() > 0;

        if ($actor === null && ! $trustedOperation) {
            throw new AuthorizationException('برای عملیات کاربرمحور، Actor معتبر لازم است.');
        }

        if ($actor !== null) {
            $accountQuery = DB::table('users')->where('id', $actor->getKey());
            if ($shouldLock) {
                $accountQuery->lockForUpdate();
            }

            $account = $accountQuery->first(['disabled_at']);
            if (! $account || $account->disabled_at !== null) {
                throw new AuthorizationException('حساب فعال برای این عملیات لازم است.');
            }

            $tenantMembershipQuery = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $actor->getKey())
                ->where('status', 'active');
            if ($shouldLock) {
                $tenantMembershipQuery->lockForUpdate();
            }

            if (! $tenantMembershipQuery->first(['user_id'])) {
                throw new AuthorizationException('عضویت فعال در Tenant برای این عملیات لازم است.');
            }
        }

        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId);
        if ($shouldLock) {
            $workspaceQuery->lockForUpdate();
        }

        $workspace = $workspaceQuery->firstOrFail();
        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        if ($actor === null) {
            return [$tenant, $workspace];
        }

        $membershipQuery = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($shouldLock) {
            $membershipQuery->lockForUpdate();
        }

        $membership = $membershipQuery->first(['role']);
        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در این فضای کاری لازم است.');
        }

        if (! $trustedOperation) {
            $role = (string) $membership->role;
            $this->permissions->assert(
                $role,
                $write ? 'operations.manage' : 'operations.view',
                (int) $workspace->getKey(),
            );
            $this->workspaceWideAccess->assert(
                (int) $tenant->getKey(),
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                $role,
                $write,
            );
        }

        return [$tenant, $workspace];
    }

    /**
     * API-backed endpoint mutations serialize with token revocation after
     * the actor-first account and membership locks have been acquired.
     */
    private function lockApiTokenForMutation(
        ?int $apiTokenId,
        User $actor,
        Tenant $tenant,
        Workspace $workspace,
    ): void {
        if ($apiTokenId === null) {
            return;
        }

        if (DB::transactionLevel() < 1) {
            throw new \LogicException('API Webhook token validation must run inside a transaction.');
        }

        $token = DB::table('api_tokens')
            ->where('id', $apiTokenId)
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->lockForUpdate()
            ->first();

        if (
            ! $token
            || $token->revoked_at !== null
            || ($token->expires_at !== null && now()->greaterThanOrEqualTo($token->expires_at))
            || ! in_array('webhooks:manage', is_array($token->scopes)
                ? $token->scopes
                : (json_decode((string) $token->scopes, true) ?: []), true)
        ) {
            throw new AuthorizationException('توکن API پیش از ثبت تغییر Webhook لغو یا منقضی شده است.');
        }
    }

    private function audit(int $tenantId, int $workspaceId, ?int $actorId, string $event, string $subject, int $subjectId, array $metadata = []): void
    {
        AuditEvent::query()->create([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actorId,
            'event_key' => $event,
            'subject_type' => $subject,
            'subject_id' => $subjectId,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }

    public function dashboard(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $scope = fn ($query) => $query
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey());

        return [
            'workspace' => ['id' => $workspace->getKey(), 'name' => $workspace->name],
            'endpoints' => $scope(DB::table('api_webhook_endpoints'))
                ->orderByDesc('id')
                ->get([
                    'id', 'name', 'url', 'events', 'is_active', 'max_attempts',
                    'timeout_seconds', 'last_success_at', 'disabled_at', 'created_at',
                ])
                ->map(static function (object $endpoint): array {
                    return [
                        ...(array) $endpoint,
                        'events' => is_array($endpoint->events)
                            ? $endpoint->events
                            : (json_decode((string) $endpoint->events, true) ?: []),
                    ];
                }),
            'deliveries' => $scope(DB::table('api_webhook_deliveries'))
                ->leftJoin('api_webhook_endpoints', function ($join): void {
                    $join->on('api_webhook_endpoints.id', '=', 'api_webhook_deliveries.endpoint_id')
                        ->on('api_webhook_endpoints.tenant_id', '=', 'api_webhook_deliveries.tenant_id')
                        ->on('api_webhook_endpoints.workspace_id', '=', 'api_webhook_deliveries.workspace_id');
                })
                ->orderByDesc('api_webhook_deliveries.id')
                ->limit(100)
                ->get([
                    'api_webhook_deliveries.id',
                    'api_webhook_deliveries.endpoint_id',
                    'api_webhook_endpoints.name as endpoint_name',
                    'api_webhook_deliveries.event_key',
                    'api_webhook_deliveries.status',
                    'api_webhook_deliveries.attempts',
                    'api_webhook_deliveries.manual_retry_count',
                    'api_webhook_deliveries.response_status',
                    'api_webhook_deliveries.last_error',
                    'api_webhook_deliveries.next_attempt_at',
                    'api_webhook_deliveries.delivered_at',
                    'api_webhook_deliveries.created_at',
                ]),
            'events' => self::EVENTS,
            'allowedHostsConfigured' => (array) config('services.api_webhooks.allowed_hosts') !== [],
        ];
    }

    /**
     * Return aggregate delivery-health counts for the last 30 days.
     * Endpoint URLs, events, secrets, payloads, response codes, errors and
     * per-delivery identifiers are intentionally excluded.
     *
     * @return array<string, mixed>
     */
    public function assistantDeliveryStatusSummary(int $workspaceId, User $actor): array
    {
        [$tenant, $workspace] = $this->context($workspaceId, $actor, false);
        $from = now()->subDays(30);

        $rows = DB::table('api_webhook_deliveries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('created_at', '>=', $from)
            ->select('status')
            ->selectRaw('COUNT(*) AS delivery_count')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $knownStatuses = ['queued', 'sending', 'retrying', 'delivered', 'failed'];
        $byStatus = [];
        foreach ($knownStatuses as $status) {
            $byStatus[] = [
                'status' => $status,
                'count' => (int) ($rows->get($status)?->delivery_count ?? 0),
            ];
        }

        $otherCount = $rows
            ->reject(static fn (object $row, string $status): bool => in_array($status, $knownStatuses, true))
            ->sum(static fn (object $row): int => (int) $row->delivery_count);
        if ($otherCount > 0) {
            $byStatus[] = ['status' => 'other', 'count' => $otherCount];
        }

        return [
            'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
            'period_days' => 30,
            'total_deliveries' => array_sum(array_column($byStatus, 'count')),
            'by_status' => $byStatus,
        ];
    }

    public function createEndpoint(int $workspaceId, User $actor, array $data, ?int $apiTokenId = null): array
    {
        // Reject unauthorized callers before DNS resolution. This preflight is
        // intentionally repeated under row locks in the write transaction.
        $this->context($workspaceId, $actor, true);
        $resolved = $this->urlPolicy->resolve((string) $data['url']);
        $events = array_values(array_unique($data['events'] ?? []));

        if ($events === [] || array_diff($events, self::EVENTS) !== []) {
            throw ValidationException::withMessages(['events' => 'حداقل یک رویداد معتبر باید انتخاب شود.']);
        }

        return DB::transaction(function () use ($workspaceId, $actor, $data, $resolved, $events, $apiTokenId): array {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $this->lockApiTokenForMutation($apiTokenId, $actor, $tenant, $workspace);
            app(EntitlementService::class)
                ->assertCanWriteBusinessWorkspace($tenant, $workspace, true);

            $secret = Str::random(64);
            $id = (int) DB::table('api_webhook_endpoints')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'name' => trim($data['name']),
                'url' => $resolved['url'],
                'signing_secret_encrypted' => Crypt::encryptString($secret),
                'events' => json_encode($events, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'is_active' => true,
                'max_attempts' => (int) ($data['max_attempts'] ?? 6),
                'timeout_seconds' => (int) ($data['timeout_seconds'] ?? 10),
                'created_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'webhook.endpoint.created', 'api_webhook_endpoint', $id, [
                'name' => trim($data['name']),
                'host' => $resolved['host'],
                'events' => $events,
            ]);

            return ['id' => $id, 'secret' => $secret];
        });
    }

    public function disableEndpoint(int $workspaceId, int $endpointId, User $actor, ?int $apiTokenId = null): void
    {
        DB::transaction(function () use ($workspaceId, $endpointId, $actor, $apiTokenId): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $this->lockApiTokenForMutation($apiTokenId, $actor, $tenant, $workspace);
            $endpoint = DB::table('api_webhook_endpoints')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $endpointId)
                ->lockForUpdate()
                ->first();

            abort_unless($endpoint, 404);
            if (! $endpoint->is_active) {
                return;
            }

            DB::table('api_webhook_endpoints')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $endpointId)
                ->update([
                    'is_active' => false,
                    'disabled_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'webhook.endpoint.disabled', 'api_webhook_endpoint', $endpointId);
        });
    }

    public function enableEndpoint(int $workspaceId, int $endpointId, User $actor, ?int $apiTokenId = null): void
    {
        DB::transaction(function () use ($workspaceId, $endpointId, $actor, $apiTokenId): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $this->lockApiTokenForMutation($apiTokenId, $actor, $tenant, $workspace);

            $endpoint = DB::table('api_webhook_endpoints')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $endpointId)
                ->lockForUpdate()
                ->first();

            abort_unless($endpoint, 404);

            if ($endpoint->is_active) {
                return;
            }

            // Revalidate the destination at activation time so a previously
            // allowed host cannot be reused after DNS or allowlist changes.
            $resolved = $this->urlPolicy->resolve((string) $endpoint->url);

            DB::table('api_webhook_endpoints')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $endpointId)
                ->update([
                    'url' => $resolved['url'],
                    'is_active' => true,
                    'disabled_at' => null,
                    'updated_at' => now(),
                ]);

            $this->audit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor->getKey(),
                'webhook.endpoint.enabled',
                'api_webhook_endpoint',
                $endpointId,
                ['host' => $resolved['host']],
            );
        });
    }

    public function rotateSigningSecret(int $workspaceId, int $endpointId, User $actor, ?int $apiTokenId = null): array
    {
        return DB::transaction(function () use ($workspaceId, $endpointId, $actor, $apiTokenId): array {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $this->lockApiTokenForMutation($apiTokenId, $actor, $tenant, $workspace);

            $endpoint = DB::table('api_webhook_endpoints')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $endpointId)
                ->lockForUpdate()
                ->first();

            abort_unless($endpoint, 404);

            $secret = Str::random(64);

            DB::table('api_webhook_endpoints')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $endpointId)
                ->update([
                    'signing_secret_encrypted' => Crypt::encryptString($secret),
                    'updated_at' => now(),
                ]);

            $this->audit(
                $tenant->getKey(),
                $workspace->getKey(),
                $actor->getKey(),
                'webhook.endpoint.secret_rotated',
                'api_webhook_endpoint',
                $endpointId,
                ['name' => (string) $endpoint->name, 'host' => parse_url((string) $endpoint->url, PHP_URL_HOST)],
            );

            return ['id' => $endpointId, 'secret' => $secret];
        });
    }

    public function queueEvent(
        int $workspaceId,
        ?User $actor,
        string $eventKey,
        int $sourceId,
        array $payload,
        bool $trustedOperation = false,
    ): array {
        if (! in_array($eventKey, self::EVENTS, true)) {
            return [];
        }

        return DB::transaction(function () use ($workspaceId, $actor, $eventKey, $sourceId, $payload, $trustedOperation): array {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, ! $trustedOperation, $trustedOperation);

            $endpoints = DB::table('api_webhook_endpoints')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->orderBy('id')
                ->get();

            $queued = [];
            foreach ($endpoints as $endpoint) {
                $events = is_array($endpoint->events)
                    ? $endpoint->events
                    : (json_decode((string) $endpoint->events, true) ?: []);

                if (! in_array($eventKey, $events, true)) {
                    continue;
                }

                $idempotencyKey = 'webhook:'.$endpoint->id.':'.$eventKey.':'.$sourceId;
                $payloadJson = json_encode([
                    'id' => (string) Str::uuid(),
                    'event' => $eventKey,
                    'occurred_at' => now()->toIso8601String(),
                    'workspace' => ['id' => (int) $workspace->getKey()],
                    'data' => $payload,
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

                $inserted = DB::table('api_webhook_deliveries')->insertOrIgnore([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'endpoint_id' => $endpoint->id,
                    'event_key' => $eventKey,
                    'idempotency_key' => $idempotencyKey,
                    'payload' => json_encode(['encrypted' => true], JSON_THROW_ON_ERROR),
                    'payload_ciphertext' => Crypt::encryptString($payloadJson),
                    'status' => 'queued',
                    'attempts' => 0,
                    'manual_retry_count' => 0,
                    'next_attempt_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $deliveryId = (int) DB::table('api_webhook_deliveries')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('idempotency_key', $idempotencyKey)
                    ->value('id');

                if ($inserted > 0) {
                    SendWebhookDeliveryJob::dispatch($deliveryId, 0)->afterCommit();
                }
                $queued[] = $deliveryId;
            }

            return $queued;
        });
    }

    public function retry(int $workspaceId, int $deliveryId, User $actor, ?int $apiTokenId = null): void
    {
        DB::transaction(function () use ($workspaceId, $deliveryId, $actor, $apiTokenId): void {
            [$tenant, $workspace] = $this->context($workspaceId, $actor, true);
            $this->lockApiTokenForMutation($apiTokenId, $actor, $tenant, $workspace);

            $delivery = DB::table('api_webhook_deliveries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $deliveryId)
                ->lockForUpdate()
                ->first();

            abort_unless($delivery, 404);

            if ($delivery->status !== 'failed' || (int) $delivery->manual_retry_count >= 3) {
                throw ValidationException::withMessages(['delivery' => 'این تحویل ناموفق نیست یا سقف سه بار ارسال مجدد دستی را گذرانده است.']);
            }

            $endpoint = DB::table('api_webhook_endpoints')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $delivery->endpoint_id)
                ->first();

            if (! $endpoint || ! $endpoint->is_active) {
                throw ValidationException::withMessages(['endpoint' => 'Endpoint غیرفعال است و امکان ارسال مجدد ندارد.']);
            }

            DB::table('api_webhook_deliveries')->where('id', $deliveryId)->update([
                'status' => 'queued',
                'attempts' => 0,
                'manual_retry_count' => (int) $delivery->manual_retry_count + 1,
                'next_attempt_at' => now(),
                'last_error' => null,
                'updated_at' => now(),
            ]);

            SendWebhookDeliveryJob::dispatch($deliveryId, (int) $delivery->manual_retry_count + 1)->afterCommit();
            $this->audit($tenant->getKey(), $workspace->getKey(), $actor->getKey(), 'webhook.delivery.retry_requested', 'api_webhook_delivery', $deliveryId, [
                'manual_retry_count' => (int) $delivery->manual_retry_count + 1,
            ]);
        });
    }

    public function deliver(int $deliveryId, ?int $generation = null): void
    {
        $snapshot = DB::table('api_webhook_deliveries')->where('id', $deliveryId)->first();
        if (! $snapshot || in_array($snapshot->status, ['delivered', 'failed'], true)
            || ($generation !== null && (int) $snapshot->manual_retry_count !== $generation)) {
            return;
        }

        $result = DB::transaction(function () use ($deliveryId, $generation): ?array {
            $delivery = DB::table('api_webhook_deliveries')
                ->where('id', $deliveryId)
                ->lockForUpdate()
                ->first();

            if (! $delivery || in_array($delivery->status, ['delivered', 'failed'], true)
                || ($generation !== null && (int) $delivery->manual_retry_count !== $generation)) {
                return null;
            }

            if ($delivery->status === 'sending'
                && $delivery->sending_at !== null
                && now()->lessThan(Carbon::parse($delivery->sending_at)->addMinutes(10))) {
                return null;
            }

            if ($delivery->next_attempt_at !== null && now()->lessThan($delivery->next_attempt_at)) {
                return null;
            }

            $endpoint = DB::table('api_webhook_endpoints')
                ->where('tenant_id', $delivery->tenant_id)
                ->where('workspace_id', $delivery->workspace_id)
                ->where('id', $delivery->endpoint_id)
                ->first();

            if (! $endpoint || ! $endpoint->is_active) {
                DB::table('api_webhook_deliveries')->where('id', $deliveryId)->update([
                    'status' => 'failed',
                    'last_error' => 'Endpoint غیرفعال یا حذف شده است.',
                    'updated_at' => now(),
                ]);

                return null;
            }

            if ((int) $delivery->attempts >= (int) $endpoint->max_attempts) {
                DB::table('api_webhook_deliveries')
                    ->where('tenant_id', $delivery->tenant_id)
                    ->where('workspace_id', $delivery->workspace_id)
                    ->where('id', $deliveryId)
                    ->update([
                        'status' => 'failed',
                        'sending_at' => null,
                        'next_attempt_at' => null,
                        'last_error' => 'حداکثر تعداد تلاش‌های تحویل Webhook به پایان رسیده است.',
                        'updated_at' => now(),
                    ]);

                $this->audit(
                    (int) $delivery->tenant_id,
                    (int) $delivery->workspace_id,
                    null,
                    'webhook.delivery.failed',
                    'api_webhook_delivery',
                    $deliveryId,
                    ['attempts' => (int) $delivery->attempts],
                );

                return null;
            }

            $attempt = (int) $delivery->attempts + 1;
            DB::table('api_webhook_deliveries')->where('id', $deliveryId)->update([
                'status' => 'sending',
                'sending_at' => now(),
                'attempts' => $attempt,
                'updated_at' => now(),
            ]);

            return [
                'delivery' => $delivery,
                'endpoint' => $endpoint,
                'attempt' => $attempt,
                'generation' => (int) $delivery->manual_retry_count,
            ];
        });

        if ($result === null) {
            return;
        }

        $delivery = $result['delivery'];
        $endpoint = $result['endpoint'];
        $attempt = $result['attempt'];
        $generation = $result['generation'];

        try {
            $resolved = $this->urlPolicy->resolve((string) $endpoint->url);
            $payloadJson = $delivery->payload_ciphertext !== null
                ? Crypt::decryptString((string) $delivery->payload_ciphertext)
                : (string) $delivery->payload;
            $payload = json_decode($payloadJson, true, 512, JSON_THROW_ON_ERROR);
            $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $timestamp = (string) now()->timestamp;
            $signature = hash_hmac(
                'sha256',
                $timestamp.'.'.$body,
                Crypt::decryptString((string) $endpoint->signing_secret_encrypted),
            );

            $response = Http::withOptions([
                'allow_redirects' => false,
                'proxy' => '',
                'curl' => [
                    CURLOPT_RESOLVE => [$resolved['host'].':443:'.$resolved['ip']],
                ],
            ])
                ->timeout((int) $endpoint->timeout_seconds)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Lenya-Event' => (string) $delivery->event_key,
                    'X-Lenya-Delivery' => (string) $delivery->idempotency_key,
                    'X-Lenya-Timestamp' => $timestamp,
                    'X-Lenya-Signature' => 'sha256='.$signature,
                    'Idempotency-Key' => (string) $delivery->idempotency_key,
                ])
                ->withBody($body, 'application/json')
                ->send('POST', $resolved['url']);

            $status = $response->status();
            if ($response->successful()) {
                DB::transaction(function () use ($delivery, $endpoint, $deliveryId, $attempt, $generation, $status): void {
                    $updated = DB::table('api_webhook_deliveries')
                        ->where('tenant_id', $delivery->tenant_id)
                        ->where('workspace_id', $delivery->workspace_id)
                        ->where('id', $deliveryId)
                        ->where('status', 'sending')
                        ->where('attempts', $attempt)
                        ->where('manual_retry_count', $generation)
                        ->update([
                            'status' => 'delivered',
                            'response_status' => $status,
                            'last_error' => null,
                            'next_attempt_at' => null,
                            'sending_at' => null,
                            'delivered_at' => now(),
                            'updated_at' => now(),
                        ]);

                    // A newer worker may own this delivery after its lease expired.
                    // An older response must never overwrite that newer attempt.
                    if ($updated !== 1) {
                        return;
                    }

                    DB::table('api_webhook_endpoints')
                        ->where('tenant_id', $endpoint->tenant_id)
                        ->where('workspace_id', $endpoint->workspace_id)
                        ->where('id', $endpoint->id)
                        ->update(['last_success_at' => now(), 'updated_at' => now()]);

                    $this->audit((int) $delivery->tenant_id, (int) $delivery->workspace_id, null, 'webhook.delivery.succeeded', 'api_webhook_delivery', $deliveryId, [
                        'attempt' => $attempt,
                        'response_status' => $status,
                    ]);
                });

                return;
            }

            $retryable = $status >= 500 || $status === 429;
            $this->recordFailure($delivery, $endpoint, $deliveryId, $attempt, $generation, $status, 'Remote endpoint returned HTTP '.$status, $retryable);
            if ($retryable && $attempt < (int) $endpoint->max_attempts) {
                throw new \RuntimeException('Webhook target returned a retryable HTTP status.');
            }
        } catch (Throwable $exception) {
            $current = DB::table('api_webhook_deliveries')
                ->where('tenant_id', $delivery->tenant_id)
                ->where('workspace_id', $delivery->workspace_id)
                ->where('id', $deliveryId)
                ->first(['status', 'attempts', 'manual_retry_count']);

            if (! $current || (int) $current->attempts !== $attempt
                || (int) $current->manual_retry_count !== $generation) {
                return;
            }

            if ($current->status === 'retrying') {
                throw $exception;
            }

            if (in_array($current->status, ['delivered', 'failed'], true)) {
                return;
            }

            $retryable = $attempt < (int) $endpoint->max_attempts;
            $this->recordFailure(
                $delivery,
                $endpoint,
                $deliveryId,
                $attempt,
                $generation,
                null,
                $exception instanceof ValidationException ? 'Webhook URL validation failed.' : 'Webhook delivery failed due to a network, TLS, or provider error.',
                $retryable,
            );

            if ($retryable) {
                throw $exception;
            }
        }
    }

    private function recordFailure(
        object $delivery,
        object $endpoint,
        int $deliveryId,
        int $attempt,
        int $generation,
        ?int $status,
        string $reason,
        bool $retryable,
    ): void {
        $maxAttempts = (int) $endpoint->max_attempts;
        $canRetry = $retryable && $attempt < $maxAttempts;
        $retryDelays = [60, 120, 240, 480, 900];
        $delay = $retryDelays[min(count($retryDelays) - 1, max(0, $attempt - 1))];

        $updated = DB::table('api_webhook_deliveries')
            ->where('tenant_id', $delivery->tenant_id)
            ->where('workspace_id', $delivery->workspace_id)
            ->where('id', $deliveryId)
            ->where('status', 'sending')
            ->where('attempts', $attempt)
            ->where('manual_retry_count', $generation)
            ->update([
                'status' => $canRetry ? 'retrying' : 'failed',
                'response_status' => $status,
                'sending_at' => null,
                'last_error' => mb_substr($reason, 0, 500),
                'next_attempt_at' => $canRetry ? now()->addSeconds($delay) : null,
                'updated_at' => now(),
            ]);

        if ($updated !== 1) {
            return;
        }

        if (! $canRetry) {
            $this->audit((int) $delivery->tenant_id, (int) $delivery->workspace_id, null, 'webhook.delivery.failed', 'api_webhook_delivery', $deliveryId, [
                'attempts' => $attempt,
                'response_status' => $status,
            ]);
        }
    }

    public function markFailed(int $deliveryId, int $generation = 0): void
    {
        DB::transaction(function () use ($deliveryId, $generation): void {
            $delivery = DB::table('api_webhook_deliveries')
                ->where('id', $deliveryId)
                ->lockForUpdate()
                ->first();

            if (! $delivery || ! in_array($delivery->status, ['queued', 'sending', 'retrying'], true)
                || (int) $delivery->manual_retry_count !== $generation) {
                return;
            }

            $endpoint = DB::table('api_webhook_endpoints')
                ->where('tenant_id', $delivery->tenant_id)
                ->where('workspace_id', $delivery->workspace_id)
                ->where('id', $delivery->endpoint_id)
                ->first();

            // A queue failure may be from an earlier delivery generation.
            // Leave retryable attempts for the scheduled recovery worker.
            if ($endpoint && $endpoint->is_active && (int) $delivery->attempts < (int) $endpoint->max_attempts) {
                return;
            }

            $updated = DB::table('api_webhook_deliveries')
                ->where('tenant_id', $delivery->tenant_id)
                ->where('workspace_id', $delivery->workspace_id)
                ->where('id', $deliveryId)
                ->whereIn('status', ['queued', 'sending', 'retrying'])
                ->where('attempts', (int) $delivery->attempts)
                ->where('manual_retry_count', $generation)
                ->update([
                    'status' => 'failed',
                    'last_error' => 'Webhook پس از تلاش‌های مجاز ناموفق بود یا Endpoint دیگر فعال نیست.',
                    'next_attempt_at' => null,
                    'sending_at' => null,
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                return;
            }

            $this->audit(
                (int) $delivery->tenant_id,
                (int) $delivery->workspace_id,
                null,
                'webhook.delivery.failed',
                'api_webhook_delivery',
                $deliveryId,
                ['event_key' => $delivery->event_key, 'attempts' => $delivery->attempts],
            );
        });
    }
}

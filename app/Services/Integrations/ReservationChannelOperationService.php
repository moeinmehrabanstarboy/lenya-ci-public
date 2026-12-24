<?php

namespace App\Services\Integrations;

use App\Data\Integrations\ReservationChannelOperation;
use App\Data\Integrations\ReservationChannelOperationResult;
use App\Jobs\ProcessReservationChannelOperation;
use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ReservationChannelOperationService
{
    private const MAX_ATTEMPTS = 8;
    private const MAX_PAYLOAD_BYTES = 65536;
    private const PROCESSING_LEASE_MINUTES = 15;

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly WorkspaceProfileAccess $profileAccess,
        private readonly ReservationChannelRegistry $channels,
        private readonly WorkspaceIntegrationCredentialService $credentialService,
    ) {}

    public function submit(
        int $workspaceId,
        int $branchId,
        User $actor,
        string $provider,
        string $type,
        string $idempotencyKey,
        array $payload = [],
    ): int {
        if (preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $provider) !== 1) {
            throw ValidationException::withMessages([
                'provider' => 'شناسه کانال رزرو معتبر نیست.',
            ]);
        }

        if (! in_array($type, ReservationChannelOperation::supportedTypes(), true)) {
            throw ValidationException::withMessages([
                'operation' => 'نوع عملیات کانال رزرو پشتیبانی نمی‌شود.',
            ]);
        }

        if (preg_match('/^[A-Za-z0-9._:-]{16,64}$/', $idempotencyKey) !== 1) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'شناسه یکتای عملیات کانال معتبر نیست.',
            ]);
        }

        [$tenantId, $workspace, $branch] = $this->authorizedScope($workspaceId, $branchId, $actor, false, $type);

        $adapter = $this->channels->get($provider);
        if (! in_array($type, $adapter->capabilities(), true)) {
            throw ValidationException::withMessages([
                'operation' => 'این کانال رزرو قابلیت درخواستی را اعلام نکرده است.',
            ]);
        }
        $operation = new ReservationChannelOperation(
            $type,
            $tenantId,
            (int) $workspace->getKey(),
            (int) $branch->id,
            $idempotencyKey,
            $payload,
        );

        $canonicalPayload = $this->canonicalize($operation->payload);
        $encodedPayload = json_encode(
            $canonicalPayload,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
        if (strlen($encodedPayload) > self::MAX_PAYLOAD_BYTES) {
            throw ValidationException::withMessages([
                'payload' => 'حجم اطلاعات ارسال به کانال رزرو از سقف مجاز بیشتر است.',
            ]);
        }

        $payloadHash = hash('sha256', $encodedPayload);
        $payloadCiphertext = Crypt::encryptString($encodedPayload);

        $operationId = DB::transaction(function () use (
            $workspaceId,
            $branchId,
            $actor,
            $provider,
            $type,
            $idempotencyKey,
            $payloadHash,
            $payloadCiphertext,
        ): int {
            [$tenantId, $workspace, $branch] = $this->authorizedScope(
                $workspaceId,
                $branchId,
                $actor,
                true,
                $type,
            );

            $existing = DB::table('reservation_channel_operations')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspace->getKey())
                ->where('provider', $provider)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first(['id', 'payload_hash', 'operation_type', 'branch_id']);

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)
                    || (string) $existing->operation_type !== $type
                    || (int) $existing->branch_id !== (int) $branch->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'این شناسه برای عملیات کانال با اطلاعات متفاوتی ثبت شده است.',
                    ]);
                }

                return (int) $existing->id;
            }

            $now = now();
            $id = (int) DB::table('reservation_channel_operations')->insertGetId([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->id,
                'provider' => $provider,
                'operation_type' => $type,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'payload_ciphertext' => $payloadCiphertext,
                'status' => 'queued',
                'attempt_count' => 0,
                'available_at' => $now,
                'requested_by' => $actor->getKey(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->audit(
                $tenantId,
                (int) $workspace->getKey(),
                (int) $actor->getKey(),
                'reservation.channel.operation_queued',
                $id,
                [
                    'provider' => $provider,
                    'operation_type' => $type,
                    'branch_id' => (int) $branch->id,
                ],
            );

            return $id;
        }, 3);

        ProcessReservationChannelOperation::dispatch($operationId);

        return $operationId;
    }

    /**
     * Claim and execute a single persisted operation. The processing token
     * fences stale workers so a late provider response cannot overwrite a
     * newer retry or recovery attempt.
     */
    public function process(int $operationId): void
    {
        $claim = DB::transaction(function () use ($operationId): ?object {
            $row = DB::table('reservation_channel_operations')
                ->where('id', $operationId)
                ->lockForUpdate()
                ->first();

            if (! $row || in_array($row->status, ['succeeded', 'failed', 'unsupported'], true)) {
                return null;
            }

            $now = now();
            if ($row->status === 'processing'
                && $row->processing_at !== null
                && CarbonImmutable::parse($row->processing_at)->greaterThan(
                    CarbonImmutable::now()->subMinutes(self::PROCESSING_LEASE_MINUTES),
                )) {
                return null;
            }

            if ($row->available_at !== null && CarbonImmutable::parse($row->available_at)->greaterThan($now)) {
                return null;
            }

            if ((int) $row->attempt_count >= self::MAX_ATTEMPTS) {
                DB::table('reservation_channel_operations')
                    ->where('id', $operationId)
                    ->update([
                        'status' => 'failed',
                        'error_code' => 'max_attempts_exceeded',
                        'processed_at' => $now,
                        'processing_at' => null,
                        'processing_token' => null,
                        'updated_at' => $now,
                    ]);

                $this->audit(
                    (int) $row->tenant_id,
                    (int) $row->workspace_id,
                    (int) $row->requested_by,
                    'reservation.channel.operation_failed',
                    $operationId,
                    [
                        'provider' => (string) $row->provider,
                        'operation_type' => (string) $row->operation_type,
                        'error_code' => 'max_attempts_exceeded',
                    ],
                );

                return null;
            }

            $token = Str::random(48);
            $attempt = (int) $row->attempt_count + 1;
            DB::table('reservation_channel_operations')
                ->where('id', $operationId)
                ->update([
                    'status' => 'processing',
                    'attempt_count' => $attempt,
                    'processing_at' => $now,
                    'processing_token' => $token,
                    'error_code' => null,
                    'updated_at' => $now,
                ]);

            $row->attempt_count = $attempt;
            $row->processing_token = $token;
            $row->processing_at = $now;

            return $row;
        }, 3);

        if ($claim === null) {
            return;
        }

        $result = null;
        $previousTenant = $this->currentTenant->get();
        $tenant = Tenant::query()->find((int) $claim->tenant_id);
        $actor = User::query()->find((int) $claim->requested_by);

        if (! $tenant || ! $actor) {
            $result = new ReservationChannelOperationResult(
                ReservationChannelOperationResult::PERMANENT_FAILURE,
                errorCode: 'operation_scope_unavailable',
            );
        } else {
            $this->currentTenant->set($tenant);

            try {
                // A queued operation is not a permanent authorization grant.
                // Re-check the active Workspace, organization, subscription,
                // requester membership, module permission and branch membership
                // immediately before any provider-side action.
                [$tenantId, , $branch] = $this->authorizedScope(
                    (int) $claim->workspace_id,
                    (int) $claim->branch_id,
                    $actor,
                    false,
                    (string) $claim->operation_type,
                );
                if ($tenantId !== (int) $claim->tenant_id || (int) $branch->id !== (int) $claim->branch_id) {
                    throw new AuthorizationException('Reservation operation scope no longer matches its persisted request.');
                }

                $adapter = $this->channels->get((string) $claim->provider);
                if (! in_array((string) $claim->operation_type, $adapter->capabilities(), true)) {
                    $result = new ReservationChannelOperationResult(
                        ReservationChannelOperationResult::UNSUPPORTED,
                        errorCode: 'operation_not_supported',
                    );
                } else {
                    try {
                        $payloadJson = Crypt::decryptString((string) $claim->payload_ciphertext);
                        $payload = json_decode($payloadJson, true, 512, JSON_THROW_ON_ERROR);
                        if (! is_array($payload)) {
                            throw new \UnexpectedValueException('Stored reservation operation payload is invalid.');
                        }

                        $canonicalPayloadJson = json_encode(
                            $this->canonicalize($payload),
                            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                        );
                    } catch (Throwable) {
                        // Corrupt persisted input is permanent. Never retry a payload
                        // that cannot be authenticated, decoded or canonicalized.
                        $result = new ReservationChannelOperationResult(
                            ReservationChannelOperationResult::PERMANENT_FAILURE,
                            errorCode: 'stored_payload_unreadable',
                        );
                    }

                    if ($result === null
                        && ! hash_equals(
                            (string) $claim->payload_hash,
                            hash('sha256', $canonicalPayloadJson),
                        )) {
                        // Do not call an external provider with ciphertext whose
                        // canonical contents no longer match the submitted request.
                        $result = new ReservationChannelOperationResult(
                            ReservationChannelOperationResult::PERMANENT_FAILURE,
                            errorCode: 'stored_payload_integrity_mismatch',
                        );
                    }

                    if ($result === null) {
                        $operation = new ReservationChannelOperation(
                            (string) $claim->operation_type,
                            (int) $claim->tenant_id,
                            (int) $claim->workspace_id,
                            (int) $claim->branch_id,
                            (string) $claim->idempotency_key,
                            $payload,
                                $this->credentialService->credentialsForProvider(
                                    (int) $claim->tenant_id,
                                    (int) $claim->workspace_id,
                                    (string) $claim->provider,
                                ),
                        );
                        $result = $adapter->execute($operation);
                    }
                }
            } catch (AuthorizationException | \Illuminate\Database\Eloquent\ModelNotFoundException | \Symfony\Component\HttpKernel\Exception\HttpException) {
                $result = new ReservationChannelOperationResult(
                    ReservationChannelOperationResult::PERMANENT_FAILURE,
                    errorCode: 'operation_scope_unavailable',
                );
            } catch (\App\Exceptions\Integrations\ReservationChannelNotConfigured) {
                $result = new ReservationChannelOperationResult(
                    ReservationChannelOperationResult::PERMANENT_FAILURE,
                    errorCode: 'provider_not_configured',
                );
            } catch (Throwable) {
                $result = new ReservationChannelOperationResult(
                    ReservationChannelOperationResult::RETRYABLE_FAILURE,
                    errorCode: 'adapter_execution_failed',
                );
            } finally {
                $this->currentTenant->set($previousTenant);
            }
        }

        $this->persistResult($operationId, (string) $claim->processing_token, (int) $claim->attempt_count, $result);
    }

    private function persistResult(
        int $operationId,
        string $processingToken,
        int $attempt,
        ReservationChannelOperationResult $result,
    ): void {
        $externalReference = $this->safeProviderValue($result->externalReference, 160);
        $nextCursor = $this->safeProviderValue($result->nextCursor, 4096);
        if ($result->succeeded()
            && (($result->externalReference !== null && $externalReference === null)
                || ($result->nextCursor !== null && $nextCursor === null))) {
            $result = new ReservationChannelOperationResult(
                ReservationChannelOperationResult::PERMANENT_FAILURE,
                errorCode: 'invalid_provider_result',
            );
            $externalReference = null;
            $nextCursor = null;
        }

        $cursorCiphertext = $nextCursor === null ? null : Crypt::encryptString($nextCursor);
        $retryAt = null;
        $status = match ($result->status) {
            ReservationChannelOperationResult::SUCCEEDED => 'succeeded',
            ReservationChannelOperationResult::UNSUPPORTED => 'unsupported',
            ReservationChannelOperationResult::PERMANENT_FAILURE => 'failed',
            ReservationChannelOperationResult::RETRYABLE_FAILURE => $attempt >= self::MAX_ATTEMPTS
                ? 'failed'
                : 'retrying',
            default => 'failed',
        };

        if ($status === 'retrying') {
            $fallback = min(3600, 30 * (2 ** min(6, max(0, $attempt - 1))));
            $delay = min(3600, max(5, $result->retryAfterSeconds ?? $fallback));
            $retryAt = now()->addSeconds($delay);
        }

        $saved = DB::transaction(function () use (
            $operationId,
            $processingToken,
            $result,
            $status,
            $externalReference,
            $cursorCiphertext,
            $retryAt,
            $attempt,
        ): ?object {
            $row = DB::table('reservation_channel_operations')
                ->where('id', $operationId)
                ->where('processing_token', $processingToken)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                return null;
            }

            $now = now();
            DB::table('reservation_channel_operations')
                ->where('id', $operationId)
                ->where('processing_token', $processingToken)
                ->update([
                    'status' => $status,
                    'external_reference' => $externalReference,
                    'next_cursor_ciphertext' => $cursorCiphertext,
                    'error_code' => $result->errorCode,
                    'retry_after_seconds' => $retryAt === null
                        ? $result->retryAfterSeconds
                        : max(0, $now->diffInSeconds($retryAt, false)),
                    'available_at' => $retryAt,
                    'processing_at' => null,
                    'processing_token' => null,
                    'processed_at' => $status === 'retrying' ? null : $now,
                    'updated_at' => $now,
                ]);

            $event = match ($status) {
                'succeeded' => 'reservation.channel.operation_succeeded',
                'retrying' => 'reservation.channel.operation_retry_scheduled',
                'unsupported' => 'reservation.channel.operation_unsupported',
                default => 'reservation.channel.operation_failed',
            };
            $this->audit(
                (int) $row->tenant_id,
                (int) $row->workspace_id,
                (int) $row->requested_by,
                $event,
                $operationId,
                [
                    'provider' => (string) $row->provider,
                    'operation_type' => (string) $row->operation_type,
                    'status' => $status,
                    'attempt_count' => $attempt,
                    'error_code' => $result->errorCode,
                ],
            );

            return $row;
        }, 3);

        if ($saved !== null && $retryAt !== null) {
            ProcessReservationChannelOperation::dispatch($operationId)->delay($retryAt);
        }
    }

    /**
     * @return array{0:int,1:Workspace,2:object}
     */
    private function authorizedScope(
        int $workspaceId,
        int $branchId,
        User $actor,
        bool $forUpdate = false,
        ?string $operationType = null,
    ): array {
        $tenant = $this->currentTenant->require();
        $workspaceQuery = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspaceId);
        if ($forUpdate) {
            $workspaceQuery->lockForUpdate();
        }
        $workspace = $workspaceQuery->firstOrFail();

        abort_unless($workspace->isBusiness() && ! $workspace->isArchived(), 404);

        $tenantMembershipQuery = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey());
        if ($forUpdate) {
            $tenantMembershipQuery->lockForUpdate();
        }
        $tenantMembership = $tenantMembershipQuery->first(['id']);
        $membershipQuery = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $actor->getKey())
            ->where('status', 'active');
        if ($forUpdate) {
            $membershipQuery->lockForUpdate();
        }
        $membership = $tenantMembership !== null
            ? $membershipQuery->first()
            : null;

        if (! $membership) {
            throw new AuthorizationException('عضویت فعال در این Tenant و Workspace لازم است.');
        }

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->first(['status', 'business_type']);
        if (! $organization || $organization->status !== 'active') {
            throw new AuthorizationException('عملیات کانال رزرو در سازمان غیرفعال مجاز نیست.');
        }

        $profile = $this->profileAccess->profile($workspace);
        // Reservation channels are used by several industry profiles.
        // Authorize against the profile's actual primary module (hospitality,
        // restaurant, rental, industry workflows, store, etc.) instead of
        // assuming every non-retail business is an operations workspace.
        $modulePermission = ($profile['family'] ?? null) === 'contracting'
            ? 'projects'
            : (string) ($profile['primary_module'] ?? 'operations');
        $this->permissions->assert(
            (string) $membership->role,
            $modulePermission.'.manage',
            (int) $workspace->getKey(),
        );

        // Reservation cancellation can trigger deposits or refunds in the
        // connected provider, so it requires an explicit finance grant too.
        if ($operationType === ReservationChannelOperation::CANCEL_RESERVATION) {
            $this->permissions->assert(
                (string) $membership->role,
                'finance.manage',
                (int) $workspace->getKey(),
            );
        }

        $this->profileAccess->assertSupportsAnyModule($workspace, [$modulePermission]);

        $branchQuery = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $branchId)
            ->where('status', 'active');
        if ($forUpdate) {
            $branchQuery->lockForUpdate();
        }
        $branch = $branchQuery->first(['id']);

        abort_unless($branch, 404);

        if (! in_array((string) $membership->role, ['owner', 'admin'], true)) {
            $branchMembershipQuery = DB::table('branch_memberships')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('branch_id', $branchId)
                ->where('user_id', $actor->getKey())
                ->where('status', 'active');
            if ($forUpdate) {
                $branchMembershipQuery->lockForUpdate();
            }
            $branchMembership = $branchMembershipQuery->first(['id']);

            if (! $branchMembership) {
                throw new AuthorizationException('دسترسی به شعبه انتخاب‌شده برای عملیات کانال رزرو مجاز نیست.');
            }
        }

        return [(int) $tenant->getKey(), $workspace, $branch];
    }

    private function canonicalize(array $value): array
    {
        if (array_is_list($value)) {
            return array_map(function ($item) {
                if (is_array($item)) {
                    return $this->canonicalize($item);
                }
                if (is_object($item) || is_resource($item)) {
                    throw ValidationException::withMessages([
                        'payload' => 'اطلاعات عملیات کانال باید داده ساخت‌یافته ساده باشد.',
                    ]);
                }

                return $item;
            }, $value);
        }

        ksort($value);
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonicalize($item);
            } elseif (is_object($item) || is_resource($item)) {
                throw ValidationException::withMessages([
                    'payload' => 'اطلاعات عملیات کانال باید داده ساخت‌یافته ساده باشد.',
                ]);
            }
        }

        return $value;
    }

    private function safeProviderValue(?string $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        if (trim($value) === '' || mb_strlen($value) > $maxLength || preg_match('/[\x00-\x1F\x7F]/u', $value) === 1) {
            return null;
        }

        return trim($value);
    }

    private function audit(
        int $tenantId,
        int $workspaceId,
        int $actorId,
        string $eventKey,
        int $operationId,
        array $metadata,
    ): void {
        AuditEvent::query()->create([
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'actor_user_id' => $actorId,
            'event_key' => $eventKey,
            'subject_type' => 'reservation_channel_operation',
            'subject_id' => $operationId,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }
}

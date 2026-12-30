<?php

namespace Tests\Feature\Integrations;

use App\Contracts\Integrations\ReservationChannelAdapter;
use App\Data\Integrations\IntegrationConnectionHealth;
use App\Data\Integrations\IntegrationConnectionScope;
use App\Data\Integrations\ReservationChannelOperation;
use App\Data\Integrations\ReservationChannelOperationResult;
use App\Jobs\ProcessReservationChannelOperation;
use App\Models\Plan;
use App\Models\User;
use App\Services\Integrations\ReservationChannelOperationService;
use App\Services\Integrations\ReservationChannelRegistry;
use App\Services\Integrations\WorkspaceIntegrationCredentialService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ReservationChannelOperationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_submit_encrypts_payload_and_persists_scoped_idempotent_operation(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createWorkspace();
        $this->registerAdapter();
        Queue::fake();

        $payload = ['date' => '2026-12-24', 'available' => 4];
        $service = app(ReservationChannelOperationService::class);
        $id = $service->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_reservations',
            ReservationChannelOperation::PUSH_AVAILABILITY,
            'reservation-availability-0001',
            $payload,
        );
        $row = DB::table('reservation_channel_operations')->where('id', $id)->firstOrFail();

        $this->assertSame((int) $tenant->getKey(), (int) $row->tenant_id);
        $this->assertSame((int) $workspace->getKey(), (int) $row->workspace_id);
        $this->assertSame((int) $branch->getKey(), (int) $row->branch_id);
        $this->assertSame('queued', $row->status);
        $this->assertSame(0, (int) $row->attempt_count);
        $this->assertStringNotContainsString('2026-12-24', $row->payload_ciphertext);
        $this->assertSame(['available' => 4, 'date' => '2026-12-24'], json_decode(Crypt::decryptString($row->payload_ciphertext), true, 512, JSON_THROW_ON_ERROR));
        Queue::assertPushed(ProcessReservationChannelOperation::class, 1);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'reservation.channel.operation_queued',
            'subject_type' => 'reservation_channel_operation',
            'subject_id' => $id,
        ]);
    }

    public function test_idempotent_replay_returns_existing_record_and_rejects_changed_payload(): void
    {
        [$owner, , $workspace, $branch] = $this->createWorkspace();
        $this->registerAdapter();
        $service = app(ReservationChannelOperationService::class);
        $first = $service->submit(
            (int) $workspace->getKey(), (int) $branch->getKey(), $owner,
            'test_reservations', ReservationChannelOperation::PUSH_AVAILABILITY,
            'reservation-idempotency-0001', ['date' => '2026-12-24', 'available' => 2],
        );
        $again = $service->submit(
            (int) $workspace->getKey(), (int) $branch->getKey(), $owner,
            'test_reservations', ReservationChannelOperation::PUSH_AVAILABILITY,
            'reservation-idempotency-0001', ['available' => 2, 'date' => '2026-12-24'],
        );
        $this->assertSame($first, $again);
        $this->assertSame(1, DB::table('reservation_channel_operations')->count());
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->submit(
            (int) $workspace->getKey(), (int) $branch->getKey(), $owner,
            'test_reservations', ReservationChannelOperation::PUSH_AVAILABILITY,
            'reservation-idempotency-0001', ['date' => '2026-12-24', 'available' => 3],
        );
    }

    public function test_idempotency_key_is_bound_to_operation_type_and_branch(): void
    {
        [$owner, , $workspace, $branch] = $this->createWorkspace();
        $this->registerAdapter();
        Queue::fake();

        $service = app(ReservationChannelOperationService::class);
        $payload = ['date' => '2026-12-24', 'available' => 3];
        $idempotencyKey = 'reservation-scope-idempotency-0001';
        $firstId = $service->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_reservations',
            ReservationChannelOperation::PUSH_AVAILABILITY,
            $idempotencyKey,
            $payload,
        );

        try {
            $service->submit(
                (int) $workspace->getKey(),
                (int) $branch->getKey(),
                $owner,
                'test_reservations',
                ReservationChannelOperation::PUSH_RATES,
                $idempotencyKey,
                $payload,
            );
            $this->fail('A reservation idempotency key cannot be reused for a different operation type.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم رزروها',
            'status' => 'active',
        ]);

        try {
            $service->submit(
                (int) $workspace->getKey(),
                (int) $secondBranch->getKey(),
                $owner,
                'test_reservations',
                ReservationChannelOperation::PUSH_AVAILABILITY,
                $idempotencyKey,
                $payload,
            );
            $this->fail('A reservation idempotency key cannot be reused for another branch.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertSame(1, DB::table('reservation_channel_operations')
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame($firstId, (int) DB::table('reservation_channel_operations')
            ->where('workspace_id', $workspace->getKey())
            ->value('id'));
    }

    public function test_worker_rechecks_membership_before_calling_provider(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createWorkspace();
        $adapter = $this->adapter();
        $this->registerAdapter($adapter);
        Queue::fake();
        $service = app(ReservationChannelOperationService::class);
        $id = $service->submit(
            (int) $workspace->getKey(), (int) $branch->getKey(), $owner,
            'test_reservations', ReservationChannelOperation::PULL_RESERVATIONS,
            'reservation-pull-revoked-001', ['cursor' => null],
        );

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        $service->process($id);
        $this->assertNull($adapter->received);
        $this->assertDatabaseHas('reservation_channel_operations', [
            'id' => $id, 'status' => 'failed', 'error_code' => 'operation_scope_unavailable',
        ]);
    }

    public function test_worker_persists_success_and_encrypts_provider_cursor(): void
    {
        [$owner, , $workspace, $branch] = $this->createWorkspace();
        $adapter = $this->adapter();
        $adapter->result = new ReservationChannelOperationResult(
            ReservationChannelOperationResult::SUCCEEDED,
            externalReference: 'reservation-batch-42',
            nextCursor: 'private-cursor-42',
        );
        $this->registerAdapter($adapter);
        app(WorkspaceIntegrationCredentialService::class)->store(
            (int) $workspace->getKey(),
            $owner,
            'test_reservations',
            'api_key',
            'worker-only-reservation-secret-001',
        );
        $service = app(ReservationChannelOperationService::class);
        $id = $service->submit(
            (int) $workspace->getKey(), (int) $branch->getKey(), $owner,
            'test_reservations', ReservationChannelOperation::PULL_RESERVATIONS,
            'reservation-pull-success-001', [],
        );
        $service->process($id);

        $row = DB::table('reservation_channel_operations')->where('id', $id)->firstOrFail();
        $this->assertSame('succeeded', $row->status);
        $this->assertSame('reservation-batch-42', $row->external_reference);
        $this->assertSame('private-cursor-42', Crypt::decryptString($row->next_cursor_ciphertext));
        $this->assertSame(
            ['api_key' => 'worker-only-reservation-secret-001'],
            $adapter->received?->credentials,
        );
        $this->assertNull($row->processing_token);
    }


    public function test_worker_rejects_a_persisted_payload_integrity_mismatch_before_provider_execution(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createWorkspace();
        $adapter = $this->adapter();
        $this->registerAdapter($adapter);
        Queue::fake();

        $service = app(ReservationChannelOperationService::class);
        $id = $service->submit(
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
            $owner,
            'test_reservations',
            ReservationChannelOperation::PUSH_AVAILABILITY,
            'reservation-payload-integrity-0001',
            ['date' => '2026-12-24', 'available' => 4],
        );

        DB::table('reservation_channel_operations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $id)
            ->update([
                'payload_ciphertext' => Crypt::encryptString('{"available":9,"date":"2026-12-24"}'),
            ]);

        $service->process($id);

        $row = DB::table('reservation_channel_operations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $id)
            ->firstOrFail();

        $this->assertNull($adapter->received);
        $this->assertSame('failed', $row->status);
        $this->assertSame('stored_payload_integrity_mismatch', $row->error_code);
        $this->assertSame(1, (int) $row->attempt_count);
        $this->assertNull($row->processing_token);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'reservation.channel.operation_failed',
            'subject_type' => 'reservation_channel_operation',
            'subject_id' => $id,
        ]);
    }

    public function test_worker_fails_permanently_on_unreadable_persisted_payloads_without_provider_call(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createWorkspace();
        $adapter = $this->adapter();
        $this->registerAdapter($adapter);
        Queue::fake();

        $service = app(ReservationChannelOperationService::class);
        $corruptions = [
            'not-an-encrypted-reservation-payload',
            Crypt::encryptString('{invalid-json'),
        ];

        foreach ($corruptions as $index => $ciphertext) {
            $id = $service->submit(
                (int) $workspace->getKey(),
                (int) $branch->getKey(),
                $owner,
                'test_reservations',
                ReservationChannelOperation::PULL_RESERVATIONS,
                'reservation-payload-unreadable-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                ['cursor' => null],
            );

            DB::table('reservation_channel_operations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $id)
                ->update(['payload_ciphertext' => $ciphertext]);

            $service->process($id);

            $row = DB::table('reservation_channel_operations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('id', $id)
                ->firstOrFail();

            $this->assertNull($adapter->received);
            $this->assertSame('failed', $row->status);
            $this->assertSame('stored_payload_unreadable', $row->error_code);
            $this->assertSame(1, (int) $row->attempt_count);
            $this->assertNull($row->processing_token);
            $this->assertDatabaseHas('audit_events', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'event_key' => 'reservation.channel.operation_failed',
                'subject_type' => 'reservation_channel_operation',
                'subject_id' => $id,
            ]);
        }
    }

    public function test_recovery_command_dispatches_due_and_stale_operations_only(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createWorkspace();
        Queue::fake();
        $base = [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'provider' => 'test_reservations',
            'operation_type' => ReservationChannelOperation::PULL_RESERVATIONS,
            'payload_hash' => hash('sha256', '{}'),
            'payload_ciphertext' => Crypt::encryptString('{}'),
            'requested_by' => $owner->getKey(),
            'attempt_count' => 1,
            'created_at' => now()->subMinutes(30),
            'updated_at' => now()->subMinutes(30),
        ];
        $due = (int) DB::table('reservation_channel_operations')->insertGetId([
            ...$base,
            'idempotency_key' => 'reservation-recovery-due-0001',
            'status' => 'queued',
            'available_at' => now()->subMinutes(1),
        ]);
        $future = (int) DB::table('reservation_channel_operations')->insertGetId([
            ...$base,
            'idempotency_key' => 'reservation-recovery-future-001',
            'status' => 'retrying',
            'available_at' => now()->addMinutes(10),
        ]);
        $stale = (int) DB::table('reservation_channel_operations')->insertGetId([
            ...$base,
            'idempotency_key' => 'reservation-recovery-stale-0001',
            'status' => 'processing',
            'available_at' => now()->subMinutes(30),
            'processing_at' => now()->subMinutes(20),
            'processing_token' => str_repeat('d', 48),
        ]);
        $fresh = (int) DB::table('reservation_channel_operations')->insertGetId([
            ...$base,
            'idempotency_key' => 'reservation-recovery-fresh-0001',
            'status' => 'processing',
            'available_at' => now()->subMinutes(2),
            'processing_at' => now()->subMinutes(1),
            'processing_token' => str_repeat('e', 48),
        ]);

        Artisan::call('reservation-channels:recover-operations', ['--limit' => 100]);

        Queue::assertPushed(ProcessReservationChannelOperation::class, fn ($job): bool => $job->operationId === $due);
        Queue::assertPushed(ProcessReservationChannelOperation::class, fn ($job): bool => $job->operationId === $stale);
        $this->assertDatabaseHas('reservation_channel_operations', ['id' => $future, 'status' => 'retrying']);
        $this->assertDatabaseHas('reservation_channel_operations', ['id' => $fresh, 'status' => 'processing']);
    }




    public function test_reservation_cancellation_requires_finance_permission(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createWorkspace();
        $member = User::factory()->create();

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'reservation_operator',
            'name' => 'اپراتور رزرو',
            'permissions' => json_encode([
                'workspace.view',
                'branches.view',
                'hospitality.manage',
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'reservation_operator',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);
        $this->registerAdapter();

        try {
            app(ReservationChannelOperationService::class)->submit(
                (int) $workspace->getKey(),
                (int) $branch->getKey(),
                $member,
                'test_reservations',
                ReservationChannelOperation::CANCEL_RESERVATION,
                'reservation-cancel-no-finance-01',
                ['external_reservation_id' => 'reservation-42'],
            );
            $this->fail('Reservation cancellation must require finance.manage.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertDatabaseMissing('reservation_channel_operations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'idempotency_key' => 'reservation-cancel-no-finance-01',
            ]);
        }
    }

    public function test_worker_schedules_bounded_retry_for_transient_provider_failure(): void
    {
        [$owner, , $workspace, $branch] = $this->createWorkspace();
        $adapter = $this->adapter();
        $adapter->result = new ReservationChannelOperationResult(
            ReservationChannelOperationResult::RETRYABLE_FAILURE,
            errorCode: 'provider_temporarily_unavailable',
        );
        $this->registerAdapter($adapter);
        Queue::fake();

        $service = app(ReservationChannelOperationService::class);
        $id = $service->submit(
            (int) $workspace->getKey(), (int) $branch->getKey(), $owner,
            'test_reservations', ReservationChannelOperation::PULL_RESERVATIONS,
            'reservation-retry-bounded-0001', [],
        );
        $service->process($id);

        $row = DB::table('reservation_channel_operations')->where('id', $id)->firstOrFail();
        $this->assertSame('retrying', $row->status);
        $this->assertSame(1, (int) $row->attempt_count);
        $this->assertGreaterThan(0, (int) $row->retry_after_seconds);
        $this->assertLessThanOrEqual(3600, (int) $row->retry_after_seconds);
        $this->assertNotNull($row->available_at);
        $this->assertNull($row->processing_token);
        Queue::assertPushed(ProcessReservationChannelOperation::class, 1);
    }

    public function test_stale_worker_result_cannot_overwrite_a_newer_processing_lease(): void
    {
        [$owner, , $workspace, $branch] = $this->createWorkspace();
        $adapter = $this->adapter();
        $this->registerAdapter($adapter);
        Queue::fake();

        $service = app(ReservationChannelOperationService::class);
        $id = $service->submit(
            (int) $workspace->getKey(), (int) $branch->getKey(), $owner,
            'test_reservations', ReservationChannelOperation::PULL_RESERVATIONS,
            'reservation-fence-stale-worker-01', [],
        );
        $adapter->duringExecute = function () use ($id): void {
            DB::table('reservation_channel_operations')
                ->where('id', $id)
                ->update(['processing_token' => str_repeat('b', 48)]);
        };

        $service->process($id);

        $row = DB::table('reservation_channel_operations')->where('id', $id)->firstOrFail();
        $this->assertSame('processing', $row->status);
        $this->assertSame(str_repeat('b', 48), $row->processing_token);
        $this->assertNull($row->external_reference);
        $this->assertNull($row->processed_at);
    }

    public function test_worker_fails_closed_after_maximum_attempts_without_calling_provider(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createWorkspace();
        $adapter = $this->adapter();
        $this->registerAdapter($adapter);
        $id = (int) DB::table('reservation_channel_operations')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'provider' => 'test_reservations',
            'operation_type' => ReservationChannelOperation::PULL_RESERVATIONS,
            'idempotency_key' => 'reservation-max-attempts-0001',
            'payload_hash' => hash('sha256', '{}'),
            'payload_ciphertext' => Crypt::encryptString('{}'),
            'status' => 'queued',
            'attempt_count' => 8,
            'available_at' => now()->subMinute(),
            'requested_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(ReservationChannelOperationService::class)->process($id);

        $this->assertNull($adapter->received);
        $this->assertDatabaseHas('reservation_channel_operations', [
            'id' => $id,
            'status' => 'failed',
            'error_code' => 'max_attempts_exceeded',
            'attempt_count' => 8,
        ]);
    }

    public function test_reservation_operation_recovery_is_scheduled_every_five_minutes(): void
    {
        $events = app(\Illuminate\Console\Scheduling\Schedule::class)->events();
        $event = collect($events)->first(
            fn ($scheduled): bool => str_contains((string) $scheduled->command, 'reservation-channels:recover-operations'),
        );

        $this->assertNotNull($event);
        $this->assertTrue($event->expression === '*/5 * * * *');
    }

    public function test_connection_probe_receives_scoped_credentials_and_skips_missing_credentials(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createWorkspace();
        $adapter = $this->adapter();
        $this->registerAdapter($adapter);

        $scope = new IntegrationConnectionScope(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $branch->getKey(),
        );
        $registry = app(ReservationChannelRegistry::class);
        $withoutCredentials = $registry->connectionOverview($scope);

        $this->assertSame(IntegrationConnectionHealth::NOT_CONFIGURED, $withoutCredentials[0]['state']);
        $this->assertSame('credentials_missing', $withoutCredentials[0]['reason_code']);
        $this->assertSame(0, $adapter->connectionCheckCount);
        $this->assertNull($adapter->receivedScope);

        app(WorkspaceIntegrationCredentialService::class)->store(
            (int) $workspace->getKey(),
            $owner,
            'test_reservations',
            'api_key',
            'reservation-probe-secret-001',
        );
        $withCredentials = $registry->connectionOverview($scope);

        $this->assertSame(IntegrationConnectionHealth::UNKNOWN, $withCredentials[0]['state']);
        $this->assertSame(1, $adapter->connectionCheckCount);
        $this->assertSame(
            ['api_key' => 'reservation-probe-secret-001'],
            $adapter->receivedScope?->credentials,
        );

        $credentialId = (int) DB::table('workspace_integration_credentials')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('provider', 'test_reservations')
            ->value('id');
        app(WorkspaceIntegrationCredentialService::class)->revoke(
            (int) $workspace->getKey(),
            $credentialId,
            $owner,
        );
        $afterRevoke = $registry->connectionOverview($scope);
        $this->assertSame(IntegrationConnectionHealth::NOT_CONFIGURED, $afterRevoke[0]['state']);
        $this->assertSame(1, $adapter->connectionCheckCount);
    }

    private function createWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری رزرو'],
            ['name' => 'سازمان رزرو', 'business_type' => 'hotel'],
        );
        app(CurrentTenant::class)->set($tenant);
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه رزرو', 'status' => 'active',
        ]);

        return [$owner, $tenant, $workspace, $branch];
    }

    private function registerAdapter(?object $adapter = null): void
    {
        $adapter ??= $this->adapter();
        app()->instance($adapter::class, $adapter);
        config(['reservation_channels.providers' => ['test_reservations' => $adapter::class]]);
    }

    private function adapter(): object
    {
        return new class implements ReservationChannelAdapter {
            public ?ReservationChannelOperation $received = null;
            public ?ReservationChannelOperationResult $result = null;
            public ?IntegrationConnectionScope $receivedScope = null;
            public int $connectionCheckCount = 0;
            public ?\Closure $duringExecute = null;

            public function key(): string
            {
                return 'test_reservations';
            }

            public function capabilities(): array
            {
                return ReservationChannelOperation::supportedTypes();
            }

            public function checkConnection(IntegrationConnectionScope $scope): IntegrationConnectionHealth
            {
                $this->receivedScope = $scope;
                $this->connectionCheckCount++;

                return new IntegrationConnectionHealth(IntegrationConnectionHealth::UNKNOWN);
            }

            public function execute(ReservationChannelOperation $operation): ReservationChannelOperationResult
            {
                $this->received = $operation;
                if ($this->duringExecute !== null) {
                    ($this->duringExecute)();
                }

                return $this->result ?? new ReservationChannelOperationResult(ReservationChannelOperationResult::SUCCEEDED);
            }
        };
    }
}

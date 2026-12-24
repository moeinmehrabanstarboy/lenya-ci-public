<?php

namespace Tests\\Feature\\Integrations;

use App\\Contracts\\Integrations\\ReservationChannelAdapter;
use App\\Data\\Integrations\\IntegrationConnectionHealth;
use App\\Data\\Integrations\\IntegrationConnectionScope;
use App\\Data\\Integrations\\ReservationChannelOperation;
use App\\Data\\Integrations\\ReservationChannelOperationResult;
use App\\Jobs\\ProcessReservationChannelOperation;
use App\\Models\\Plan;
use App\\Models\\User;
use App\\Services\\Integrations\\ReservationChannelOperationService;
use App\\Services\\Tenancy\\ProvisionPersonalTenant;
use App\\Services\\Workspaces\\CreateBranch;
use App\\Services\\Workspaces\\CreateBusinessWorkspace;
use App\\Support\\Tenancy\\CurrentTenant;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\Crypt;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Queue;
use Tests\\TestCase;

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
        $this->assertSame($payload, json_decode(Crypt::decryptString($row->payload_ciphertext), true, 512, JSON_THROW_ON_ERROR));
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
        $this->expectException(\\Illuminate\\Validation\\ValidationException::class);
        $service->submit(
            (int) $workspace->getKey(), (int) $branch->getKey(), $owner,
            'test_reservations', ReservationChannelOperation::PUSH_AVAILABILITY,
            'reservation-idempotency-0001', ['date' => '2026-12-24', 'available' => 3],
        );
    }

    public function test_worker_rechecks_membership_before_calling_provider_and_fences_result(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createWorkspace();
        $adapter = $this->adapter();
        $this->registerAdapter($adapter);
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
        $this->assertNull($row->processing_token);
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
            ['name' => 'سازمان رزرو', 'business_type' => 'hospitality'],
        );
        app(CurrentTenant::class)->set($tenant);
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه رزرو', 'status' => 'active',
        ]);

        return [$owner, $tenant, $workspace, $branch];
    }

    private function registerAdapter(): void
    {
        $adapter = $this->adapter();
        app()->instance($adapter::class, $adapter);
        config(['reservation_channels.providers' => ['test_reservations' => $adapter::class]]);
    }

    private function adapter(): object
    {
        return new class implements ReservationChannelAdapter {
            public ?ReservationChannelOperation $received = null;
            public ?ReservationChannelOperationResult $result = null;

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
                return new IntegrationConnectionHealth(IntegrationConnectionHealth::UNKNOWN);
            }

            public function execute(ReservationChannelOperation $operation): ReservationChannelOperationResult
            {
                $this->received = $operation;

                return $this->result ?? new ReservationChannelOperationResult(ReservationChannelOperationResult::SUCCEEDED);
            }
        };
    }
}

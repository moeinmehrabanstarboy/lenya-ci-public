<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Tenancy\TransferTenantOwnership;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TenantOwnershipTransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_owner_transfer_requires_recipient_acceptance_and_does_not_transfer_workspace_ownership(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $recipient = User::factory()->create();
        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);

        $transferId = app(TransferTenantOwnership::class)->request(
            $owner,
            $recipient->getKey(),
            'password',
            'tenant-transfer-idempotency-0001',
        );

        $this->assertGreaterThan(0, $transferId);
        $this->assertDatabaseHas('tenant_ownership_transfers', [
            'id' => $transferId,
            'tenant_id' => $tenant->getKey(),
            'from_user_id' => $owner->getKey(),
            'to_user_id' => $recipient->getKey(),
            'status' => 'pending',
        ]);
        $this->assertSame(
            $transferId,
            app(TransferTenantOwnership::class)->request(
                $owner,
                $recipient->getKey(),
                'password',
                'tenant-transfer-idempotency-0001',
            ),
        );

        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $recipient->getKey(),
            'role' => 'member',
        ]);

        app(TransferTenantOwnership::class)->accept($recipient, $transferId, 'password');

        $this->assertDatabaseHas('tenant_ownership_transfers', [
            'id' => $transferId,
            'status' => 'accepted',
            'accepted_by' => $recipient->getKey(),
        ]);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'member',
        ]);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $recipient->getKey(),
            'role' => 'owner',
        ]);
        $this->assertSame(
            1,
            DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('role', 'owner')
                ->count(),
        );

        $personalWorkspace = $tenant->personalWorkspace()->firstOrFail();
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $personalWorkspace->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);
        $this->assertDatabaseMissing('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $personalWorkspace->getKey(),
            'user_id' => $recipient->getKey(),
            'role' => 'owner',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $personalWorkspace->getKey(),
            'actor_user_id' => $recipient->getKey(),
            'event_key' => 'tenant.ownership_transfer.accepted',
            'subject_id' => $transferId,
        ]);
    }

    public function test_tenant_owner_transfer_rejects_an_unverified_recipient(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $recipient = User::factory()->unverified()->create();
        $tenant->users()->attach($recipient->getKey(), ['role' => 'member']);

        try {
            app(TransferTenantOwnership::class)->request(
                $owner,
                $recipient->getKey(),
                'password',
                'tenant-transfer-unverified-0001',
            );
            $this->fail('An unverified user must not receive Tenant ownership.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('target_user_id', $exception->errors());
        }

        $this->assertDatabaseMissing('tenant_ownership_transfers', [
            'tenant_id' => $tenant->getKey(),
            'to_user_id' => $recipient->getKey(),
        ]);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
    }

    public function test_tenant_transfer_requires_one_owner_and_rejects_non_owner_requests(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $secondOwner = User::factory()->create();
        $member = User::factory()->create();
        $tenant->users()->attach($secondOwner->getKey(), ['role' => 'owner']);
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);

        try {
            app(TransferTenantOwnership::class)->request(
                $owner,
                $member->getKey(),
                'password',
                'tenant-transfer-owner-count-0001',
            );
            $this->fail('A Tenant with multiple owners must not start an ownership transfer.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('target_user_id', $exception->errors());
        }

        $this->assertDatabaseMissing('tenant_ownership_transfers', [
            'tenant_id' => $tenant->getKey(),
            'to_user_id' => $member->getKey(),
        ]);

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $secondOwner->getKey())
            ->update(['role' => 'member']);

        try {
            app(TransferTenantOwnership::class)->request(
                $member,
                $owner->getKey(),
                'password',
                'tenant-transfer-non-owner-0001',
            );
            $this->fail('A Tenant member must not initiate an ownership transfer.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertDatabaseMissing('tenant_ownership_transfers', [
            'tenant_id' => $tenant->getKey(),
            'from_user_id' => $member->getKey(),
        ]);
        $this->assertDatabaseHas('tenant_user', [
            'tenant_id' => $tenant->getKey(),
            'user_id' => $owner->getKey(),
            'role' => 'owner',
        ]);
    }

}

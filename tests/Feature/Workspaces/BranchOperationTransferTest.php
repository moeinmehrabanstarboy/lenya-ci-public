<?php

namespace Tests\Feature\Workspaces;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\BranchOperationTransferService;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BranchOperationTransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabled_account_cannot_read_branch_transfer_history_through_service(): void
    {
        [$owner, , , , $source] = $this->scenario();
        DB::table('users')->where('id', $owner->getKey())->update(['disabled_at' => now()]);
        $this->assertNull($owner->disabled_at, 'The fixture intentionally retains a stale branch-transfer User instance.');

        $this->expectException(AuthorizationException::class);

        app(BranchOperationTransferService::class)->pageData($source, $owner);
    }

    public function test_inventory_transfer_runs_through_request_approval_dispatch_receipt_and_completion(): void
    {
        [$owner, $admin, $tenant, $workspace, $source, $destination] = $this->scenario();
        [$product, $sourceWarehouse, $destinationWarehouse] = $this->inventory($owner, $workspace, $source, $destination, '10.0000');

        $service = app(BranchOperationTransferService::class);
        $data = $this->transferData($destination, $product, $sourceWarehouse, $destinationWarehouse, '4.0000');
        $transferId = $service->createDraft($source, $owner, $data);

        $this->assertDatabaseHas('branch_operation_transfers', [
            'id' => $transferId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'organization_id' => $source->organization_id,
            'source_branch_id' => $source->getKey(),
            'destination_branch_id' => $destination->getKey(),
            'status' => 'draft',
        ]);

        $service->request($source, $owner, $transferId);
        $service->approve($destination, $admin, $transferId);
        $service->ship($source, $owner, $transferId);

        $transitWarehouseId = (int) DB::table('branch_operation_transfers')
            ->where('id', $transferId)
            ->value('transit_warehouse_id');

        $this->assertGreaterThan(0, $transitWarehouseId);
        $this->assertDatabaseHas('branch_operation_transfers', [
            'id' => $transferId,
            'status' => 'in_transit',
        ]);
        $this->assertStock($tenant, $workspace, $product, $sourceWarehouse, '6.0000');
        $this->assertStock($tenant, $workspace, $product, $transitWarehouseId, '4.0000');

        $service->receive($destination, $admin, $transferId);

        $this->assertDatabaseHas('branch_operation_transfers', [
            'id' => $transferId,
            'status' => 'received',
        ]);
        $this->assertStock($tenant, $workspace, $product, $transitWarehouseId, '0.0000');
        $this->assertStock($tenant, $workspace, $product, $destinationWarehouse, '4.0000');

        $service->complete($destination, $admin, $transferId);

        $this->assertDatabaseHas('branch_operation_transfers', [
            'id' => $transferId,
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('operations_warehouses', [
            'id' => $transitWarehouseId,
            'status' => 'inactive',
        ]);
        $this->assertDatabaseCount('operations_inventory_movements', 5);
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'branch.operation_transfer.completed',
            'subject_id' => $transferId,
        ]);
    }

    public function test_multi_stage_branch_transfer_preserves_lot_serial_identity_and_fefo_allocation(): void
    {
        [$owner, $admin, $tenant, $workspace, $source, $destination] = $this->scenario();
        $operations = app(SharedOperationsService::class);

        $lotProduct = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'branch-transfer-trace-lot-product',
            'sku' => 'TRANSFER-TRACE-LOT',
            'name' => 'کالای بچ‌محور انتقال',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'tracking_mode' => 'lot',
            'requires_expiry_date' => true,
        ]);
        $serialProduct = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'branch-transfer-trace-serial-product',
            'sku' => 'TRANSFER-TRACE-SERIAL',
            'name' => 'کالای سریالی انتقال',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'tracking_mode' => 'serial',
        ]);
        $sourceWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRANSFER-TRACE-SOURCE',
            'name' => 'انبار رهگیری مبدأ',
            'branch_id' => $source->getKey(),
        ]);
        $destinationWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRANSFER-TRACE-DEST',
            'name' => 'انبار رهگیری مقصد',
            'branch_id' => $destination->getKey(),
        ]);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $lotProduct,
            'warehouse_id' => $sourceWarehouse,
            'direction' => 'in',
            'quantity' => '2.0000',
            'lot_number' => 'LOT-FEFO-EARLY',
            'expires_on' => '2027-01-31',
            'idempotency_key' => 'branch-transfer-trace-lot-early-in',
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $lotProduct,
            'warehouse_id' => $sourceWarehouse,
            'direction' => 'in',
            'quantity' => '3.0000',
            'lot_number' => 'LOT-FEFO-LATE',
            'expires_on' => '2028-01-31',
            'idempotency_key' => 'branch-transfer-trace-lot-late-in',
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $serialProduct,
            'warehouse_id' => $sourceWarehouse,
            'direction' => 'in',
            'quantity' => '2.0000',
            'serial_numbers' => ['BRANCH-SERIAL-001', 'BRANCH-SERIAL-002'],
            'idempotency_key' => 'branch-transfer-trace-serial-in',
        ]);

        $service = app(BranchOperationTransferService::class);
        $transferId = $service->createDraft($source, $owner, [
            'destination_branch_id' => (int) $destination->getKey(),
            'idempotency_key' => 'branch-transfer-trace-identities-001',
            'reason' => 'انتقال بچ و سریال بین شعب',
            'notes' => 'انتقال باید هویت رهگیری را در طول انبار واسط حفظ کند.',
            'items' => [
                [
                    'product_id' => $lotProduct,
                    'source_warehouse_id' => $sourceWarehouse,
                    'destination_warehouse_id' => $destinationWarehouse,
                    'quantity' => '2.0000',
                ],
                [
                    'product_id' => $serialProduct,
                    'source_warehouse_id' => $sourceWarehouse,
                    'destination_warehouse_id' => $destinationWarehouse,
                    'quantity' => '2.0000',
                ],
            ],
        ]);

        $service->request($source, $owner, $transferId);
        $service->approve($destination, $admin, $transferId);
        $service->ship($source, $owner, $transferId);

        $transitWarehouseId = (int) DB::table('branch_operation_transfers')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $transferId)
            ->value('transit_warehouse_id');
        $this->assertGreaterThan(0, $transitWarehouseId);

        // FEFO selects the earliest-expiring lot; later-expiring stock remains at source.
        $this->assertDatabaseHas('operations_inventory_traceability_units', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $lotProduct,
            'warehouse_id' => $transitWarehouseId,
            'lot_number' => 'LOT-FEFO-EARLY',
            'remaining_quantity' => '2.0000',
            'expires_on' => '2027-01-31',
        ]);
        $this->assertDatabaseHas('operations_inventory_traceability_units', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $lotProduct,
            'warehouse_id' => $sourceWarehouse,
            'lot_number' => 'LOT-FEFO-LATE',
            'remaining_quantity' => '3.0000',
            'expires_on' => '2028-01-31',
        ]);
        foreach (['BRANCH-SERIAL-001', 'BRANCH-SERIAL-002'] as $serial) {
            $this->assertDatabaseHas('operations_inventory_traceability_units', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'product_id' => $serialProduct,
                'warehouse_id' => $transitWarehouseId,
                'serial_number' => $serial,
                'remaining_quantity' => '1.0000',
            ]);
        }

        $transferEvents = DB::table('operations_inventory_traceability_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_type', 'branch_operation_transfer')
            ->where('source_id', $transferId);
        $this->assertSame(3, (clone $transferEvents)->where('event_type', 'transfer_out')->count());
        $this->assertSame(3, (clone $transferEvents)->where('event_type', 'transfer_in')->count());

        $service->receive($destination, $admin, $transferId);

        $this->assertDatabaseHas('branch_operation_transfers', [
            'id' => $transferId,
            'status' => 'received',
        ]);
        $this->assertDatabaseHas('operations_inventory_traceability_units', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $lotProduct,
            'warehouse_id' => $destinationWarehouse,
            'lot_number' => 'LOT-FEFO-EARLY',
            'remaining_quantity' => '2.0000',
            'expires_on' => '2027-01-31',
        ]);
        $this->assertDatabaseMissing('operations_inventory_traceability_units', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $lotProduct,
            'warehouse_id' => $transitWarehouseId,
            'lot_number' => 'LOT-FEFO-EARLY',
        ]);
        foreach (['BRANCH-SERIAL-001', 'BRANCH-SERIAL-002'] as $serial) {
            $this->assertDatabaseHas('operations_inventory_traceability_units', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'product_id' => $serialProduct,
                'warehouse_id' => $destinationWarehouse,
                'serial_number' => $serial,
                'remaining_quantity' => '1.0000',
            ]);
        }

        $service->complete($destination, $admin, $transferId);
        $this->assertDatabaseHas('branch_operation_transfers', [
            'id' => $transferId,
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('operations_warehouses', [
            'id' => $transitWarehouseId,
            'status' => 'inactive',
        ]);
        // Each lot/serial identity produces outbound and inbound events for both legs:
        // source -> transit and transit -> destination.
        $this->assertSame(12, (clone $transferEvents)->count());
    }

    public function test_disabled_branch_manager_cannot_manage_staff_through_fallback_authorization(): void
    {
        [$owner, , $tenant, $workspace, $source] = $this->scenario();
        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $members = app(ManageBranchMembers::class);
        $members->add($source, $owner, (int) $manager->getKey(), 'branch_manager');

        $target = User::factory()->create();
        $tenant->users()->attach($target->getKey(), ['role' => 'member']);
        $workspace->users()->attach($target->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $members->add($source, $owner, (int) $target->getKey(), 'employee');

        DB::table('users')
            ->where('id', $manager->getKey())
            ->update(['disabled_at' => now()]);

        $this->assertNull($manager->disabled_at, 'The fixture intentionally retains a stale branch-manager User instance.');
        $this->expectException(AuthorizationException::class);

        $members->update($source, $manager, $target, 'employee', 'inactive');
    }

    public function test_inactive_tenant_member_cannot_use_stale_branch_role_to_read_transfer_history(): void
    {
        [$owner, , $tenant, $workspace, $source] = $this->scenario();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        app(ManageBranchMembers::class)->add(
            $source,
            $owner,
            (int) $member->getKey(),
            'branch_manager',
        );

        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $member->getKey())
            ->update(['status' => 'inactive']);

        $this->expectException(AuthorizationException::class);

        app(BranchOperationTransferService::class)->pageData($source, $member);
    }

    public function test_stale_disabled_member_cannot_be_reactivated_in_a_branch(): void
    {
        [$owner, , $tenant, $workspace, $source] = $this->scenario();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $members = app(ManageBranchMembers::class);
        $members->add($source, $owner, (int) $member->getKey(), 'employee');
        $members->update($source, $owner, $member, 'employee', 'inactive');

        DB::table('users')
            ->where('id', $member->getKey())
            ->update(['disabled_at' => now()]);

        $this->assertNull($member->disabled_at, 'The fixture intentionally retains a stale route-model User instance.');
        $this->expectException(AuthorizationException::class);

        $members->update($source, $owner, $member, 'employee', 'active');
    }

    public function test_workspace_member_without_branch_membership_cannot_view_transfer_history(): void
    {
        [$owner, , $tenant, $workspace, $source] = $this->scenario();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->expectException(AuthorizationException::class);

        app(BranchOperationTransferService::class)->pageData(
            $source,
            $member,
        );
    }

    public function test_new_transfer_cannot_be_created_for_an_inactive_organization(): void
    {
        [$owner, , $tenant, $workspace, $source, $destination] = $this->scenario();
        [$product, $sourceWarehouse, $destinationWarehouse] = $this->inventory(
            $owner,
            $workspace,
            $source,
            $destination,
            '5.0000',
        );

        $workspace->organization()->update(['status' => 'inactive']);

        try {
            app(BranchOperationTransferService::class)->createDraft(
                $source,
                $owner,
                $this->transferData($destination, $product, $sourceWarehouse, $destinationWarehouse, '1.0000'),
            );

            $this->fail('A new transfer must not start for an inactive organization.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('organization', $exception->errors());
        }

        $this->assertDatabaseCount('branch_operation_transfers', 0);
        $this->assertStock($tenant, $workspace, $product, $sourceWarehouse, '5.0000');
    }

    public function test_transfer_idempotency_rejects_reuse_with_a_different_payload(): void
    {
        [$owner, , , , $source, $destination] = $this->scenario();
        [$product, $sourceWarehouse, $destinationWarehouse] = $this->inventory($owner, $source->workspace, $source, $destination, '10.0000');

        $service = app(BranchOperationTransferService::class);
        $data = $this->transferData($destination, $product, $sourceWarehouse, $destinationWarehouse, '2.0000');
        $transferId = $service->createDraft($source, $owner, $data);

        $sameRequestId = $service->createDraft($source, $owner, $data);
        $this->assertSame($transferId, $sameRequestId);
        $this->assertSame(1, DB::table('branch_operation_transfers')->count());

        $data['items'][0]['quantity'] = '3.0000';

        try {
            $service->createDraft($source, $owner, $data);
            $this->fail('Reusing the same idempotency key with a different payload must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertSame(1, DB::table('branch_operation_transfers')->count());
    }

    public function test_insufficient_stock_rolls_back_dispatch_and_keeps_transfer_approved(): void
    {
        [$owner, $admin, $tenant, $workspace, $source, $destination] = $this->scenario();
        [$product, $sourceWarehouse, $destinationWarehouse] = $this->inventory($owner, $workspace, $source, $destination, '1.0000');

        $service = app(BranchOperationTransferService::class);
        $transferId = $service->createDraft(
            $source,
            $owner,
            $this->transferData($destination, $product, $sourceWarehouse, $destinationWarehouse, '5.0000'),
        );

        $service->request($source, $owner, $transferId);
        $service->approve($destination, $admin, $transferId);

        try {
            $service->ship($source, $owner, $transferId);
            $this->fail('A transfer cannot dispatch more stock than the source contains.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertDatabaseHas('branch_operation_transfers', [
            'id' => $transferId,
            'status' => 'approved',
            'transit_warehouse_id' => null,
        ]);
        $this->assertSame(2, DB::table('operations_warehouses')->count());
        $this->assertDatabaseCount('operations_inventory_movements', 1);
        $this->assertStock($tenant, $workspace, $product, $sourceWarehouse, '1.0000');
    }

    public function test_transfer_cannot_cross_organization_boundaries(): void
    {
        [$owner, , , $workspace, $source, $destination] = $this->scenario();
        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای دوم'],
            ['name' => 'سازمان دوم', 'business_type' => 'retail'],
        );
        $otherBranch = app(CreateBranch::class)->execute(
            $otherWorkspace,
            $owner,
            ['name' => 'شعبه سازمان دوم', 'code' => 'OTHER-ORG', 'status' => 'active'],
        );

        $this->assertNotSame($source->organization_id, $otherBranch->organization_id);

        try {
            app(BranchOperationTransferService::class)->createDraft($source, $owner, [
                'destination_branch_id' => $otherBranch->getKey(),
                'idempotency_key' => 'cross-organization-transfer',
                'reason' => 'تست عدم عبور از سازمان',
                'items' => [],
            ]);

            $this->fail('Transfers between different organizations must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('destination_branch_id', $exception->errors());
        }
    }

    public function test_branch_manager_cannot_create_transfer_to_an_unmanaged_destination(): void
    {
        [$owner, , $tenant, $workspace, $source, $destination] = $this->scenario();
        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        app(ManageBranchMembers::class)->add(
            $source,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        [$product, $sourceWarehouse, $destinationWarehouse] = $this->inventory(
            $owner,
            $workspace,
            $source,
            $destination,
            '5.0000',
        );

        try {
            app(BranchOperationTransferService::class)->createDraft(
                $source,
                $manager,
                $this->transferData($destination, $product, $sourceWarehouse, $destinationWarehouse, '1.0000'),
            );

            $this->fail('A branch manager must be authorized for both source and destination.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('branch_operation_transfers', 0);
        }
    }

    public function test_destination_branch_manager_must_have_access_to_destination_before_approval(): void
    {
        [$owner, , $tenant, $workspace, $source, $destination] = $this->scenario();
        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        app(ManageBranchMembers::class)->add(
            $source,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        [$product, $sourceWarehouse, $destinationWarehouse] = $this->inventory($owner, $workspace, $source, $destination, '5.0000');
        $service = app(BranchOperationTransferService::class);
        $transferId = $service->createDraft(
            $source,
            $owner,
            $this->transferData($destination, $product, $sourceWarehouse, $destinationWarehouse, '1.0000'),
        );
        $service->request($source, $owner, $transferId);

        $this->expectException(AuthorizationException::class);
        $service->approve($destination, $manager, $transferId);
    }

    public function test_creator_cannot_approve_their_own_branch_transfer(): void
    {
        [$owner, , , $workspace, $source, $destination] = $this->scenario();
        [$product, $sourceWarehouse, $destinationWarehouse] = $this->inventory($owner, $workspace, $source, $destination, '5.0000');
        $service = app(BranchOperationTransferService::class);
        $transferId = $service->createDraft(
            $source,
            $owner,
            $this->transferData($destination, $product, $sourceWarehouse, $destinationWarehouse, '1.0000'),
        );

        $service->request($source, $owner, $transferId);

        $this->expectException(AuthorizationException::class);
        $service->approve($destination, $owner, $transferId);
    }

    /**
     * @return array{0: User, 1: User, 2: Tenant, 3: Workspace, 4: Branch, 5: Branch}
     */
    private function scenario(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);

        app(CurrentTenant::class)->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری انتقال شعب'],
            ['name' => 'سازمان انتقال شعب', 'business_type' => 'retail'],
        );

        $admin = User::factory()->create();
        $tenant->users()->attach($admin->getKey(), ['role' => 'member']);
        $workspace->users()->attach($admin->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'admin',
            'status' => 'active',
        ]);

        $source = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مبدأ',
            'code' => 'TRANSFER-SOURCE',
            'is_main' => true,
            'status' => 'active',
        ]);
        $destination = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مقصد',
            'code' => 'TRANSFER-DEST',
            'is_main' => false,
            'status' => 'active',
        ]);

        return [$owner, $admin, $tenant, $workspace, $source, $destination];
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function inventory(
        User $owner,
        Workspace $workspace,
        Branch $source,
        Branch $destination,
        string $initialQuantity,
    ): array {
        $operations = app(SharedOperationsService::class);
        $product = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'branch-transfer-product-seed',
            'sku' => 'TRANSFER-SKU',
            'name' => 'کالای قابل انتقال',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $sourceWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRANSFER-SOURCE-WH',
            'name' => 'انبار مبدأ',
            'branch_id' => $source->getKey(),
        ]);
        $destinationWarehouse = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TRANSFER-DEST-WH',
            'name' => 'انبار مقصد',
            'branch_id' => $destination->getKey(),
        ]);

        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $product,
            'warehouse_id' => $sourceWarehouse,
            'direction' => 'in',
            'quantity' => $initialQuantity,
            'idempotency_key' => 'transfer-initial-stock',
        ]);

        return [$product, $sourceWarehouse, $destinationWarehouse];
    }

    private function transferData(
        Branch $destination,
        int $product,
        int $sourceWarehouse,
        int $destinationWarehouse,
        string $quantity,
    ): array {
        return [
            'destination_branch_id' => (int) $destination->getKey(),
            'idempotency_key' => 'transfer-idempotency-key',
            'reason' => 'تأمین موجودی شعبه مقصد',
            'notes' => null,
            'items' => [[
                'product_id' => $product,
                'source_warehouse_id' => $sourceWarehouse,
                'destination_warehouse_id' => $destinationWarehouse,
                'quantity' => $quantity,
            ]],
        ];
    }

    private function assertStock(
        Tenant $tenant,
        Workspace $workspace,
        int $product,
        int $warehouse,
        string $expected,
    ): void {
        $this->assertSame(
            $expected,
            \App\Support\Operations\Decimal::add('0', (string) DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('product_id', $product)
                ->where('warehouse_id', $warehouse)
                ->value('quantity')),
        );
    }
}

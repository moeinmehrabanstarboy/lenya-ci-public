<?php

namespace Tests\Feature\Rental;

use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\Plan;
use App\Models\RentalAsset;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Rental\WorkspaceRentalService;
use App\Services\Subscriptions\EntitlementService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Services\Workspaces\ManageWorkspaceRoles;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WorkspaceRentalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_disabled_account_cannot_create_rental_asset_through_service(): void
    {
        [$owner, , $workspace, $branch] = $this->rentalWorkspace('کاربر غیرفعال اجاره');
        DB::table('users')->where('id', $owner->getKey())->update(['disabled_at' => now()]);
        $this->assertNull($owner->disabled_at, 'The fixture intentionally retains a stale Rental User instance.');

        $this->expectException(AuthorizationException::class);

        app(WorkspaceRentalService::class)->createAsset(
            $workspace,
            $branch,
            $owner,
            $this->assetData('RENT-DISABLED-001'),
        );
    }

    public function test_owner_can_open_rental_page_register_asset_and_replay_booking_without_double_reserving(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->rentalWorkspace('ثبت دارایی و رزرو');
        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.rental.show', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/rental/index')
                ->where('workspace.id', $workspace->getKey())
                ->where('branch.id', $branch->getKey())
                ->where('pageMode', 'overview')
                ->where('summary.assets', 0)
                ->where('canManage', true)
            );

        // The HTTP tenant middleware clears request-scoped context after a response.
        // Restore the fixture tenant before continuing with direct domain-service calls.
        app(CurrentTenant::class)->set($tenant);
        $service = app(WorkspaceRentalService::class);
        $asset = $service->createAsset($workspace, $branch, $owner, $this->assetData('RENT-001'));
        $this->assertDatabaseHas('rental_assets', [
            'id' => $asset->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'asset_code' => 'RENT-001',
            'status' => 'available',
            'daily_rate' => '100.0000',
        ]);

        $bookingData = $this->bookingData($asset, 'rental.booking.create.0001');
        $booking = $service->createBooking($workspace, $branch, $owner, $bookingData);
        $replayed = $service->createBooking($workspace, $branch, $owner, $bookingData);
        $this->assertSame((int) $booking->getKey(), (int) $replayed->getKey());
        $this->assertDatabaseCount('rental_bookings', 1);

        try {
            $service->createBooking(
                $workspace,
                $branch,
                $owner,
                $this->bookingData($asset, 'rental.booking.overlap.0001'),
            );
            $this->fail('A confirmed booking must reserve its asset for the complete date interval.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rental_asset_id', $exception->errors());
        }

        $mismatchedReplay = $bookingData;
        $mismatchedReplay['customer_name'] = 'مشتری دیگری';
        try {
            $service->createBooking($workspace, $branch, $owner, $mismatchedReplay);
            $this->fail('An idempotency key cannot be reused for a different booking payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }
    }

    public function test_rental_summary_counts_full_scope_beyond_bounded_page_lists(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->rentalWorkspace('آمار کامل مرکز اجاره');

        $now = now();
        $assets = [];
        for ($index = 1; $index <= 201; $index++) {
            $code = 'RENT-SUMMARY-'.str_pad((string) $index, 3, '0', STR_PAD_LEFT);
            $assets[] = [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'created_by' => $owner->getKey(),
                'asset_code' => $code,
                'name' => 'دارایی '.$code,
                'category' => 'تجهیزات',
                'serial_number' => null,
                'daily_rate' => '100.0000',
                'late_fee_per_day' => '10.0000',
                'security_deposit_amount' => '0.0000',
                'currency' => 'USD',
                'status' => 'available',
                'asset_condition' => 'good',
                'location' => null,
                'notes' => null,
                'revision' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($assets, 50) as $chunk) {
            DB::table('rental_assets')->insert($chunk);
        }

        $assetIds = DB::table('rental_assets')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->orderBy('id')
            ->limit(101)
            ->pluck('id')
            ->all();

        $periodStart = CarbonImmutable::now('UTC')->subDays(3)->startOfDay();
        $periodEnd = CarbonImmutable::now('UTC')->subDay()->startOfDay();
        $bookings = [];
        foreach ($assetIds as $index => $assetId) {
            $suffix = str_pad((string) ($index + 1), 5, '0', STR_PAD_LEFT);
            $bookings[] = [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'rental_asset_id' => $assetId,
                'customer_party_id' => null,
                'created_by' => $owner->getKey(),
                'customer_name' => 'مشتری گزارش '.$suffix,
                'customer_phone' => null,
                'customer_email' => null,
                'start_date' => $periodStart->toDateString(),
                'expected_return_date' => $periodEnd->toDateString(),
                'daily_rate_snapshot' => '100.0000',
                'late_fee_per_day_snapshot' => '10.0000',
                'security_deposit_snapshot' => '0.0000',
                'currency' => 'USD',
                'status' => 'confirmed',
                'notes' => null,
                'revision' => 1,
                'idempotency_key' => 'rental-summary-booking-'.$suffix,
                'payload_hash' => str_repeat('b', 64),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($bookings, 50) as $chunk) {
            DB::table('rental_bookings')->insert($chunk);
        }

        $bookingRows = DB::table('rental_bookings')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $branch->getKey())
            ->orderBy('id')
            ->get(['id', 'rental_asset_id']);

        $contracts = [];
        foreach ($bookingRows as $index => $booking) {
            $suffix = str_pad((string) ($index + 1), 5, '0', STR_PAD_LEFT);
            $contracts[] = [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'rental_asset_id' => $booking->rental_asset_id,
                'rental_booking_id' => $booking->id,
                'customer_party_id' => null,
                'created_by' => $owner->getKey(),
                'contract_number' => 'RNT-SUMMARY-'.$suffix,
                'customer_name' => 'مشتری گزارش '.$suffix,
                'customer_phone' => null,
                'customer_email' => null,
                'start_date' => $periodStart->toDateString(),
                'expected_return_date' => $periodEnd->toDateString(),
                'handed_over_at' => $periodStart->addHours(9)->toDateTimeString(),
                'returned_at' => null,
                'handover_condition' => 'good',
                'handover_notes' => null,
                'return_condition' => null,
                'return_notes' => null,
                'daily_rate_snapshot' => '100.0000',
                'late_fee_per_day_snapshot' => '10.0000',
                'security_deposit_amount' => '0.0000',
                'deposit_received_amount' => '0.0000',
                'deposit_applied_amount' => '0.0000',
                'deposit_refundable_amount' => '0.0000',
                'deposit_financial_account_id' => null,
                'deposit_ledger_entry_id' => null,
                'settlement_ledger_entry_id' => null,
                'rental_days' => 0,
                'late_days' => 0,
                'rent_amount' => '0.0000',
                'late_fee_amount' => '0.0000',
                'damage_fee_amount' => '0.0000',
                'total_charge' => '0.0000',
                'received_amount' => '0.0000',
                'outstanding_amount' => '5.0000',
                'currency' => 'USD',
                'status' => 'active',
                'idempotency_key' => 'rental-summary-contract-'.$suffix,
                'payload_hash' => str_repeat('c', 64),
                'revision' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($contracts, 50) as $chunk) {
            DB::table('rental_contracts')->insert($chunk);
        }

        $page = app(WorkspaceRentalService::class)->pageData($workspace, $branch, $owner);

        // UI lists are intentionally bounded, while all headline metrics must
        // represent the complete tenant/Workspace/branch scope.
        $this->assertCount(200, $page['assets']);
        $this->assertCount(100, $page['bookings']);
        $this->assertCount(100, $page['contracts']);
        $this->assertSame(201, $page['summary']['assets']);
        $this->assertSame(201, $page['summary']['availableAssets']);
        $this->assertSame(101, $page['summary']['confirmedBookings']);
        $this->assertSame(101, $page['summary']['activeContracts']);
        $this->assertSame(101, $page['summary']['overdueContracts']);
        $this->assertSame('505.0000', $page['summary']['outstandingAmount']);
    }

    public function test_read_only_quota_hides_rental_and_finance_mutation_controls(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->rentalWorkspace('کنترل فضای فقط‌خواندنی');

        $this->mock(EntitlementService::class, function ($mock): void {
            $mock->shouldReceive('snapshotForTenant')
                ->zeroOrMoreTimes()
                ->andReturn(['subscription' => null, 'features' => [], 'writable_business_workspace_ids' => [], 'quotas' => []]);
            $mock->shouldReceive('assertCanWriteBusinessWorkspace')
                ->times(3)
                ->andThrow(new AuthorizationException('Workspace is read-only because of plan quota.'));
        });

        $service = app(WorkspaceRentalService::class);
        $page = $service->pageData($workspace, $branch, $owner);

        $this->assertSame($tenant->getKey(), (int) app(CurrentTenant::class)->id());
        $this->assertFalse($page['canManage']);
        $this->assertFalse($page['canManageFinance']);
        $this->assertSame([], $page['financialAccounts']);

        try {
            $service->createAsset($workspace, $branch, $owner, $this->assetData('RENT-QUOTA-READONLY-001'));
            $this->fail('A read-only Workspace must reject rental writes on the server.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('rental_assets', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'asset_code' => 'RENT-QUOTA-READONLY-001',
            ]);
        }
    }

    public function test_asset_cannot_be_retired_until_its_booking_is_cancelled(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->rentalWorkspace('چرخه وضعیت دارایی');
        $service = app(WorkspaceRentalService::class);
        $asset = $service->createAsset($workspace, $branch, $owner, $this->assetData('RENT-STATUS-001'));
        $booking = $service->createBooking(
            $workspace,
            $branch,
            $owner,
            $this->bookingData($asset, 'rental.booking.status.0001'),
        );

        try {
            $service->transitionAsset($workspace, $branch, $asset, $owner, [
                'revision' => $asset->fresh()->revision,
                'status' => 'retired',
                'asset_condition' => 'good',
                'reason' => 'خروج از چرخه',
                'idempotency_key' => 'rental.asset.retire.0001',
            ]);
            $this->fail('A reserved asset must not be retired before the booking is cancelled.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $cancelled = $service->cancelBooking($workspace, $branch, $booking, $owner, [
            'reason' => 'لغو درخواست مشتری',
            'idempotency_key' => 'rental.booking.cancel.0001',
        ]);
        $this->assertSame('cancelled', $cancelled->status);

        $updated = $service->transitionAsset($workspace, $branch, $asset, $owner, [
            'revision' => $asset->fresh()->revision,
            'status' => 'retired',
            'asset_condition' => 'good',
            'reason' => 'خروج از چرخه پس از لغو رزرو',
            'idempotency_key' => 'rental.asset.retire.0002',
        ]);
        $this->assertSame('retired', $updated->status);
        $this->assertDatabaseHas('rental_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'aggregate_type' => 'asset',
            'aggregate_id' => $asset->getKey(),
            'event_type' => 'status_changed',
            'to_status' => 'retired',
        ]);
    }

    public function test_branch_scoped_manager_cannot_read_or_manage_another_branch(): void
    {
        [$owner, $tenant, $workspace, $mainBranch] = $this->rentalWorkspace('محدودیت شعبه اجاره');
        $otherBranch = $this->createBranch($workspace, $owner, 'شعبه دوم', 'RENT-SECOND');

        $manager = User::factory()->create();
        $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($manager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        app(CurrentTenant::class)->set($tenant);
        app(ManageBranchMembers::class)->add(
            $mainBranch,
            $owner,
            (int) $manager->getKey(),
            'branch_manager',
        );

        $service = app(WorkspaceRentalService::class);
        $asset = $service->createAsset($workspace, $mainBranch, $owner, $this->assetData('RENT-BRANCH-001'));
        $booking = $service->createBooking(
            $workspace,
            $mainBranch,
            $manager,
            $this->bookingData($asset, 'rental.booking.branch.0001'),
        );
        $this->assertSame((int) $mainBranch->getKey(), (int) $booking->branch_id);

        try {
            $service->pageData($workspace, $otherBranch, $manager);
            $this->fail('A branch-scoped manager must not read another branch rental workspace.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('rental_assets', [
                'id' => $asset->getKey(),
                'branch_id' => $mainBranch->getKey(),
            ]);
        }

        try {
            $service->createAsset($workspace, $otherBranch, $manager, $this->assetData('RENT-BRANCH-002'));
            $this->fail('A branch-scoped manager must not create rental assets in another branch.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('rental_assets', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'asset_code' => 'RENT-BRANCH-002',
            ]);
        }
    }

    public function test_rental_routes_enforce_workspace_and_record_tenant_scope(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->rentalWorkspace('کنترل دسترسی مسیرهای اجاره');
        [$foreignOwner, $foreignTenant, $foreignWorkspace, $foreignBranch] = $this->rentalWorkspace('فضای کاری اجاره دیگر');
        $foreignAsset = app(WorkspaceRentalService::class)->createAsset(
            $foreignWorkspace,
            $foreignBranch,
            $foreignOwner,
            $this->assetData('RENT-FOREIGN-001'),
        );

        $outsider = User::factory()->create();
        $tenant->users()->attach($outsider->getKey(), ['role' => 'member']);

        $this->actingAs($outsider)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.rental.show', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]))
            ->assertForbidden();

        $reader = User::factory()->create();
        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        app(CurrentTenant::class)->set($tenant);
        app(ManageBranchMembers::class)->add($branch, $owner, (int) $reader->getKey(), 'viewer');

        $this->actingAs($reader)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.rental.show', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/rental/index')
                ->where('canManage', false)
            );

        $this->actingAs($reader)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.rental.assets.store', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]), $this->assetData('RENT-READONLY-001'))
            ->assertForbidden();

        $this->assertDatabaseMissing('rental_assets', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'asset_code' => 'RENT-READONLY-001',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.rental.show', [
                'workspace' => $foreignWorkspace->getKey(),
                'branch' => $foreignBranch->getKey(),
            ]))
            ->assertNotFound();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.rental.assets.update', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
                'asset' => $foreignAsset->getKey(),
            ]), [
                'revision' => 1,
                'name' => 'تغییر غیرمجاز',
                'category' => 'تجهیزات',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('rental_assets', [
            'id' => $foreignAsset->getKey(),
            'tenant_id' => $foreignTenant->getKey(),
            'workspace_id' => $foreignWorkspace->getKey(),
            'name' => 'دستگاه اجاره‌ای RENT-FOREIGN-001',
            'revision' => 1,
        ]);
    }

    public function test_handover_return_and_balance_receipt_post_balanced_ledger_entries(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->rentalWorkspace('تسویه قرارداد اجاره');
        $service = app(WorkspaceRentalService::class);
        $asset = $service->createAsset(
            $workspace,
            $branch,
            $owner,
            $this->assetData('RENT-FINANCE-001', '200.0000', '10.0000', '200.0000'),
        );
        $account = $this->financialAccount($workspace, $owner, $branch);
        $today = CarbonImmutable::now('UTC')->startOfDay();
        $expectedReturn = $today->addDay();
        $this->freezeAt($today->format('Y-m-d').' 10:00:00');

        $booking = $service->createBooking($workspace, $branch, $owner, [
            ...$this->bookingData($asset, 'rental.booking.finance.0001'),
            'expected_return_date' => $expectedReturn->toDateString(),
        ]);
        $handoverData = [
            'deposit_financial_account_id' => $account->getKey(),
            'handover_condition' => 'good',
            'handover_notes' => 'تحویل کامل و سالم',
            'idempotency_key' => 'rental.contract.handover.0001',
        ];
        $contract = $service->handover($workspace, $branch, $booking, $owner, $handoverData);
        $handoverEventCount = DB::table('rental_events')->count();
        $handoverJournalCount = DB::table('ledger_entries')->count();
        $replayedHandover = $service->handover($workspace, $branch, $booking, $owner, $handoverData);

        $this->assertSame((int) $contract->getKey(), (int) $replayedHandover->getKey());
        $this->assertSame($handoverEventCount, DB::table('rental_events')->count());
        $this->assertSame($handoverJournalCount, DB::table('ledger_entries')->count());
        $this->assertDatabaseCount('rental_contracts', 1);

        $mismatchedHandover = $handoverData;
        $mismatchedHandover['handover_notes'] = 'متن متفاوت با همان کلید';
        try {
            $service->handover($workspace, $branch, $booking, $owner, $mismatchedHandover);
            $this->fail('A handover idempotency key must not be reused with a different payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('booking', $exception->errors());
        }

        $this->assertSame('active', $contract->status);
        $this->assertSame('200.0000', (string) $contract->deposit_received_amount);

        try {
            $service->createBooking(
                $workspace,
                $branch,
                $owner,
                $this->bookingData($asset, 'rental.booking.active-contract-overlap.0001'),
            );
            $this->fail('An active rental contract must block an overlapping reservation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rental_asset_id', $exception->errors());
        }
        $this->assertDatabaseCount('rental_bookings', 1);

        $this->assertDatabaseHas('ledger_entries', [
            'id' => $contract->deposit_ledger_entry_id,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'type' => 'journal',
        ]);

        $actualReturn = $today->addDays(3);
        $this->freezeAt($actualReturn->format('Y-m-d').' 16:00:00');
        $returnData = [
            'actual_return_date' => $actualReturn->toDateString(),
            'return_condition' => 'damaged',
            'return_notes' => 'بازگشت با ایراد ثبت‌شده',
            'damage_fee_amount' => '20.0000',
            'damage_reason' => 'آسیب به بدنه',
            'idempotency_key' => 'rental.contract.return.0001',
        ];
        $returned = $service->returnContract($workspace, $branch, $contract, $owner, $returnData);
        $returnEventCount = DB::table('rental_events')->count();
        $returnJournalCount = DB::table('ledger_entries')->count();
        $replayedReturn = $service->returnContract($workspace, $branch, $returned, $owner, $returnData);

        $this->assertSame((int) $returned->settlement_ledger_entry_id, (int) $replayedReturn->settlement_ledger_entry_id);
        $this->assertSame($returnEventCount, DB::table('rental_events')->count());
        $this->assertSame($returnJournalCount, DB::table('ledger_entries')->count());

        $mismatchedReturn = $returnData;
        $mismatchedReturn['damage_fee_amount'] = '21.0000';
        try {
            $service->returnContract($workspace, $branch, $returned, $owner, $mismatchedReturn);
            $this->fail('A return idempotency key must not be reused with a different settlement payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertSame('returned', $returned->status);
        $this->assertSame(3, (int) $returned->rental_days);
        $this->assertSame(2, (int) $returned->late_days);
        $this->assertSame('600.0000', (string) $returned->rent_amount);
        $this->assertSame('20.0000', (string) $returned->late_fee_amount);
        $this->assertSame('20.0000', (string) $returned->damage_fee_amount);
        $this->assertSame('200.0000', (string) $returned->deposit_applied_amount);
        $this->assertSame('440.0000', (string) $returned->outstanding_amount);
        $this->assertSame('maintenance', $returned->asset()->firstOrFail()->status);

        $paymentData = [
            'amount' => '100.0000',
            'financial_account_id' => $account->getKey(),
            'note' => 'دریافت بخشی از مانده',
            'idempotency_key' => 'rental.contract.payment.0001',
        ];
        $overpaymentData = $paymentData;
        $overpaymentData['amount'] = '500.0000';
        $overpaymentData['idempotency_key'] = 'rental.contract.payment.over-limit.0001';
        try {
            $service->receiveBalance($workspace, $branch, $returned, $owner, $overpaymentData);
            $this->fail('A balance receipt must not exceed the outstanding contract amount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }
        $this->assertDatabaseCount('rental_contract_payments', 0);

        $payment = $service->receiveBalance($workspace, $branch, $returned, $owner, $paymentData);
        $paymentEventCount = DB::table('rental_events')->count();
        $paymentJournalCount = DB::table('ledger_entries')->count();
        $replayedPayment = $service->receiveBalance($workspace, $branch, $payment, $owner, $paymentData);

        $this->assertSame('340.0000', (string) $payment->outstanding_amount);
        $this->assertSame('100.0000', (string) $payment->received_amount);
        $this->assertSame('340.0000', (string) $replayedPayment->outstanding_amount);
        $this->assertSame($paymentEventCount, DB::table('rental_events')->count());
        $this->assertSame($paymentJournalCount, DB::table('ledger_entries')->count());

        $mismatchedPayment = $paymentData;
        $mismatchedPayment['amount'] = '101.0000';
        try {
            $service->receiveBalance($workspace, $branch, $payment, $owner, $mismatchedPayment);
            $this->fail('A payment idempotency key must not be reused with a different amount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }
        $this->assertDatabaseCount('rental_contract_payments', 1);

        $paymentJournalId = (int) DB::table('rental_contract_payments')
            ->where('rental_contract_id', $contract->getKey())
            ->value('journal_entry_id');
        foreach ([
            (int) $contract->deposit_ledger_entry_id,
            (int) $returned->settlement_ledger_entry_id,
            $paymentJournalId,
        ] as $entryId) {
            $debit = (string) DB::table('ledger_lines')->where('ledger_entry_id', $entryId)->where('side', 'debit')->sum('amount');
            $credit = (string) DB::table('ledger_lines')->where('ledger_entry_id', $entryId)->where('side', 'credit')->sum('amount');
            $this->assertSame(0, Decimal::compare($debit, $credit), 'Every rental journal must remain balanced.');
        }
    }

    public function test_unused_deposit_is_refunded_once_and_refund_is_ledger_backed(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->rentalWorkspace('استرداد سپرده اجاره');
        $service = app(WorkspaceRentalService::class);
        $asset = $service->createAsset(
            $workspace,
            $branch,
            $owner,
            $this->assetData('RENT-REFUND-001', '100.0000', '0.0000', '500.0000'),
        );
        $account = $this->financialAccount($workspace, $owner, $branch);
        $today = CarbonImmutable::now('UTC')->startOfDay();
        $this->freezeAt($today->format('Y-m-d').' 10:00:00');

        $booking = $service->createBooking($workspace, $branch, $owner, $this->bookingData($asset, 'rental.booking.refund.0001'));
        $contract = $service->handover($workspace, $branch, $booking, $owner, [
            'deposit_financial_account_id' => $account->getKey(),
            'handover_condition' => 'good',
            'idempotency_key' => 'rental.contract.refund.handover.0001',
        ]);
        $returned = $service->returnContract($workspace, $branch, $contract, $owner, [
            'actual_return_date' => $today->toDateString(),
            'return_condition' => 'good',
            'idempotency_key' => 'rental.contract.refund.return.0001',
        ]);

        $this->assertSame('400.0000', (string) $returned->deposit_refundable_amount);
        $data = [
            'amount' => '400.0000',
            'financial_account_id' => $account->getKey(),
            'note' => 'استرداد مانده تضمین',
            'idempotency_key' => 'rental.contract.refund.payment.0001',
        ];
        $excessiveRefund = $data;
        $excessiveRefund['amount'] = '500.0000';
        $excessiveRefund['idempotency_key'] = 'rental.contract.refund.too-large.0001';
        try {
            $service->refundDeposit($workspace, $branch, $returned, $owner, $excessiveRefund);
            $this->fail('A deposit refund must not exceed the refundable deposit balance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }
        $this->assertDatabaseCount('rental_contract_deposit_refunds', 0);

        $refunded = $service->refundDeposit($workspace, $branch, $returned, $owner, $data);
        $replayed = $service->refundDeposit($workspace, $branch, $refunded, $owner, $data);

        $this->assertSame('0.0000', (string) $replayed->deposit_refundable_amount);

        $mismatchedRefund = $data;
        $mismatchedRefund['amount'] = '399.0000';
        try {
            $service->refundDeposit($workspace, $branch, $replayed, $owner, $mismatchedRefund);
            $this->fail('A refund idempotency key must not be reused with a different amount.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }
        $this->assertDatabaseCount('rental_contract_deposit_refunds', 1);
        $refundJournalId = (int) DB::table('rental_contract_deposit_refunds')
            ->where('rental_contract_id', $contract->getKey())
            ->value('journal_entry_id');
        $this->assertDatabaseHas('ledger_entries', [
            'id' => $refundJournalId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'type' => 'journal',
        ]);
    }

    public function test_maintenance_records_are_scoped_revisioned_idempotent_and_block_overlapping_reservations(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->rentalWorkspace('کنترل تعمیر و بازرسی دارایی');
        $service = app(WorkspaceRentalService::class);
        $asset = $service->createAsset($workspace, $branch, $owner, $this->assetData('RENT-MAINT-001'));
        $startsOn = CarbonImmutable::now('UTC')->addDays(2)->toDateString();
        $endsOn = CarbonImmutable::now('UTC')->addDays(3)->toDateString();
        $data = [
            'rental_asset_id' => $asset->getKey(),
            'maintenance_type' => 'inspection',
            'title' => 'بازرسی ایمنی دوره‌ای',
            'priority' => 'high',
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'condition_before' => 'good',
            'external_reference' => 'INSPECT-1001',
            'notes' => 'کنترل ظاهری و عملکردی',
            'idempotency_key' => 'rental.maintenance.create.0001',
        ];

        $record = $service->createMaintenanceRecord($workspace, $branch, $owner, $data);
        $replayed = $service->createMaintenanceRecord($workspace, $branch, $owner, $data);
        $this->assertSame((int) $record->getKey(), (int) $replayed->getKey());
        $this->assertDatabaseCount('rental_maintenance_records', 1);
        $this->assertDatabaseHas('rental_events', [
            'aggregate_type' => 'maintenance',
            'aggregate_id' => $record->getKey(),
            'event_type' => 'created',
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
        ]);

        $mismatched = $data;
        $mismatched['title'] = 'عنوان متفاوت برای همان کلید';
        try {
            $service->createMaintenanceRecord($workspace, $branch, $owner, $mismatched);
            $this->fail('A maintenance idempotency key cannot be reused for a different payload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $booking = $this->bookingData($asset, 'rental.booking.maintenance-overlap.0001');
        $booking['start_date'] = $startsOn;
        $booking['expected_return_date'] = CarbonImmutable::parse($endsOn)->addDay()->toDateString();
        try {
            $service->createBooking($workspace, $branch, $owner, $booking);
            $this->fail('Confirmed reservations must not overlap a scheduled maintenance window.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rental_asset_id', $exception->errors());
        }

        $editData = [
            'revision' => 1,
            'title' => 'بازرسی ایمنی اصلاح‌شده',
            'external_reference' => 'INSPECT-1001-R1',
            'idempotency_key' => 'rental.maintenance.update.0001',
        ];
        $updated = $service->updateMaintenanceRecord($workspace, $branch, $record, $owner, $editData);
        $replayedUpdate = $service->updateMaintenanceRecord($workspace, $branch, $record, $owner, $editData);
        $this->assertSame((int) $updated->getKey(), (int) $replayedUpdate->getKey());
        $this->assertSame(2, (int) $updated->revision);

        $startData = [
            'revision' => 2,
            'status' => 'in_progress',
            'reason' => 'شروع بازرسی طبق برنامه',
            'idempotency_key' => 'rental.maintenance.start.0001',
        ];
        $started = $service->transitionMaintenanceRecord($workspace, $branch, $updated, $owner, $startData);
        $replayedStart = $service->transitionMaintenanceRecord($workspace, $branch, $updated, $owner, $startData);
        $this->assertSame((int) $started->getKey(), (int) $replayedStart->getKey());
        $this->assertSame('in_progress', $started->status);
        $this->assertSame('maintenance', $asset->fresh()->status);

        try {
            $freshAsset = $asset->fresh();
            $service->transitionAsset($workspace, $branch, $freshAsset, $owner, [
                'revision' => (int) $freshAsset->revision,
                'status' => 'available',
                'asset_condition' => 'good',
                'reason' => 'تلاش برای فعال‌سازی پیش از پایان تعمیر',
                'idempotency_key' => 'rental.asset.maintenance-bypass.0001',
            ]);
            $this->fail('An in-progress maintenance record must prevent manual asset reactivation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $completeData = [
            'revision' => 3,
            'status' => 'completed',
            'condition_after' => 'fair',
            'reason' => 'بازرسی تکمیل شد و دارایی قابل استفاده است',
            'idempotency_key' => 'rental.maintenance.complete.0001',
        ];
        $completed = $service->transitionMaintenanceRecord($workspace, $branch, $started, $owner, $completeData);
        $replayedComplete = $service->transitionMaintenanceRecord($workspace, $branch, $started, $owner, $completeData);
        $this->assertSame((int) $completed->getKey(), (int) $replayedComplete->getKey());
        $this->assertSame('completed', $completed->status);
        $this->assertSame('fair', $asset->fresh()->asset_condition);
        $this->assertSame('available', $asset->fresh()->status);
        $this->assertSame(4, (int) $completed->revision);
        $this->assertSame(4, DB::table('rental_events')->where('aggregate_type', 'maintenance')->where('aggregate_id', $record->getKey())->count());

        try {
            $service->updateMaintenanceRecord($workspace, $branch, $completed, $owner, [
                'revision' => 4,
                'title' => 'تغییر پس از تکمیل',
                'idempotency_key' => 'rental.maintenance.update.terminal.0001',
            ]);
            $this->fail('Completed maintenance records must remain immutable.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.rental.maintenance', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/rental/index')
                ->where('pageMode', 'maintenance')
                ->where('summary.completedMaintenanceLast30Days', 1)
                ->has('maintenanceRecords', 1)
                ->where('maintenanceRecords.0.title', 'بازرسی ایمنی اصلاح‌شده')
            );
    }

    public function test_cancelling_in_progress_maintenance_restores_only_an_asset_that_was_available_before_work(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->rentalWorkspace('لغو تعمیر و بازیابی وضعیت دارایی');
        $service = app(WorkspaceRentalService::class);
        $availableAsset = $service->createAsset($workspace, $branch, $owner, $this->assetData('RENT-MAINT-CANCEL-001'));
        $manuallyMaintainedAsset = $service->createAsset($workspace, $branch, $owner, $this->assetData('RENT-MAINT-CANCEL-002'));

        $service->transitionAsset($workspace, $branch, $manuallyMaintainedAsset, $owner, [
            'revision' => 1,
            'status' => 'maintenance',
            'asset_condition' => 'maintenance',
            'reason' => 'توقف دستی پیش از برنامه بازرسی',
            'idempotency_key' => 'rental.asset.maintenance.manual-stop.001',
        ]);

        $startsOn = CarbonImmutable::now('UTC')->addDay()->toDateString();
        $endsOn = CarbonImmutable::now('UTC')->addDays(2)->toDateString();
        $cancelledRecords = [];

        foreach ([
            ['asset' => $availableAsset, 'key' => 'available'],
            ['asset' => $manuallyMaintainedAsset, 'key' => 'manual'],
        ] as $fixture) {
            $record = $service->createMaintenanceRecord($workspace, $branch, $owner, [
                'rental_asset_id' => $fixture['asset']->getKey(),
                'maintenance_type' => 'repair',
                'title' => 'تعمیر آزمایشی '.$fixture['key'],
                'priority' => 'normal',
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'condition_before' => (string) $fixture['asset']->asset_condition,
                'idempotency_key' => 'rental.maintenance.cancel.create.'.$fixture['key'].'.001',
            ]);
            $started = $service->transitionMaintenanceRecord($workspace, $branch, $record, $owner, [
                'revision' => 1,
                'status' => 'in_progress',
                'reason' => 'شروع عملیات تعمیر',
                'idempotency_key' => 'rental.maintenance.cancel.start.'.$fixture['key'].'.001',
            ]);
            $cancelledRecords[] = $service->transitionMaintenanceRecord($workspace, $branch, $started, $owner, [
                'revision' => 2,
                'status' => 'cancelled',
                'reason' => 'لغو برنامه توسط مدیر شعبه',
                'idempotency_key' => 'rental.maintenance.cancel.finish.'.$fixture['key'].'.001',
            ]);
        }

        $this->assertSame('cancelled', $cancelledRecords[0]->status);
        $this->assertSame('available', $availableAsset->fresh()->status);
        $this->assertSame('cancelled', $cancelledRecords[1]->status);
        $this->assertSame('maintenance', $manuallyMaintainedAsset->fresh()->status);
        $this->assertDatabaseHas('rental_events', [
            'aggregate_type' => 'asset',
            'aggregate_id' => $availableAsset->getKey(),
            'event_type' => 'maintenance_cancelled',
            'from_status' => 'maintenance',
            'to_status' => 'available',
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
        ]);
        $this->assertDatabaseCount('rental_maintenance_records', 2);
    }

    public function test_rental_view_only_member_does_not_receive_financial_or_customer_private_fields(): void
    {
        Carbon::setTestNow('2027-01-30 12:00:00');
        CarbonImmutable::setTestNow('2027-01-30 12:00:00');
        [$owner, $tenant, $workspace, $branch] = $this->rentalWorkspace('مشاهده محدود اجاره');
        $service = app(WorkspaceRentalService::class);
        $asset = $service->createAsset($workspace, $branch, $owner, $this->assetData('RENT-PRIVACY-001', '125.0000', '0.0000', '0.0000'));
        $bookingData = $this->bookingData($asset, 'rental.privacy.booking.0001');
        $bookingData['start_date'] = '2027-01-30';
        $bookingData['expected_return_date'] = '2027-02-03';
        $booking = $service->createBooking($workspace, $branch, $owner, $bookingData);
        $service->handover($workspace, $branch, $booking, $owner, [
            'handover_condition' => 'good',
            'handover_notes' => 'INTERNAL-RENTAL-HANDOVER-NOTE',
            'idempotency_key' => 'rental.privacy.contract.0001',
        ]);

        app(CurrentTenant::class)->set($tenant);
        app(ManageBranchMembers::class)->add($branch, $owner, (int) $owner->getKey(), 'viewer');

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => 'member']);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.rental.show', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/rental/index')
                ->where('canManage', false)
                ->where('canViewFinance', false)
                ->where('canManageFinance', false)
                ->where('summary.outstandingAmount', null)
                ->where('assets.0.dailyRate', null)
                ->where('assets.0.lateFeePerDay', null)
                ->where('assets.0.securityDepositAmount', null)
                ->where('assets.0.notes', null)
                ->where('bookings.0.customerName', 'مشتری (اطلاعات محدود)')
                ->where('bookings.0.customerPhone', null)
                ->where('bookings.0.dailyRate', null)
                ->where('bookings.0.deposit', null)
                ->where('bookings.0.depositRequired', null)
                ->where('bookings.0.notes', null)
                ->where('contracts.0.customerName', 'مشتری (اطلاعات محدود)')
                ->where('contracts.0.customerPhone', null)
                ->where('contracts.0.totalCharge', null)
                ->where('contracts.0.outstandingAmount', null)
                ->where('financialAccounts', [])
            );

        $calendarUrl = route('workspaces.rental.calendar', [
            'workspace' => $workspace->getKey(),
            'branch' => $branch->getKey(),
        ]).'?month=2027-02';
        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get($calendarUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/rental/index')
                ->where('calendar.month', '2027-02')
                ->where('calendar.truncated', false)
                ->where('calendar.items', fn ($items): bool => collect($items)->count() === 1
                    && collect($items)->contains(fn (array $item): bool => $item['type'] === 'contract'
                        && $item['startDate'] === '2027-01-30'
                        && $item['endDate'] === '2027-02-03'
                        && $item['title'] === 'مشتری (اطلاعات محدود)')
                    && collect($items)->doesntContain(fn (array $item): bool => $item['type'] === 'booking')
                )
            );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.rental.calendar', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]).'?month=2027-13')
            ->assertSessionHasErrors('month');
    }

    public function test_contract_print_view_obeys_customer_and_finance_permission_boundaries(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->rentalWorkspace('چاپ قرارداد با دسترسی محدود');
        $service = app(WorkspaceRentalService::class);
        $asset = $service->createAsset(
            $workspace,
            $branch,
            $owner,
            $this->assetData('RENT-PRINT-PRIVACY-001', '125.0000', '0.0000', '0.0000'),
        );
        $booking = $service->createBooking(
            $workspace,
            $branch,
            $owner,
            $this->bookingData($asset, 'rental.print.privacy.booking.001'),
        );
        $contract = $service->handover($workspace, $branch, $booking, $owner, [
            'handover_condition' => 'good',
            'handover_notes' => 'PRIVATE-HANDOVER-NOTE-PRINT',
            'idempotency_key' => 'rental.print.privacy.handover.001',
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.rental.contracts.print', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
                'contract' => $contract->getKey(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/rental/contract-print')
                ->where('canManage', true)
                ->where('canViewFinance', true)
                ->where('contract.customerName', 'مشتری آزمایشی')
                ->where('contract.customerPhone', '+491234567')
                ->where('contract.dailyRate', '125.0000')
                ->where('contract.handoverNotes', 'PRIVATE-HANDOVER-NOTE-PRINT')
            );

        $reader = User::factory()->create();
        $tenant->users()->attach($reader->getKey(), ['role' => 'member']);
        $workspace->users()->attach($reader->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        app(CurrentTenant::class)->set($tenant);
        app(ManageBranchMembers::class)->add($branch, $owner, (int) $reader->getKey(), 'viewer');

        $this->actingAs($reader)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.rental.contracts.print', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
                'contract' => $contract->getKey(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/rental/contract-print')
                ->where('canManage', false)
                ->where('canViewFinance', false)
                ->where('contract.customerName', 'مشتری (اطلاعات محدود)')
                ->where('contract.customerPhone', null)
                ->where('contract.customerEmail', null)
                ->where('contract.handoverNotes', null)
                ->where('contract.dailyRate', null)
                ->where('contract.totalCharge', null)
                ->where('contract.outstandingAmount', null)
            );
    }

    public function test_rental_asset_branch_transfer_is_idempotent_and_blocks_committed_assets(): void
    {
        [$owner, $tenant, $workspace, $source] = $this->rentalWorkspace('انتقال امن دارایی اجاره');
        $destination = $this->createBranch($workspace, $owner, 'شعبه مقصد', 'RENT-TRANSFER-DEST');
        $service = app(WorkspaceRentalService::class);
        $asset = $service->createAsset($workspace, $source, $owner, $this->assetData('RENT-TRANSFER-001'));

        $payload = [
            'revision' => 1,
            'destination_branch_id' => $destination->getKey(),
            'reason' => 'توازن ظرفیت بین شعب',
            'idempotency_key' => 'rental.asset.transfer.safe.0001',
        ];
        $transferred = $service->transferAsset($workspace, $source, $asset, $owner, $payload);
        $eventCount = DB::table('rental_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('aggregate_type', 'asset')
            ->where('aggregate_id', $asset->getKey())
            ->where('event_type', 'asset_transferred')
            ->count();

        $this->assertSame((int) $destination->getKey(), (int) $transferred->branch_id);
        $this->assertSame(2, (int) $transferred->revision);
        $this->assertSame(1, $eventCount);

        $replayed = $service->transferAsset($workspace, $source, $asset, $owner, $payload);
        $this->assertSame((int) $destination->getKey(), (int) $replayed->branch_id);
        $this->assertSame($eventCount, DB::table('rental_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('aggregate_type', 'asset')
            ->where('aggregate_id', $asset->getKey())
            ->where('event_type', 'asset_transferred')
            ->count());

        $committedAsset = $service->createAsset(
            $workspace,
            $source,
            $owner,
            $this->assetData('RENT-TRANSFER-BOOKED-001'),
        );
        $booking = $service->createBooking(
            $workspace,
            $source,
            $owner,
            $this->bookingData($committedAsset, 'rental.asset.transfer.booked.001'),
        );
        $bookedAssetRevision = (int) $committedAsset->fresh()->revision;

        try {
            $service->transferAsset($workspace, $source, $committedAsset, $owner, [
                'revision' => $bookedAssetRevision,
                'destination_branch_id' => $destination->getKey(),
                'reason' => 'تلاش انتقال دارایی رزروشده',
                'idempotency_key' => 'rental.asset.transfer.booked.0001',
            ]);
            $this->fail('An asset with a confirmed booking cannot be transferred.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('asset', $exception->errors());
        }

        $this->assertSame('confirmed', $booking->status);
        $this->assertDatabaseHas('rental_assets', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $committedAsset->getKey(),
            'branch_id' => $source->getKey(),
            'revision' => $bookedAssetRevision,
        ]);
        $this->assertDatabaseMissing('rental_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'aggregate_type' => 'asset',
            'aggregate_id' => $committedAsset->getKey(),
            'event_type' => 'asset_transferred',
        ]);
    }

    public function test_custom_rental_manager_without_finance_permission_cannot_write_financial_values(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->rentalWorkspace('مدیر عملیاتی اجاره');
        $service = app(WorkspaceRentalService::class);
        $asset = $service->createAsset($workspace, $branch, $owner, $this->assetData('RENT-OPS-001'));
        $secondAsset = $service->createAsset($workspace, $branch, $owner, $this->assetData('RENT-OPS-002'));

        app(ManageWorkspaceRoles::class)->create(
            $workspace,
            $tenant,
            $owner,
            'مدیر عملیات اجاره',
            ['rental.view', 'rental.manage'],
        );
        $role = DB::table('workspace_roles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'مدیر عملیات اجاره')
            ->firstOrFail();

        app(CurrentTenant::class)->set($tenant);
        app(ManageBranchMembers::class)->add($branch, $owner, (int) $owner->getKey(), 'branch_manager');

        DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['role' => $role->role_key]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.rental.show', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/rental/index')
                ->where('canManage', true)
                ->where('canViewFinance', false)
                ->where('canManageFinance', false)
                ->where('assets.0.dailyRate', null)
                ->where('assets.0.notes', 'دارایی آزمایشی اجاره')
                ->where('bookings', [])
                ->where('financialAccounts', [])
            );

        app(CurrentTenant::class)->set($tenant);
        $updated = $service->updateAsset($workspace, $branch, $asset, $owner, [
            'revision' => 1,
            'name' => 'دارایی عملیاتی با نام اصلاح‌شده',
        ]);
        $this->assertSame('دارایی عملیاتی با نام اصلاح‌شده', $updated->name);

        try {
            $service->updateAsset($workspace, $branch, $asset, $owner, [
                'revision' => 2,
                'daily_rate' => '999.0000',
            ]);
            $this->fail('A rental operations role without finance.manage must not change asset pricing.');
        } catch (AuthorizationException $exception) {
            $this->assertInstanceOf(AuthorizationException::class, $exception);
        }

        try {
            $service->createBooking($workspace, $branch, $owner, $this->bookingData($secondAsset, 'rental.ops.booking.0001'));
            $this->fail('Creating a booking with financial snapshots must require finance.manage.');
        } catch (AuthorizationException $exception) {
            $this->assertInstanceOf(AuthorizationException::class, $exception);
        }

        try {
            $service->createAsset($workspace, $branch, $owner, $this->assetData('RENT-OPS-003'));
            $this->fail('Creating a priced rental asset must require finance.manage.');
        } catch (AuthorizationException $exception) {
            $this->assertInstanceOf(AuthorizationException::class, $exception);
        }
    }

    private function freezeAt(string $datetime): void
    {
        $now = Carbon::parse($datetime, 'UTC');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow(CarbonImmutable::instance($now));
    }

    public function test_upcoming_return_report_is_branch_scoped_bounded_and_excludes_customer_and_financial_data(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->rentalWorkspace('گزارش بازگشت‌های نزدیک');
        $service = app(WorkspaceRentalService::class);
        $timezone = (string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('timezone');
        $timezone = $timezone !== '' ? $timezone : 'UTC';
        $asOf = CarbonImmutable::now($timezone)->toDateString();
        $dueSoon = CarbonImmutable::now($timezone)->addDays(3)->toDateString();

        $asset = $service->createAsset(
            $workspace,
            $branch,
            $owner,
            $this->assetData('RENT-UPCOMING-001', '100.0000', '10.0000', '0.0000'),
        );
        $bookingData = $this->bookingData($asset, 'rental.upcoming.booking.0001');
        $bookingData['customer_name'] = 'PRIVATE-UPCOMING-CUSTOMER';
        $bookingData['customer_phone'] = '+981111111111';
        $booking = $service->createBooking($workspace, $branch, $owner, $bookingData);
        $contract = $service->handover($workspace, $branch, $booking, $owner, [
            'handover_condition' => 'good',
            'handover_notes' => 'PRIVATE-UPCOMING-NOTES',
            'idempotency_key' => 'rental.upcoming.handover.0001',
        ]);
        $contractNumber = (string) $contract->contract_number;

        DB::table('rental_contracts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $contract->getKey())
            ->update([
                'expected_return_date' => $dueSoon,
                'outstanding_amount' => '9876.0000',
            ]);

        $overdueAsset = $service->createAsset(
            $workspace,
            $branch,
            $owner,
            $this->assetData('RENT-UPCOMING-OVERDUE', '100.0000', '10.0000', '0.0000'),
        );
        $overdueBooking = $service->createBooking(
            $workspace,
            $branch,
            $owner,
            $this->bookingData($overdueAsset, 'rental.upcoming.overdue.booking.0001'),
        );
        $overdueContract = $service->handover($workspace, $branch, $overdueBooking, $owner, [
            'handover_condition' => 'good',
            'idempotency_key' => 'rental.upcoming.overdue.handover.0001',
        ]);
        DB::table('rental_contracts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $overdueContract->getKey())
            ->update(['expected_return_date' => CarbonImmutable::now($timezone)->subDay()->toDateString()]);

        $laterAsset = $service->createAsset(
            $workspace,
            $branch,
            $owner,
            $this->assetData('RENT-UPCOMING-LATER', '100.0000', '10.0000', '0.0000'),
        );
        $laterBooking = $service->createBooking(
            $workspace,
            $branch,
            $owner,
            $this->bookingData($laterAsset, 'rental.upcoming.later.booking.0001'),
        );
        $laterContract = $service->handover($workspace, $branch, $laterBooking, $owner, [
            'handover_condition' => 'good',
            'idempotency_key' => 'rental.upcoming.later.handover.0001',
        ]);
        DB::table('rental_contracts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $laterContract->getKey())
            ->update(['expected_return_date' => CarbonImmutable::now($timezone)->addDays(10)->toDateString()]);

        $otherBranch = $this->createBranch($workspace, $owner, 'شعبه دیگر بازگشت', 'RENT-UPCOMING-OTHER');
        $otherAsset = $service->createAsset(
            $workspace,
            $otherBranch,
            $owner,
            $this->assetData('RENT-UPCOMING-OTHER-001', '100.0000', '10.0000', '0.0000'),
        );
        $otherBooking = $service->createBooking(
            $workspace,
            $otherBranch,
            $owner,
            $this->bookingData($otherAsset, 'rental.upcoming.other.booking.0001'),
        );
        $otherContract = $service->handover($workspace, $otherBranch, $otherBooking, $owner, [
            'handover_condition' => 'good',
            'idempotency_key' => 'rental.upcoming.other.handover.0001',
        ]);
        DB::table('rental_contracts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $otherContract->getKey())
            ->update(['expected_return_date' => $dueSoon]);

        $report = $service->upcomingContractsReportDefinition($workspace, $branch, $owner);
        $rows = $report['query']->get();

        $this->assertSame($asOf, $report['asOf']);
        $this->assertSame(CarbonImmutable::now($timezone)->addDays(7)->toDateString(), $report['windowEnd']);
        $this->assertCount(1, $rows);
        $this->assertSame($contractNumber, $rows[0]->contract_number);
        $this->assertSame('RENT-UPCOMING-001', $rows[0]->asset_code);
        $this->assertSame($dueSoon, $rows[0]->expected_return_date);
        $this->assertNotContains('customer_name', array_column($report['columns'], 'key'));
        $this->assertNotContains('customer_phone', array_column($report['columns'], 'key'));
        $this->assertNotContains('outstanding_amount', array_column($report['columns'], 'key'));
        $this->assertNotContains('handover_notes', array_column($report['columns'], 'key'));

        $page = $service->pageData($workspace, $branch, $owner);
        $this->assertSame(1, $page['summary']['upcomingReturns']);

        $response = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.rental.reports.upcoming-returns.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));

        $response->assertOk();
        $this->assertEqualsCanonicalizing(
            ['private', 'no-store'],
            array_map('trim', explode(',', (string) $response->headers->get('Cache-Control'))),
        );
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $csv = $response->streamedContent();

        $this->assertStringContainsString($contractNumber, $csv);
        $this->assertStringContainsString('RENT-UPCOMING-001', $csv);
        $this->assertStringContainsString('روز تا موعد بازگشت', $csv);
        $this->assertStringNotContainsString('RENT-UPCOMING-OVERDUE', $csv);
        $this->assertStringNotContainsString('RENT-UPCOMING-LATER', $csv);
        $this->assertStringNotContainsString('RENT-UPCOMING-OTHER-001', $csv);
        $this->assertStringNotContainsString('PRIVATE-UPCOMING-CUSTOMER', $csv);
        $this->assertStringNotContainsString('+981111111111', $csv);
        $this->assertStringNotContainsString('PRIVATE-UPCOMING-NOTES', $csv);
        $this->assertStringNotContainsString('9876.0000', $csv);
    }

    public function test_overdue_contract_report_is_branch_scoped_bounded_and_excludes_customer_and_financial_data(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->rentalWorkspace('گزارش قراردادهای معوق');
        $service = app(WorkspaceRentalService::class);
        $asOf = CarbonImmutable::now('UTC')->toDateString();
        $startDate = CarbonImmutable::now('UTC')->subDays(9)->toDateString();
        $expectedReturn = CarbonImmutable::now('UTC')->subDays(4)->toDateString();

        $asset = $service->createAsset(
            $workspace,
            $branch,
            $owner,
            $this->assetData('RENT-OVERDUE-001', '100.0000', '10.0000', '0.0000'),
        );
        $bookingData = $this->bookingData($asset, 'rental.overdue.booking.0001');
        $bookingData['customer_name'] = 'PRIVATE-OVERDUE-CUSTOMER';
        $bookingData['customer_phone'] = '+491234567';
        $booking = $service->createBooking($workspace, $branch, $owner, $bookingData);
        $contract = $service->handover($workspace, $branch, $booking, $owner, [
            'handover_condition' => 'good',
            'handover_notes' => 'PRIVATE-OVERDUE-NOTES',
            'idempotency_key' => 'rental.overdue.handover.0001',
        ]);
        $contractNumber = (string) $contract->contract_number;

        DB::table('rental_bookings')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $booking->getKey())
            ->update([
                'start_date' => $startDate,
                'expected_return_date' => $expectedReturn,
            ]);
        DB::table('rental_contracts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $contract->getKey())
            ->update([
                'start_date' => $startDate,
                'expected_return_date' => $expectedReturn,
                'outstanding_amount' => '9876.0000',
            ]);

        $otherBranch = $this->createBranch($workspace, $owner, 'شعبه دوم', 'RENT-OVERDUE-SECOND');
        $otherAsset = $service->createAsset(
            $workspace,
            $otherBranch,
            $owner,
            $this->assetData('RENT-OVERDUE-002', '100.0000', '10.0000', '0.0000'),
        );
        $otherBookingData = $this->bookingData($otherAsset, 'rental.overdue.booking.0002');
        $otherBookingData['customer_name'] = 'PRIVATE-OTHER-BRANCH-CUSTOMER';
        $otherBooking = $service->createBooking($workspace, $otherBranch, $owner, $otherBookingData);
        $otherContract = $service->handover($workspace, $otherBranch, $otherBooking, $owner, [
            'handover_condition' => 'good',
            'idempotency_key' => 'rental.overdue.handover.0002',
        ]);
        DB::table('rental_bookings')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $otherBooking->getKey())
            ->update([
                'start_date' => $startDate,
                'expected_return_date' => $expectedReturn,
            ]);
        DB::table('rental_contracts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $otherContract->getKey())
            ->update([
                'start_date' => $startDate,
                'expected_return_date' => $expectedReturn,
                'outstanding_amount' => '6543.0000',
            ]);

        $report = $service->overdueContractsReportDefinition($workspace, $branch, $owner);
        $rows = $report['query']->get();

        $this->assertSame($asOf, $report['asOf']);
        $this->assertCount(1, $rows);
        $this->assertSame($contractNumber, $rows[0]->contract_number);
        $this->assertSame('RENT-OVERDUE-001', $rows[0]->asset_code);
        $this->assertSame($expectedReturn, $rows[0]->expected_return_date);
        $this->assertNotContains('customer_name', array_column($report['columns'], 'key'));
        $this->assertNotContains('customer_phone', array_column($report['columns'], 'key'));
        $this->assertNotContains('outstanding_amount', array_column($report['columns'], 'key'));
        $this->assertNotContains('handover_notes', array_column($report['columns'], 'key'));

        $response = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.rental.reports.overdue-contracts.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
            ]));

        $response->assertOk();
        $this->assertEqualsCanonicalizing(
            ['private', 'no-store'],
            array_map('trim', explode(',', (string) $response->headers->get('Cache-Control'))),
        );
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $csv = $response->streamedContent();

        $this->assertStringContainsString($contractNumber, $csv);
        $this->assertStringContainsString('RENT-OVERDUE-001', $csv);
        $this->assertStringContainsString('روزهای تأخیر', $csv);
        $this->assertStringNotContainsString('PRIVATE-OVERDUE-CUSTOMER', $csv);
        $this->assertStringNotContainsString('PRIVATE-OTHER-BRANCH-CUSTOMER', $csv);
        $this->assertStringNotContainsString('+491234567', $csv);
        $this->assertStringNotContainsString('9876.0000', $csv);
        $this->assertStringNotContainsString('6543.0000', $csv);
        $this->assertStringNotContainsString('PRIVATE-OVERDUE-NOTES', $csv);
        $this->assertStringNotContainsString('RENT-OVERDUE-002', $csv);
    }

    private function rentalWorkspace(string $name): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
            'starts_at' => now()->subDay(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name, 'workspace_profile' => 'commercial.rental_goods'],
            ['name' => $name.' سازمان', 'business_type' => 'rental_goods', 'currency' => 'USD', 'timezone' => 'UTC'],
        );

        app(CurrentTenant::class)->set($tenant);
        $branch = $this->createBranch($workspace, $owner, 'شعبه مرکزی', 'RENT-MAIN');

        return [$owner, $tenant, $workspace, $branch];
    }

    private function createBranch(Workspace $workspace, User $owner, string $name, string $code): Branch
    {
        return app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => $name,
            'code' => $code,
            'is_main' => $code === 'RENT-MAIN',
        ]);
    }

    private function assetData(
        string $code,
        string $dailyRate = '100.0000',
        string $lateFee = '10.0000',
        string $deposit = '200.0000',
    ): array {
        return [
            'asset_code' => $code,
            'name' => 'دستگاه اجاره‌ای '.$code,
            'category' => 'تجهیزات',
            'serial_number' => null,
            'daily_rate' => $dailyRate,
            'late_fee_per_day' => $lateFee,
            'security_deposit_amount' => $deposit,
            'location' => 'انبار مرکزی',
            'notes' => 'دارایی آزمایشی اجاره',
        ];
    }

    private function bookingData(RentalAsset $asset, string $idempotencyKey): array
    {
        $timezone = (string) DB::table('organizations')
            ->where('workspace_id', $asset->workspace_id)
            ->value('timezone');
        $start = CarbonImmutable::now($timezone)->startOfDay();

        return [
            'rental_asset_id' => $asset->getKey(),
            'customer_name' => 'مشتری آزمایشی',
            'customer_phone' => '+491234567',
            'start_date' => $start->toDateString(),
            'expected_return_date' => $start->addDays(4)->toDateString(),
            'notes' => 'رزرو برای آزمون گردش‌کار',
            'idempotency_key' => $idempotencyKey,
        ];
    }

    private function financialAccount(Workspace $workspace, User $owner, Branch $branch): FinancialAccount
    {
        return app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق اجاره',
            'type' => 'cash',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);
    }

    public function test_maintenance_report_export_is_branch_scoped_bounded_and_excludes_private_notes(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->rentalWorkspace('گزارش سرویس و بازرسی');
        $service = app(WorkspaceRentalService::class);
        $asset = $service->createAsset($workspace, $branch, $owner, $this->assetData('RENT-MAINT-REPORT-001'));
        $from = CarbonImmutable::now('UTC')->addDays(1)->toDateString();
        $to = CarbonImmutable::now('UTC')->addDays(5)->toDateString();

        $record = $service->createMaintenanceRecord($workspace, $branch, $owner, [
            'rental_asset_id' => $asset->getKey(),
            'maintenance_type' => 'inspection',
            'title' => 'بازرسی دوره‌ای',
            'priority' => 'normal',
            'starts_on' => CarbonImmutable::parse($from)->addDay()->toDateString(),
            'ends_on' => CarbonImmutable::parse($to)->subDay()->toDateString(),
            'condition_before' => 'good',
            'external_reference' => 'MAINT-REPORT-001',
            'notes' => 'متن خصوصی که نباید در خروجی گزارش ظاهر شود',
            'idempotency_key' => 'rental.maintenance.report.create.0001',
        ]);

        $report = $service->maintenanceReportDefinition($workspace, $branch, $owner, $from, $to);
        $rows = $report['query']->get();

        $this->assertCount(1, $rows);
        $this->assertSame('RENT-MAINT-REPORT-001', $rows[0]->asset_code);
        $this->assertSame('inspection', $rows[0]->maintenance_type);
        $this->assertSame('بازرسی دوره‌ای', $rows[0]->title);
        $this->assertNotContains('notes', array_column($report['columns'], 'key'));
        $this->assertNotContains('external_reference', array_column($report['columns'], 'key'));
        $this->assertNotContains('customer_name', array_column($report['columns'], 'key'));
        $this->assertNotContains('amount', array_column($report['columns'], 'key'));

        try {
            $service->maintenanceReportDefinition(
                $workspace,
                $branch,
                $owner,
                CarbonImmutable::now('UTC')->subYears(2)->toDateString(),
                CarbonImmutable::now('UTC')->toDateString(),
            );
            $this->fail('A maintenance export must reject report windows longer than one year.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('to', $exception->errors());
        }

        $response = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.rental.reports.maintenance.export', [
                'workspace' => $workspace->getKey(),
                'branch' => $branch->getKey(),
                'from' => $from,
                'to' => $to,
            ]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertEqualsCanonicalizing(
            ['private', 'no-store'],
            array_map('trim', explode(',', (string) $response->headers->get('Cache-Control'))),
        );
    }
}

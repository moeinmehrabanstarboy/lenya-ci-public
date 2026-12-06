<?php

namespace Tests\Feature\Financial;

use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinancialAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_owner_can_create_a_branch_financial_account(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('حساب آزمایشی');

        $account = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'صندوق اصلی',
                'type' => 'cash',
                'currency' => 'azn',
                'branch_id' => $branch->id,
                'institution_name' => null,
                'reference_hint' => '4821',
            ],
        );

        $this->assertInstanceOf(FinancialAccount::class, $account);
        $this->assertSame('AZN', $account->currency);
        $this->assertSame($tenant->id, $account->tenant_id);
        $this->assertSame($workspace->id, $account->workspace_id);
        $this->assertSame($branch->id, $account->branch_id);
        $this->assertArrayNotHasKey('balance', $account->getAttributes());

        $createdEvent = AuditEvent::query()
            ->where('event_key', 'financial.account.created')
            ->where('subject_id', $account->getKey())
            ->firstOrFail();
        $this->assertSame('financial_account', $createdEvent->subject_type);
        $this->assertSame(
            ['type' => 'cash', 'currency' => 'AZN', 'is_active' => true, 'branch_scoped' => true],
            $createdEvent->metadata,
        );
        $this->assertStringNotContainsString('صندوق اصلی', json_encode($createdEvent->metadata, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('4821', json_encode($createdEvent->metadata, JSON_THROW_ON_ERROR));

        $this->assertDatabaseHas('financial_accounts', [
            'id' => $account->id,
            'tenant_id' => $tenant->id,
            'workspace_id' => $workspace->id,
            'branch_id' => $branch->id,
            'name' => 'صندوق اصلی',
            'currency' => 'AZN',
        ]);
    }

    public function test_account_cannot_be_attached_to_a_branch_from_another_workspace(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('فضای اول');
        [, , , $otherBranch] = $this->createBusinessWorkspace('فضای دوم');

        app(CurrentTenant::class)->set($tenant);

        try {
            app(CreateFinancialAccount::class)->execute(
                $workspace,
                $owner,
                [
                    'name' => 'حساب نامعتبر',
                    'type' => 'bank',
                    'currency' => 'USD',
                    'branch_id' => $otherBranch->id,
                ],
            );

            $this->fail('A financial account must not reference another workspace branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch_id', $exception->errors());
        }

        $this->assertDatabaseCount('financial_accounts', 0);
    }

    public function test_financial_account_page_shows_balance_from_ledger_lines(): void
    {
        [$owner, , $workspace, $branch] = $this->createBusinessWorkspace('فضای مانده حساب');
        $account = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'صندوق',
                'type' => 'cash',
                'currency' => 'USD',
                'branch_id' => $branch->id,
            ],
        );
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                'type' => 'income',
                'amount' => '125.5000',
                'currency' => 'USD',
                'financial_account_id' => $account->id,
                'category_id' => $category->id,
                'branch_id' => $branch->id,
                'description' => 'واریز آزمایشی',
                'idempotency_key' => bin2hex(random_bytes(16)),
                'occurred_at' => now()->toDateTimeString(),
            ],
        );

        $this->actingAs($owner)
            ->get(route('workspaces.financial-accounts.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/financial-accounts/index')
                ->where('accounts.0.balance', fn ($value): bool => is_string($value) && Decimal::compare($value, '125.5000') === 0)
            );
    }

    public function test_deactivating_account_preserves_ledger_history_and_blocks_new_entries(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('حساب غیرفعال');
        $account = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'صندوق اصلی',
                'type' => 'cash',
                'currency' => 'USD',
                'branch_id' => $branch->id,
            ],
        );
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                'type' => 'income',
                'amount' => '25.00',
                'currency' => 'USD',
                'financial_account_id' => $account->id,
                'category_id' => $category->id,
                'branch_id' => $branch->id,
                'description' => 'ثبت پیش از غیرفعال‌سازی',
                'idempotency_key' => bin2hex(random_bytes(16)),
                'occurred_at' => now()->toDateTimeString(),
            ],
        );

        $this->actingAs($owner)
            ->patch(route('workspaces.financial-accounts.status', [$workspace, $account]), [
                'is_active' => false,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('financial_accounts', [
            'id' => $account->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseCount('ledger_entries', 1);
        $this->assertDatabaseCount('ledger_lines', 2);

        app(CurrentTenant::class)->set($tenant);

        $statusEvent = AuditEvent::query()
            ->where('event_key', 'financial.account.status_changed')
            ->where('subject_id', $account->getKey())
            ->firstOrFail();
        $this->assertTrue($statusEvent->metadata['before']);
        $this->assertFalse($statusEvent->metadata['after']);

        try {
            app(RecordFinancialTransaction::class)->execute(
                $workspace,
                $owner,
                [
                    'type' => 'income',
                    'amount' => '10.00',
                    'currency' => 'USD',
                    'financial_account_id' => $account->id,
                    'category_id' => $category->id,
                    'branch_id' => $branch->id,
                    'description' => 'تراکنش پس از غیرفعال‌سازی',
                    'idempotency_key' => bin2hex(random_bytes(16)),
                    'occurred_at' => now()->toDateTimeString(),
                ],
            );

            $this->fail('Inactive accounts must not accept new ledger entries.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('financial_account_id', $exception->errors());
        }

        $this->assertDatabaseCount('ledger_entries', 1);
    }

    public function test_account_metadata_can_change_after_posting_but_account_identity_fields_are_locked(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('حساب قابل ویرایش');
        $account = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'صندوق اولیه',
                'type' => 'cash',
                'currency' => 'USD',
                'branch_id' => $branch->id,
            ],
        );
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد',
        );

        app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $owner,
            [
                'type' => 'income',
                'amount' => '15.0000',
                'currency' => 'USD',
                'financial_account_id' => $account->id,
                'category_id' => $category->id,
                'branch_id' => $branch->id,
                'description' => 'اولین ثبت',
                'idempotency_key' => bin2hex(random_bytes(16)),
                'occurred_at' => now()->toDateTimeString(),
            ],
        );

        $otherBranch = app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'شعبه دوم',
                'code' => 'SECOND',
                'is_main' => false,
            ],
        );

        $this->actingAs($owner)
            ->patch(route('workspaces.financial-accounts.update', [$workspace, $account]), [
                'name' => 'صندوق اصلی اصلاح‌شده',
                'type' => 'cash',
                'currency' => 'USD',
                'branch_id' => $branch->id,
                'institution_name' => 'بانک آزمایشی',
                'reference_hint' => '7391',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('financial_accounts', [
            'id' => $account->id,
            'name' => 'صندوق اصلی اصلاح‌شده',
            'institution_name' => 'بانک آزمایشی',
            'reference_hint' => '7391',
            'currency' => 'USD',
            'branch_id' => $branch->id,
        ]);

        $this->patch(route('workspaces.financial-accounts.update', [$workspace, $account]), [
            'name' => 'تلاش برای تغییر ارز',
            'type' => 'cash',
            'currency' => 'EUR',
            'branch_id' => $branch->id,
        ])->assertRedirect()->assertSessionHasErrors('currency');

        $this->patch(route('workspaces.financial-accounts.update', [$workspace, $account]), [
            'name' => 'تلاش برای تغییر شعبه',
            'type' => 'cash',
            'currency' => 'USD',
            'branch_id' => $otherBranch->id,
        ])->assertRedirect()->assertSessionHasErrors('branch_id');

        $this->patch(route('workspaces.financial-accounts.update', [$workspace, $account]), [
            'name' => 'تلاش برای تغییر نوع',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->id,
        ])->assertRedirect()->assertSessionHasErrors('type');

        $this->assertDatabaseHas('financial_accounts', [
            'id' => $account->id,
            'name' => 'صندوق اصلی اصلاح‌شده',
            'type' => 'cash',
            'currency' => 'USD',
            'branch_id' => $branch->id,
        ]);

        app(CurrentTenant::class)->set($tenant);

        $updateEvent = AuditEvent::query()
            ->where('event_key', 'financial.account.updated')
            ->where('subject_id', $account->getKey())
            ->firstOrFail();
        $this->assertContains('name', $updateEvent->metadata['changed_fields']);
        $this->assertContains('institution_name', $updateEvent->metadata['changed_fields']);
        $this->assertContains('reference_hint', $updateEvent->metadata['changed_fields']);
        $encodedAudit = json_encode($updateEvent->metadata, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('صندوق اصلی اصلاح‌شده', $encodedAudit);
        $this->assertStringNotContainsString('بانک آزمایشی', $encodedAudit);
        $this->assertStringNotContainsString('7391', $encodedAudit);
    }

    public function test_regular_workspace_member_cannot_manage_financial_accounts(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace('فضای اعضا');
        $member = User::factory()->create();

        $tenant->users()->attach($member->id, ['role' => 'member']);
        $workspace->users()->attach($member->id, [
            'tenant_id' => $tenant->id,
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->expectException(AuthorizationException::class);

        app(CreateFinancialAccount::class)->execute(
            $workspace,
            $member,
            [
                'name' => 'حساب غیرمجاز',
                'type' => 'cash',
                'currency' => 'USD',
            ],
        );
    }

    public function test_advanced_foreign_currency_receipts_and_payments_use_bank_account_currency(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('گزارش مانده ارزی');

        app(CurrentTenant::class)->set($tenant);

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'EUR',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $cashAccount = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'صندوق دلاری',
                'type' => 'cash',
                'currency' => 'USD',
                'branch_id' => $branch->getKey(),
            ],
        );

        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'fx-bank-balance-product-0001',
            'sku' => 'FX-BALANCE-001',
            'name' => 'خدمت آزمایشی ارزی',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'FX-BALANCE-WH',
            'name' => 'انبار گزارش ارزی',
            'branch_id' => $branch->getKey(),
        ]);
        $saleOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => null,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'fx-bank-balance-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '10.0000',
            ]],
        ]);

        $operations->postSale($workspace->getKey(), $saleOrderId, $owner, [
            'payment_amount' => '10.0000',
            'financial_account_id' => $cashAccount->getKey(),
            'exchange_rate' => '0.9000',
        ]);

        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده گزارش ارزی',
            'type' => 'supplier',
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'fx-bank-balance-purchase-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $purchaseOrderItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'fx-bank-balance-receipt-0001',
            'items' => [[
                'order_item_id' => $purchaseOrderItemId,
                'quantity' => '1.0000',
            ]],
        ]);

        $documents = app(FinancialDocumentService::class);
        $payableId = (int) DB::table('financial_payables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        $this->assertGreaterThan(0, $payableId);

        $documents->postPayable($workspace->getKey(), $payableId, $owner, [
            'exchange_rate' => '0.9000',
        ]);
        $documents->payPayable($workspace->getKey(), $payableId, $owner, [
            'amount' => '4.0000',
            'financial_account_id' => $cashAccount->getKey(),
            'exchange_rate' => '0.9000',
            'idempotency_key' => 'fx-bank-balance-payment-0001',
        ]);

        $report = $documents->analytics(
            $workspace->getKey(),
            $owner,
        );
        $balance = collect($report['bankBalances'])->firstWhere('accountId', $cashAccount->getKey());

        $this->assertNotNull($balance);
        $this->assertSame('USD', $balance['currency']);
        $this->assertSame('6.0000', $balance['balance']);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch}
     */
    private function createBusinessWorkspace(string $name): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->id,
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            [
                'name' => $name.' سازمان',
                'business_type' => 'retail',
            ],
        );

        $branch = app(CreateBranch::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'شعبه مرکزی',
                'code' => 'MAIN',
                'is_main' => true,
            ],
        );

        return [$owner, $tenant, $workspace, $branch];
    }
}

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
use App\Services\Financial\UpdateFinancialAccount;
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

    public function test_business_financial_account_can_be_linked_to_the_owners_existing_personal_account(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('حساب مشترک شخصی و کسب‌وکار');
        app(CurrentTenant::class)->set($tenant);

        $personalWorkspace = $tenant->personalWorkspace()->firstOrFail();
        $personalAccount = app(CreateFinancialAccount::class)->execute(
            $personalWorkspace,
            $owner,
            [
                'name' => 'بانک ملی شخصی',
                'type' => 'bank',
                'currency' => 'IRR',
                'institution_name' => 'بانک ملی',
                'reference_hint' => '4821',
            ],
        );
        $businessAccount = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'بانک ملی کسب‌وکار',
                'type' => 'bank',
                'currency' => 'IRR',
                'institution_name' => 'بانک ملی',
                'reference_hint' => '4821',
                'branch_id' => $branch->getKey(),
            ],
        );

        $this->assertSame(
            (int) $personalAccount->getKey(),
            (int) $personalAccount->shared_account_id,
        );
        $this->assertSame(
            (int) $personalAccount->getKey(),
            (int) $businessAccount->shared_account_id,
            'An exact account match should be linked to the personal canonical account.',
        );

        $legacyAccount = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'حساب قدیمی بدون شناسه',
                'type' => 'bank',
                'currency' => 'IRR',
                'branch_id' => $branch->getKey(),
            ],
        );
        $updated = app(UpdateFinancialAccount::class)->execute(
            $workspace,
            $legacyAccount,
            $owner,
            [
                'name' => $legacyAccount->name,
                'type' => $legacyAccount->type,
                'currency' => $legacyAccount->currency,
                'institution_name' => null,
                'reference_hint' => null,
                'branch_id' => $branch->getKey(),
                'shared_account_id' => $personalAccount->getKey(),
            ],
        );

        $this->assertSame(
            (int) $personalAccount->getKey(),
            (int) $updated->shared_account_id,
            'An explicitly selected personal account should link a legacy business account.',
        );

        $this->actingAs($owner)
            ->get(route('workspaces.financial-accounts.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sharedAccounts.0.id', $personalAccount->getKey())
                ->where('accounts.0.sharedAccountId', $personalAccount->getKey())
            );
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

    public function test_financial_account_creation_returns_safely_to_a_hospitality_reservation_draft(): void
    {
        [$owner, , $workspace, $branch] = $this->createBusinessWorkspace('بازگشت به رزرو هتل');
        $draftKey = 'hotel-reservation-draft-0001';
        $returnTo = '/workspaces/'.$workspace->getKey().'/branches/'.$branch->getKey()
            .'/hospitality/reservations?resume_draft='.$draftKey;
        $query = '?return_to='.urlencode($returnTo);

        $this->actingAs($owner)
            ->get(route('workspaces.financial-accounts.index', $workspace).$query)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/financial-accounts/index')
                ->where('reservationReturnUrl', $returnTo)
                ->where('createdAccountId', null)
            );

        $response = $this->actingAs($owner)->post(
            route('workspaces.financial-accounts.store', $workspace).$query,
            [
                'name' => 'صندوق پیش‌پرداخت هتل',
                'type' => 'cash',
                'currency' => 'IRR',
                'branch_id' => $branch->getKey(),
            ],
        );
        $response
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $account = DB::table('financial_accounts')
            ->where('workspace_id', $workspace->getKey())
            ->where('name', 'صندوق پیش‌پرداخت هتل')
            ->first();
        $this->assertNotNull(
            $account,
            'The financial account store request must persist the new account.',
        );

        $expectedRedirect = route('workspaces.financial-accounts.index', [
            'workspace' => $workspace->getKey(),
            'return_to' => $returnTo,
            'created_account_id' => $account->id,
        ]);
        $response->assertRedirect($expectedRedirect);

        $this->actingAs($owner)->get($expectedRedirect)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('reservationReturnUrl', $returnTo)
                ->where('createdAccountId', (int) $account->id)
                ->where(
                    'accounts',
                    fn ($accounts): bool => collect($accounts)->contains(
                        fn ($candidate): bool => (int) data_get($candidate, 'id') === (int) $account->id,
                    ),
                )
            );

        $unsafe = 'https://example.invalid'.$returnTo;
        $this->actingAs($owner)
            ->get(route('workspaces.financial-accounts.index', $workspace).'?return_to='.urlencode($unsafe))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('reservationReturnUrl', null));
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

    public function test_branch_finance_member_only_sees_and_changes_assigned_branch_financial_data(): void
    {
        [$owner, $tenant, $workspace, $mainBranch] = $this->createBusinessWorkspace('جداسازی حساب‌های مالی');
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم مالی',
            'code' => 'FIN-SECOND',
            'is_main' => false,
        ]);

        app(CurrentTenant::class)->set($tenant);

        $mainAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب شعبه اول',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $mainBranch->getKey(),
        ]);
        $otherAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب شعبه دوم',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $otherBranch->getKey(),
        ]);
        $workspaceAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب مشترک سازمان',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => null,
        ]);

        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد شعب',
        );

        foreach ([[$mainAccount, $mainBranch, '125.0000', 'financial-branch-main-00001'],
            [$otherAccount, $otherBranch, '900.0000', 'financial-branch-other-00001']] as [$account, $branch, $amount, $key]) {
            app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
                'type' => 'income',
                'amount' => $amount,
                'currency' => 'USD',
                'financial_account_id' => $account->getKey(),
                'destination_account_id' => null,
                'category_id' => $category->getKey(),
                'cost_center_id' => null,
                'branch_id' => $branch->getKey(),
                'description' => 'واریز آزمایشی شعبه',
                'idempotency_key' => $key,
                'occurred_at' => now()->toDateTimeString(),
            ]);
        }

        $viewer = User::factory()->create();
        $tenant->users()->attach($viewer->getKey(), ['role' => 'member']);

        DB::table('workspace_roles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'role_key' => 'branch-finance-manager',
            'name' => 'Branch finance manager',
            'permissions' => json_encode(
                ['finance.view', 'finance.manage', 'reports.view'],
                JSON_THROW_ON_ERROR,
            ),
            'created_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $workspace->users()->attach($viewer->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'branch-finance-manager',
            'status' => 'active',
        ]);

        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $mainBranch->getKey(),
            'user_id' => $viewer->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.financial-accounts.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/financial-accounts/index')
                ->has('accounts', 1)
                ->where('accounts.0.id', (int) $mainAccount->getKey())
                ->where('accounts.0.balance', '125.0000')
                ->has('branches', 1)
                ->where('branches.0.id', (int) $mainBranch->getKey()));

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.ledger.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/ledger/index')
                ->has('accounts', 1)
                ->has('branches', 1)
                ->has('filterBranches', 1)
                ->has('filterAccounts', 1)
                ->has('entries.data', 1)
                ->where('entries.total', 1)
                ->where('canManageWorkspaceWide', false));

        $foreignEntryId = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('branch_id', $otherBranch->getKey())
            ->value('id');
        $this->assertNotNull($foreignEntryId);

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.ledger.reverse', [$workspace, $foreignEntryId]), [
                'reason' => 'برگشت غیرمجاز از شعبه دیگر',
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.financial-categories.store', $workspace), [
                'type' => 'expense',
                'name' => 'دسته غیرمجاز مشترک',
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.financial-categories.status', [$workspace, $category]), [
                'is_active' => false,
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.cost-centers.store', $workspace), [
                'code' => 'BRANCH-COST-0001',
                'name' => 'مرکز هزینه شعبه مجاز',
                'branch_id' => $mainBranch->getKey(),
            ])
            ->assertRedirect();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.cost-centers.store', $workspace), [
                'code' => 'SHARED-COST-0001',
                'name' => 'مرکز هزینه مشترک غیرمجاز',
                'branch_id' => null,
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.ledger.index', [
                $workspace,
                'branch_id' => $otherBranch->getKey(),
            ]))
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.ledger.index', [
                $workspace,
                'account_id' => $otherAccount->getKey(),
            ]))
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.ledger.store', $workspace), [
                'type' => 'income',
                'amount' => '15.0000',
                'currency' => 'USD',
                'financial_account_id' => $mainAccount->getKey(),
                'category_id' => $category->getKey(),
                'branch_id' => $mainBranch->getKey(),
                'description' => 'ثبت مجاز در شعبه خود',
                'occurred_at' => now()->toDateTimeString(),
                'idempotency_key' => 'ledger-branch-main-00001',
            ])
            ->assertRedirect();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.ledger.store', $workspace), [
                'type' => 'income',
                'amount' => '15.0000',
                'currency' => 'USD',
                'financial_account_id' => $otherAccount->getKey(),
                'category_id' => $category->getKey(),
                'branch_id' => $otherBranch->getKey(),
                'description' => 'ثبت غیرمجاز در شعبه دیگر',
                'occurred_at' => now()->toDateTimeString(),
                'idempotency_key' => 'ledger-branch-other-001',
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.ledger.store', $workspace), [
                'type' => 'income',
                'amount' => '15.0000',
                'currency' => 'USD',
                'financial_account_id' => $workspaceAccount->getKey(),
                'category_id' => $category->getKey(),
                'branch_id' => $mainBranch->getKey(),
                'description' => 'ثبت غیرمجاز در حساب مشترک',
                'occurred_at' => now()->toDateTimeString(),
                'idempotency_key' => 'ledger-shared-account-001',
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.financial-accounts.store', $workspace), [
                'name' => 'حساب مجاز شعبه اول',
                'type' => 'bank',
                'currency' => 'USD',
                'branch_id' => $mainBranch->getKey(),
            ])
            ->assertRedirect();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.financial-accounts.update', [$workspace, $mainAccount]), [
                'name' => 'حساب شعبه اول ویرایش‌شده',
                'type' => 'bank',
                'currency' => 'USD',
                'branch_id' => $mainBranch->getKey(),
            ])
            ->assertRedirect();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.financial-reports.index', $workspace))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/financial-reports/index')
                ->has('branches', 1)
                ->where('branches.0.id', (int) $mainBranch->getKey())
                ->where('summary.0.incomeTotal', '140.0000'));

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.financial-reports.index', [
                $workspace,
                'branch_id' => $otherBranch->getKey(),
            ]))
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.financial-accounts.store', $workspace), [
                'name' => 'حساب غیرمجاز شعبه دوم',
                'type' => 'bank',
                'currency' => 'USD',
                'branch_id' => $otherBranch->getKey(),
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.financial-accounts.store', $workspace), [
                'name' => 'حساب غیرمجاز مشترک',
                'type' => 'bank',
                'currency' => 'USD',
                'branch_id' => null,
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.financial-accounts.update', [$workspace, $otherAccount]), [
                'name' => 'دستکاری حساب شعبه دوم',
                'type' => 'bank',
                'currency' => 'USD',
                'branch_id' => $otherBranch->getKey(),
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.financial-accounts.status', [$workspace, $otherAccount]), [
                'is_active' => false,
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.financial-accounts.update', [$workspace, $workspaceAccount]), [
                'name' => 'دستکاری حساب مشترک',
                'type' => 'bank',
                'currency' => 'USD',
                'branch_id' => null,
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.financial-accounts.status', [$workspace, $workspaceAccount]), [
                'is_active' => false,
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('financial_accounts', [
            'id' => $workspaceAccount->getKey(),
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('financial_accounts', [
            'id' => $otherAccount->getKey(),
            'is_active' => true,
            'branch_id' => $otherBranch->getKey(),
        ]);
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

    public function test_ap_ar_payment_idempotency_includes_normalized_effective_timestamp(): void
    {
        [$owner, $tenant, $workspace, $branch] = $this->createBusinessWorkspace('تطبیق تاریخ پرداخت');

        app(CurrentTenant::class)->set($tenant);
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update([
                'currency' => 'USD',
                'timezone' => 'America/New_York',
                'currency_precision' => 2,
                'rounding_mode' => 'half_up',
            ]);

        $cashAccount = app(CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            [
                'name' => 'صندوق تاریخ پرداخت',
                'type' => 'cash',
                'currency' => 'USD',
                'branch_id' => $branch->getKey(),
            ],
        );

        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'payment-date-product-0001',
            'sku' => 'PAYMENT-DATE-001',
            'name' => 'خدمت آزمایشی تاریخ پرداخت',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'name' => 'انبار اسناد تاریخ پرداخت',
            'branch_id' => $branch->getKey(),
        ]);

        $supplierId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'تأمین‌کننده تاریخ پرداخت',
            'type' => 'supplier',
        ]);
        $purchaseOrderId = $operations->createPurchase($workspace->getKey(), $owner, [
            'party_id' => $supplierId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'payment-date-purchase-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '4.0000',
            ]],
        ]);
        $purchaseItemId = (int) DB::table('operations_purchase_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('purchase_order_id', $purchaseOrderId)
            ->value('id');

        $operations->receivePurchase($workspace->getKey(), $purchaseOrderId, $owner, [
            'idempotency_key' => 'payment-date-receipt-0001',
            'items' => [[
                'order_item_id' => $purchaseItemId,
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
        $documents->postPayable($workspace->getKey(), $payableId, $owner, []);

        $paidAt = '2026-04-04T10:00:00-04:00';
        $payablePayload = [
            'amount' => '2.0000',
            'financial_account_id' => $cashAccount->getKey(),
            'paid_at' => $paidAt,
            'idempotency_key' => 'payment-date-payable-0001',
        ];
        $payablePaymentId = $documents->payPayable(
            $workspace->getKey(),
            $payableId,
            $owner,
            $payablePayload,
        );

        $equivalentPayableReplay = $documents->payPayable(
            $workspace->getKey(),
            $payableId,
            $owner,
            [
                ...$payablePayload,
                'paid_at' => '2026-04-04T14:00:00Z',
            ],
        );
        $this->assertSame($payablePaymentId, $equivalentPayableReplay);

        $payableCountBeforeConflict = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payable_id', $payableId)
            ->count();
        $payableEntryCountBeforeConflict = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        try {
            $documents->payPayable(
                $workspace->getKey(),
                $payableId,
                $owner,
                [
                    ...$payablePayload,
                    'paid_at' => '2026-04-04T15:00:00Z',
                ],
            );
            $this->fail('A different effective payment timestamp must not replay under the same idempotency key.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertSame($payableCountBeforeConflict, DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payable_id', $payableId)
            ->count());
        $this->assertSame($payableEntryCountBeforeConflict, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        // Omitted timestamps use a server default but must still replay
        // exactly; the generated "now" must not enter the idempotency hash.
        $defaultPayablePayload = [
            'amount' => '2.0000',
            'financial_account_id' => $cashAccount->getKey(),
            'idempotency_key' => 'payment-date-payable-default-0001',
        ];
        $defaultPayablePaymentId = $documents->payPayable(
            $workspace->getKey(),
            $payableId,
            $owner,
            $defaultPayablePayload,
        );
        $legacyPayableHash = hash('sha256', json_encode([
            'payable_id' => $payableId,
            'amount' => '2.0000',
            'financial_account_id' => (int) $cashAccount->getKey(),
            'rate' => '1.0000',
            'note' => '',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        DB::table('financial_payable_payments')
            ->where('id', $defaultPayablePaymentId)
            ->update(['payload_hash' => $legacyPayableHash]);
        $this->assertSame(
            $defaultPayablePaymentId,
            $documents->payPayable($workspace->getKey(), $payableId, $owner, $defaultPayablePayload),
        );
        $this->assertSame(2, DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('payable_id', $payableId)
            ->count());

        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری تاریخ دریافت',
            'type' => 'customer',
        ]);
        $saleOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'payment-date-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '6.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleOrderId, $owner, []);

        $receivableId = (int) DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleOrderId)
            ->value('id');
        $this->assertGreaterThan(0, $receivableId);

        $receivedAt = '2026-04-05T10:00:00-04:00';
        $receivablePayload = [
            'amount' => '3.0000',
            'financial_account_id' => $cashAccount->getKey(),
            'received_at' => $receivedAt,
            'idempotency_key' => 'payment-date-receivable-0001',
        ];
        $receivablePaymentId = $documents->receiveReceivable(
            $workspace->getKey(),
            $receivableId,
            $owner,
            $receivablePayload,
        );

        $equivalentReceivableReplay = $documents->receiveReceivable(
            $workspace->getKey(),
            $receivableId,
            $owner,
            [
                ...$receivablePayload,
                'received_at' => '2026-04-05T14:00:00Z',
            ],
        );
        $this->assertSame($receivablePaymentId, $equivalentReceivableReplay);

        $receivableCountBeforeConflict = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receivable_id', $receivableId)
            ->count();
        $receivableEntryCountBeforeConflict = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        try {
            $documents->receiveReceivable(
                $workspace->getKey(),
                $receivableId,
                $owner,
                [
                    ...$receivablePayload,
                    'received_at' => '2026-04-05T15:00:00Z',
                ],
            );
            $this->fail('A different effective receipt timestamp must not replay under the same idempotency key.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $this->assertSame($receivableCountBeforeConflict, DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receivable_id', $receivableId)
            ->count());
        $this->assertSame($receivableEntryCountBeforeConflict, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $defaultReceivablePayload = [
            'amount' => '3.0000',
            'financial_account_id' => $cashAccount->getKey(),
            'idempotency_key' => 'payment-date-receivable-default-0001',
        ];
        $defaultReceivablePaymentId = $documents->receiveReceivable(
            $workspace->getKey(),
            $receivableId,
            $owner,
            $defaultReceivablePayload,
        );
        $legacyReceivableHash = hash('sha256', json_encode([
            'receivable_id' => $receivableId,
            'amount' => '3.0000',
            'financial_account_id' => (int) $cashAccount->getKey(),
            'rate' => '1.0000',
            'note' => '',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        DB::table('financial_receivable_payments')
            ->where('id', $defaultReceivablePaymentId)
            ->update(['payload_hash' => $legacyReceivableHash]);
        $this->assertSame(
            $defaultReceivablePaymentId,
            $documents->receiveReceivable($workspace->getKey(), $receivableId, $owner, $defaultReceivablePayload),
        );
        $this->assertSame(2, DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receivable_id', $receivableId)
            ->count());

        $this->assertDatabaseHas('financial_payable_payments', [
            'id' => $payablePaymentId,
            'paid_at' => '2026-04-04 14:00:00',
        ]);
        $this->assertDatabaseHas('financial_receivable_payments', [
            'id' => $receivablePaymentId,
            'received_at' => '2026-04-05 14:00:00',
        ]);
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

        app(\App\Services\Financial\ManageWorkspaceExchangeRates::class)->record($workspace, $owner, [
            'quote_currency' => 'USD',
            'rate' => '0.9000',
            'effective_on' => now((string) DB::table('organizations')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->value('timezone'))->toDateString(),
            'source' => 'manual',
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

        putenv('LENYA_FINANCIAL_ANALYTICS_TRACE=1');
        $report = $documents->analytics(
            $workspace->getKey(),
            $owner,
        );
        putenv('LENYA_FINANCIAL_ANALYTICS_TRACE');
        $balance = collect($report['bankBalances'])->firstWhere('accountId', $cashAccount->getKey());

        $this->assertNotNull($balance);
        $diagnosticLedgerLines = DB::table('ledger_lines as lines')
            ->join('ledger_entries as entries', function ($join): void {
                $join->on('entries.id', '=', 'lines.ledger_entry_id')
                    ->on('entries.tenant_id', '=', 'lines.tenant_id')
                    ->on('entries.workspace_id', '=', 'lines.workspace_id');
            })
            ->where('lines.tenant_id', $tenant->getKey())
            ->where('lines.workspace_id', $workspace->getKey())
            ->where('lines.financial_account_id', $cashAccount->getKey())
            ->orderBy('lines.id')
            ->get(['lines.id', 'lines.ledger_entry_id', 'lines.side', 'lines.amount', 'entries.type', 'entries.currency', 'entries.branch_id', 'entries.occurred_at']);
        $diagnosticReceipts = DB::table('financial_receivable_payments')
            ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $cashAccount->getKey())
            ->get(['id', 'journal_entry_id', 'amount', 'base_amount', 'currency', 'account_currency']);
        $diagnosticPayments = DB::table('financial_payable_payments')
            ->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())
            ->where('financial_account_id', $cashAccount->getKey())
            ->get(['id', 'journal_entry_id', 'amount', 'base_amount', 'currency', 'account_currency']);
        fwrite(STDERR, "\\nFX-BANK-DIAG ".json_encode([
            'currency' => $balance['currency'],
            'actual' => $balance['balance'],
            'account' => DB::table('financial_accounts')->where('id', $cashAccount->getKey())->first(['id', 'currency', 'branch_id']),
            'receipts' => $diagnosticReceipts,
            'payments' => $diagnosticPayments,
            'ledger_lines' => $diagnosticLedgerLines,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\\n");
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
                'currency' => 'USD',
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

<?php

namespace Tests\Feature\PersonalFinance;

use App\Models\FinancialAccount;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PersonalFinanceAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_manage_real_personal_financial_accounts(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        $this->actingAs($owner)
            ->get(route('personal-finance.accounts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/personal-finance/accounts/index')
                ->where('workspace.id', $workspace->getKey())
                ->has('accounts', 0));

        $this->post(route('personal-finance.accounts.store'), [
            'name' => 'حساب روزمره',
            'type' => 'bank',
            'currency' => 'EUR',
            'institution_name' => 'بانک آزمایشی',
            'reference_hint' => '1234',
        ])->assertRedirect();

        app(CurrentTenant::class)->set($tenant);

        $account = FinancialAccount::query()->where('workspace_id', $workspace->getKey())->firstOrFail();
        $this->assertSame('EUR', $account->currency);
        $this->assertSame('1234', $account->reference_hint);

        $this->patch(route('personal-finance.accounts.update', $account), [
            'name' => 'حساب پس‌انداز',
            'type' => 'bank',
            'currency' => 'EUR',
            'institution_name' => null,
            'reference_hint' => null,
        ])->assertRedirect();

        $this->assertDatabaseHas('financial_accounts', [
            'id' => $account->getKey(),
            'name' => 'حساب پس‌انداز',
        ]);

        $this->patch(route('personal-finance.accounts.status', $account), [
            'is_active' => false,
        ])->assertRedirect();

        $this->assertDatabaseHas('financial_accounts', [
            'id' => $account->getKey(),
            'is_active' => false,
        ]);
    }

    public function test_personal_account_routes_enforce_the_plan_feature_entitlement(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);

        $restrictedPlan = Plan::query()->create([
            'code' => 'test-personal-finance-disabled',
            'name' => 'پلن بدون امور مالی شخصی',
            'tagline' => 'Test-only restricted plan',
            'description' => null,
            'level' => 4,
            'is_active' => true,
            'sort_order' => 99,
        ]);
        $restrictedPlan->entitlements()->create([
            'feature_key' => 'personal_finance',
            'value' => ['enabled' => false],
        ]);
        $restrictedPlan->entitlements()->create([
            'feature_key' => 'business_workspaces',
            'value' => ['limit' => 0],
        ]);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $restrictedPlan->getKey(),
        ]);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.accounts.index'))
            ->assertForbidden();

        $this->post(route('personal-finance.accounts.store'), [
            'name' => 'حساب مسدود',
            'type' => 'bank',
            'currency' => 'EUR',
        ])->assertForbidden();

        $this->assertDatabaseCount('financial_accounts', 0);
    }

    public function test_personal_account_routes_do_not_allow_member_role_to_manage_accounts(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = $tenant->personalWorkspace()->firstOrFail();

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('personal-finance.accounts.index'))
            ->assertForbidden();
    }
}

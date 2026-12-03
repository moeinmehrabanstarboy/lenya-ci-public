<?php

namespace Tests\Feature\Workspaces;

use App\Models\AuditEvent;
use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\CreateFinancialCategory;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\UpdateOrganization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_owner_can_update_the_organization(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        $this->actingAs($owner)
            ->from(route('workspaces.organization.edit', $workspace))
            ->put(route('organizations.update', $workspace->organization), [
                'name' => 'سازمان به‌روزشده',
                'city' => 'Berlin',
                'tenant_id' => 99999,
                'workspace_id' => 99999,
            ])
            ->assertRedirect(route('workspaces.organization.edit', $workspace))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('organizations', [
            'id' => $workspace->organization->getKey(),
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'name' => 'سازمان به‌روزشده',
            'city' => 'Berlin',
        ]);

        // The request middleware clears tenant context after the response. Restore
        // the fixture tenant before querying a tenant-scoped audit model.
        app(CurrentTenant::class)->set($workspace->tenant);

        $auditEvent = AuditEvent::query()
            ->where('tenant_id', $workspace->tenant_id)
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'workspace.organization.updated')
            ->where('subject_id', $workspace->organization->getKey())
            ->firstOrFail();

        $this->assertSame(
            ['changed_fields' => ['name', 'city']],
            $auditEvent->metadata,
        );

        $metadata = json_encode($auditEvent->metadata, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('سازمان به‌روزشده', $metadata);
        $this->assertStringNotContainsString('Berlin', $metadata);
    }

    public function test_existing_unknown_business_type_does_not_block_other_organization_edits(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        DB::table('organizations')
            ->where('id', $workspace->organization->getKey())
            ->update(['business_type' => 'legacy_custom_vertical']);

        $this->actingAs($owner)
            ->from(route('workspaces.organization.edit', $workspace))
            ->put(route('organizations.update', $workspace->organization), [
                'name' => 'سازمان با نوع قدیمی',
                'business_type' => 'legacy_custom_vertical',
            ])
            ->assertRedirect(route('workspaces.organization.edit', $workspace))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('organizations', [
            'id' => $workspace->organization->getKey(),
            'name' => 'سازمان با نوع قدیمی',
            'business_type' => 'legacy_custom_vertical',
        ]);
    }

    public function test_organization_business_type_updates_are_normalized_to_canonical_values(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        $this->actingAs($owner)
            ->from(route('workspaces.organization.edit', $workspace))
            ->put(route('organizations.update', $workspace->organization), [
                'business_type' => 'game_net',
            ])
            ->assertRedirect(route('workspaces.organization.edit', $workspace))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('organizations', [
            'id' => $workspace->organization->getKey(),
            'business_type' => 'gaming_center',
        ]);
    }

    public function test_organization_business_type_update_rejects_unknown_values(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        $this->actingAs($owner)
            ->from(route('workspaces.organization.edit', $workspace))
            ->put(route('organizations.update', $workspace->organization), [
                'business_type' => 'unregistered_vertical',
            ])
            ->assertRedirect(route('workspaces.organization.edit', $workspace))
            ->assertSessionHasErrors('business_type');

        $this->assertDatabaseHas('organizations', [
            'id' => $workspace->organization->getKey(),
            'business_type' => 'retail',
        ]);
    }

    public function test_null_organization_locale_fields_use_database_defaults_when_creating_workspace(): void
    {
        [$owner] = $this->createBusinessWorkspaceWithTenant();

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای تنظیمات محلی پیش‌فرض'],
            [
                'name' => 'سازمان تنظیمات محلی پیش‌فرض',
                'business_type' => 'retail',
                'timezone' => null,
                'currency' => null,
            ],
        );

        $this->assertDatabaseHas('organizations', [
            'workspace_id' => $workspace->getKey(),
            'timezone' => 'Asia/Tehran',
            'currency' => 'IRR',
        ]);
    }

    public function test_null_locale_values_during_update_preserve_existing_database_values(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        $this->from(route('workspaces.organization.edit', $workspace))
            ->actingAs($owner)
            ->put(route('organizations.update', $workspace->organization), [
                'name' => 'سازمان با اطلاعات محلی حفظ‌شده',
                'timezone' => null,
                'currency' => null,
            ])
            ->assertRedirect(route('workspaces.organization.edit', $workspace))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('organizations', [
            'id' => $workspace->organization->getKey(),
            'name' => 'سازمان با اطلاعات محلی حفظ‌شده',
            'timezone' => 'Asia/Tehran',
            'currency' => 'IRR',
        ]);
    }

    public function test_restaurant_currency_cannot_change_after_menu_items_have_been_created(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace(
            'فضای رستوران',
            'restaurant',
        );
        $organization = $workspace->organization;

        $categoryId = DB::table('restaurant_menu_categories')->insertGetId([
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'name' => 'غذاهای اصلی',
            'sort_order' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('restaurant_menu_items')->insert([
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'category_id' => $categoryId,
            'name' => 'غذای نمونه',
            'description' => null,
            'price' => '125.0000',
            'currency' => 'IRR',
            'is_available' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            app(UpdateOrganization::class)->execute(
                $organization,
                $owner,
                ['currency' => 'USD'],
            );

            $this->fail('Changing restaurant currency must not invalidate existing menu prices.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('currency', $exception->errors());
        }

        $this->assertDatabaseHas('organizations', [
            'id' => $organization->getKey(),
            'currency' => 'IRR',
        ]);
        $this->assertDatabaseHas('restaurant_menu_items', [
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'category_id' => $categoryId,
            'currency' => 'IRR',
            'price' => '125.0000',
        ]);
    }

    public function test_organization_currency_rejects_malformed_three_character_values(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        try {
            app(UpdateOrganization::class)->execute(
                $workspace->organization,
                $owner,
                ['currency' => '   '],
            );

            $this->fail('A whitespace-only currency code must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('currency', $exception->errors());
        }

        $this->assertDatabaseHas('organizations', [
            'id' => $workspace->organization->getKey(),
            'currency' => 'IRR',
        ]);
    }

    public function test_organization_currency_is_normalized_to_uppercase(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        app(UpdateOrganization::class)->execute(
            $workspace->organization,
            $owner,
            ['currency' => 'eur'],
        );

        $this->assertDatabaseHas('organizations', [
            'id' => $workspace->organization->getKey(),
            'currency' => 'EUR',
        ]);
    }

    public function test_non_owner_workspace_member_cannot_update_the_organization(): void
    {
        [$owner, $workspace, $tenant] = $this->createBusinessWorkspaceWithTenant();
        $member = User::factory()->create();

        $tenant->users()->attach($member->getKey(), [
            'role' => 'member',
        ]);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $this->actingAs($member)
            ->put(route('organizations.update', $workspace->organization), [
                'name' => 'تغییر غیرمجاز',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('organizations', [
            'id' => $workspace->organization->getKey(),
            'name' => 'سازمان آزمایشی',
        ]);
    }

    public function test_user_cannot_update_an_organization_from_another_tenant(): void
    {
        [, $workspaceA] = $this->createBusinessWorkspace('فضای tenant اول');
        $organizationA = $workspaceA->organization;

        $ownerB = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($ownerB);

        $this->actingAs($ownerB)
            ->put(route('organizations.update', $organizationA), [
                'name' => 'تغییر بین مستاجری',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('organizations', [
            'id' => $organizationA->getKey(),
            'name' => 'سازمان آزمایشی',
        ]);
    }

    /**
     * @return array{0: User, 1: \App\Models\Workspace}
     */
    private function createBusinessWorkspace(string $name = 'فضای آزمایشی', string $businessType = 'retail'): array
    {
        [$owner, $workspace] = $this->createBusinessWorkspaceWithTenant($name, $businessType);

        return [$owner, $workspace];
    }

    /**
     * @return array{0: User, 1: \App\Models\Workspace, 2: \App\Models\Tenant}
     */
    private function createBusinessWorkspaceWithTenant(string $name = 'فضای آزمایشی', string $businessType = 'retail'): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            [
                'name' => 'سازمان آزمایشی',
                'business_type' => $businessType,
            ],
        );

        return [$owner, $workspace, $tenant];
    }

    public function test_base_currency_cannot_change_after_financial_ledger_entries_exist(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق مبنا',
            'type' => 'cash',
            'currency' => 'IRR',
        ]);
        $category = app(CreateFinancialCategory::class)->execute(
            $workspace,
            $owner,
            'income',
            'درآمد مبنا',
        );

        app(RecordFinancialTransaction::class)->execute($workspace, $owner, [
            'type' => 'income',
            'amount' => '1000',
            'currency' => 'IRR',
            'financial_account_id' => $account->getKey(),
            'category_id' => $category->getKey(),
            'description' => 'ثبت اولیه برای قفل ارز مبنا',
            'idempotency_key' => 'base-currency-lock-test',
            'occurred_at' => now(),
        ]);

        try {
            app(UpdateOrganization::class)->execute(
                $workspace->organization,
                $owner,
                ['currency' => 'USD'],
            );

            $this->fail('The organization base currency must remain stable after ledger posting.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('currency', $exception->errors());
        }

        $this->assertDatabaseHas('organizations', [
            'id' => $workspace->organization->getKey(),
            'currency' => 'IRR',
        ]);
    }
}

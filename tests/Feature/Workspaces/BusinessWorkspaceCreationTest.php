<?php

namespace Tests\Feature\Workspaces;

use App\Models\IndustryPackInstallation;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceProfileCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BusinessWorkspaceCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_creation_screen_exposes_versioned_industry_pack_previews(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.business.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('workspaces/create')
                ->has('workspaceProfiles', count(WorkspaceProfileCatalog::selectableProfiles()))
                ->has('industryPacks', count(WorkspaceProfileCatalog::selectableIds()))
                ->where('industryPacks.0.profile_id', 'commercial.retail')
                ->where('industryPacks.0.version', config('industry-packs.pack_version'))
                ->where('industryPacks.0.platform_compatible', true)
                ->where(
                    'industryPacks.0.required_modules',
                    array_values(array_diff(
                        WorkspaceProfileCatalog::find('commercial.retail')['modules'],
                        ['branches'],
                    )),
                )
                ->where('industryPacks.0.optional_modules', ['branches'])
                ->where('moduleOptions.0.key', 'operations')
                ->where('moduleOptions.0.label', 'عملیات مشترک')
            );
    }

    public function test_legacy_compatibility_profile_cannot_be_used_to_create_a_new_workspace(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.business.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('workspaceProfiles', count(WorkspaceProfileCatalog::selectableProfiles()))
                ->has('industryPacks', count(WorkspaceProfileCatalog::selectableIds()))
                ->where(
                    'workspaceProfiles',
                    fn ($profiles): bool => ! collect($profiles)->contains('id', 'commercial.legacy'),
                )
                ->where(
                    'industryPacks',
                    fn ($packs): bool => ! collect($packs)->contains('profile_id', 'commercial.legacy'),
                )
            );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.business.create'))
            ->post(route('workspaces.business.store'), [
                'name' => 'پروفایل سازگاری قدیمی',
                'workspace_profile' => 'commercial.legacy',
                'organization' => [
                    'name' => 'سازمان پروفایل قدیمی',
                ],
            ])
            ->assertRedirect(route('workspaces.business.create'))
            ->assertSessionHasErrors('workspace_profile');

        app(CurrentTenant::class)->set($tenant);
        try {
            app(CreateBusinessWorkspace::class)->execute(
                $owner,
                [
                    'name' => 'پروفایل قدیمی در سرویس',
                    'workspace_profile' => 'commercial.legacy',
                ],
                ['name' => 'سازمان پروفایل قدیمی در سرویس'],
            );
            $this->fail('The domain service must reject compatibility-only profiles for new Workspaces.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workspace_profile', $exception->errors());
        }

        $this->assertDatabaseMissing('workspaces', [
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'name' => 'پروفایل سازگاری قدیمی',
        ]);
        $this->assertDatabaseMissing('workspaces', [
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'name' => 'پروفایل قدیمی در سرویس',
        ]);
    }

    public function test_tenant_owner_can_create_a_business_workspace_through_the_http_flow(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $response = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.business.store'), [
                'name' => 'فروشگاه مرکزی',
                'organization' => [
                    'name' => 'سازمان فروشگاه مرکزی',
                    'business_type' => 'retail',
                ],
            ]);

        $response->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'workspace-created')
            ->assertSessionHas('created_workspace_id');

        $workspaceId = session('created_workspace_id');

        $this->assertNotNull($workspaceId);
        $this->assertDatabaseHas('workspaces', [
            'id' => $workspaceId,
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'name' => 'فروشگاه مرکزی',
        ]);
        $this->assertDatabaseHas('organizations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'name' => 'سازمان فروشگاه مرکزی',
            'business_type' => 'retail',
        ]);
        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'user_id' => $owner->getKey(),
            'role' => 'owner',
            'status' => 'active',
        ]);
    }

    public function test_workspace_creation_persists_the_owner_selected_optional_modules(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.business.store'), [
                'name' => 'فروشگاه بدون ماژول شعب',
                'workspace_profile' => 'commercial.retail',
                'optional_modules' => [],
                'organization' => [
                    'name' => 'سازمان فروشگاه بدون شعب',
                    'business_type' => 'retail',
                ],
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'workspace-created')
            ->assertSessionHasNoErrors();

        app(CurrentTenant::class)->set($tenant);

        $workspaceId = session('created_workspace_id');
        $installation = IndustryPackInstallation::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->firstOrFail();

        $this->assertNotContains('branches', $installation->enabled_modules);
        $this->assertContains('store', $installation->enabled_modules);
        $this->assertSame(1, (int) $installation->revision);
    }

    public function test_workspace_creation_rejects_optional_modules_outside_the_selected_manifest(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.business.create'))
            ->post(route('workspaces.business.store'), [
                'name' => 'فروشگاه با انتخاب نامعتبر',
                'workspace_profile' => 'commercial.retail',
                'optional_modules' => ['manufacturing'],
                'organization' => [
                    'name' => 'سازمان انتخاب نامعتبر',
                    'business_type' => 'retail',
                ],
            ])
            ->assertRedirect(route('workspaces.business.create'))
            ->assertSessionHasErrors('optional_modules.0');

        $this->assertDatabaseMissing('workspaces', [
            'tenant_id' => $tenant->getKey(),
            'name' => 'فروشگاه با انتخاب نامعتبر',
        ]);
    }

    public function test_legacy_workspace_creation_without_an_optional_selection_keeps_default_modules_enabled(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.business.store'), [
                'name' => 'فروشگاه سازگار با فرم قدیمی',
                'workspace_profile' => 'commercial.retail',
                'organization' => [
                    'name' => 'سازمان فرم قدیمی',
                    'business_type' => 'retail',
                ],
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        app(CurrentTenant::class)->set($tenant);

        $workspaceId = session('created_workspace_id');
        $installation = IndustryPackInstallation::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->firstOrFail();

        $this->assertContains('branches', $installation->enabled_modules);
    }

    public function test_workspace_creation_normalizes_legacy_gaming_type_aliases(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.business.store'), [
                'name' => 'مرکز بازی مرکزی',
                'organization' => [
                    'name' => 'سازمان مرکز بازی مرکزی',
                    'business_type' => 'game-net',
                ],
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'workspace-created')
            ->assertSessionHasNoErrors();

        $workspaceId = session('created_workspace_id');

        $this->assertDatabaseHas('organizations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'business_type' => 'gaming_center',
        ]);
    }

    public function test_workspace_creation_persists_rental_goods_profile_and_installation(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $response = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.business.store'), [
                'name' => 'مرکز اجاره کالا',
                'workspace_profile' => 'commercial.rental_goods',
                'organization' => [
                    'name' => 'سازمان اجاره کالا',
                    'business_type' => 'rental_goods',
                ],
            ]);

        $response->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'workspace-created')
            ->assertSessionHasNoErrors();

        app(CurrentTenant::class)->set($tenant);
        $workspaceId = session('created_workspace_id');

        $this->assertDatabaseHas('workspaces', [
            'id' => $workspaceId,
            'tenant_id' => $tenant->getKey(),
            'workspace_profile' => 'commercial.rental_goods',
            'type' => 'business',
        ]);
        $this->assertDatabaseHas('organizations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'business_type' => 'rental_goods',
        ]);

        $installation = IndustryPackInstallation::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->firstOrFail();

        $this->assertSame('active', $installation->status);
        $this->assertContains('rental', $installation->enabled_modules);
        $this->assertContains('finance', $installation->enabled_modules);
    }

    public function test_workspace_creation_rejects_unregistered_business_types(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.business.create'))
            ->post(route('workspaces.business.store'), [
                'name' => 'فضای فعالیت ناشناخته',
                'organization' => [
                    'name' => 'سازمان فعالیت ناشناخته',
                    'business_type' => 'unregistered_vertical',
                ],
            ])
            ->assertRedirect(route('workspaces.business.create'))
            ->assertSessionHasErrors('organization.business_type');

        $this->assertDatabaseMissing('workspaces', [
            'tenant_id' => $tenant->getKey(),
            'name' => 'فضای فعالیت ناشناخته',
        ]);
        $this->assertDatabaseMissing('organizations', [
            'tenant_id' => $tenant->getKey(),
            'name' => 'سازمان فعالیت ناشناخته',
        ]);
    }

    public function test_non_owner_tenant_member_cannot_open_or_create_a_business_workspace(): void
    {
        [, $tenant] = $this->createOwnerTenant();
        $member = User::factory()->create();

        $tenant->users()->attach($member->getKey(), ['role' => 'member']);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.business.create'))
            ->assertForbidden();

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.business.store'), [
                'name' => 'فضای غیرمجاز',
                'organization' => [
                    'name' => 'سازمان غیرمجاز',
                    'business_type' => 'retail',
                ],
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('workspaces', [
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'name' => 'فضای غیرمجاز',
        ]);
        $this->assertDatabaseMissing('organizations', [
            'tenant_id' => $tenant->getKey(),
            'name' => 'سازمان غیرمجاز',
        ]);
    }

    public function test_business_workspace_creation_respects_the_active_plan_quota(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $restrictedPlan = Plan::query()->create([
            'code' => 'test-no-business',
            'name' => 'پلن بدون فضای کسب‌وکار',
            'tagline' => 'Test-only restricted plan',
            'description' => null,
            'level' => ((int) Plan::query()->max('level')) + 1,
            'is_active' => true,
            'sort_order' => 99,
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
            ->from(route('workspaces.business.create'))
            ->post(route('workspaces.business.store'), [
                'name' => 'فضای خارج از سهمیه',
                'organization' => [
                    'name' => 'سازمان خارج از سهمیه',
                    'business_type' => 'retail',
                ],
            ])
            ->assertRedirect(route('workspaces.business.create'))
            ->assertSessionHasErrors('plan');

        $this->assertDatabaseMissing('workspaces', [
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'name' => 'فضای خارج از سهمیه',
        ]);
        $this->assertDatabaseMissing('organizations', [
            'tenant_id' => $tenant->getKey(),
            'name' => 'سازمان خارج از سهمیه',
        ]);
    }

    public function test_industrial_profile_is_persisted_without_a_commercial_business_type(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.business.store'), [
                'name' => 'کارخانه مرکزی',
                'workspace_profile' => 'industrial.factory',
                'organization' => [
                    'name' => 'سازمان کارخانه مرکزی',
                    'industry_type' => 'factory',
                ],
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'workspace-created')
            ->assertSessionHasNoErrors();

        $workspaceId = session('created_workspace_id');

        $this->assertDatabaseHas('workspaces', [
            'id' => $workspaceId,
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'workspace_profile' => 'industrial.factory',
        ]);
        $this->assertDatabaseHas('organizations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'business_type' => null,
            'industry_type' => 'factory',
            'contracting_type' => null,
        ]);
    }

    public function test_contracting_profile_is_persisted_separately_from_commercial_types(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.business.store'), [
                'name' => 'شرکت پیمانکاری نمونه',
                'workspace_profile' => 'contracting.company',
                'organization' => [
                    'name' => 'شرکت پیمانکاری نمونه',
                    'contracting_type' => 'company',
                ],
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status', 'workspace-created')
            ->assertSessionHasNoErrors();

        $workspaceId = session('created_workspace_id');

        $this->assertDatabaseHas('workspaces', [
            'id' => $workspaceId,
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'workspace_profile' => 'contracting.company',
        ]);
        $this->assertDatabaseHas('organizations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspaceId,
            'business_type' => null,
            'industry_type' => null,
            'contracting_type' => 'company',
        ]);
    }

    public function test_profile_family_mismatch_is_rejected_before_workspace_creation(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.business.create'))
            ->post(route('workspaces.business.store'), [
                'name' => 'پروفایل ناسازگار',
                'workspace_profile' => 'industrial.factory',
                'organization' => [
                    'name' => 'پروفایل ناسازگار',
                    'business_type' => 'retail',
                    'industry_type' => 'factory',
                ],
            ])
            ->assertRedirect(route('workspaces.business.create'))
            ->assertSessionHasErrors('organization.business_type');

        $this->assertDatabaseMissing('workspaces', [
            'tenant_id' => $tenant->getKey(),
            'name' => 'پروفایل ناسازگار',
        ]);
    }

    /**
     * @return array{0: User, 1: Tenant}
     */
    public function test_direct_workspace_creation_rejects_disabled_owner_and_inactive_tenant_membership(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();
        $service = app(CreateBusinessWorkspace::class);

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        try {
            $service->execute(
                $owner,
                ['name' => 'حساب غیرفعال'],
                ['name' => 'حساب غیرفعال', 'business_type' => 'retail'],
            );
            $this->fail('A disabled owner must not create a Workspace through direct service invocation.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspaces', [
                'tenant_id' => $tenant->getKey(),
                'name' => 'حساب غیرفعال',
            ]);
        }

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => null]);
        DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $owner->getKey())
            ->update(['status' => 'inactive']);

        try {
            $service->execute(
                $owner,
                ['name' => 'عضویت غیرفعال'],
                ['name' => 'عضویت غیرفعال', 'business_type' => 'retail'],
            );
            $this->fail('An inactive Tenant owner membership must not create a Workspace.');
        } catch (AuthorizationException) {
            $this->assertDatabaseMissing('workspaces', [
                'tenant_id' => $tenant->getKey(),
                'name' => 'عضویت غیرفعال',
            ]);
        }
    }

    private function createOwnerTenant(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        return [$owner, $tenant];
    }
}

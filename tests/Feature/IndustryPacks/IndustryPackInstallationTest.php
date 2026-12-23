<?php

namespace Tests\Feature\IndustryPacks;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\IndustryPacks\InstallWorkspaceIndustryPack;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\IndustryPacks\IndustryPackRegistry;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

final class IndustryPackInstallationTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_workspace_creation_installs_its_registered_pack_and_audit_event(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            [
                'name' => 'فروشگاه آزمایشی',
                'workspace_profile' => 'commercial.retail',
            ],
            [
                'name' => 'سازمان فروشگاه آزمایشی',
                'business_type' => 'retail',
            ],
        );

        $this->assertDatabaseHas('industry_pack_installations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'pack_id' => 'commercial.retail',
            'pack_version' => config('industry-packs.pack_version'),
            'platform_version' => '1.0.0',
            'profile_id' => 'commercial.retail',
            'status' => 'active',
            'revision' => 1,
            'installed_by' => $owner->getKey(),
        ]);

        $this->assertDatabaseHas('industry_pack_installation_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_type' => 'installed',
            'to_version' => config('industry-packs.pack_version'),
            'actor_id' => $owner->getKey(),
        ]);
    }

    public function test_dashboard_hides_disabled_pack_modules_but_keeps_workspace_management_available(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            [
                'name' => 'فروشگاه در حالت نگه‌داری',
                'workspace_profile' => 'commercial.retail',
            ],
            [
                'name' => 'سازمان فروشگاه در حالت نگه‌داری',
                'business_type' => 'retail',
            ],
        );

        app(InstallWorkspaceIndustryPack::class)->disable($workspace, $owner);

        $this->actingAs($owner)
            ->withSession([
                'current_tenant_id' => $tenant->getKey(),
                'current_workspace_id' => $workspace->getKey(),
            ])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.workspaces', function ($workspaces) use ($workspace): bool {
                    $summary = collect($workspaces)->firstWhere('id', $workspace->getKey());

                    return is_array($summary)
                        && $summary['canReadOperations'] === false
                        && $summary['canAccessStore'] === false
                        && $summary['canViewFinancialAccounts'] === false
                        && $summary['canManageWorkspaceSettings'] === true;
                })
            );
    }

    public function test_dashboard_hides_modules_when_installed_pack_requires_a_newer_platform(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            [
                'name' => 'فضای نیازمند ارتقای پلتفرم',
                'workspace_profile' => 'commercial.retail',
            ],
            [
                'name' => 'سازمان نیازمند ارتقای پلتفرم',
                'business_type' => 'retail',
            ],
        );

        config(['industry-packs.platform_version' => '0.9.0']);

        $this->actingAs($owner)
            ->withSession([
                'current_tenant_id' => $tenant->getKey(),
                'current_workspace_id' => $workspace->getKey(),
            ])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.workspaces', function ($workspaces) use ($workspace): bool {
                    $summary = collect($workspaces)->firstWhere('id', $workspace->getKey());

                    return is_array($summary)
                        && $summary['canReadOperations'] === false
                        && $summary['canAccessStore'] === false
                        && $summary['canViewFinancialAccounts'] === false
                        && $summary['canManageWorkspaceSettings'] === true;
                })
            );
    }

    public function test_incompatible_pack_is_visible_but_cannot_be_used_or_reactivated(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            [
                'name' => 'فضای سازگار با نسخه فعلی',
                'workspace_profile' => 'commercial.retail',
            ],
            [
                'name' => 'سازمان سازگار با نسخه فعلی',
                'business_type' => 'retail',
            ],
        );

        config(['industry-packs.platform_version' => '0.9.0']);

        try {
            app(WorkspaceProfileAccess::class)->assertSupportsModule($workspace, 'store');
            $this->fail('An incompatible manifest must not expose its modules.');
        } catch (AuthorizationException) {
            $this->assertSame('0.9.0', config('industry-packs.platform_version'));
        }

        try {
            app(InstallWorkspaceIndustryPack::class)->execute($workspace, $owner);
            $this->fail('An incompatible manifest must not be installed or reactivated.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('industry_pack_installations', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'pack_id' => 'commercial.retail',
                'status' => 'active',
                'platform_version' => '1.0.0',
            ]);
        }
    }

    public function test_owner_can_disable_optional_branches_without_disabling_required_store_access(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            [
                'name' => 'فروشگاه تک‌شعبه',
                'workspace_profile' => 'commercial.retail',
            ],
            [
                'name' => 'سازمان فروشگاه تک‌شعبه',
                'business_type' => 'retail',
            ],
        );

        $installer = app(InstallWorkspaceIndustryPack::class);
        $installation = $workspace->industryPackInstallations()->firstOrFail();

        $this->assertContains('branches', $installation->enabled_modules);

        $updated = $installer->configure($workspace, $owner, []);

        $this->assertNotContains('branches', $updated->enabled_modules);
        $this->assertContains('store', $updated->enabled_modules);
        $this->assertSame(2, (int) $updated->revision);
        $this->assertDatabaseHas('industry_pack_installation_events', [
            'installation_id' => $updated->getKey(),
            'event_type' => 'configured',
            'revision' => 2,
        ]);

        app(WorkspaceProfileAccess::class)->assertSupportsModule($workspace, 'store');

        try {
            app(WorkspaceProfileAccess::class)->assertSupportsModule($workspace, 'branches');
            $this->fail('A disabled optional module must not remain accessible.');
        } catch (AuthorizationException) {
            $this->assertNotContains('branches', $updated->enabled_modules);
        }

        $this->actingAs($owner)
            ->withSession([
                'current_tenant_id' => $tenant->getKey(),
                'current_workspace_id' => $workspace->getKey(),
            ])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenancy.workspaces', function ($workspaces) use ($workspace): bool {
                    $summary = collect($workspaces)->firstWhere('id', $workspace->getKey());

                    return is_array($summary)
                        && $summary['canViewBranches'] === false
                        && $summary['canAccessStore'] === true;
                })
            );
    }

    public function test_workspace_pack_configuration_rejects_modules_outside_the_manifest(): void
    {
        [$owner] = $this->createOwnerTenant();

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            [
                'name' => 'فروشگاه معتبر',
                'workspace_profile' => 'commercial.retail',
            ],
            [
                'name' => 'سازمان فروشگاه معتبر',
                'business_type' => 'retail',
            ],
        );

        $this->expectException(ValidationException::class);

        app(InstallWorkspaceIndustryPack::class)->configure(
            $workspace,
            $owner,
            ['manufacturing'],
        );
    }

    public function test_owner_can_update_pack_settings_through_the_server_owned_schema(): void
    {
        [$owner] = $this->createOwnerTenant();

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            [
                'name' => 'فروشگاه با تنظیمات گزارش',
                'workspace_profile' => 'commercial.retail',
            ],
            [
                'name' => 'سازمان فروشگاه با تنظیمات گزارش',
                'business_type' => 'retail',
            ],
        );

        $installer = app(InstallWorkspaceIndustryPack::class);
        $installation = $workspace->industryPackInstallations()->firstOrFail();

        $this->assertSame('month', $installation->settings['default_period']);
        $this->assertFalse($installation->settings['compare_previous_period']);

        $updated = $installer->configureSettings($workspace, $owner, [
            'default_period' => 'quarter',
            'compare_previous_period' => true,
        ]);

        $this->assertSame('quarter', $updated->settings['default_period']);
        $this->assertTrue($updated->settings['compare_previous_period']);
        $this->assertSame(2, (int) $updated->revision);
        $this->assertDatabaseHas('industry_pack_installation_events', [
            'installation_id' => $updated->getKey(),
            'event_type' => 'settings_updated',
            'revision' => 2,
        ]);
    }

    public function test_pack_settings_reject_unregistered_values_and_unknown_keys(): void
    {
        [$owner] = $this->createOwnerTenant();

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            [
                'name' => 'فروشگاه با تنظیمات محدود',
                'workspace_profile' => 'commercial.retail',
            ],
            [
                'name' => 'سازمان فروشگاه با تنظیمات محدود',
                'business_type' => 'retail',
            ],
        );

        $this->expectException(ValidationException::class);

        app(InstallWorkspaceIndustryPack::class)->configureSettings(
            $workspace,
            $owner,
            ['default_period' => 'year', 'admin_override' => true],
        );
    }

    public function test_install_rejects_pack_downgrade_without_changing_installation_or_history(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            [
                'name' => 'فضای کاری جلوگیری از تنزل نسخه',
                'workspace_profile' => 'industrial.workshop',
            ],
            [
                'name' => 'سازمان جلوگیری از تنزل نسخه',
                'industry_type' => 'workshop',
            ],
        );

        $installation = $workspace->industryPackInstallations()->firstOrFail();
        $this->assertSame(config('industry-packs.pack_version'), $installation->pack_version);
        $this->assertSame(1, (int) $installation->revision);
        $this->assertSame(1, $installation->events()->count());

        DB::table('industry_pack_installations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('pack_id', 'industrial.workshop')
            ->update(['pack_version' => '2.0.0']);

        config()->set('industry-packs.pack_version', '1.5.0');
        app()->forgetInstance(IndustryPackRegistry::class);
        app()->forgetInstance(InstallWorkspaceIndustryPack::class);

        try {
            app(InstallWorkspaceIndustryPack::class)->execute($workspace, $owner);
            $this->fail('A lower pack version must never downgrade an installed Workspace.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('pack', $exception->errors());
        }

        $preserved = DB::table('industry_pack_installations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('pack_id', 'industrial.workshop')
            ->first();

        $this->assertSame('2.0.0', $preserved->pack_version);
        $this->assertSame('active', $preserved->status);
        $this->assertSame(1, (int) $preserved->revision);
        $this->assertSame(
            1,
            DB::table('industry_pack_installation_events')
                ->where('installation_id', $preserved->id)
                ->count(),
        );
    }

    public function test_install_is_idempotent_and_disable_preserves_the_installation_history(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            [
                'name' => 'کارگاه نمونه',
                'workspace_profile' => 'industrial.workshop',
            ],
            [
                'name' => 'سازمان کارگاه نمونه',
                'industry_type' => 'workshop',
            ],
        );

        $installer = app(InstallWorkspaceIndustryPack::class);
        $first = $installer->execute($workspace, $owner);
        $second = $installer->execute($workspace, $owner);

        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertSame(1, (int) $second->revision);
        $this->assertSame('1.0.0', $second->platform_version);
        $this->assertSame(1, $second->events()->count());

        $profileAccess = app(WorkspaceProfileAccess::class);
        $profileAccess->assertSupportsModule($workspace, 'manufacturing');

        $disabled = $installer->disable($workspace, $owner);
        $this->assertSame('disabled', $disabled->status);

        try {
            $profileAccess->assertSupportsModule($workspace, 'manufacturing');
            $this->fail('A disabled industry pack must block its modules.');
        } catch (AuthorizationException) {
            $this->assertSame('disabled', $disabled->status);
        }

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.manufacturing.index', $workspace))
            ->assertForbidden();

        app(CurrentTenant::class)->set($tenant);

        try {
            $profileAccess->assertFamily($workspace, 'industrial');
            $this->fail('A disabled industry pack must block its family routes.');
        } catch (AuthorizationException) {
            $this->assertSame('disabled', $disabled->status);
        }
        $this->assertDatabaseHas('industry_pack_installations', [
            'id' => $first->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'disabled',
            'revision' => 2,
        ]);

        $enabled = $installer->execute($workspace, $owner);
        $this->assertSame('active', $enabled->status);
        $this->assertSame(3, (int) $enabled->revision);
        $this->assertSame(3, $enabled->events()->count());
        $profileAccess->assertSupportsModule($workspace, 'manufacturing');

        $this->assertDatabaseCount('industry_pack_installations', 1);
    }

    public function test_a_workspace_from_another_tenant_cannot_install_or_change_a_pack(): void
    {
        [$ownerA] = $this->createOwnerTenant();
        $workspaceA = app(CreateBusinessWorkspace::class)->execute(
            $ownerA,
            [
                'name' => 'فروشگاه مالک اول',
                'workspace_profile' => 'commercial.retail',
            ],
            [
                'name' => 'سازمان مالک اول',
                'business_type' => 'retail',
            ],
        );

        [$ownerB, $tenantB] = $this->createOwnerTenant();
        app(CurrentTenant::class)->set($tenantB);

        try {
            app(InstallWorkspaceIndustryPack::class)->execute($workspaceA, $ownerB);
            $this->fail('A different tenant must not install a pack on this Workspace.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('industry_pack_installations', [
                'workspace_id' => $workspaceA->getKey(),
                'pack_id' => 'commercial.retail',
                'tenant_id' => $workspaceA->tenant_id,
            ]);
        } finally {
            app(CurrentTenant::class)->set(null);
        }
    }

    public function test_installation_audit_events_are_immutable(): void
    {
        [$owner] = $this->createOwnerTenant();

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            [
                'name' => 'فضای رویدادهای غیرقابل‌تغییر',
                'workspace_profile' => 'commercial.retail',
            ],
            [
                'name' => 'فروشگاه آزمایش',
                'business_type' => 'retail',
            ],
        );

        $event = $workspace->industryPackInstallations()
            ->firstOrFail()
            ->events()
            ->firstOrFail();

        try {
            $event->forceFill(['event_type' => 'tampered'])->save();
            $this->fail('Industry pack audit events must reject updates.');
        } catch (LogicException) {
            $this->assertDatabaseHas('industry_pack_installation_events', [
                'id' => $event->getKey(),
                'event_type' => 'installed',
            ]);
        }

        try {
            $event->delete();
            $this->fail('Industry pack audit events must reject deletion.');
        } catch (LogicException) {
            $this->assertDatabaseHas('industry_pack_installation_events', [
                'id' => $event->getKey(),
                'event_type' => 'installed',
            ]);
        }
    }

    public function test_legacy_adoption_migration_persists_platform_version_and_is_idempotent(): void
    {
        [$owner, $tenant] = $this->createOwnerTenant();

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            [
                'name' => 'فضای کاری قدیمی برای مهاجرت',
                'workspace_profile' => 'commercial.retail',
            ],
            [
                'name' => 'سازمان قدیمی برای مهاجرت',
                'business_type' => 'retail',
            ],
        );

        $installation = $workspace->industryPackInstallations()->firstOrFail();

        DB::table('industry_pack_installation_events')
            ->where('installation_id', $installation->getKey())
            ->delete();
        DB::table('industry_pack_installations')
            ->where('id', $installation->getKey())
            ->delete();

        $migration = require database_path(
            'migrations/2026_12_19_031000_adopt_existing_workspaces_into_industry_packs.php',
        );

        $migration->up();

        $adopted = DB::table('industry_pack_installations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('pack_id', 'commercial.retail')
            ->first();

        $this->assertNotNull($adopted);
        $this->assertSame(config('industry-packs.platform_version'), $adopted->platform_version);
        $this->assertSame('active', $adopted->status);
        $this->assertDatabaseHas('industry_pack_installation_events', [
            'installation_id' => $adopted->id,
            'event_type' => 'adopted',
            'to_version' => config('industry-packs.pack_version'),
        ]);

        $migration->up();

        $this->assertSame(
            1,
            DB::table('industry_pack_installations')
                ->where('workspace_id', $workspace->getKey())
                ->where('pack_id', 'commercial.retail')
                ->count(),
        );
        $this->assertSame(
            1,
            DB::table('industry_pack_installation_events')
                ->where('installation_id', $adopted->id)
                ->where('event_type', 'adopted')
                ->count(),
        );
    }

    /**
     * @return array{0: User, 1: Tenant}
     */
    private function createOwnerTenant(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        return [$owner, $tenant];
    }
}

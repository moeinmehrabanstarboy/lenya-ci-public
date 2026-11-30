<?php

namespace Tests\Feature\Workspaces;

use App\Models\AuditEvent;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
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
    private function createBusinessWorkspace(string $name = 'فضای آزمایشی'): array
    {
        [$owner, $workspace] = $this->createBusinessWorkspaceWithTenant($name);

        return [$owner, $workspace];
    }

    /**
     * @return array{0: User, 1: \App\Models\Workspace, 2: \App\Models\Tenant}
     */
    private function createBusinessWorkspaceWithTenant(string $name = 'فضای آزمایشی'): array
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
                'business_type' => 'retail',
            ],
        );

        return [$owner, $workspace, $tenant];
    }
}

<?php

namespace Tests\Feature\Workspaces;

use App\Models\AuditEvent;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_owner_can_rename_business_workspace_and_records_audit_event(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.settings.edit', $workspace))
            ->patch(route('workspaces.settings.update', $workspace), [
                'name' => 'فضای کاری به‌روزشده',
                'tenant_id' => 99999,
                'type' => 'personal',
                'personal_tenant_id' => 99999,
            ])
            ->assertRedirect(route('workspaces.settings.edit', $workspace))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('workspaces', [
            'id' => $workspace->getKey(),
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'personal_tenant_id' => null,
            'name' => 'فضای کاری به‌روزشده',
        ]);
        $this->assertNotSame('فضای کاری تنظیمات', $workspace->fresh()->slug);
        $this->assertNotSame('', $workspace->fresh()->slug);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.updated',
            'subject_type' => 'workspace',
            'subject_id' => $workspace->getKey(),
            'actor_user_id' => $owner->getKey(),
        ]);

        // The request middleware clears tenant context after the response.
        app(CurrentTenant::class)->set($tenant);

        $event = AuditEvent::query()
            ->where('event_key', 'workspace.updated')
            ->where('workspace_id', $workspace->getKey())
            ->firstOrFail();

        $this->assertSame(['changed_fields' => ['name', 'slug']], $event->metadata);
    }

    public function test_workspace_settings_are_not_available_to_non_owner_members(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();
        $member = User::factory()->create();

        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->get(route('workspaces.settings.edit', $workspace))
            ->assertForbidden();

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->patch(route('workspaces.settings.update', $workspace), [
                'name' => 'تغییر غیرمجاز',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('workspaces', [
            'id' => $workspace->getKey(),
            'name' => 'فضای کاری تنظیمات',
        ]);
    }

    public function test_workspace_name_must_not_collide_with_another_workspace_slug_in_the_same_tenant(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'نام رزروشده'],
            [
                'name' => 'سازمان دوم',
                'business_type' => 'retail',
            ],
        );

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.settings.edit', $workspace))
            ->patch(route('workspaces.settings.update', $workspace), [
                'name' => $otherWorkspace->name,
            ])
            ->assertRedirect(route('workspaces.settings.edit', $workspace))
            ->assertSessionHasErrors('name');

        $this->assertDatabaseHas('workspaces', [
            'id' => $workspace->getKey(),
            'name' => 'فضای کاری تنظیمات',
        ]);
    }

    private function createBusinessWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری تنظیمات'],
            [
                'name' => 'سازمان تنظیمات',
                'business_type' => 'retail',
            ],
        );

        return [$owner, $tenant, $workspace];
    }
}

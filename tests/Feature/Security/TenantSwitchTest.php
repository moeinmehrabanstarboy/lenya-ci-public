<?php

namespace Tests\Feature\Security;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_switch_to_another_tenant_and_the_switch_is_audited(): void
    {
        $user = User::factory()->create();
        $firstTenant = app(ProvisionPersonalTenant::class)->execute($user);

        $targetTenant = Tenant::query()->create([
            'name' => 'Tenant B',
            'created_by' => $user->getKey(),
        ]);
        $targetTenant->users()->attach($user->getKey(), [
            'role' => 'owner',
        ]);

        app(CurrentTenant::class)->set($targetTenant);

        $targetWorkspace = Workspace::query()->create([
            'tenant_id' => $targetTenant->getKey(),
            'type' => 'personal',
            'name' => 'فضای شخصی',
            'slug' => 'personal',
            'personal_tenant_id' => $targetTenant->getKey(),
        ]);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $firstTenant->getKey()])
            ->from(route('dashboard'))
            ->post(route('tenant.switch'), [
                'tenant_id' => $targetTenant->getKey(),
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('current_tenant_id', $targetTenant->getKey())
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $targetTenant->getKey(),
            'workspace_id' => $targetWorkspace->getKey(),
            'actor_user_id' => $user->getKey(),
            'event_key' => 'tenant.switched',
            'subject_type' => 'tenant',
            'subject_id' => $targetTenant->getKey(),
            'metadata' => '[]',
        ]);
    }

    public function test_user_cannot_switch_to_a_tenant_they_do_not_belong_to(): void
    {
        $user = User::factory()->create();
        $activeTenant = app(ProvisionPersonalTenant::class)->execute($user);

        $otherOwner = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);

        $this->actingAs($user)
            ->withSession(['current_tenant_id' => $activeTenant->getKey()])
            ->post(route('tenant.switch'), [
                'tenant_id' => $otherTenant->getKey(),
            ])
            ->assertForbidden();

        $this->assertSame(
            $activeTenant->getKey(),
            session('current_tenant_id'),
        );

        $this->assertDatabaseMissing('audit_events', [
            'tenant_id' => $otherTenant->getKey(),
            'event_key' => 'tenant.switched',
            'actor_user_id' => $user->getKey(),
        ]);
    }
}

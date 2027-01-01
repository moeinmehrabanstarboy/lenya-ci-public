<?php

namespace Tests\Feature\Ai;

use App\Ai\Knowledge\NavigationTargetRegistry;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

final class OpenPersonalAccountPageNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_navigation_switches_to_the_owners_personal_tenant_after_a_signed_click(): void
    {
        $owner = User::factory()->create([
            'email_verified_at' => now(),
        ]);
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $businessTenant = Tenant::query()->create([
            'name' => 'AI navigation business tenant',
            'created_by' => $owner->getKey(),
        ]);
        $businessTenant->users()->attach($owner->getKey(), ['role' => 'owner']);

        $targets = app(NavigationTargetRegistry::class)->forPrivateUser($owner)['targets'];
        $financeTarget = collect($targets)->firstWhere('key', 'personal.finance');

        $this->assertIsArray($financeTarget);
        $this->assertStringStartsWith('/personal-account/open/personal.finance?', $financeTarget['url']);
        $this->assertStringContainsString('signature=', $financeTarget['url']);

        // The user begins in a business tenant; the signed navigation must switch
        // to the owner's personal tenant and record that actual context change.
        app(CurrentTenant::class)->set($businessTenant);

        $response = $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $businessTenant->getKey()])
            ->get($financeTarget['url']);

        $response->assertRedirect(route('personal-finance.index'));
        $this->assertSame((int) $tenant->getKey(), (int) session('current_tenant_id'));
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => Workspace::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->where('personal_tenant_id', $tenant->getKey())
                ->where('type', 'personal')
                ->value('id'),
            'actor_user_id' => $owner->getKey(),
            'event_key' => 'tenant.switched',
        ]);
    }

    public function test_private_account_navigation_rejects_invalid_signatures_and_unregistered_destinations(): void
    {
        $owner = User::factory()->create([
            'email_verified_at' => now(),
        ]);
        app(ProvisionPersonalTenant::class)->execute($owner);

        $targets = app(NavigationTargetRegistry::class)->forPrivateUser($owner)['targets'];
        $financeTarget = collect($targets)->firstWhere('key', 'personal.finance');

        $this->assertIsArray($financeTarget);
        $tamperedUrl = preg_replace('/signature=[^&]+/', 'signature=invalid', $financeTarget['url']);

        $this->actingAs($owner)->get((string) $tamperedUrl)->assertForbidden();

        $unknownTarget = URL::temporarySignedRoute(
            'personal-account.open',
            now()->addMinutes(5),
            ['target' => 'internal.arbitrary'],
            false,
        );

        $this->actingAs($owner)->get($unknownTarget)->assertNotFound();
    }
}

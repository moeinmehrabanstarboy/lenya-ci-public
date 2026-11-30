<?php

namespace Tests\Feature\Operations;

use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreVerticalRoutesTest extends TestCase
{
    use RefreshDatabase;

    private function business(string $name = 'فروشگاه آزمایشی'): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' سازمان', 'business_type' => 'retail'],
        );

        return [$owner, $tenant, $workspace];
    }

    public function test_store_products_page_uses_workspace_scoped_live_operations_data(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('workspaces.store.vertical', ['workspace' => $workspace->id, 'page' => 'products']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/store/live/products/index')
                ->where('workspace.id', $workspace->id)
                ->where('section', 'catalog')
                ->where('canManage', true)
                ->has('records.products.data')
                ->has('records.warehouses')
            );
    }

    public function test_all_supported_store_sections_resolve_to_their_live_page_components(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $pages = [
            ['products', 'verticals/store/live/products/index', 'catalog'],
            ['inventory', 'verticals/store/live/inventory/index', 'inventory'],
            ['purchases', 'verticals/store/live/purchases/index', 'purchasing'],
            ['sales', 'verticals/store/live/sales/index', 'pos'],
            ['orders', 'verticals/store/live/orders/index', 'sales'],
            ['customers', 'verticals/store/live/customers/index', 'parties'],
            ['suppliers', 'verticals/store/live/suppliers/index', 'parties'],
        ];

        foreach ($pages as [$slug, $component, $section]) {
            $this->actingAs($owner)
                ->withSession(['current_tenant_id' => $tenant->id])
                ->get(route('workspaces.store.vertical', ['workspace' => $workspace->id, 'page' => $slug]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component($component)
                    ->where('workspace.id', $workspace->id)
                    ->where('section', $section)
                );
        }
    }

    public function test_unknown_store_vertical_page_returns_not_found(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get('/workspaces/'.$workspace->id.'/store/not-a-module')
            ->assertNotFound();
    }

    public function test_store_pages_allow_active_members_to_read_but_not_manage_operations(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        $member = User::factory()->create();
        $tenant->users()->attach($member->id, ['role' => 'member']);
        $workspace->users()->attach($member->id, [
            'tenant_id' => $tenant->id,
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('workspaces.store.vertical', ['workspace' => $workspace->id, 'page' => 'inventory']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/store/live/inventory/index')
                ->where('canManage', false)
            );

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('workspaces.operations.products.store', ['workspace' => $workspace->id]), [
                'sku' => 'DENIED-1',
                'name' => 'کالای غیرمجاز',
                'type' => 'product',
                'unit' => 'عدد',
                'track_inventory' => true,
            ])
            ->assertForbidden();
    }

    public function test_store_vertical_route_cannot_read_another_tenants_workspace(): void
    {
        [$owner, $tenant] = $this->business('فروشگاه مالک');
        [, , $foreignWorkspace] = $this->business('فروشگاه دیگر');

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('workspaces.store.vertical', ['workspace' => $foreignWorkspace->id, 'page' => 'products']))
            ->assertNotFound();
    }

    public function test_store_overview_is_available_without_a_page_suffix(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('workspaces.store.vertical', ['workspace' => $workspace->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('verticals/store/live/index')
                ->where('workspace.id', $workspace->id)
                ->where('section', 'catalog')
            );
    }
}

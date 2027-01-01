<?php

namespace Tests\Feature\Financial;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdvancedFinancialWorkspaceAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_finance_pages_explain_when_opened_in_a_personal_workspace(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->firstOrFail();

        $pages = [
            'workspaces.financial-receivables.index',
            'workspaces.financial-payables.index',
            'workspaces.bank-reconciliation.index',
            'workspaces.financial-balances.index',
            'workspaces.financial-analytics.index',
            'workspaces.tax-invoices.index',
        ];

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()]);

        foreach ($pages as $routeName) {
            $this->get(route($routeName, $workspace))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('workspaces/financial-module-unavailable')
                    ->where('workspace.id', $workspace->getKey())
                    ->where('workspace.type', 'personal'));
        }
    }

    public function test_personal_workspace_cannot_create_business_balance_items_through_a_direct_post(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $workspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->firstOrFail();

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->withHeaders(['Accept' => 'application/json'])
            ->post(route('workspaces.financial-balances.store', $workspace), [
                'kind' => 'asset',
                'name' => 'دارایی آزمایشی',
                'account_id' => 1,
                'counter_chart_account_id' => 2,
                'amount' => '100.00',
                'effective_date' => now()->toDateString(),
                'idempotency_key' => 'personal-balance-test-001',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('workspace');
    }

    public function test_financial_payment_reversal_routes_are_registered_once_and_throttled(): void
    {
        $routes = app('router')->getRoutes()->getRoutes();
        $expectedRoutes = [
            'workspaces.financial-payables.payments.reverse' =>
                'financial-payables/{payable}/payments/{payment}/reverse',
            'workspaces.financial-receivables.payments.reverse' =>
                'financial-receivables/{receivable}/payments/{payment}/reverse',
        ];

        foreach ($expectedRoutes as $routeName => $uriSuffix) {
            $matches = array_values(array_filter(
                $routes,
                static fn ($route): bool => $route->getName() === $routeName,
            ));

            $this->assertCount(1, $matches, $routeName.' must be registered exactly once.');
            $route = $matches[0];

            $this->assertContains('POST', $route->methods());
            $this->assertStringEndsWith($uriSuffix, $route->uri());
            $this->assertContains('throttle:5,1', $route->getAction('middleware') ?? []);
        }
    }
}

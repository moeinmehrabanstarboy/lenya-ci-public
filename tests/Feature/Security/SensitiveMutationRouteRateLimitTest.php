<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SensitiveMutationRouteRateLimitTest extends TestCase
{
    public function test_financial_operations_and_restaurant_mutations_have_explicit_rate_limits(): void
    {
        $limits = [
            'personal-finance.accounts.store' => 'throttle:20,1',
            'personal-finance.accounts.update' => 'throttle:20,1',
            'personal-finance.accounts.status' => 'throttle:20,1',
            'personal-finance.transactions.store' => 'throttle:30,1',
            'personal-finance.categories.store' => 'throttle:20,1',
            'personal-finance.transactions.reverse' => 'throttle:10,1',
            'personal-finance.budgets.store' => 'throttle:20,1',
            'personal-finance.budgets.status' => 'throttle:20,1',
            'personal-finance.goals.store' => 'throttle:20,1',
            'personal-finance.goals.status' => 'throttle:20,1',
            'personal-finance.reports.export' => 'throttle:10,1',
            'workspaces.branches.store' => 'throttle:20,1',
            'branches.update' => 'throttle:20,1',
            'branches.destroy' => 'throttle:10,1',
            'organizations.update' => 'throttle:15,1',
            'workspaces.financial-accounts.store' => 'throttle:20,1',
            'workspaces.financial-accounts.update' => 'throttle:20,1',
            'workspaces.financial-accounts.status' => 'throttle:20,1',
            'workspaces.financial-reports.export' => 'throttle:10,1',
            'workspaces.budgets.store' => 'throttle:20,1',
            'workspaces.budgets.status' => 'throttle:20,1',
            'workspaces.ledger.store' => 'throttle:30,1',
            'workspaces.ledger.reverse' => 'throttle:10,1',
            'workspaces.financial-categories.store' => 'throttle:20,1',
            'workspaces.financial-categories.status' => 'throttle:20,1',
            'workspaces.cost-centers.store' => 'throttle:20,1',
            'workspaces.cost-centers.status' => 'throttle:20,1',
            'workspaces.invitations.destroy' => 'throttle:10,1',
            'workspaces.members.update' => 'throttle:20,1',
            'workspaces.members.destroy' => 'throttle:20,1',
            'workspaces.operations.parties.store' => 'throttle:30,1',
            'workspaces.operations.parties.status' => 'throttle:20,1',
            'workspaces.operations.products.store' => 'throttle:30,1',
            'workspaces.operations.products.status' => 'throttle:20,1',
            'workspaces.operations.categories.store' => 'throttle:20,1',
            'workspaces.operations.warehouses.store' => 'throttle:20,1',
            'workspaces.operations.purchases.store' => 'throttle:20,1',
            'workspaces.operations.sales.store' => 'throttle:30,1',
            'workspaces.operations.shifts.open' => 'throttle:10,1',
            'workspaces.operations.shifts.close' => 'throttle:10,1',
            'workspaces.restaurant.menu-categories.store' => 'throttle:20,1',
            'workspaces.restaurant.menu-items.store' => 'throttle:30,1',
            'workspaces.restaurant.modifier-groups.store' => 'throttle:20,1',
            'workspaces.restaurant.modifiers.store' => 'throttle:30,1',
            'workspaces.restaurant.menu-items.modifier-groups.store' => 'throttle:30,1',
            'workspaces.restaurant.dining-areas.store' => 'throttle:20,1',
            'workspaces.restaurant.dining-tables.store' => 'throttle:30,1',
            'workspaces.restaurant.orders.store' => 'throttle:30,1',
            'workspaces.restaurant.orders.status' => 'throttle:30,1',
        ];

        foreach ($limits as $routeName => $expectedMiddleware) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, "Expected route [{$routeName}] to exist.");
            $this->assertContains(
                $expectedMiddleware,
                $route->middleware(),
                "Route [{$routeName}] must include [{$expectedMiddleware}].",
            );
        }
    }
}

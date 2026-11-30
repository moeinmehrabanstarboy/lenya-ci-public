<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SensitiveRouteRateLimitTest extends TestCase
{
    public function test_sensitive_core_routes_have_explicit_rate_limits(): void
    {
        $limits = [
            'tenant.switch' => 'throttle:10,1',
            'workspaces.business.store' => 'throttle:5,1',
            'workspaces.branches.store' => 'throttle:20,1',
            'branches.update' => 'throttle:20,1',
            'branches.destroy' => 'throttle:20,1',
            'organizations.update' => 'throttle:15,1',
            'workspaces.members.store' => 'throttle:5,1',
            'workspaces.invitations.destroy' => 'throttle:10,1',
            'workspaces.members.update' => 'throttle:20,1',
            'workspaces.members.destroy' => 'throttle:20,1',
            'invitations.show' => 'throttle:10,1',
            'invitations.accept' => 'throttle:5,1',
            'profile.update' => 'throttle:10,1',
            'profile.destroy' => 'throttle:6,1',
            'user-password.update' => 'throttle:6,1',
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

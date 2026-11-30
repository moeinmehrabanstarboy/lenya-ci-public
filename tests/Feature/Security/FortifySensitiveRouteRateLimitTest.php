<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\ThrottleFortifySensitiveRoutes;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FortifySensitiveRouteRateLimitTest extends TestCase
{
    public function test_registration_and_password_reset_routes_have_dedicated_rate_limits(): void
    {
        $routeNames = [
            'register.store',
            'password.email',
            'password.update',
        ];

        foreach ($routeNames as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, "Expected Fortify route [{$routeName}] to exist.");
            $this->assertContains(
                ThrottleFortifySensitiveRoutes::class,
                $route->gatherMiddleware(),
                "Fortify route [{$routeName}] must use the sensitive-auth rate limiter.",
            );
        }
    }
}

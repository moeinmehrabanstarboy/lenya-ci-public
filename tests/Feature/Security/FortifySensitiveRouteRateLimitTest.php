<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FortifySensitiveRouteRateLimitTest extends TestCase
{
    public function test_registration_and_password_reset_routes_have_dedicated_rate_limits(): void
    {
        $limits = [
            'register.store' => 'throttle:registration',
            'password.email' => 'throttle:password-reset',
            'password.update' => 'throttle:password-reset-submit',
        ];

        foreach ($limits as $routeName => $expectedMiddleware) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, "Expected Fortify route [{$routeName}] to exist.");
            $this->assertContains(
                $expectedMiddleware,
                $route->middleware(),
                "Fortify route [{$routeName}] must include [{$expectedMiddleware}].",
            );
        }
    }
}

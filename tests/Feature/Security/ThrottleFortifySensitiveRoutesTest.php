<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\ThrottleFortifySensitiveRoutes;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class ThrottleFortifySensitiveRoutesTest extends TestCase
{
    public function test_sensitive_fortify_routes_enforce_their_individual_ip_limits(): void
    {
        $limits = [
            'register.store' => 5,
            'password.email' => 5,
            'password.update' => 10,
        ];

        $middleware = app(ThrottleFortifySensitiveRoutes::class);
        $next = static fn (): Response => new Response('ok', 200);

        foreach ($limits as $routeName => $limit) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, "Expected Fortify route [{$routeName}] to exist.");

            $ip = match ($routeName) {
                'register.store' => '203.0.113.21',
                'password.email' => '203.0.113.22',
                default => '203.0.113.23',
            };
            $key = 'fortify:'.$routeName.':'.$ip;

            RateLimiter::clear($key);

            $request = Request::create(
                '/'.$route->uri(),
                'POST',
                [],
                [],
                [],
                ['REMOTE_ADDR' => $ip],
            );
            $request->setRouteResolver(static fn () => $route);

            for ($attempt = 0; $attempt < $limit; $attempt++) {
                $response = $middleware->handle($request, $next);
                $this->assertSame(200, $response->getStatusCode());
            }

            try {
                $middleware->handle($request, $next);
                $this->fail("Fortify route [{$routeName}] must reject request {$limit} + 1.");
            } catch (ThrottleRequestsException $exception) {
                $this->assertSame('0', $exception->getHeaders()['X-RateLimit-Remaining']);
                $this->assertSame((string) $limit, $exception->getHeaders()['X-RateLimit-Limit']);
            }
        }
    }
}

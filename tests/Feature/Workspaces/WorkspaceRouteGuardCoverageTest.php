<?php

namespace Tests\Feature\Workspaces;

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Routing\Route;
use Tests\TestCase as BaseTestCase;

class WorkspaceRouteGuardCoverageTest extends BaseTestCase
{
    public function test_every_workspace_scoped_route_has_a_session_or_token_authentication_boundary(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(
                static fn (Route $route): bool => str_contains(
                    strtolower($route->uri()),
                    'workspace',
                ),
            );

        $this->assertNotEmpty($routes, 'The runtime workspace route inventory must not be empty.');

        foreach ($routes as $route) {
            $middleware = $route->gatherMiddleware();
            $uri = $route->uri();
            $isPublicApi = str_starts_with($uri, 'api/v1/workspaces/');

            if ($isPublicApi) {
                $this->assertContains(
                    'api.token',
                    $middleware,
                    sprintf('Workspace API route %s is missing token authentication.', $uri),
                );
                $this->assertTrue(
                    collect($middleware)->contains(
                        static fn (string $item): bool => str_starts_with($item, 'api.scope:'),
                    ),
                    sprintf('Workspace API route %s is missing an API scope boundary.', $uri),
                );

                continue;
            }

            $hasSessionAuthentication = collect($middleware)->contains(
                static fn (string $item): bool => $item === 'auth'
                    || str_starts_with($item, 'auth:'),
            );

            $this->assertTrue(
                $hasSessionAuthentication,
                sprintf(
                    'Workspace route %s (%s) is missing session authentication.',
                    $uri,
                    $route->getActionName(),
                ),
            );
        }
    }
}

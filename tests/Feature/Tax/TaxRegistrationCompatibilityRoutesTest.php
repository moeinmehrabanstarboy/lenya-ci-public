<?php

namespace Tests\Feature\Tax;

use App\Http\Controllers\Workspaces\WorkspaceTaxRegistrationController;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TaxRegistrationCompatibilityRoutesTest extends TestCase
{
    public static function registryRoutes(): array
    {
        return [
            'registry index' => [
                'workspaces.tax-invoices.registry',
                'GET',
                'index',
            ],
            'store taxpayer profile' => [
                'workspaces.tax-invoices.registry.taxpayers.store',
                'POST',
                'storeTaxpayer',
            ],
            'internally review taxpayer profile' => [
                'workspaces.tax-invoices.registry.taxpayers.verify',
                'POST',
                'verifyTaxpayer',
            ],
            'store fiscal memory' => [
                'workspaces.tax-invoices.registry.memories.store',
                'POST',
                'storeFiscalMemory',
            ],
            'internally verify fiscal memory' => [
                'workspaces.tax-invoices.registry.memories.verify',
                'POST',
                'verifyFiscalMemory',
            ],
            'store credential reference' => [
                'workspaces.tax-invoices.registry.credentials.store',
                'POST',
                'storeCredentialReference',
            ],
            'activate credential' => [
                'workspaces.tax-invoices.registry.credentials.activate',
                'POST',
                'activateCredential',
            ],
            'locally disable credential' => [
                'workspaces.tax-invoices.registry.credentials.revoke',
                'POST',
                'revokeCredential',
            ],
        ];
    }

    #[DataProvider('registryRoutes')]
    public function test_legacy_registry_route_names_resolve_to_the_compatibility_adapter(
        string $routeName,
        string $httpMethod,
        string $controllerMethod,
    ): void {
        $route = app('router')->getRoutes()->getByName($routeName);

        $this->assertNotNull($route, "Expected route [{$routeName}] to remain registered.");
        $this->assertContains($httpMethod, $route->methods());
        $this->assertContains(
            'auth',
            $route->gatherMiddleware(),
            "Legacy compatibility route [{$routeName}] must remain behind authentication.",
        );
        if ($httpMethod !== 'GET') {
            $this->assertTrue(
                collect($route->gatherMiddleware())->contains(
                    static fn (string $middleware): bool => str_starts_with($middleware, 'throttle:'),
                ),
                "Legacy mutation route [{$routeName}] must remain rate-limited.",
            );
        }
        $this->assertSame(
            WorkspaceTaxRegistrationController::class.'@'.$controllerMethod,
            $route->getActionName(),
        );
        $this->assertTrue(method_exists(WorkspaceTaxRegistrationController::class, $controllerMethod));
    }
}

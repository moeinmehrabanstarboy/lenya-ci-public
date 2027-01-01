<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Routing\Route;

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/** @var array<int, Route> $routes */
$routes = $app->make('router')->getRoutes()->getRoutes();

$inventory = [];

foreach ($routes as $route) {
    $controllerClass = $route->getControllerClass();
    $actionName = $route->getActionName();
    $controllerMethod = $controllerClass === null
        ? null
        : (str_contains($actionName, '@')
            ? $route->getActionMethod()
            : '__invoke');
    $controllerExists = $controllerClass === null
        ? null
        : class_exists($controllerClass);
    $methodExists = $controllerExists === null
        ? null
        : ($controllerExists && $controllerMethod !== null
            ? method_exists($controllerClass, $controllerMethod)
            : false);

    $inventory[] = [
        'methods' => $route->methods(),
        'domain' => $route->getDomain(),
        'uri' => $route->uri(),
        'name' => $route->getName(),
        'action' => $route->getActionName(),
        'controller' => $controllerClass,
        'controller_exists' => $controllerExists,
        'controller_method' => $controllerMethod,
        'controller_method_exists' => $methodExists,
        'middleware' => array_map(
            static fn (mixed $middleware): string => is_string($middleware)
                ? $middleware
                : get_debug_type($middleware),
            $route->middleware(),
        ),
    ];
}

$unresolvedRoutes = array_values(array_filter(
    $inventory,
    static fn (array $route): bool => $route['controller_exists'] === false
        || $route['controller_method_exists'] === false,
));

$json = json_encode(
    [
        'route_count' => count($inventory),
        'unresolved_controller_count' => count($unresolvedRoutes),
        'unresolved_routes' => $unresolvedRoutes,
        'routes' => $inventory,
    ],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
);

$outputPath = $root.'/runtime-route-inventory.json';

if (file_put_contents($outputPath, $json.PHP_EOL, LOCK_EX) === false) {
    throw new RuntimeException('Unable to write the runtime route inventory artifact.');
}

fwrite(
    STDOUT,
    sprintf(
        "RUNTIME_ROUTE_COUNT=%d; UNRESOLVED_CONTROLLER_TARGETS=%d\n",
        count($inventory),
        count($unresolvedRoutes),
    ),
);

if ($unresolvedRoutes !== []) {
    fwrite(STDERR, "Runtime route inventory contains unresolved controller targets.\n");
    exit(1);
}

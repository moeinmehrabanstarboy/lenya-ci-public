<?php

declare(strict_types=1);

use Closure;
use FilesystemIterator;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionException;
use ReflectionFunction;
use ReflectionMethod;

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/** @var array<int, Route> $routes */
$routes = $app->make('router')->getRoutes()->getRoutes();

$inventoryMarkdown = file_get_contents($root.'/docs/UI_PAGE_INVENTORY.md');

if (! is_string($inventoryMarkdown)) {
    throw new RuntimeException('Unable to read the canonical UI page inventory.');
}

preg_match_all(
    '/^\|\s*(\d+)\s*\|\s*`([^`]+)`\s*\|/m',
    $inventoryMarkdown,
    $matches,
    PREG_SET_ORDER,
);

$pages = [];

foreach ($matches as $match) {
    $number = (int) $match[1];

    if ($number > 131) {
        continue;
    }

    $pagePath = $match[2];
    $prefix = 'resources/js/pages/';

    if (! str_starts_with($pagePath, $prefix) || ! str_ends_with($pagePath, '.tsx')) {
        continue;
    }

    $component = substr($pagePath, strlen($prefix), -4);
    $pages[$component] = [
        'number' => $number,
        'path' => $pagePath,
        'component' => $component,
        'routes' => [],
        'render_locations' => [],
    ];
}

if (count($pages) !== 131) {
    throw new RuntimeException(sprintf(
        'Expected exactly 131 React page inventory entries, found %d.',
        count($pages),
    ));
}

/**
 * @return \ReflectionFunction|\ReflectionMethod|null
 */
$reflectAction = static function (Route $route): \ReflectionFunction|\ReflectionMethod|null {
    $uses = $route->getAction('uses');

    try {
        if ($uses instanceof \Closure) {
            return new \ReflectionFunction($uses);
        }

        if (is_array($uses) && count($uses) === 2) {
            return new \ReflectionMethod($uses[0], $uses[1]);
        }

        if (is_object($uses) && is_callable($uses)) {
            return new \ReflectionMethod($uses, '__invoke');
        }

        if (is_string($uses) && str_contains($uses, '@')) {
            [$class, $method] = explode('@', $uses, 2);

            return new \ReflectionMethod($class, $method);
        }

        if (is_string($uses) && class_exists($uses)) {
            return new \ReflectionMethod($uses, '__invoke');
        }
    } catch (\ReflectionException) {
        return null;
    }

    return null;
};

/**
 * @return array{file: string|null, start: int|null, end: int|null, source: string}
 */
$sourceForReflection = static function (\ReflectionFunction|\ReflectionMethod|null $reflection) use ($root): array {
    if ($reflection === null) {
        return ['file' => null, 'start' => null, 'end' => null, 'source' => ''];
    }

    $fileName = $reflection->getFileName();
    $start = $reflection->getStartLine();
    $end = $reflection->getEndLine();

    if (! is_string($fileName) || $start === false || $end === false || ! is_file($fileName)) {
        return ['file' => null, 'start' => null, 'end' => null, 'source' => ''];
    }

    $lines = file($fileName);

    if (! is_array($lines)) {
        return ['file' => null, 'start' => null, 'end' => null, 'source' => ''];
    }

    $source = implode('', array_slice($lines, $start - 1, $end - $start + 1));
    $relative = str_starts_with($fileName, $root.DIRECTORY_SEPARATOR)
        ? substr($fileName, strlen($root) + 1)
        : $fileName;

    return [
        'file' => $relative,
        'start' => $start,
        'end' => $end,
        'source' => $source,
    ];
};

$normalizeMiddleware = static fn (mixed $middleware): string => is_string($middleware)
    ? $middleware
    : get_debug_type($middleware);

/**
 * Record the concrete middleware appended to Laravel's web group. Route
 * middleware APIs retain the "web" group label, so this is needed to verify
 * tenant/workspace context middleware on actual page routes.
 *
 * @var list<string> $configuredWebGroupMiddleware
 */
$configuredWebGroupMiddleware = [];
$bootstrapSource = file_get_contents($root.'/bootstrap/app.php');

if (is_string($bootstrapSource)) {
    $middlewareImports = [];
    preg_match_all('/^use\s+([^;]+);/m', $bootstrapSource, $importMatches);

    foreach ($importMatches[1] ?? [] as $import) {
        $parts = preg_split('/\s+as\s+/i', trim($import), 2);
        $className = ltrim(trim($parts[0] ?? ''), '\\');
        $separator = strrpos($className, '\\');
        $defaultAlias = $separator === false
            ? $className
            : substr($className, $separator + 1);
        $alias = trim($parts[1] ?? $defaultAlias);
        $middlewareImports[$alias] = $className;
    }

    preg_match(
        '/\$middleware->web\s*\(\s*append:\s*\[(.*?)\]\s*\)/s',
        $bootstrapSource,
        $webMiddlewareMatch,
    );
    preg_match_all(
        '/\b([A-Z][A-Za-z0-9_]*)::class\b/',
        $webMiddlewareMatch[1] ?? '',
        $webMiddlewareClasses,
    );

    foreach ($webMiddlewareClasses[1] ?? [] as $middlewareClass) {
        if (isset($middlewareImports[$middlewareClass])) {
            $configuredWebGroupMiddleware[] = $middlewareImports[$middlewareClass];
        }
    }
}

$authorizationSignalPatterns = [
    'controller_authorize' => '/\$this->authorize\s*\(|\bauthorize\s*\(/',
    'gate_authorize' => '/\bGate::(?:authorize|inspect|allows|denies)\s*\(/',
    'workspace_permission_assertion' => '/\b(?:assertCan|assertCanManage|assertWorkspacePermission|hasWorkspacePermission)\s*\(/',
];

$renderPattern = <<<'REGEX'
~\bInertia\s*::\s*render\s*\(\s*(['"])([^'"]+)\1~
REGEX;
$routeMappings = [];
$unresolvedPageRenderTargets = [];
$outOfScopeRenderTargets = [];
$dynamicPageRenderPrefixes = [];

/**
 * Resolve a literal Inertia component against the real page-module tree.
 * Only modules contained by resources/js/pages are accepted.
 */
$resolvePageModule = static function (string $component) use ($root): ?string {
    $pagesRoot = realpath($root.'/resources/js/pages');

    if ($pagesRoot === false || $component === '') {
        return null;
    }

    $basePath = $pagesRoot.DIRECTORY_SEPARATOR.str_replace(
        '/',
        DIRECTORY_SEPARATOR,
        trim($component, '/'),
    );
    $candidatePaths = [
        $basePath.'.tsx',
        $basePath.'.ts',
        $basePath.'.jsx',
        $basePath.'.js',
        $basePath.DIRECTORY_SEPARATOR.'index.tsx',
        $basePath.DIRECTORY_SEPARATOR.'index.ts',
        $basePath.DIRECTORY_SEPARATOR.'index.jsx',
        $basePath.DIRECTORY_SEPARATOR.'index.js',
    ];

    foreach ($candidatePaths as $candidatePath) {
        $resolvedPath = realpath($candidatePath);

        if (
            $resolvedPath === false
            || ! is_file($resolvedPath)
            || ! str_starts_with($resolvedPath, $pagesRoot.DIRECTORY_SEPARATOR)
        ) {
            continue;
        }

        return substr($resolvedPath, strlen($pagesRoot) + 1);
    }

    return null;
};

/**
 * Register a route-to-page link backed by one explicit source-level mapping.
 * The confidence label distinguishes direct render calls from framework or
 * parameter-driven page selection; a link is not itself a UX acceptance pass.
 *
 * @param  array{file: string|null, start: int|null, end: int|null, source: string}  $sourceInfo
 * @param  array<string, string|null>  $routeParameters
 */
$recordPageRoute = static function (
    string $component,
    Route $route,
    array $sourceInfo,
    string $confidence,
    array $routeParameters = [],
) use (&$pages, &$routeMappings, $normalizeMiddleware, $authorizationSignalPatterns, $configuredWebGroupMiddleware): void {
    if (! isset($pages[$component])) {
        return;
    }

    $middleware = array_values(array_unique(array_merge(
        $route->middleware(),
        $route->gatherMiddleware(),
    )));
    $authorizationSignals = [];
    $source = (string) ($sourceInfo['source'] ?? '');
    $sourceLine = max(1, (int) ($sourceInfo['start'] ?? 1));

    foreach ($authorizationSignalPatterns as $signalName => $pattern) {
        preg_match_all($pattern, $source, $signalMatches, PREG_OFFSET_CAPTURE);

        foreach ($signalMatches[0] as $signalMatch) {
            $authorizationSignals[] = [
                'signal' => $signalName,
                'line' => $sourceLine + substr_count(
                    substr($source, 0, $signalMatch[1]),
                    "\n",
                ),
            ];
        }
    }

    $pageRoute = [
        'methods' => $route->methods(),
        'uri' => $route->uri(),
        'name' => $route->getName(),
        'action' => $route->getActionName(),
        'controller' => $route->getControllerClass(),
        'controller_method' => $route->getActionMethod(),
        'route_parameters' => (object) $routeParameters,
        'route_middleware' => array_map($normalizeMiddleware, $route->middleware()),
        'effective_middleware' => array_map($normalizeMiddleware, $middleware),
        'web_group_middleware' => in_array('web', $route->middleware(), true) ? $configuredWebGroupMiddleware : [],
        'source_file' => $sourceInfo['file'],
        'source_line_start' => $sourceInfo['start'],
        'source_line_end' => $sourceInfo['end'],
        'authorization_signals' => $authorizationSignals,
        'mapping_confidence' => $confidence,
    ];

    foreach ($pages[$component]['routes'] as $existingRoute) {
        if (
            ($existingRoute['name'] ?? null) === $pageRoute['name']
            && ($existingRoute['uri'] ?? null) === $pageRoute['uri']
            && ($existingRoute['action'] ?? null) === $pageRoute['action']
            && ($existingRoute['route_parameters'] ?? null) == (object) $routeParameters
        ) {
            return;
        }
    }

    $pages[$component]['routes'][] = $pageRoute;
    $routeMappings[] = [
        'component' => $component,
        'route' => $pageRoute,
    ];
};

foreach ($routes as $route) {
    $reflection = $reflectAction($route);
    $source = $sourceForReflection($reflection);
    $componentNames = [];

    if ($source['source'] !== '') {
        preg_match_all($renderPattern, $source['source'], $renderMatches, PREG_SET_ORDER);

        foreach ($renderMatches as $renderMatch) {
            $componentNames[$renderMatch[2]] = true;
        }
    }

    foreach (array_keys($componentNames) as $component) {
        if (! isset($pages[$component])) {
            $targetEvidence = [
                'component' => $component,
                'route' => $route->uri(),
                'action' => $route->getActionName(),
                'source_file' => $source['file'],
                'source_line_start' => $source['start'],
            ];

            if (str_ends_with($component, '/')) {
                $matchingScopeComponents = array_values(array_filter(
                    array_keys($pages),
                    static fn (string $pageComponent): bool => str_starts_with($pageComponent, $component),
                ));

                if ($matchingScopeComponents !== []) {
                    $dynamicPageRenderPrefixes[] = $targetEvidence + [
                        'component_prefix' => $component,
                        'matched_scope_components' => $matchingScopeComponents,
                        'disposition' => 'dynamic_component_prefix',
                    ];

                    continue;
                }
            }

            $resolvedModule = $resolvePageModule($component);

            if ($resolvedModule !== null) {
                $outOfScopeRenderTargets[] = $targetEvidence + [
                    'resolved_page_module' => $resolvedModule,
                    'disposition' => 'existing_page_outside_131_page_scope',
                ];

                continue;
            }

            $unresolvedPageRenderTargets[] = $targetEvidence;

            continue;
        }

        $middleware = array_values(array_unique(array_merge(
            $route->middleware(),
            $route->gatherMiddleware(),
        )));
        $authorizationSignals = [];

        foreach ($authorizationSignalPatterns as $signalName => $pattern) {
            preg_match_all($pattern, $source['source'], $signalMatches, PREG_OFFSET_CAPTURE);

            foreach ($signalMatches[0] as $signalMatch) {
                $authorizationSignals[] = [
                    'signal' => $signalName,
                    'line' => $source['start'] + substr_count(
                        substr($source['source'], 0, $signalMatch[1]),
                        "\n",
                    ),
                ];
            }
        }

        $pageRoute = [
            'methods' => $route->methods(),
            'uri' => $route->uri(),
            'name' => $route->getName(),
            'action' => $route->getActionName(),
            'controller' => $route->getControllerClass(),
            'controller_method' => $route->getActionMethod(),
            'route_middleware' => array_map($normalizeMiddleware, $route->middleware()),
            'effective_middleware' => array_map($normalizeMiddleware, $middleware),
            'web_group_middleware' => in_array('web', $route->middleware(), true) ? $configuredWebGroupMiddleware : [],
            'source_file' => $source['file'],
            'source_line_start' => $source['start'],
            'source_line_end' => $source['end'],
            'authorization_signals' => $authorizationSignals,
            'route_parameters' => (object) [],
            'mapping_confidence' => 'direct_inertia_render_in_route_action',
        ];

        $pages[$component]['routes'][] = $pageRoute;
        $routeMappings[] = [
            'component' => $component,
            'route' => $pageRoute,
        ];
    }
}

/*
 * Resolve framework and parameter-driven page registrations that do not place
 * a literal Inertia::render(component) call in the route action itself.
 */

// Route::inertia(uri, component) is a direct page registration even though
// Laravel stores it as an internal controller action.
$inertiaRouteDefinitions = [];
$routesRoot = $root.DIRECTORY_SEPARATOR.'routes';

if (is_dir($routesRoot)) {
    $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($routesRoot, \FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $fileInfo) {
        if (! $fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
            continue;
        }

        $contents = file_get_contents($fileInfo->getPathname());

        if (! is_string($contents) || ! str_contains($contents, 'Route::inertia')) {
            continue;
        }

        preg_match_all(
            '/\bRoute::inertia\s*\(\s*([\'"])([^\'"]+)\1\s*,\s*([\'"])([^\'"]+)\3/s',
            $contents,
            $matches,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );

        foreach ($matches as $match) {
            $uri = trim($match[2][0], '/');
            $component = $match[4][0];
            $offset = $match[0][1];
            $line = substr_count(substr($contents, 0, $offset), "\n") + 1;
            $relative = substr($fileInfo->getPathname(), strlen($root) + 1);

            $inertiaRouteDefinitions[$uri] = [
                'component' => $component,
                'source' => [
                    'file' => $relative,
                    'start' => $line,
                    'end' => $line,
                    'source' => $match[0][0],
                ],
            ];
        }
    }
}

foreach ($routes as $route) {
    $definition = $inertiaRouteDefinitions[$route->uri()] ?? null;

    if ($definition !== null && in_array('GET', $route->methods(), true)) {
        $recordPageRoute(
            $definition['component'],
            $route,
            $definition['source'],
            'route_inertia_component_argument',
        );
    }
}

// Fortify registers view callbacks independently from routes/web.php. Match
// each registered view to Fortify's named GET route instead of guessing paths.
$fortifyViews = [
    'auth/login' => 'login',
    'auth/forgot-password' => 'password.request',
    'auth/reset-password' => 'password.reset',
    'auth/verify-email' => 'verification.notice',
    'auth/register' => 'register',
    'auth/two-factor-challenge' => 'two-factor.login',
    'auth/confirm-password' => 'password.confirm',
];
$fortifyProviderPath = $root.'/app/Providers/FortifyServiceProvider.php';
$fortifyProviderSource = is_file($fortifyProviderPath)
    ? file_get_contents($fortifyProviderPath)
    : false;

if (is_string($fortifyProviderSource)) {
    foreach ($fortifyViews as $component => $routeName) {
        $needle = "Inertia::render('".$component."'";
        $offset = strpos($fortifyProviderSource, $needle);

        if ($offset === false) {
            continue;
        }

        $line = substr_count(substr($fortifyProviderSource, 0, $offset), "\n") + 1;
        $sourceInfo = [
            'file' => 'app/Providers/FortifyServiceProvider.php',
            'start' => $line,
            'end' => $line,
            'source' => $needle,
        ];

        foreach ($routes as $route) {
            if (
                $route->getName() === $routeName
                && in_array('GET', $route->methods(), true)
            ) {
                $recordPageRoute(
                    $component,
                    $route,
                    $sourceInfo,
                    'fortify_view_route_registration',
                );
                break;
            }
        }
    }
}

// Shared Store pages are selected through a validated optional {page} route
// parameter. Extract the actual controller's component table so the inventory
// records the precise value sent to that controller for each page.
foreach ($routes as $route) {
    $action = $route->getActionName();

    if (! str_ends_with($action, 'SharedOperationsController@storePage')) {
        continue;
    }

    $sourceInfo = $sourceForReflection($reflectAction($route));
    preg_match_all(
        '/^\s*\'([a-z][a-z-]*)\'\s*=>\s*\[\s*\'component\'\s*=>\s*\'([^\']+)\'/m',
        $sourceInfo['source'],
        $storePageMatches,
        PREG_SET_ORDER,
    );

    foreach ($storePageMatches as $storePageMatch) {
        $pageKey = $storePageMatch[1];
        $component = $storePageMatch[2];
        $recordPageRoute(
            $component,
            $route,
            $sourceInfo,
            'controller_parameter_component_map',
            ['page' => $pageKey === 'overview' ? null : $pageKey],
        );
    }
}

// Shared Operations pages are selected through {section}; parties is a
// separate route with a fixed section default. Parse the actual declaration in
// routes/operations.php and intersect its constraint with the controller guard.
$operationSectionConstraints = [];
$operationsRouteSource = file_get_contents($root.'/routes/operations.php');

if (is_string($operationsRouteSource)) {
    $operationsSectionPattern = <<<'REGEX'
~Route::get\('/\{section\}',\s*\[SharedOperationsController::class,\s*'index'\]\)\s*->where\('section',\s*'([^']+)'\)\s*->name\('([^']+)'\)~
REGEX;

    preg_match_all(
        $operationsSectionPattern,
        $operationsRouteSource,
        $operationsSectionMatches,
        PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
    );

    foreach ($operationsSectionMatches as $operationsSectionMatch) {
        $operationSectionConstraints[$operationsSectionMatch[2][0]] = [
            'sections' => array_values(array_filter(explode('|', $operationsSectionMatch[1][0]))),
            'source_file' => 'routes/operations.php',
            'source_line' => substr_count(
                substr($operationsRouteSource, 0, $operationsSectionMatch[0][1]),
                "\n",
            ) + 1,
        ];
    }
}

foreach ($routes as $route) {
    if (! str_ends_with($route->getActionName(), 'SharedOperationsController@index')) {
        continue;
    }

    $sourceInfo = $sourceForReflection($reflectAction($route));
    preg_match(
        '/in_array\s*\(\s*\$section\s*,\s*\[(.*?)\]\s*,\s*true\s*\)/s',
        $sourceInfo['source'],
        $allowedSectionMatch,
    );
    preg_match_all(
        '/\'([a-z][a-z-]*)\'/',
        $allowedSectionMatch[1] ?? '',
        $allowedSectionValues,
    );
    $controllerSections = $allowedSectionValues[1] ?? [];
    $routeName = (string) $route->getName();

    if ($routeName === 'workspaces.operations.parties.index') {
        $routeSections = ['parties'];
    } else {
        $routeDefinition = $operationSectionConstraints[$routeName] ?? null;

        if (
            ! is_array($routeDefinition)
            || ! str_contains($route->uri(), '{section}')
        ) {
            continue;
        }

        $routeSections = $routeDefinition['sections'];
    }

    foreach (array_values(array_intersect($controllerSections, $routeSections)) as $section) {
        $recordPageRoute(
            'workspaces/operations/'.$section.'/index',
            $route,
            $sourceInfo,
            'controller_section_component_map',
            ['section' => $section],
        );
    }
}

/*
 * Keep a repository-wide map of Inertia render call sites for pages whose view
 * is registered indirectly (for example, framework view callbacks). These
 * locations are supporting evidence only and are not promoted to route links.
 */
foreach (['app', 'routes', 'bootstrap', 'config'] as $directory) {
    $scanRoot = $root.DIRECTORY_SEPARATOR.$directory;

    if (! is_dir($scanRoot)) {
        continue;
    }

    $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($scanRoot, \FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $fileInfo) {
        if (! $fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
            continue;
        }

        $contents = file_get_contents($fileInfo->getPathname());

        if (! is_string($contents) || ! str_contains($contents, 'Inertia')) {
            continue;
        }

        preg_match_all($renderPattern, $contents, $renderMatches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($renderMatches as $renderMatch) {
            $component = $renderMatch[2][0];

            if (! isset($pages[$component])) {
                continue;
            }

            $offset = $renderMatch[0][1];
            $line = substr_count(substr($contents, 0, $offset), "\n") + 1;
            $relative = substr($fileInfo->getPathname(), strlen($root) + 1);
            $pages[$component]['render_locations'][] = [
                'source_file' => $relative,
                'line' => $line,
            ];
        }
    }
}

// Resolve legacy page modules that only re-export another page module.
// An alias inherits canonical route evidence, but remains explicitly labelled
// so it is never confused with a direct Inertia render target.
$moduleAliases = [];
$pagesRoot = realpath($root.'/resources/js/pages');

if ($pagesRoot !== false) {
    foreach ($pages as $component => $page) {
        $pageAbsolutePath = $root.'/'.$page['path'];
        $pageSource = is_file($pageAbsolutePath) ? file_get_contents($pageAbsolutePath) : false;

        if (! is_string($pageSource)) {
            continue;
        }

        if (preg_match(
            '~^\s*export\s*\{\s*default\s*\}\s*from\s*([\'"])([^\'"]+)\1\s*;?\s*$~m',
            $pageSource,
            $aliasMatch,
        ) !== 1) {
            continue;
        }

        $moduleSpecifier = $aliasMatch[2];

        if (! str_starts_with($moduleSpecifier, '.')) {
            continue;
        }

        $basePath = dirname($pageAbsolutePath).DIRECTORY_SEPARATOR.$moduleSpecifier;
        $candidatePaths = [
            $basePath,
            $basePath.'.tsx',
            $basePath.'.ts',
            $basePath.DIRECTORY_SEPARATOR.'index.tsx',
            $basePath.DIRECTORY_SEPARATOR.'index.ts',
        ];
        $targetComponent = null;

        foreach ($candidatePaths as $candidatePath) {
            $resolvedPath = realpath($candidatePath);

            if (
                $resolvedPath === false
                || ! is_file($resolvedPath)
                || ! str_starts_with($resolvedPath, $pagesRoot.DIRECTORY_SEPARATOR)
            ) {
                continue;
            }

            $relativeTarget = substr($resolvedPath, strlen($pagesRoot) + 1);
            $targetCandidate = preg_replace('/\.(?:tsx?|jsx?)$/', '', $relativeTarget);

            if (is_string($targetCandidate) && isset($pages[$targetCandidate])) {
                $targetComponent = $targetCandidate;
                break;
            }
        }

        if ($targetComponent !== null && $targetComponent !== $component) {
            $moduleAliases[$component] = [
                'target_component' => $targetComponent,
                'source_file' => $page['path'],
            ];
        }
    }
}

foreach ($moduleAliases as $aliasComponent => $alias) {
    // An ES module re-export is a compatibility link, not an additional
    // Laravel route. Preserve only routes that target this exact component.
    $pages[$aliasComponent]['module_alias_of'] = $alias['target_component'];
}

foreach ($pages as $component => &$page) {
    $page['route_count'] = count($page['routes']);
    $page['render_location_count'] = count($page['render_locations']);

    if (isset($page['module_alias_of'])) {
        $canonical = $pages[$page['module_alias_of']];
        $page['acceptance_status'] = $page['routes'] !== []
            ? 'route_linked_module_alias'
            : ($canonical['routes'] !== [] ? 'module_alias_resolved' : 'module_alias_target_unrouted');
    } elseif ($page['routes'] !== []) {
        $page['acceptance_status'] = 'route_linked';
    } elseif ($component === 'welcome') {
        $page['acceptance_status'] = 'legacy_unrouted_module';
    } else {
        $page['acceptance_status'] = $page['render_locations'] !== []
            ? 'render_source_only'
            : 'unmapped';
    }
}
unset($page);

// Filter only after acceptance metadata has been attached to each page.
// array_filter/array_values copy the rows, so computing these earlier would
// leave unmapped pages without acceptance_status and break JSON generation.
$mappedPages = array_values(array_filter(
    $pages,
    static fn (array $page): bool => $page['routes'] !== [],
));
$moduleAliasPages = array_values(array_filter(
    $pages,
    static fn (array $page): bool => isset($page['module_alias_of']),
));
$moduleAliasOnlyPages = array_values(array_filter(
    $moduleAliasPages,
    static fn (array $page): bool => $page['routes'] === [],
));
$legacyUnroutedPages = array_values(array_filter(
    $pages,
    static fn (array $page): bool => $page['acceptance_status'] === 'legacy_unrouted_module',
));
$unmappedPages = array_values(array_filter(
    $pages,
    static fn (array $page): bool => $page['routes'] === [],
));

ksort($pages);

$output = [
    'generated_at' => now()->toIso8601String(),
    'source_branch' => 'development',
    'scope_page_count' => count($pages),
    'mapped_page_count' => count($mappedPages),
    'unmapped_page_count' => count($unmappedPages),
    'module_alias_page_count' => count($moduleAliasPages),
    'module_alias_only_page_count' => count($moduleAliasOnlyPages),
    'legacy_unrouted_page_count' => count($legacyUnroutedPages),
    'route_mapping_count' => count($routeMappings),
    'unresolved_render_target_count' => count($unresolvedPageRenderTargets),
    'out_of_scope_render_target_count' => count($outOfScopeRenderTargets),
    'dynamic_page_render_prefix_count' => count($dynamicPageRenderPrefixes),
    'pages' => array_values($pages),
    'route_mappings' => $routeMappings,
    'unmapped_pages' => array_values(array_map(
        static fn (array $page): array => [
            'number' => $page['number'],
            'path' => $page['path'],
            'component' => $page['component'],
            'render_locations' => $page['render_locations'],
            'module_alias_of' => $page['module_alias_of'] ?? null,
            'acceptance_status' => $page['acceptance_status'],
        ],
        $unmappedPages,
    )),
    'legacy_unrouted_pages' => array_values(array_map(
        static fn (array $page): array => [
            'number' => $page['number'],
            'path' => $page['path'],
            'component' => $page['component'],
            'acceptance_status' => $page['acceptance_status'],
            'disposition' => 'legacy_module_not_rendered_by_the_current_home_route',
        ],
        $legacyUnroutedPages,
    )),
    'module_alias_only_pages' => array_values(array_map(
        static fn (array $page): array => [
            'number' => $page['number'],
            'path' => $page['path'],
            'component' => $page['component'],
            'module_alias_of' => $page['module_alias_of'],
            'canonical_route_count' => count($pages[$page['module_alias_of']]['routes']),
            'acceptance_status' => $page['acceptance_status'],
        ],
        $moduleAliasOnlyPages,
    )),
    'unresolved_render_targets' => $unresolvedPageRenderTargets,
    'out_of_scope_render_targets' => $outOfScopeRenderTargets,
    'dynamic_page_render_prefixes' => $dynamicPageRenderPrefixes,
];

$json = json_encode(
    $output,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
);

$outputPath = $root.'/runtime-page-route-inventory.json';

if (file_put_contents($outputPath, $json.PHP_EOL, LOCK_EX) === false) {
    throw new RuntimeException('Unable to write the runtime page-to-route inventory.');
}

fwrite(
    STDOUT,
    sprintf(
        "PAGE_SCOPE=%d; ROUTE_LINKED_PAGES=%d; MODULE_ALIAS_PAGES=%d; MODULE_ALIAS_ONLY_PAGES=%d; LEGACY_UNROUTED_PAGES=%d; UNMAPPED_PAGES=%d; ROUTE_LINKS=%d; OUT_OF_SCOPE_RENDER_TARGETS=%d; DYNAMIC_RENDER_PREFIXES=%d; UNRESOLVED_RENDER_TARGETS=%d\n",
        count($pages),
        count($mappedPages),
        count($moduleAliasPages),
        count($moduleAliasOnlyPages),
        count($legacyUnroutedPages),
        count($unmappedPages),
        count($routeMappings),
        count($outOfScopeRenderTargets),
        count($dynamicPageRenderPrefixes),
        count($unresolvedPageRenderTargets),
    ),
);

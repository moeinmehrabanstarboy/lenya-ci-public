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
            $unresolvedPageRenderTargets[] = [
                'component' => $component,
                'route' => $route->uri(),
                'action' => $route->getActionName(),
                'source_file' => $source['file'],
                'source_line_start' => $source['start'],
            ];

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
            'source_file' => $source['file'],
            'source_line_start' => $source['start'],
            'source_line_end' => $source['end'],
            'authorization_signals' => $authorizationSignals,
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

foreach ($pages as &$page) {
    $page['route_count'] = count($page['routes']);
    $page['render_location_count'] = count($page['render_locations']);
    $page['acceptance_status'] = $page['routes'] !== []
        ? 'route_linked'
        : ($page['render_locations'] !== [] ? 'render_source_only' : 'unmapped');
}
unset($page);

// Filter only after acceptance metadata has been attached to each page.
// array_filter/array_values copy the rows, so computing these earlier would
// leave unmapped pages without acceptance_status and break JSON generation.
$mappedPages = array_values(array_filter(
    $pages,
    static fn (array $page): bool => $page['routes'] !== [],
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
    'route_mapping_count' => count($routeMappings),
    'unresolved_render_target_count' => count($unresolvedPageRenderTargets),
    'pages' => array_values($pages),
    'route_mappings' => $routeMappings,
    'unmapped_pages' => array_values(array_map(
        static fn (array $page): array => [
            'number' => $page['number'],
            'path' => $page['path'],
            'component' => $page['component'],
            'render_locations' => $page['render_locations'],
            'acceptance_status' => $page['render_locations'] !== []
                ? 'render_source_only'
                : 'unmapped',
        ],
        $unmappedPages,
    )),
    'unresolved_render_targets' => $unresolvedPageRenderTargets,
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
        "PAGE_SCOPE=%d; ROUTE_LINKED_PAGES=%d; UNMAPPED_PAGES=%d; ROUTE_LINKS=%d; UNRESOLVED_RENDER_TARGETS=%d\n",
        count($pages),
        count($mappedPages),
        count($unmappedPages),
        count($routeMappings),
        count($unresolvedPageRenderTargets),
    ),
);

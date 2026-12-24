<?php

declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

$fixtureRoutes = [
    '/settings/profile',
    '/settings/appearance',
    '/settings/security',
    '/settings/avatar',
    '/settings/notifications',
];

if (is_string($path) && in_array(rtrim($path, '/') ?: '/', $fixtureRoutes, true)) {
    if (isset($_SERVER['HTTP_X_INERTIA'])) {
        http_response_code(409);
        header('X-Inertia-Location: ' . $path);

        return true;
    }

    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/fixture.html');

    return true;
}

return false;

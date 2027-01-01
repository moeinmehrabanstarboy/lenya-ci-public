<?php

declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($path === '/scanner-browser') {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/fixture.html');

    return true;
}

return false;

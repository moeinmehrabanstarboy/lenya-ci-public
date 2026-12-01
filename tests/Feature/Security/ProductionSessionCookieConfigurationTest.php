<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

class ProductionSessionCookieConfigurationTest extends TestCase
{
    public function test_production_session_cookie_remains_secure_when_env_flag_is_false(): void
    {
        $keys = ['APP_ENV', 'SESSION_SECURE_COOKIE', 'SESSION_HTTP_ONLY'];
        $previous = [];

        foreach ($keys as $key) {
            $previous[$key] = [
                'server_exists' => array_key_exists($key, $_SERVER),
                'server' => $_SERVER[$key] ?? null,
                'env_exists' => array_key_exists($key, $_ENV),
                'env' => $_ENV[$key] ?? null,
                'process' => getenv($key),
            ];
        }

        try {
            $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'production';
            $_SERVER['SESSION_SECURE_COOKIE'] = $_ENV['SESSION_SECURE_COOKIE'] = 'false';
            $_SERVER['SESSION_HTTP_ONLY'] = $_ENV['SESSION_HTTP_ONLY'] = 'false';
            putenv('APP_ENV=production');
            putenv('SESSION_SECURE_COOKIE=false');
            putenv('SESSION_HTTP_ONLY=false');

            $session = require base_path('config/session.php');
        } finally {
            foreach ($keys as $key) {
                if ($previous[$key]['server_exists']) {
                    $_SERVER[$key] = $previous[$key]['server'];
                } else {
                    unset($_SERVER[$key]);
                }

                if ($previous[$key]['env_exists']) {
                    $_ENV[$key] = $previous[$key]['env'];
                } else {
                    unset($_ENV[$key]);
                }

                if ($previous[$key]['process'] === false) {
                    putenv($key);
                } else {
                    putenv($key.'='.$previous[$key]['process']);
                }
            }
        }

        $this->assertTrue($session['secure']);
        $this->assertTrue($session['http_only']);
    }
}

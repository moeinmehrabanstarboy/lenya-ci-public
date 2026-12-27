<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\User;
use App\Services\PlatformAdmin\PlatformAdminAllowlistFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class PlatformAdminSetupCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $environmentDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->environmentDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'lenya-platform-admin-' . bin2hex(random_bytes(8));
        mkdir($this->environmentDirectory, 0777, true);
        file_put_contents(
            $this->environmentDirectory . DIRECTORY_SEPARATOR . '.env',
            "APP_ENV=testing\nGROWTH_PLATFORM_ADMIN_IDS=17,23\n",
        );

        $this->app->useEnvironmentPath($this->environmentDirectory);
        $this->app->loadEnvironmentFrom('.env');
    }

    protected function tearDown(): void
    {
        $environmentFile = $this->environmentDirectory . DIRECTORY_SEPARATOR . '.env';

        if (is_file($environmentFile)) {
            unlink($environmentFile);
        }

        if (is_dir($this->environmentDirectory)) {
            rmdir($this->environmentDirectory);
        }

        parent::tearDown();
    }

    public function test_setup_command_refuses_to_run_outside_local_and_testing_environments(): void
    {
        $environmentFile = $this->app->environmentFilePath();
        $originalContents = file_get_contents($environmentFile);
        $this->app->detectEnvironment(static fn (): string => 'production');

        $this->artisan('lenya:setup-platform-admin')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'admin@lenya.test']);
        $this->assertSame($originalContents, file_get_contents($environmentFile));
    }

    public function test_it_creates_the_primary_local_admin_and_preserves_existing_allowlist_ids(): void
    {
        $password = bin2hex(random_bytes(24));

        $this->artisan('lenya:setup-platform-admin')
            ->expectsQuestion('Password for the main local Lenya administrator', $password)
            ->assertExitCode(0);

        $admin = User::query()->where('email', 'admin@lenya.test')->firstOrFail();

        $this->assertSame('مدیر اصلی لنیا', $admin->name);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check($password, $admin->password));

        $environment = file_get_contents($this->app->environmentFilePath());
        $this->assertIsString($environment);
        $this->assertMatchesRegularExpression('/^GROWTH_PLATFORM_ADMIN_IDS="([0-9,]+)"$/m', $environment);

        preg_match('/^GROWTH_PLATFORM_ADMIN_IDS="([0-9,]+)"$/m', $environment, $matches);
        $configuredIds = array_map('intval', explode(',', $matches[1] ?? ''));

        $this->assertContains(17, $configuredIds);
        $this->assertContains(23, $configuredIds);
        $this->assertContains((int) $admin->getKey(), $configuredIds);
    }

    public function test_it_does_not_promote_or_modify_an_existing_non_admin_account(): void
    {
        config(['growth.platform_admin_ids' => []]);

        $existing = User::factory()->create([
            'name' => 'Existing account',
            'email' => 'admin@lenya.test',
            'password' => 'existing-password',
        ]);

        $this->artisan('lenya:setup-platform-admin', ['--email' => $existing->email])
            ->assertExitCode(1);

        $existing->refresh();
        $this->assertSame('Existing account', $existing->name);
        $this->assertTrue(Hash::check('existing-password', $existing->password));
        $this->assertStringContainsString('GROWTH_PLATFORM_ADMIN_IDS=17,23', file_get_contents($this->app->environmentFilePath()));
    }

    public function test_allowlist_writer_refuses_duplicate_environment_entries_without_writing(): void
    {
        $path = $this->app->environmentFilePath();
        $contents = "GROWTH_PLATFORM_ADMIN_IDS=17\nGROWTH_PLATFORM_ADMIN_IDS=23\n";
        file_put_contents($path, $contents);

        try {
            app(PlatformAdminAllowlistFile::class)->append(99, $path);
            $this->fail('Duplicate allowlist settings must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ambiguous', $exception->getMessage());
        }

        $this->assertSame($contents, file_get_contents($path));
    }

    public function test_allowlist_writer_refuses_malformed_existing_ids_without_writing(): void
    {
        $path = $this->app->environmentFilePath();
        $contents = "APP_ENV=testing\nGROWTH_PLATFORM_ADMIN_IDS=17,not-a-user-id\n";
        file_put_contents($path, $contents);

        try {
            app(PlatformAdminAllowlistFile::class)->append(99, $path, [17, 23]);
            $this->fail('Malformed allowlist values must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('non-numeric', $exception->getMessage());
        }

        $this->assertSame($contents, file_get_contents($path));
    }


    public function test_allowlist_writer_refuses_out_of_range_existing_and_configured_ids_without_writing(): void
    {
        $path = $this->app->environmentFilePath();
        $contents = "APP_ENV=testing\nGROWTH_PLATFORM_ADMIN_IDS=999999999999999999999999999999\n";
        file_put_contents($path, $contents);

        try {
            app(PlatformAdminAllowlistFile::class)->append(99, $path);
            $this->fail('Out-of-range existing IDs must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('out-of-range', $exception->getMessage());
        }

        $this->assertSame($contents, file_get_contents($path));

        file_put_contents($path, "APP_ENV=testing\nGROWTH_PLATFORM_ADMIN_IDS=17\n");
        $configuredContents = file_get_contents($path);

        try {
            app(PlatformAdminAllowlistFile::class)->append(99, $path, ['999999999999999999999999999999']);
            $this->fail('Out-of-range configured IDs must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('out-of-range', $exception->getMessage());
        }

        $this->assertSame($configuredContents, file_get_contents($path));
    }

    public function test_allowlist_writer_rejects_an_invalid_user_id_without_modifying_the_file(): void
    {
        $path = $this->app->environmentFilePath();
        $contents = file_get_contents($path);

        try {
            app(PlatformAdminAllowlistFile::class)->append(0, $path);
            $this->fail('Invalid platform administrator IDs must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('valid platform administrator', $exception->getMessage());
        }

        $this->assertSame($contents, file_get_contents($path));
    }

    public function test_allowlist_writer_refuses_a_missing_environment_file_without_creating_it(): void
    {
        $path = $this->environmentDirectory . DIRECTORY_SEPARATOR . 'missing.env';

        try {
            app(PlatformAdminAllowlistFile::class)->append(99, $path);
            $this->fail('A missing environment file must not be created implicitly.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('missing or not writable', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($path);
    }

    public function test_allowlist_writer_creates_a_missing_setting_and_deduplicates_configured_ids(): void
    {
        $path = $this->app->environmentFilePath();
        $contents = "APP_ENV=testing\n# Preserve this comment\n";
        file_put_contents($path, $contents);

        app(PlatformAdminAllowlistFile::class)->append(99, $path, [17, '23', 17]);

        $this->assertSame(
            $contents . 'GROWTH_PLATFORM_ADMIN_IDS="17,23,99"' . PHP_EOL,
            file_get_contents($path),
        );
    }

    public function test_growth_config_does_not_coerce_malformed_admin_ids_into_privileged_accounts(): void
    {
        $previousGetenv = getenv('GROWTH_PLATFORM_ADMIN_IDS');
        $previousEnv = $_ENV['GROWTH_PLATFORM_ADMIN_IDS'] ?? null;
        $previousServer = $_SERVER['GROWTH_PLATFORM_ADMIN_IDS'] ?? null;

        try {
            putenv('GROWTH_PLATFORM_ADMIN_IDS=17garbage,23,0,-1,999999999999999999999999');
            $_ENV['GROWTH_PLATFORM_ADMIN_IDS'] = '17garbage,23,0,-1,999999999999999999999999';
            $_SERVER['GROWTH_PLATFORM_ADMIN_IDS'] = '17garbage,23,0,-1,999999999999999999999999';

            $growth = require config_path('growth.php');

            $this->assertSame([23], $growth['platform_admin_ids']);
        } finally {
            if ($previousGetenv === false) {
                putenv('GROWTH_PLATFORM_ADMIN_IDS');
            } else {
                putenv('GROWTH_PLATFORM_ADMIN_IDS='.$previousGetenv);
            }

            if ($previousEnv === null) {
                unset($_ENV['GROWTH_PLATFORM_ADMIN_IDS']);
            } else {
                $_ENV['GROWTH_PLATFORM_ADMIN_IDS'] = $previousEnv;
            }

            if ($previousServer === null) {
                unset($_SERVER['GROWTH_PLATFORM_ADMIN_IDS']);
            } else {
                $_SERVER['GROWTH_PLATFORM_ADMIN_IDS'] = $previousServer;
            }
        }
    }


}

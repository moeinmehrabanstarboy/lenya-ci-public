<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PlatformAdmin\PlatformAdminAllowlistFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class SetupLocalPlatformAdmin extends Command
{
    protected $signature = 'lenya:setup-platform-admin {--email=admin@lenya.test : Email for the local primary Lenya administrator}';

    protected $description = 'Create the local primary Lenya platform administrator and grant platform-level access';

    public function handle(PlatformAdminAllowlistFile $allowlist): int
    {
        if (! in_array(app()->environment(), ['local', 'testing'], true)) {
            $this->error('This command is restricted to local/testing environments.');

            return self::FAILURE;
        }

        $email = Str::lower(trim((string) $this->option('email')));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || ! Str::endsWith($email, '@lenya.test')) {
            $this->error('Use a valid local administrator email ending in @lenya.test.');

            return self::FAILURE;
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null) {
            $allowedIds = config('growth.platform_admin_ids', []);

            if (is_array($allowedIds) && in_array((int) $existing->getKey(), $allowedIds, true)) {
                $this->info("The platform administrator account [{$email}] is already configured.");
                $this->line('No password, account, or allowlist values were changed.');

                return self::SUCCESS;
            }

            $this->error("An account already uses [{$email}]. It was not promoted or modified.");
            $this->line('Choose another local email or inspect the existing account before changing its access.');

            return self::FAILURE;
        }

        $environmentFilePath = app()->environmentFilePath();

        if (! is_file($environmentFilePath) || ! is_writable($environmentFilePath)) {
            $this->error('The application environment file is missing or not writable; no account was created.');

            return self::FAILURE;
        }

        if (! $this->input->isInteractive()) {
            $this->error('Run this command interactively so the administrator password can be entered through a hidden prompt.');

            return self::FAILURE;
        }

        $password = $this->secret('Password for the main local Lenya administrator');

        if (! is_string($password) || mb_strlen($password) < 8) {
            $this->error('The administrator password must contain at least 8 characters. No account was created.');

            return self::FAILURE;
        }

        try {
            $admin = DB::transaction(function () use ($email, $password, $environmentFilePath, $allowlist): User {
                $user = User::query()->create([
                    'name' => 'مدیر اصلی لنیا',
                    'email' => $email,
                    'password' => $password,
                ]);

                $user->forceFill(['email_verified_at' => now()])->save();

                $allowlist->append(
                    (int) $user->getKey(),
                    $environmentFilePath,
                    config('growth.platform_admin_ids', []),
                );

                return $user;
            }, 3);
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Platform administrator setup failed. Database changes were rolled back; inspect the application log for non-secret error details.');

            return self::FAILURE;
        }

        Artisan::call('config:clear');

        $this->newLine();
        $this->info('The primary Lenya platform administrator was created.');
        $this->line('Account title: مدیر اصلی لنیا');
        $this->line('Login email: ' . $admin->email);
        $this->line('User ID: ' . $admin->getKey());
        $this->line('Platform access was added to GROWTH_PLATFORM_ADMIN_IDS in the local environment file.');
        $this->line('Dashboard: /admin');
        $this->comment('Local/testing account only. The requested initial numeric password is not suitable for a public or production environment; replace it before any deployment.');

        return self::SUCCESS;
    }
}

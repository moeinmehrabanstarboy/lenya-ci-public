<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ResetLocalBusinessCohortPasswords extends Command
{
    protected $signature = 'lenya:reset-business-cohort-passwords {--password= : New password for the 30 local business cohort accounts}';

    protected $description = 'Reset passwords for the exact 30 local business cohort accounts without recreating users or workspaces';

    public function handle(): int
    {
        if (! in_array(app()->environment(), ['local', 'testing'], true)) {
            $this->error('This command is restricted to local/testing environments.');

            return self::FAILURE;
        }

        $password = $this->option('password');

        if (! is_string($password) || $password === '') {
            if (! $this->input->isInteractive()) {
                $this->error('Pass --password or run the command interactively to enter it securely.');

                return self::FAILURE;
            }

            $password = $this->secret('New password for the 30 local business cohort accounts');
        }

        if (! is_string($password) || mb_strlen($password) < 8) {
            $this->error('The review password must contain at least 8 characters.');

            return self::FAILURE;
        }

        $emails = [];

        for ($index = 1; $index <= 10; $index++) {
            $number = str_pad((string) $index, 2, '0', STR_PAD_LEFT);
            $emails[] = "review.business.{$number}@lenya.test";
            $emails[] = "review.member.{$number}@lenya.test";
            $emails[] = "review.employee.{$number}@lenya.test";
        }

        $users = User::query()
            ->whereIn('email', $emails)
            ->get()
            ->keyBy('email');

        $missing = array_values(array_diff($emails, $users->keys()->all()));

        if ($missing !== [] || $users->count() !== 30) {
            $this->error('Password reset was not started because all 30 cohort accounts are not present.');
            $this->line('Missing cohort accounts: '.count($missing));
            foreach ($missing as $email) {
                $this->line(' - '.$email);
            }

            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($emails, $users, $password): void {
                foreach ($emails as $email) {
                    $user = $users->get($email);

                    if (! $user instanceof User) {
                        throw new RuntimeException("Cohort account [{$email}] became unavailable during password reset.");
                    }

                    // The User model's hashed password cast handles hashing.
                    // Rotate the remember token so old remember-me cookies stop working.
                    $user->forceFill([
                        'password' => $password,
                        'remember_token' => Str::random(60),
                    ])->save();
                }
            }, 3);
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('Password reset failed; database changes were rolled back.');

            return self::FAILURE;
        }

        $this->info('Password reset completed for all 30 local business cohort accounts.');
        $this->info('No users, workspaces, organizations, branches, subscriptions or memberships were recreated or deleted.');
        $this->info('The new password is intentionally not printed.');
        $this->comment('Local review accounts only. Do not use this shared password in a public or production environment.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ResetLocalBusinessCohortPasswords extends Command
{
    protected $signature = 'lenya:reset-business-cohort-passwords {--email= : Optional exact email of one local cohort account} {--password= : New password for the requested local cohort account(s)}';

    protected $description = 'Reset one or all local business cohort account passwords without recreating users or workspaces';

    public function handle(): int
    {
        if (! in_array(app()->environment(), ['local', 'testing'], true)) {
            $this->error('This command is restricted to local/testing environments.');

            return self::FAILURE;
        }

        $requestedEmail = $this->option('email');

        if (is_string($requestedEmail) && trim($requestedEmail) !== '') {
            $requestedEmail = Str::lower(trim($requestedEmail));

            if (preg_match('/\Areview\.(?:business|member|employee)\.(?:0[1-9]|10)@lenya\.test\z/', $requestedEmail) !== 1) {
                $this->error('Only an exact local cohort email can be reset (for example: review.business.01@lenya.test).');

                return self::FAILURE;
            }
        } else {
            $requestedEmail = null;
        }

        $password = $this->option('password');

        if (! is_string($password) || $password === '') {
            if (! $this->input->isInteractive()) {
                $this->error('Pass --password or run the command interactively to enter it securely.');

                return self::FAILURE;
            }

            $password = $this->secret($requestedEmail !== null
                ? 'New password for the selected local business cohort account'
                : 'New password for all 30 local business cohort accounts');
        }

        if (! is_string($password) || mb_strlen($password) < 8) {
            $this->error('The review password must contain at least 8 characters.');

            return self::FAILURE;
        }

        if ($requestedEmail !== null) {
            $emails = [$requestedEmail];
        } else {
            $emails = [];

            for ($index = 1; $index <= 10; $index++) {
                $number = str_pad((string) $index, 2, '0', STR_PAD_LEFT);
                $emails[] = "review.business.{$number}@lenya.test";
                $emails[] = "review.member.{$number}@lenya.test";
                $emails[] = "review.employee.{$number}@lenya.test";
            }
        }

        $users = User::query()
            ->whereIn('email', $emails)
            ->get()
            ->keyBy('email');

        $missing = array_values(array_diff($emails, $users->keys()->all()));

        if ($missing !== [] || $users->count() !== count($emails)) {
            $this->error('Password reset was not started because the requested cohort account set is incomplete.');
            foreach ($missing as $email) {
                $this->line(' - '.$email);
            }
            $this->line('If this account has not been created, run lenya:seed-business-cohort first.');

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

        $targetDescription = count($emails) === 1
            ? "local business account [{$emails[0]}]"
            : 'all 30 local business cohort accounts';
        $this->info("Password reset completed for {$targetDescription}.");
        $this->info('No users, workspaces, organizations, branches, subscriptions or memberships were recreated or deleted.');
        $this->info('The new password is intentionally not printed.');
        $this->comment('Local review accounts only. Do not use this shared password in a public or production environment.');

        return self::SUCCESS;
    }
}

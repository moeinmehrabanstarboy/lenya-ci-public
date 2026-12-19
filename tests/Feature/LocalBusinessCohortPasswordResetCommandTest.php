<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class LocalBusinessCohortPasswordResetCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_resets_only_the_complete_business_cohort_and_the_new_password_authenticates(): void
    {
        $password = bin2hex(random_bytes(24));
        $emails = $this->cohortEmails();

        foreach ($emails as $email) {
            User::factory()->create([
                'email' => $email,
                'password' => 'previous-password',
            ]);
        }

        $oldRememberTokens = User::query()
            ->whereIn('email', $emails)
            ->pluck('remember_token', 'email');

        $commandOutput = new BufferedOutput;
        $exitCode = Artisan::call('lenya:reset-business-cohort-passwords', [
            '--password' => $password,
        ], $commandOutput);

        $output = $commandOutput->fetch();
        $this->assertSame(0, $exitCode, $output);
        $this->assertStringNotContainsString($password, $output);
        $this->assertStringContainsString('all 30', $output);
        $this->assertSame(30, User::query()->whereIn('email', $emails)->count());

        foreach ($emails as $email) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertTrue(Hash::check($password, $user->password));
            $this->assertNotSame($oldRememberTokens[$email], $user->remember_token);
        }

        $ownerEmail = 'review.business.01@lenya.test';
        $response = $this->post(route('login.store'), [
            'email' => $ownerEmail,
            'password' => $password,
        ]);

        $this->assertAuthenticatedAs(User::query()->where('email', $ownerEmail)->firstOrFail());
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_it_can_reset_one_existing_cohort_account_without_touching_other_accounts(): void
    {
        $password = bin2hex(random_bytes(24));
        $target = User::factory()->create([
            'email' => 'review.business.01@lenya.test',
            'password' => 'target-old-password',
            'remember_token' => 'target-old-token',
        ]);
        $other = User::factory()->create([
            'email' => 'review.member.01@lenya.test',
            'password' => 'other-old-password',
            'remember_token' => 'other-old-token',
        ]);

        $commandOutput = new BufferedOutput;
        $exitCode = Artisan::call('lenya:reset-business-cohort-passwords', [
            '--email' => $target->email,
            '--password' => $password,
        ], $commandOutput);

        $output = $commandOutput->fetch();
        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString($target->email, $output);
        $this->assertStringNotContainsString($password, $output);

        $target->refresh();
        $other->refresh();
        $this->assertTrue(Hash::check($password, $target->password));
        $this->assertNotSame('target-old-token', $target->remember_token);
        $this->assertTrue(Hash::check('other-old-password', $other->password));
        $this->assertSame('other-old-token', $other->remember_token);
    }

    public function test_it_rejects_an_email_outside_the_local_cohort(): void
    {
        $password = bin2hex(random_bytes(24));
        $user = User::factory()->create([
            'email' => 'unrelated.user@lenya.test',
            'password' => 'unchanged-password',
            'remember_token' => 'unchanged-token',
        ]);

        $commandOutput = new BufferedOutput;
        $exitCode = Artisan::call('lenya:reset-business-cohort-passwords', [
            '--email' => $user->email,
            '--password' => $password,
        ], $commandOutput);

        $output = $commandOutput->fetch();
        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('Only an exact local cohort email', $output);
        $this->assertStringNotContainsString($password, $output);

        $user->refresh();
        $this->assertTrue(Hash::check('unchanged-password', $user->password));
        $this->assertSame('unchanged-token', $user->remember_token);
    }

    public function test_it_reports_a_missing_single_account_without_modifying_other_users(): void
    {
        $password = bin2hex(random_bytes(24));
        $other = User::factory()->create([
            'email' => 'review.member.01@lenya.test',
            'password' => 'other-old-password',
            'remember_token' => 'other-old-token',
        ]);

        $commandOutput = new BufferedOutput;
        $exitCode = Artisan::call('lenya:reset-business-cohort-passwords', [
            '--email' => 'review.business.01@lenya.test',
            '--password' => $password,
        ], $commandOutput);

        $output = $commandOutput->fetch();
        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('lenya:seed-business-cohort', $output);
        $this->assertStringNotContainsString($password, $output);

        $other->refresh();
        $this->assertTrue(Hash::check('other-old-password', $other->password));
        $this->assertSame('other-old-token', $other->remember_token);
    }

    public function test_it_refuses_to_change_any_password_when_one_or_more_cohort_accounts_are_missing(): void
    {
        $emails = $this->cohortEmails();

        foreach (array_slice($emails, 0, 29) as $email) {
            User::factory()->create([
                'email' => $email,
                'password' => 'previous-password',
            ]);
        }

        $password = bin2hex(random_bytes(24));
        $commandOutput = new BufferedOutput;
        $exitCode = Artisan::call('lenya:reset-business-cohort-passwords', [
            '--password' => $password,
        ], $commandOutput);

        $output = $commandOutput->fetch();
        $this->assertSame(1, $exitCode);
        $this->assertStringNotContainsString($password, $output);

        foreach (array_slice($emails, 0, 29) as $email) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertTrue(Hash::check('previous-password', $user->password));
        }
    }

    /**
     * @return list<string>
     */
    private function cohortEmails(): array
    {
        $emails = [];

        for ($index = 1; $index <= 10; $index++) {
            $number = str_pad((string) $index, 2, '0', STR_PAD_LEFT);
            $emails[] = "review.business.{$number}@lenya.test";
            $emails[] = "review.member.{$number}@lenya.test";
            $emails[] = "review.employee.{$number}@lenya.test";
        }

        return $emails;
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class LocalBusinessCohortPasswordResetCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_resets_only_the_complete_business_cohort_and_the_new_password_authenticates(): void
    {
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

        $exitCode = Artisan::call('lenya:reset-business-cohort-passwords', [
            '--password' => '12345678',
        ]);

        $this->assertSame(0, $exitCode, Artisan::output());
        $output = Artisan::output();
        $this->assertStringNotContainsString('12345678', $output);
        $this->assertStringContainsString('all 30', $output);
        $this->assertSame(30, User::query()->whereIn('email', $emails)->count());

        foreach ($emails as $email) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertTrue(Hash::check('12345678', $user->password));
            $this->assertNotSame($oldRememberTokens[$email], $user->remember_token);
        }

        $ownerEmail = 'review.business.01@lenya.test';
        $response = $this->post(route('login.store'), [
            'email' => $ownerEmail,
            'password' => '12345678',
        ]);

        $this->assertAuthenticatedAs(User::query()->where('email', $ownerEmail)->firstOrFail());
        $response->assertRedirect(route('dashboard', absolute: false));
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

        $exitCode = Artisan::call('lenya:reset-business-cohort-passwords', [
            '--password' => '12345678',
        ]);

        $this->assertSame(1, $exitCode);
        $this->assertStringNotContainsString('12345678', Artisan::output());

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

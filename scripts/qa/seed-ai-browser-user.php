<?php

use App\\Models\\User;
use Illuminate\\Contracts\\Console\\Kernel;
use Illuminate\\Support\\Facades\\Hash;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$email = (string) env('AI_BROWSER_QA_EMAIL', 'assistant4-browser@example.test');
$password = (string) env('AI_BROWSER_QA_PASSWORD', 'browser-qa-only-password');

$user = User::query()->where('email', $email)->first();

if (! $user) {
    $user = User::factory()->create([
        'name' => 'Lenya AI Browser QA',
        'email' => $email,
        'password' => Hash::make($password),
        'email_verified_at' => now(),
    ]);
}

fwrite(STDOUT, "AI browser QA user is ready.\n");

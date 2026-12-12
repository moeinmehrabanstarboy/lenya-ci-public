<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (
    ! in_array(app()->environment(), ['local', 'testing', 'staging'], true)
    || ! filter_var(env('AI_LOAD_TEST_SEED_ENABLED', false), FILTER_VALIDATE_BOOL)
) {
    throw new RuntimeException(
        'AI load-test identities may only be seeded in local/testing/staging with AI_LOAD_TEST_SEED_ENABLED=true.',
    );
}

$count = (int) env('AI_LOAD_TEST_USER_COUNT', 1000);
$password = (string) env('AI_LOAD_TEST_PASSWORD', '');

if ($count < 1 || $count > 1000) {
    throw new InvalidArgumentException('AI_LOAD_TEST_USER_COUNT must be between 1 and 1000.');
}

if (mb_strlen($password, 'UTF-8') < 24) {
    throw new InvalidArgumentException('AI_LOAD_TEST_PASSWORD must contain at least 24 characters.');
}

$emailPrefix = 'lenya-ai-load-';
$domain = 'example.test';
$created = 0;

DB::transaction(function () use ($count, $password, $emailPrefix, $domain, &$created): void {
    for ($index = 1; $index <= $count; $index++) {
        $suffix = str_pad((string) $index, 4, '0', STR_PAD_LEFT);
        $email = $emailPrefix.$suffix.'@'.$domain;

        if (User::query()->where('email', $email)->exists()) {
            throw new RuntimeException(
                'Refusing to overwrite an existing account. Remove only previously verified load-test identities before reseeding: '.$email,
            );
        }

        $user = new User;
        $user->forceFill([
            'name' => 'Lenya AI Load Test '.$suffix,
            'email' => $email,
            'password' => Hash::make($password.':'.$suffix),
            'email_verified_at' => now(),
        ])->save();

        $created++;
    }
});

fwrite(STDOUT, sprintf(
    "AI load-test identities created: %d\\n",
    $created,
));
fwrite(STDOUT, "No Tenant, Workspace, or business data was created.\n");

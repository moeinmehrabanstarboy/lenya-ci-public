<?php

use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;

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
} else {
    $user->forceFill([
        'password' => Hash::make($password),
        'email_verified_at' => $user->email_verified_at ?? now(),
    ])->save();
}

$tenant = app(ProvisionPersonalTenant::class)->execute($user);
$growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
$tenant->subscription()->firstOrFail()->update([
    'plan_id' => $growthPlan->getKey(),
]);

app(CurrentTenant::class)->set($tenant);

$workspace = Workspace::query()
    ->where('tenant_id', $tenant->getKey())
    ->where('slug', 'ai-browser-qa-retail')
    ->first();

if (! $workspace) {
    $workspace = app(CreateBusinessWorkspace::class)->execute(
        $user,
        ['name' => 'فضای کاری آزمون هوش مصنوعی'],
        [
            'name' => 'مجموعه آزمون هوش مصنوعی',
            'business_type' => 'retail',
            'currency' => 'IRR',
        ],
    );
}

if ((int) $workspace->tenant_id !== (int) $tenant->getKey()) {
    throw new RuntimeException('The browser QA workspace is outside the seeded tenant.');
}

$workspaceId = (int) $workspace->getKey();
$githubEnv = getenv('GITHUB_ENV');

if (is_string($githubEnv) && $githubEnv !== '') {
    file_put_contents(
        $githubEnv,
        "AI_BROWSER_QA_WORKSPACE_ID={$workspaceId}".PHP_EOL,
        FILE_APPEND | LOCK_EX,
    );
}

fwrite(STDOUT, "AI browser QA user and business workspace are ready.\n");
fwrite(STDOUT, "AI_BROWSER_QA_WORKSPACE_ID={$workspaceId}\n");

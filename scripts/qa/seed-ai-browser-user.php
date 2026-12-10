<?php

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Subscriptions\ChangeSubscriptionPlan;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('testing') || ! filter_var(env('AI_BROWSER_QA', false), FILTER_VALIDATE_BOOL)) {
    throw new RuntimeException('The AI browser QA seed is restricted to APP_ENV=testing with AI_BROWSER_QA=true.');
}

$email = (string) env('AI_BROWSER_QA_EMAIL', 'assistant4-browser@example.test');
$password = (string) env('AI_BROWSER_QA_PASSWORD', 'browser-qa-only-password');

$user = User::query()->firstOrNew(['email' => $email]);
$user->forceFill([
    'name' => 'Lenya AI Browser QA',
    'password' => Hash::make($password),
    'email_verified_at' => $user->email_verified_at ?? now(),
])->save();

$tenantId = DB::table('tenant_user')
    ->where('user_id', $user->getKey())
    ->where('role', 'owner')
    ->orderBy('tenant_id')
    ->value('tenant_id');

$tenant = $tenantId ? Tenant::query()->find($tenantId) : null;

if (! $tenant) {
    $tenant = app(ProvisionPersonalTenant::class)->execute($user);
}

app(CurrentTenant::class)->set($tenant);

$businessPlan = Plan::query()->where('code', 'business')->where('is_active', true)->firstOrFail();
app(ChangeSubscriptionPlan::class)->execute($tenant, (int) $businessPlan->getKey(), $user);

$workspace = Workspace::query()
    ->where('tenant_id', $tenant->getKey())
    ->where('slug', 'lenya-ai-browser-qa-workspace')
    ->first();

if (! $workspace) {
    $workspace = app(CreateBusinessWorkspace::class)->execute(
        $user,
        ['name' => 'Lenya AI Browser QA Workspace'],
        [
            'name' => 'Lenya AI Browser QA Organization',
            'business_type' => 'retail',
            'currency' => 'IRR',
        ],
    );
}

if ((int) $workspace->tenant_id !== (int) $tenant->getKey()
    || ! $workspace->users()->whereKey($user->getKey())->exists()) {
    throw new RuntimeException('The browser QA workspace is outside the seeded owner membership.');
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

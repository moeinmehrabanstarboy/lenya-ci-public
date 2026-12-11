<?php

declare(strict_types=1);

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;

[
    $tenantId,
    $actorId,
    $workspaceId,
    $actionPublicId,
    $snapshotHash,
    $barrierPath,
    $diagnosticsPath,
] = array_slice($argv, 1);

$diagnose = static function (string $message) use ($diagnosticsPath): void {
    file_put_contents($diagnosticsPath, $message.PHP_EOL, FILE_APPEND | LOCK_EX);
};

try {
    $root = dirname(__DIR__, 2);
    require $root.'/vendor/autoload.php';

    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $app->register(ActionsServiceProvider::class);

    $tenant = Tenant::query()->findOrFail((int) $tenantId);
    $actor = User::query()->findOrFail((int) $actorId);

    app(CurrentTenant::class)->set($tenant);

    $workspace = Workspace::query()
        ->where('tenant_id', $tenant->getKey())
        ->findOrFail((int) $workspaceId);
    app(CurrentWorkspace::class)->set($workspace);

    $readyPath = $barrierPath.DIRECTORY_SEPARATOR.getmypid().'.ready';

    if (file_put_contents($readyPath, 'ready', LOCK_EX) === false) {
        throw new RuntimeException('Could not create the AI action worker readiness marker.');
    }

    $deadline = microtime(true) + 30;

    do {
        $readyFiles = glob($barrierPath.DIRECTORY_SEPARATOR.'*.ready');
        $ready = is_array($readyFiles) ? count($readyFiles) : 0;

        if ($ready >= (int) getenv('LENYA_AI_ACTION_WORKER_COUNT')) {
            break;
        }

        usleep(10_000);
    } while (microtime(true) < $deadline);

    if ($ready < (int) getenv('LENYA_AI_ACTION_WORKER_COUNT')) {
        throw new RuntimeException('Timed out waiting for concurrent AI action workers.');
    }

    $action = app(ActionLifecycleService::class)->execute(
        (string) $actionPublicId,
        (string) $snapshotHash,
        [
            'user' => $actor,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => (string) Str::uuid(),
        ],
    );

    $diagnose('SUCCESS:'.json_encode([
        'status' => $action->status,
        'result' => $action->result,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
} catch (Throwable $exception) {
    $diagnose(
        'UNEXPECTED_ERROR: '.get_class($exception).': '.$exception->getMessage().PHP_EOL.
        $exception->getTraceAsString(),
    );

    exit(1);
}

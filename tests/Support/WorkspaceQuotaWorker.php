<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

[$tenantId, $userId, $workspaceId, $jobJson, $barrierPath, $diagnosticsPath] = array_slice($argv, 1);

$diagnose = static function (string $message) use ($diagnosticsPath): void {
    file_put_contents(
        $diagnosticsPath,
        $message.PHP_EOL,
        FILE_APPEND | LOCK_EX,
    );
};

try {
    $root = dirname(__DIR__, 2);
    require $root.'/vendor/autoload.php';

    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    $tenant = Tenant::query()->findOrFail((int) $tenantId);
    app(CurrentTenant::class)->set($tenant);

    $actor = User::query()->findOrFail((int) $userId);
    $workspace = Workspace::query()
        ->where('tenant_id', $tenant->getKey())
        ->findOrFail((int) $workspaceId);
    $job = json_decode($jobJson, true, 512, JSON_THROW_ON_ERROR);

    $readyPath = $barrierPath.DIRECTORY_SEPARATOR.getmypid().'.ready';

    if (file_put_contents($readyPath, 'ready', LOCK_EX) === false) {
        throw new RuntimeException('Could not create the quota worker readiness marker.');
    }

    $deadline = microtime(true) + 30;

    do {
        $readyFiles = glob($barrierPath.DIRECTORY_SEPARATOR.'*.ready');
        $ready = is_array($readyFiles) ? count($readyFiles) : 0;

        if ($ready >= (int) getenv('LENYA_QUOTA_WORKER_COUNT')) {
            break;
        }

        usleep(10000);
    } while (microtime(true) < $deadline);

    if ($ready < (int) getenv('LENYA_QUOTA_WORKER_COUNT')) {
        throw new RuntimeException('Timed out waiting for concurrent quota workers.');
    }

    match ($job['scenario'] ?? null) {
        'member' => app(ManageWorkspaceMembers::class)->add(
            $workspace,
            $tenant,
            $actor,
            (string) $job['email'],
            'member',
        ),
        'branch' => app(CreateBranch::class)->execute(
            $workspace,
            $actor,
            $job['branch'],
        ),
        default => throw new InvalidArgumentException('Unknown quota concurrency scenario.'),
    };

    $diagnose('SUCCESS');
} catch (ValidationException $exception) {
    if (array_key_exists('plan', $exception->errors())) {
        $diagnose('QUOTA_REJECTED');

        exit(0);
    }

    $diagnose(
        'UNEXPECTED_ERROR: '.get_class($exception).': '.$exception->getMessage()
    );

    exit(1);
} catch (Throwable $exception) {
    $diagnose(
        'UNEXPECTED_ERROR: '.get_class($exception).': '.$exception->getMessage().PHP_EOL.
        $exception->getTraceAsString(),
    );

    exit(1);
}

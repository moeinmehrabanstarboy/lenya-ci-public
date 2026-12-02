<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Workspaces\UpdateBranch;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Contracts\Console\Kernel;

[$tenantId, $userId, $branchId, $barrierPath, $diagnosticsPath] = array_slice($argv, 1);

$diagnose = static function (string $message) use ($diagnosticsPath): void {
    file_put_contents(
        $diagnosticsPath,
        $message.PHP_EOL,
        FILE_APPEND | LOCK_EX,
    );
};

try {
    $root = dirname(__DIR__, 2);

    $diagnose('Worker booting.');
    require $root.'/vendor/autoload.php';

    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    $diagnose('Application bootstrapped.');

    $tenant = Tenant::query()->findOrFail((int) $tenantId);
    app(CurrentTenant::class)->set($tenant);

    $diagnose('Tenant context loaded.');

    $barrier = fopen($barrierPath, 'c+');

    if (! $barrier) {
        throw new RuntimeException('Could not open concurrency barrier.');
    }

    flock($barrier, LOCK_EX);
    rewind($barrier);
    $ready = (int) stream_get_contents($barrier);
    rewind($barrier);
    ftruncate($barrier, 0);
    fwrite($barrier, (string) ($ready + 1));
    fflush($barrier);
    flock($barrier, LOCK_UN);
    fclose($barrier);

    $diagnose('Worker reached concurrency barrier.');

    $deadline = microtime(true) + 20;

    do {
        $ready = (int) trim((string) file_get_contents($barrierPath));

        if ($ready >= (int) getenv('LENYA_BRANCH_WORKER_COUNT')) {
            break;
        }

        usleep(10000);
    } while (microtime(true) < $deadline);

    if ($ready < (int) getenv('LENYA_BRANCH_WORKER_COUNT')) {
        throw new RuntimeException('Timed out waiting for concurrent workers.');
    }

    $diagnose('All workers released from barrier.');

    $branch = Branch::query()->findOrFail((int) $branchId);
    $user = User::query()->findOrFail((int) $userId);

    app(UpdateBranch::class)->execute($branch, $user, ['is_main' => true]);

    $diagnose('Successfully promoted branch '.$branchId.'.');
} catch (Throwable $exception) {
    $diagnose(
        get_class($exception).': '.$exception->getMessage().PHP_EOL.
        $exception->getTraceAsString(),
    );

    exit(1);
}

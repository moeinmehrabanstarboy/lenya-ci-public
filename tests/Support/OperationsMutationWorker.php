<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Operations\SharedOperationsService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

[$scenario, $tenantId, $userId, $workspaceId, $payloadJson, $barrierPath, $diagnosticsPath] = array_slice($argv, 1);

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
    $actor = User::query()->findOrFail((int) $userId);
    $workspace = Workspace::query()->where('tenant_id', $tenant->getKey())
        ->findOrFail((int) $workspaceId);
    $payload = json_decode($payloadJson, true, 512, JSON_THROW_ON_ERROR);

    app(CurrentTenant::class)->set($tenant);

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

    $deadline = microtime(true) + 30;

    do {
        $ready = (int) trim((string) file_get_contents($barrierPath));

        if ($ready >= (int) getenv('LENYA_OPERATIONS_WORKER_COUNT')) {
            break;
        }

        usleep(10000);
    } while (microtime(true) < $deadline);

    if ($ready < (int) getenv('LENYA_OPERATIONS_WORKER_COUNT')) {
        throw new RuntimeException('Timed out waiting for concurrent workers.');
    }

    match ($scenario) {
        'inventory' => app(SharedOperationsService::class)->adjustInventory(
            (int) $workspaceId,
            $actor,
            $payload,
        ),
        'cash' => app(SharedOperationsService::class)->cashMovement(
            (int) $workspaceId,
            (int) $payload['shift_id'],
            $actor,
            $payload['movement'],
        ),
        'transaction' => app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $actor,
            $payload,
        ),
        default => throw new InvalidArgumentException('Unknown operations concurrency scenario.'),
    };

    $diagnose('SUCCESS');
} catch (ValidationException|QueryException $exception) {
    $diagnose('EXPECTED_CONFLICT: '.get_class($exception).' '.$exception->getMessage());
} catch (Throwable $exception) {
    $diagnose(
        'UNEXPECTED_ERROR: '.get_class($exception).': '.$exception->getMessage().PHP_EOL.
        $exception->getTraceAsString(),
    );

    exit(1);
}

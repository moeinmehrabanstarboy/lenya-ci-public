<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\WorkspaceCommerceSettlementService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

[$tenantId, $userId, $workspaceId, $batchId, $bankTransactionId, $barrierPath, $diagnosticsPath] = array_slice($argv, 1);

$diagnose = static function (string $message) use ($diagnosticsPath): void {
    file_put_contents($diagnosticsPath, $message.PHP_EOL, FILE_APPEND | LOCK_EX);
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

    $readyPath = $barrierPath.DIRECTORY_SEPARATOR.getmypid().'.ready';
    if (file_put_contents($readyPath, 'ready', LOCK_EX) === false) {
        throw new RuntimeException('Could not create the settlement worker readiness marker.');
    }

    $deadline = microtime(true) + 30;
    do {
        $readyFiles = glob($barrierPath.DIRECTORY_SEPARATOR.'*.ready');
        $ready = is_array($readyFiles) ? count($readyFiles) : 0;

        if ($ready >= (int) getenv('LENYA_SETTLEMENT_WORKER_COUNT')) {
            break;
        }

        usleep(10000);
    } while (microtime(true) < $deadline);

    if ($ready < (int) getenv('LENYA_SETTLEMENT_WORKER_COUNT')) {
        throw new RuntimeException('Timed out waiting for concurrent settlement workers.');
    }

    app(WorkspaceCommerceSettlementService::class)->linkBankPayout(
        (int) $workspace->getKey(),
        (int) $batchId,
        (int) $bankTransactionId,
        $actor,
    );

    $diagnose('SUCCESS');
} catch (ValidationException $exception) {
    if (array_key_exists('bank_transaction_id', $exception->errors())) {
        $diagnose('CONFLICT');

        exit(0);
    }

    $diagnose('UNEXPECTED_ERROR: '.get_class($exception).': '.$exception->getMessage());

    exit(1);
} catch (Throwable $exception) {
    $diagnose(
        'UNEXPECTED_ERROR: '.get_class($exception).': '.$exception->getMessage().PHP_EOL.
        $exception->getTraceAsString(),
    );

    exit(1);
}

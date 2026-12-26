<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\CloseFinancialAccountingPeriod;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\RecordFinancialTransaction;
use App\Services\Financial\WorkspaceCommerceSettlementService;
use App\Services\Manufacturing\ManufacturingService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Procurement\WorkspaceProcurementService;
use App\Services\Projects\ProjectAccountingService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Contracts\Console\Kernel;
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
    app(CurrentTenant::class)->set($tenant);

    $actor = User::query()->findOrFail((int) $userId);
    $workspace = Workspace::query()->where('tenant_id', $tenant->getKey())
        ->findOrFail((int) $workspaceId);
    $payload = json_decode($payloadJson, true, 512, JSON_THROW_ON_ERROR);

    $readyPath = $barrierPath.DIRECTORY_SEPARATOR.getmypid().'.ready';

    if (file_put_contents($readyPath, 'ready', LOCK_EX) === false) {
        throw new RuntimeException('Could not create the worker readiness marker.');
    }

    $deadline = microtime(true) + 30;

    do {
        $readyFiles = glob($barrierPath.DIRECTORY_SEPARATOR.'*.ready');
        $ready = is_array($readyFiles) ? count($readyFiles) : 0;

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
        'cash-close' => app(SharedOperationsService::class)->closeShift(
            (int) $workspaceId,
            (int) $payload['shift_id'],
            $actor,
            $payload['closing'],
        ),
        'transaction' => app(RecordFinancialTransaction::class)->execute(
            $workspace,
            $actor,
            $payload,
        ),
        'accounting-period-close' => app(CloseFinancialAccountingPeriod::class)->execute(
            $workspace,
            $actor,
            $payload,
        ),
        'payable-payment' => app(FinancialDocumentService::class)->payPayable(
            (int) $workspaceId,
            (int) $payload['payable_id'],
            $actor,
            $payload['payment'],
        ),
        'receivable-payment' => app(FinancialDocumentService::class)->receiveReceivable(
            (int) $workspaceId,
            (int) $payload['receivable_id'],
            $actor,
            $payload['payment'],
        ),
        'sale-post' => app(SharedOperationsService::class)->postSale(
            (int) $workspaceId,
            (int) $payload['order_id'],
            $actor,
            [],
        ),
        'purchase-receipt' => app(SharedOperationsService::class)->receivePurchase(
            (int) $workspaceId,
            (int) $payload['order_id'],
            $actor,
            $payload['receipt'],
        ),
        'sale-return' => app(SharedOperationsService::class)->returnSale(
            (int) $workspaceId,
            (int) $payload['order_id'],
            $actor,
            $payload['return'],
        ),
        'purchase-return' => app(SharedOperationsService::class)->returnPurchase(
            (int) $workspaceId,
            (int) $payload['order_id'],
            $actor,
            $payload['return'],
        ),
        'settlement-ingest' => app(WorkspaceCommerceSettlementService::class)->ingest(
            (int) $workspaceId,
            $actor,
            $payload,
        ),
        'settlement-ingest-reference' => app(WorkspaceCommerceSettlementService::class)->ingest(
            (int) $workspaceId,
            $actor,
            $payload,
        ),
        'settlement-sale-match' => app(WorkspaceCommerceSettlementService::class)->matchSaleLine(
            (int) $workspaceId,
            (int) $payload['batch_id'],
            (int) $payload['line_id'],
            (int) $payload['sale_order_id'],
            $actor,
        ),
        'settlement-credit-note-match' => app(WorkspaceCommerceSettlementService::class)->matchCreditNoteRefundLine(
            (int) $workspaceId,
            (int) $payload['batch_id'],
            (int) $payload['line_id'],
            (int) $payload['credit_note_id'],
            $actor,
        ),
        'settlement-refund-record-match' => app(WorkspaceCommerceSettlementService::class)->matchRefundRecordLine(
            (int) $workspaceId,
            (int) $payload['batch_id'],
            (int) $payload['line_id'],
            (int) $payload['refund_record_id'],
            $actor,
        ),
        'settlement-bank-payout' => app(WorkspaceCommerceSettlementService::class)->linkBankPayout(
            (int) $workspaceId,
            (int) $payload['batch_id'],
            (int) $payload['bank_transaction_id'],
            $actor,
        ),
        'manufacturing-reserve' => (static function () use ($workspaceId, $payload, $actor) {
            app(ManufacturingService::class)->reserveMaterials(
                (int) $workspaceId,
                (int) $payload['order_id'],
                $actor,
                ['idempotency_key' => $payload['idempotency_key']],
            );
        })(),
        'manufacturing-time-log' => app(ManufacturingService::class)->recordOperationTime(
            (int) $workspaceId,
            (int) $payload['order_id'],
            (int) $payload['operation_id'],
            $actor,
            [
                'operator_user_id' => (int) $payload['operator_user_id'],
                'started_at' => (string) $payload['started_at'],
                'ended_at' => (string) $payload['ended_at'],
                'idempotency_key' => (string) $payload['idempotency_key'],
            ],
        ),
        'procurement-submit' => (static function () use ($workspace, $payload, $actor) {
            app(WorkspaceProcurementService::class)->submit(
                $workspace,
                (int) $payload['request_id'],
                $actor,
            );
        })(),
        'wbs-revision' => app(ProjectAccountingService::class)->createWbsRevision(
            (int) $workspaceId,
            (int) $payload['project_id'],
            $actor,
            $payload['data'],
        ),
        default => throw new InvalidArgumentException('Unknown operations concurrency scenario.'),
    };

    $diagnose('SUCCESS');
} catch (ValidationException $exception) {
    if ($scenario === 'procurement-submit') {
        if (array_key_exists('budget_id', $exception->errors())) {
            $diagnose('BUDGET_REJECTED');

            exit(0);
        }

        $diagnose(
            'UNEXPECTED_ERROR: '.get_class($exception).': '.$exception->getMessage().PHP_EOL.
            json_encode($exception->errors(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );

        exit(1);
    }

    $expectedSettlementConflictField = match ($scenario) {
        'settlement-ingest' => 'idempotency_key',
        'settlement-ingest-reference' => 'settlement_reference',
        'settlement-sale-match' => 'line',
        'settlement-credit-note-match' => 'credit_note_id',
        'settlement-refund-record-match' => 'refund_record_id',
        'settlement-bank-payout' => 'bank_transaction_id',
        default => null,
    };

    if ($expectedSettlementConflictField !== null) {
        if (array_key_exists($expectedSettlementConflictField, $exception->errors())) {
            $diagnose('EXPECTED_CONFLICT: '.$expectedSettlementConflictField);

            exit(0);
        }

        $diagnose(
            'UNEXPECTED_ERROR: '.get_class($exception).': '.$exception->getMessage().PHP_EOL.
            json_encode($exception->errors(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );

        exit(1);
    }

    $diagnose('EXPECTED_CONFLICT: '.get_class($exception).' '.$exception->getMessage());
} catch (Throwable $exception) {
    $diagnose(
        'UNEXPECTED_ERROR: '.get_class($exception).': '.$exception->getMessage().PHP_EOL.
        $exception->getTraceAsString(),
    );

    exit(1);
}

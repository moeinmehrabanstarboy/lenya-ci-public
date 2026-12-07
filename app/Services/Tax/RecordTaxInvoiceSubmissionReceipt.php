<?php

namespace App\Services\Tax;

use App\Models\Workspace;
use LogicException;

/**
 * @deprecated Provider receipts must be persisted against a concrete dispatch attempt UUID.
 * Use RecordTaxInvoiceAttemptReceipt.
 */
final class RecordTaxInvoiceSubmissionReceipt
{
    public function execute(Workspace $workspace, array $receipt): void
    {
        throw new LogicException('Uncorrelated invoice-UID receipt persistence is disabled; use an attempt-correlated receipt service.');
    }
}

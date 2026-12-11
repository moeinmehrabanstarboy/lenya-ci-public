<?php

namespace App\Services\Tax;

use App\Models\Workspace;
use LogicException;

/**
 * @deprecated Provider inquiries must be persisted against an exact attempt UUID.
 * Use RecordTaxInvoiceAttemptInquiry or ResolveTaxInvoiceAttemptReconciliation.
 */
final class RecordTaxInvoiceSubmissionInquiry
{
    public function execute(Workspace $workspace, array $result): void
    {
        throw new LogicException('Uncorrelated invoice-UID inquiry persistence is disabled; use an attempt-correlated inquiry service.');
    }
}

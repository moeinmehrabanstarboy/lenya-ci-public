<?php

use App\Http\Controllers\Workspaces\AdvancedFinancialController;
use App\Http\Controllers\Workspaces\WorkspaceChequeController;
use App\Http\Controllers\Workspaces\WorkspaceAccountingPeriodController;
use App\Http\Controllers\Workspaces\WorkspaceExchangeRateController;
use App\Http\Controllers\Workspaces\WorkspaceLegacyLedgerFxController;
use App\Http\Controllers\Workspaces\WorkspaceFixedAssetController;
use App\Http\Controllers\Workspaces\WorkspaceTaxFiscalMemoryController;
use App\Http\Controllers\Workspaces\WorkspaceTaxInvoiceController;
use App\Http\Controllers\Workspaces\WorkspaceTaxInvoiceLifecycleController;
use App\Http\Controllers\Workspaces\WorkspaceTaxRegistrationController;
use Illuminate\Support\Facades\Route;

Route::middleware($dashboardMiddleware)
    ->prefix('/workspaces/{workspace}')
    ->group(function (): void {
        Route::get('/fixed-assets', [WorkspaceFixedAssetController::class, 'index'])
            ->middleware('workspace.module:finance')
            ->name('workspaces.fixed-assets.index');
        Route::post('/fixed-assets/scanner/resolve', [WorkspaceFixedAssetController::class, 'resolveScan'])
            ->middleware(['workspace.module:finance', 'throttle:120,1'])
            ->name('workspaces.fixed-assets.scanner.resolve');
        Route::post('/fixed-assets', [WorkspaceFixedAssetController::class, 'store'])
            ->middleware(['workspace.module:finance', 'throttle:20,1'])
            ->name('workspaces.fixed-assets.store');
        Route::patch('/fixed-assets/{asset}', [WorkspaceFixedAssetController::class, 'update'])
            ->whereNumber('asset')
            ->middleware(['workspace.module:finance', 'throttle:20,1'])
            ->name('workspaces.fixed-assets.update');
        Route::post('/fixed-assets/{asset}/transfer', [WorkspaceFixedAssetController::class, 'transfer'])
            ->whereNumber('asset')
            ->middleware(['workspace.module:finance', 'throttle:10,1'])
            ->name('workspaces.fixed-assets.transfer');
        Route::post('/fixed-assets/{asset}/transition', [WorkspaceFixedAssetController::class, 'transition'])
            ->whereNumber('asset')
            ->middleware(['workspace.module:finance', 'throttle:10,1'])
            ->name('workspaces.fixed-assets.transition');

        Route::get('/cheques', [WorkspaceChequeController::class, 'index'])
            ->name('workspaces.cheques.index');
        Route::get('/cheques/{cheque}/print', [WorkspaceChequeController::class, 'print'])
            ->whereNumber('cheque')
            ->name('workspaces.cheques.print');
        Route::post('/cheques/print-layout', [WorkspaceChequeController::class, 'savePrintLayout'])
            ->middleware('throttle:10,1')
            ->name('workspaces.cheques.print-layout.update');
        Route::get('/tax-invoices', [WorkspaceTaxInvoiceController::class, 'index'])
            ->name('workspaces.tax-invoices.index');
        Route::get('/tax-invoices/fiscal-memories', [WorkspaceTaxFiscalMemoryController::class, 'index'])
            ->name('workspaces.tax-invoices.fiscal-memories.index');
        Route::post('/tax-invoices/fiscal-memories', [WorkspaceTaxFiscalMemoryController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('workspaces.tax-invoices.fiscal-memories.store');
        Route::post('/tax-invoices/fiscal-memories/{memory}/submit-for-review', [WorkspaceTaxFiscalMemoryController::class, 'submitMemoryForReview'])
            ->whereNumber('memory')->middleware('throttle:10,1')
            ->name('workspaces.tax-invoices.fiscal-memories.submit-for-review');
        Route::post('/tax-invoices/fiscal-memories/{memory}/approve', [WorkspaceTaxFiscalMemoryController::class, 'approveMemory'])
            ->whereNumber('memory')->middleware('throttle:10,1')
            ->name('workspaces.tax-invoices.fiscal-memories.approve');
        Route::post('/tax-invoices/fiscal-memories/{memory}/credentials', [WorkspaceTaxFiscalMemoryController::class, 'registerCredential'])
            ->whereNumber('memory')->middleware('throttle:5,1')
            ->name('workspaces.tax-invoices.fiscal-memories.credentials.store');
        Route::post('/tax-invoices/fiscal-memories/{memory}/credentials/{credential}/approve', [WorkspaceTaxFiscalMemoryController::class, 'approveCredential'])
            ->whereNumber('memory')->whereNumber('credential')->middleware('throttle:5,1')
            ->name('workspaces.tax-invoices.fiscal-memories.credentials.approve');
        Route::post('/tax-invoices/fiscal-memories/{memory}/credentials/{credential}/disable', [WorkspaceTaxFiscalMemoryController::class, 'disableCredential'])
            ->whereNumber('memory')->whereNumber('credential')->middleware('throttle:5,1')
            ->name('workspaces.tax-invoices.fiscal-memories.credentials.disable');
        Route::get('/tax-invoices/submissions/{submission}', [WorkspaceTaxInvoiceController::class, 'showSubmission'])
            ->whereNumber('submission')
            ->name('workspaces.tax-invoices.submissions.show');
        Route::post('/tax-invoices/submissions/{submission}/fiscal-assignment', [WorkspaceTaxInvoiceController::class, 'assignFiscalMemory'])
            ->whereNumber('submission')->middleware('throttle:10,1')
            ->name('workspaces.tax-invoices.submissions.fiscal-assignment');
        Route::post('/tax-invoices/submissions/{submission}/schema-approval', [WorkspaceTaxInvoiceController::class, 'approveProviderSchema'])
            ->whereNumber('submission')->middleware('throttle:3,1')
            ->name('workspaces.tax-invoices.submissions.schema-approval');
        Route::post('/tax-invoices/submissions/{submission}/revisions', [WorkspaceTaxInvoiceLifecycleController::class, 'store'])
            ->whereNumber('submission')->middleware('throttle:5,1')
            ->name('workspaces.tax-invoices.submissions.revisions.store');
        Route::post('/tax-invoices/submissions/{submission}/reconcile', [WorkspaceTaxInvoiceController::class, 'reconcileSubmission'])
            ->whereNumber('submission')->middleware('throttle:3,1')
            ->name('workspaces.tax-invoices.submissions.reconcile');
        Route::get('/tax-invoices/submissions/{submission}/internal-snapshot', [WorkspaceTaxInvoiceController::class, 'downloadInternalSnapshot'])
            ->whereNumber('submission')
            ->middleware('throttle:10,1')
            ->name('workspaces.tax-invoices.submissions.internal-snapshot');
        Route::post('/tax-invoices/submissions/{submission}/cancel', [WorkspaceTaxInvoiceController::class, 'cancelSubmission'])
            ->whereNumber('submission')
            ->middleware('throttle:5,1')
            ->name('workspaces.tax-invoices.submissions.cancel');
        Route::post('/tax-invoices/sales-orders/{saleOrder}/snapshot', [WorkspaceTaxInvoiceController::class, 'createSaleSnapshot'])
            ->whereNumber('saleOrder')
            ->middleware('throttle:10,1')
            ->name('workspaces.tax-invoices.sales-orders.snapshot');
        Route::post('/tax-invoices/profiles', [WorkspaceTaxInvoiceController::class, 'saveProfile'])
            ->middleware('throttle:10,1')
            ->name('workspaces.tax-invoices.profiles.store');
        Route::post('/tax-invoices/profiles/{profile}/submit', [WorkspaceTaxInvoiceController::class, 'submitProfile'])
            ->whereNumber('profile')
            ->middleware('throttle:5,1')
            ->name('workspaces.tax-invoices.profiles.submit');
        Route::post('/tax-invoices/profiles/{profile}/approve-sandbox', [WorkspaceTaxInvoiceController::class, 'approveProfileForSandbox'])
            ->whereNumber('profile')
            ->middleware('throttle:5,1')
            ->name('workspaces.tax-invoices.profiles.approve-sandbox');
        Route::post('/tax-invoices/profiles/{profile}/reject', [WorkspaceTaxInvoiceController::class, 'rejectProfile'])
            ->whereNumber('profile')
            ->middleware('throttle:5,1')
            ->name('workspaces.tax-invoices.profiles.reject');
        Route::get('/tax-invoices/registry', [WorkspaceTaxRegistrationController::class, 'index'])
            ->name('workspaces.tax-invoices.registry');
        Route::post('/tax-invoices/registry/taxpayers', [WorkspaceTaxRegistrationController::class, 'storeTaxpayer'])
            ->middleware('throttle:10,1')
            ->name('workspaces.tax-invoices.registry.taxpayers.store');
        Route::post('/tax-invoices/registry/taxpayers/{taxpayer}/verify', [WorkspaceTaxRegistrationController::class, 'verifyTaxpayer'])
            ->whereNumber('taxpayer')
            ->middleware('throttle:5,1')
            ->name('workspaces.tax-invoices.registry.taxpayers.verify');
        Route::post('/tax-invoices/registry/fiscal-memories', [WorkspaceTaxRegistrationController::class, 'storeFiscalMemory'])
            ->middleware('throttle:10,1')
            ->name('workspaces.tax-invoices.registry.memories.store');
        Route::post('/tax-invoices/registry/fiscal-memories/{memory}/verify', [WorkspaceTaxRegistrationController::class, 'verifyFiscalMemory'])
            ->whereNumber('memory')
            ->middleware('throttle:5,1')
            ->name('workspaces.tax-invoices.registry.memories.verify');
        Route::post('/tax-invoices/registry/fiscal-memories/{memory}/credentials', [WorkspaceTaxRegistrationController::class, 'storeCredentialReference'])
            ->whereNumber('memory')
            ->middleware('throttle:5,1')
            ->name('workspaces.tax-invoices.registry.credentials.store');
        Route::post('/tax-invoices/registry/credentials/{credential}/activate', [WorkspaceTaxRegistrationController::class, 'activateCredential'])
            ->whereNumber('credential')
            ->middleware('throttle:5,1')
            ->name('workspaces.tax-invoices.registry.credentials.activate');
        Route::post('/tax-invoices/registry/credentials/{credential}/revoke', [WorkspaceTaxRegistrationController::class, 'revokeCredential'])
            ->whereNumber('credential')
            ->middleware('throttle:5,1')
            ->name('workspaces.tax-invoices.registry.credentials.revoke');
        Route::get('/cheques/aging', [WorkspaceChequeController::class, 'aging'])
            ->name('workspaces.cheques.aging');
        Route::post('/cheques/working-calendar', [WorkspaceChequeController::class, 'saveWorkingCalendar'])
            ->middleware('throttle:10,1')
            ->name('workspaces.cheques.working-calendar.update');
        Route::post('/cheques/working-calendar/overrides', [WorkspaceChequeController::class, 'saveWorkingCalendarOverride'])
            ->middleware('throttle:20,1')
            ->name('workspaces.cheques.working-calendar.overrides.store');
        Route::post('/cheques/working-calendar/overrides/{override}/disable', [WorkspaceChequeController::class, 'disableWorkingCalendarOverride'])
            ->whereNumber('override')
            ->middleware('throttle:20,1')
            ->name('workspaces.cheques.working-calendar.overrides.disable');
        Route::get('/cheque-reminders', [WorkspaceChequeController::class, 'reminders'])
            ->name('workspaces.cheque-reminders.index');
        Route::post('/cheque-reminders', [WorkspaceChequeController::class, 'storeReminder'])
            ->middleware('throttle:20,1')
            ->name('workspaces.cheque-reminders.store');
        Route::post('/cheque-reminders/{reminder}/complete', [WorkspaceChequeController::class, 'completeReminder'])
            ->whereNumber('reminder')->middleware('throttle:20,1')
            ->name('workspaces.cheque-reminders.complete');
        Route::post('/cheque-reminders/{reminder}/cancel', [WorkspaceChequeController::class, 'cancelReminder'])
            ->whereNumber('reminder')->middleware('throttle:20,1')
            ->name('workspaces.cheque-reminders.cancel');
        Route::post('/cheque-reminder-inbox/{inbox}/read', [WorkspaceChequeController::class, 'markReminderRead'])
            ->whereNumber('inbox')->middleware('throttle:30,1')
            ->name('workspaces.cheque-reminder-inbox.read');
        Route::get('/cheques/aging/export', [WorkspaceChequeController::class, 'exportAging'])
            ->middleware('throttle:10,1')
            ->name('workspaces.cheques.aging.export');
        Route::post('/cheque-books', [WorkspaceChequeController::class, 'storeBook'])
            ->middleware('throttle:10,1')
            ->name('workspaces.cheque-books.store');
        Route::post('/cheques', [WorkspaceChequeController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('workspaces.cheques.store');
        Route::post('/cheques/{cheque}/transition', [WorkspaceChequeController::class, 'transition'])
            ->whereNumber('cheque')->middleware('throttle:20,1')
            ->name('workspaces.cheques.transition');
        Route::post('/cheques/{cheque}/settle', [WorkspaceChequeController::class, 'settle'])
            ->whereNumber('cheque')->middleware('throttle:10,1')
            ->name('workspaces.cheques.settle');
        Route::post('/cheques/{cheque}/settle-allocations', [WorkspaceChequeController::class, 'settleAllocations'])
            ->whereNumber('cheque')->middleware('throttle:10,1')
            ->name('workspaces.cheques.settle-allocations');
        Route::post('/cheques/{cheque}/reverse-settlement', [WorkspaceChequeController::class, 'reverseSettlement'])
            ->whereNumber('cheque')->middleware('throttle:5,1')
            ->name('workspaces.cheques.reverse-settlement');
        Route::post('/cheques/{cheque}/holder', [WorkspaceChequeController::class, 'transferHolder'])
            ->whereNumber('cheque')->middleware('throttle:10,1')
            ->name('workspaces.cheques.holder');
        Route::get('/financial-payables', [AdvancedFinancialController::class, 'payables'])
            ->name('workspaces.financial-payables.index');
        Route::post('/financial-payables/{payable}/post', [AdvancedFinancialController::class, 'postPayable'])
            ->whereNumber('payable')->middleware('throttle:20,1')
            ->name('workspaces.financial-payables.post');
        Route::post('/financial-payables/{payable}/payments', [AdvancedFinancialController::class, 'payPayable'])
            ->whereNumber('payable')->middleware('throttle:20,1')
            ->name('workspaces.financial-payables.payments.store');
        Route::post('/financial-payables/{payable}/payments/{payment}/reverse', [AdvancedFinancialController::class, 'reversePayablePayment'])
            ->whereNumber('payable')->whereNumber('payment')->middleware('throttle:5,1')
            ->name('workspaces.financial-payables.payments.reverse');
        Route::post('/financial-payables/{payable}/credit-notes/{creditNote}/reverse', [AdvancedFinancialController::class, 'reverseSupplierCreditNote'])
            ->whereNumber('payable')->whereNumber('creditNote')->middleware('throttle:5,1')
            ->name('workspaces.financial-payables.credit-notes.reverse');
        Route::post('/purchasing/{purchaseOrder}/returns/{purchaseReturn}/cash-refund/reverse', [AdvancedFinancialController::class, 'reversePurchaseReturnCashRefund'])
            ->whereNumber('purchaseOrder')->whereNumber('purchaseReturn')->middleware('throttle:5,1')
            ->name('workspaces.operations.purchase-returns.cash-refund.reverse');

        Route::post('/financial-payables/{payable}/payments/{payment}/reverse', [AdvancedFinancialController::class, 'reversePayablePayment'])
            ->whereNumber('payable')->whereNumber('payment')->middleware('throttle:10,1')
            ->name('workspaces.financial-payables.payments.reverse');

        Route::get('/financial-receivables', [AdvancedFinancialController::class, 'receivables'])
            ->name('workspaces.financial-receivables.index');
        Route::post('/financial-receivables/{receivable}/payments', [AdvancedFinancialController::class, 'receiveReceivable'])
            ->whereNumber('receivable')->middleware('throttle:20,1')
            ->name('workspaces.financial-receivables.payments.store');
        Route::post('/financial-receivables/{receivable}/payments/{payment}/reverse', [AdvancedFinancialController::class, 'reverseReceivablePayment'])
            ->whereNumber('receivable')->whereNumber('payment')->middleware('throttle:10,1')
            ->name('workspaces.financial-receivables.payments.reverse');
        Route::post('/financial-receivables/{receivable}/credit-notes/{creditNote}/apply', [AdvancedFinancialController::class, 'applyCustomerCreditNote'])
            ->whereNumber('receivable')->whereNumber('creditNote')->middleware('throttle:10,1')
            ->name('workspaces.financial-receivables.credit-notes.apply');
        Route::post('/financial-receivables/{receivable}/credit-notes/{creditNote}/reverse', [AdvancedFinancialController::class, 'reverseCustomerCreditNote'])
            ->name('workspaces.financial-receivables.credit-notes.reverse');
        Route::post('/financial-receivables/{receivable}/credit-notes/{creditNote}/refund', [AdvancedFinancialController::class, 'refundCustomerCreditNote'])
            ->name('workspaces.financial-receivables.credit-notes.refund');
        Route::post('/financial-receivables/{receivable}/credit-notes/{creditNote}/refunds/{refund}/reverse', [AdvancedFinancialController::class, 'reverseCustomerCreditNoteRefund'])
            ->whereNumber('receivable')->whereNumber('creditNote')->whereNumber('refund')->middleware('throttle:5,1')
            ->name('workspaces.financial-receivables.credit-notes.refunds.reverse');
            ->whereNumber('receivable')->whereNumber('payment')->middleware('throttle:5,1')

        Route::get('/bank-reconciliation', [AdvancedFinancialController::class, 'bankReconciliation'])
            ->name('workspaces.bank-reconciliation.index');
        Route::post('/bank-reconciliation/import', [AdvancedFinancialController::class, 'importBankTransactions'])
            ->middleware('throttle:5,1')
            ->name('workspaces.bank-reconciliation.import');
        Route::post('/bank-reconciliation/runs', [AdvancedFinancialController::class, 'closeBankReconciliationRun'])
            ->middleware('throttle:10,1')
            ->name('workspaces.bank-reconciliation.runs.store');
        Route::post('/bank-reconciliation/{transaction}/match', [AdvancedFinancialController::class, 'matchBankTransaction'])
            ->whereNumber('transaction')->middleware('throttle:30,1')
            ->name('workspaces.bank-reconciliation.match');
        Route::post('/bank-reconciliation/{transaction}/allocate', [AdvancedFinancialController::class, 'allocateBankTransaction'])
            ->whereNumber('transaction')->middleware('throttle:15,1')
            ->name('workspaces.bank-reconciliation.allocate');
        Route::post('/bank-reconciliation/{transaction}/match-cheque', [AdvancedFinancialController::class, 'matchBankCheque'])
            ->whereNumber('transaction')->middleware('throttle:20,1')
            ->name('workspaces.bank-reconciliation.match-cheque');
        Route::post('/bank-reconciliation/{transaction}/ignore', [AdvancedFinancialController::class, 'ignoreBankTransaction'])
            ->whereNumber('transaction')->middleware('throttle:20,1')
            ->name('workspaces.bank-reconciliation.ignore');
        Route::post('/bank-reconciliation/{transaction}/restore', [AdvancedFinancialController::class, 'restoreIgnoredBankTransaction'])
            ->whereNumber('transaction')->middleware('throttle:20,1')
            ->name('workspaces.bank-reconciliation.restore');

        Route::get('/financial-balances', [AdvancedFinancialController::class, 'balances'])
            ->name('workspaces.financial-balances.index');
        Route::post('/financial-balances', [AdvancedFinancialController::class, 'storeBalance'])
            ->middleware('throttle:20,1')
            ->name('workspaces.financial-balances.store');

        Route::get('/financial-analytics/cash-flow/export', [AdvancedFinancialController::class, 'exportCashFlowForecast'])
            ->middleware('throttle:10,1')
            ->name('workspaces.financial-analytics.cash-flow.export');

        Route::get('/financial-periods', [WorkspaceAccountingPeriodController::class, 'index'])
            ->middleware('workspace.module:finance')
            ->name('workspaces.financial-periods.index');
        Route::post('/financial-periods', [WorkspaceAccountingPeriodController::class, 'store'])
            ->middleware(['workspace.module:finance', 'throttle:10,1'])
            ->name('workspaces.financial-periods.store');

        Route::get('/financial-legacy-fx', [WorkspaceLegacyLedgerFxController::class, 'index'])
            ->middleware('workspace.module:finance')
            ->name('workspaces.financial-legacy-fx.index');
        Route::post('/financial-legacy-fx/{entry}', [WorkspaceLegacyLedgerFxController::class, 'store'])
            ->whereNumber('entry')
            ->middleware(['workspace.module:finance', 'throttle:10,1'])
            ->name('workspaces.financial-legacy-fx.store');

        Route::get('/exchange-rates', [WorkspaceExchangeRateController::class, 'index'])
            ->middleware('workspace.module:finance')
            ->name('workspaces.exchange-rates.index');
        Route::post('/exchange-rates', [WorkspaceExchangeRateController::class, 'store'])
            ->middleware(['workspace.module:finance', 'throttle:20,1'])
            ->name('workspaces.exchange-rates.store');

        Route::get('/financial-analytics', [AdvancedFinancialController::class, 'analytics'])
            ->name('workspaces.financial-analytics.index');
    });

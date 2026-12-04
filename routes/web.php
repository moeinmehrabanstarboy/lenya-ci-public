<?php

use App\Http\Controllers\Invitations\WorkspaceInvitationController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Payments\CreateCheckoutController;
use App\Http\Controllers\Payments\CreateVandarDirectDebitAuthorizationController;
use App\Http\Controllers\Payments\RequestPaymentRefundController;
use App\Http\Controllers\Payments\StripeWebhookController;
use App\Http\Controllers\Payments\VandarPaymentCallbackController;
use App\Http\Controllers\Payments\VandarAuthorizationCallbackController;
use App\Http\Controllers\Payments\VandarWithdrawalNotifyController;
use App\Http\Controllers\PersonalFinance\PersonalFinanceAccountController;
use App\Http\Controllers\PersonalFinance\PersonalFinanceBudgetController;
use App\Http\Controllers\PersonalFinance\PersonalFinanceCalendarController;
use App\Http\Controllers\PersonalFinance\PersonalFinanceReportController;
use App\Http\Controllers\PersonalFinance\PersonalFinanceSavingGoalController;
use App\Http\Controllers\PersonalFinance\PersonalFinanceTransactionController;
use App\Http\Controllers\PersonalFinance\ShowPersonalFinanceDashboardController;
use App\Http\Controllers\Plans\ShowPlansController;
use App\Http\Controllers\Subscriptions\ShowCurrentSubscriptionController;
use App\Http\Controllers\Subscriptions\SubscriptionCancellationController;
use App\Http\Controllers\Tenancy\SwitchCurrentTenantController;
use App\Http\Controllers\Workspaces\BranchMembersController;
use App\Http\Controllers\Workspaces\BranchOperationTransferController;
use App\Http\Controllers\Workspaces\CreateBusinessWorkspaceController;
use App\Http\Controllers\Workspaces\DeleteBranchController;
use App\Http\Controllers\Workspaces\OrganizationBranchReportController;
use App\Http\Controllers\Workspaces\ShowWorkspaceBranchesController;
use App\Http\Controllers\Workspaces\ShowWorkspaceOrganizationController;
use App\Http\Controllers\Workspaces\StoreBranchController;
use App\Http\Controllers\Workspaces\StoreBusinessWorkspaceController;
use App\Http\Controllers\Workspaces\SwitchCurrentWorkspaceController;
use App\Http\Controllers\Workspaces\UpdateBranchController;
use App\Http\Controllers\Workspaces\UpdateOrganizationController;
use App\Http\Controllers\Workspaces\WorkspaceBudgetController;
use App\Http\Controllers\Workspaces\WorkspaceFinancialAccountController;
use App\Http\Controllers\Workspaces\WorkspaceFinancialReportController;
use App\Http\Controllers\Workspaces\WorkspaceLedgerController;
use App\Http\Controllers\Workspaces\WorkspaceMembersController;
use App\Http\Controllers\Workspaces\WorkspaceOwnershipTransferController;
use App\Http\Controllers\Workspaces\WorkspaceSettingsController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingController::class)->name('home');

Route::post('/webhooks/stripe', StripeWebhookController::class)
    ->middleware('throttle:120,1')
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('webhooks.stripe');

Route::get('/payments/vandar/callback', VandarPaymentCallbackController::class)
    ->middleware('throttle:30,1')
    ->name('payments.vandar.callback');

Route::get('/payments/vandar/authorization/callback', VandarAuthorizationCallbackController::class)
    ->middleware('throttle:30,1')
    ->name('payments.vandar.authorization.callback');

Route::post('/payments/vandar/withdrawal/notify', VandarWithdrawalNotifyController::class)
    ->middleware('throttle:120,1')
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->name('payments.vandar.withdrawal.notify');

$dashboardMiddleware = ['auth'];

if (config('auth.email_verification_required', true)) {
    $dashboardMiddleware[] = 'verified';
}

Route::middleware($dashboardMiddleware)->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    Route::middleware('entitlement.personal-finance')->group(function () {
        Route::get('/personal-finance', ShowPersonalFinanceDashboardController::class)->name('personal-finance.index');
        Route::get('/personal-finance/accounts', [PersonalFinanceAccountController::class, 'index'])->name('personal-finance.accounts.index');
        Route::post('/personal-finance/accounts', [PersonalFinanceAccountController::class, 'store'])->middleware('throttle:20,1')->name('personal-finance.accounts.store');
        Route::patch('/personal-finance/accounts/{account}', [PersonalFinanceAccountController::class, 'update'])->middleware('throttle:20,1')->name('personal-finance.accounts.update');
        Route::patch('/personal-finance/accounts/{account}/status', [PersonalFinanceAccountController::class, 'updateStatus'])->middleware('throttle:20,1')->name('personal-finance.accounts.status');
        Route::get('/personal-finance/transactions', [PersonalFinanceTransactionController::class, 'index'])->name('personal-finance.transactions.index');
        Route::post('/personal-finance/transactions', [PersonalFinanceTransactionController::class, 'store'])->middleware('throttle:30,1')->name('personal-finance.transactions.store');
        Route::post('/personal-finance/categories', [PersonalFinanceTransactionController::class, 'storeCategory'])->middleware('throttle:20,1')->name('personal-finance.categories.store');
        Route::post('/personal-finance/transactions/{entry}/reverse', [PersonalFinanceTransactionController::class, 'reverse'])->middleware('throttle:10,1')->name('personal-finance.transactions.reverse');
        Route::get('/personal-finance/budgets', [PersonalFinanceBudgetController::class, 'index'])->name('personal-finance.budgets.index');
        Route::post('/personal-finance/budgets', [PersonalFinanceBudgetController::class, 'store'])->middleware('throttle:20,1')->name('personal-finance.budgets.store');
        Route::patch('/personal-finance/budgets/{budget}/status', [PersonalFinanceBudgetController::class, 'updateStatus'])->middleware('throttle:20,1')->name('personal-finance.budgets.status');
        Route::get('/personal-finance/goals', [PersonalFinanceSavingGoalController::class, 'index'])->name('personal-finance.goals.index');
        Route::post('/personal-finance/goals', [PersonalFinanceSavingGoalController::class, 'store'])->middleware('throttle:20,1')->name('personal-finance.goals.store');
        Route::patch('/personal-finance/goals/{goal}/status', [PersonalFinanceSavingGoalController::class, 'updateStatus'])->middleware('throttle:20,1')->name('personal-finance.goals.status');
        Route::get('/personal-finance/reports/export', [PersonalFinanceReportController::class, 'export'])->middleware('throttle:10,1')->name('personal-finance.reports.export');
        Route::get('/personal-finance/reports', PersonalFinanceReportController::class)->name('personal-finance.reports.index');
        Route::get('/personal-finance/calendar', PersonalFinanceCalendarController::class)->name('personal-finance.calendar.index');
    });
    Route::get('/plans', ShowPlansController::class)->name('plans.index');
    Route::post('/payments/{payment}/refund', RequestPaymentRefundController::class)
        ->middleware('throttle:3,60')
        ->name('payments.refund');
    Route::post('/plans/checkout', CreateCheckoutController::class)
        ->middleware('throttle:5,1')
        ->name('payments.checkout');
    Route::post('/plans/checkout/direct-debit', CreateVandarDirectDebitAuthorizationController::class)
        ->middleware('throttle:5,1')
        ->name('payments.vandar.direct-debit.checkout');
    Route::get('/payments/success', fn () => redirect()->route('plans.index'))->name('payments.success');
    Route::get('/api/subscription/current', ShowCurrentSubscriptionController::class)
        ->middleware('throttle:60,1')
        ->name('subscription.current');
    Route::post('/subscription/cancellation', [SubscriptionCancellationController::class, 'schedule'])
        ->middleware('throttle:5,1')
        ->name('subscription.cancellation.schedule');
    Route::post('/subscription/cancellation/resume', [SubscriptionCancellationController::class, 'resume'])
        ->middleware('throttle:5,1')
        ->name('subscription.cancellation.resume');

    Route::post('/tenant/switch', SwitchCurrentTenantController::class)
        ->middleware('throttle:10,1')
        ->name('tenant.switch');
    Route::post('/workspace/switch', SwitchCurrentWorkspaceController::class)
        ->middleware('throttle:20,1')
        ->name('workspace.switch');
    Route::post('/workspace-ownership-transfers/{transfer}/accept', [WorkspaceOwnershipTransferController::class, 'accept'])
        ->middleware('throttle:5,1')
        ->name('workspace-ownership-transfers.accept');
    Route::post('/workspace-ownership-transfers/{transfer}/decline', [WorkspaceOwnershipTransferController::class, 'decline'])
        ->middleware('throttle:5,1')
        ->name('workspace-ownership-transfers.decline');
    Route::get('/workspaces/business', CreateBusinessWorkspaceController::class)->name('workspaces.business.create');
    Route::post('/workspaces/business', StoreBusinessWorkspaceController::class)
        ->middleware('throttle:5,1')
        ->name('workspaces.business.store');

    Route::get('/invitations/{token}', [WorkspaceInvitationController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware('throttle:10,1')
        ->name('invitations.show');
    Route::post('/invitations/{token}/accept', [WorkspaceInvitationController::class, 'accept'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware('throttle:5,1')
        ->name('invitations.accept');
    Route::post('/invitations/{token}/decline', [WorkspaceInvitationController::class, 'decline'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware('throttle:5,1')
        ->name('invitations.decline');

    Route::get('/workspaces/{workspace}/settings', [WorkspaceSettingsController::class, 'edit'])->name('workspaces.settings.edit');
    Route::patch('/workspaces/{workspace}/settings', [WorkspaceSettingsController::class, 'update'])
        ->middleware('throttle:15,1')
        ->name('workspaces.settings.update');
    Route::post('/workspaces/{workspace}/archive', [WorkspaceSettingsController::class, 'archive'])
        ->middleware('throttle:5,1')
        ->name('workspaces.archive');
    Route::post('/workspaces/{workspace}/restore', [WorkspaceSettingsController::class, 'restore'])
        ->middleware('throttle:5,1')
        ->name('workspaces.restore');
    Route::get('/workspaces/{workspace}/organization', ShowWorkspaceOrganizationController::class)->name('workspaces.organization.edit');
    Route::get('/branches/{branch}/transfers', [BranchOperationTransferController::class, 'index'])->name('branches.transfers.index');
    Route::post('/branches/{branch}/transfers', [BranchOperationTransferController::class, 'store'])->middleware('throttle:10,1')->name('branches.transfers.store');
    Route::post('/branches/{branch}/transfers/{transfer}/request', [BranchOperationTransferController::class, 'requestTransfer'])->middleware('throttle:15,1')->name('branches.transfers.request');
    Route::post('/branches/{branch}/transfers/{transfer}/approve', [BranchOperationTransferController::class, 'approve'])->middleware('throttle:15,1')->name('branches.transfers.approve');
    Route::post('/branches/{branch}/transfers/{transfer}/reject', [BranchOperationTransferController::class, 'reject'])->middleware('throttle:15,1')->name('branches.transfers.reject');
    Route::post('/branches/{branch}/transfers/{transfer}/ship', [BranchOperationTransferController::class, 'ship'])->middleware('throttle:15,1')->name('branches.transfers.ship');
    Route::post('/branches/{branch}/transfers/{transfer}/receive', [BranchOperationTransferController::class, 'receive'])->middleware('throttle:15,1')->name('branches.transfers.receive');
    Route::post('/branches/{branch}/transfers/{transfer}/complete', [BranchOperationTransferController::class, 'complete'])->middleware('throttle:15,1')->name('branches.transfers.complete');
    Route::post('/branches/{branch}/transfers/{transfer}/cancel', [BranchOperationTransferController::class, 'cancel'])->middleware('throttle:15,1')->name('branches.transfers.cancel');
    Route::get('/branches/{branch}/members', [BranchMembersController::class, 'index'])->name('branches.members.index');
    Route::post('/branches/{branch}/members', [BranchMembersController::class, 'store'])->middleware('throttle:20,1')->name('branches.members.store');
    Route::patch('/branches/{branch}/members/{member}', [BranchMembersController::class, 'update'])->middleware('throttle:20,1')->name('branches.members.update');
    Route::post('/branches/{branch}/members/{member}/default', [BranchMembersController::class, 'makeDefault'])->middleware('throttle:15,1')->name('branches.members.default');
    Route::delete('/branches/{branch}/members/{member}', [BranchMembersController::class, 'destroy'])->middleware('throttle:20,1')->name('branches.members.destroy');
    Route::post('/branches/{branch}/members/{member}/transfer', [BranchMembersController::class, 'transfer'])->middleware('throttle:10,1')->name('branches.members.transfer');
    Route::get('/workspaces/{workspace}/branch-reports', OrganizationBranchReportController::class)->name('workspaces.branch-reports.index');
    Route::get('/workspaces/{workspace}/branches', ShowWorkspaceBranchesController::class)->name('workspaces.branches.index');
    Route::post('/workspaces/{workspace}/branches', StoreBranchController::class)
        ->middleware('throttle:20,1')
        ->name('workspaces.branches.store');
    Route::put('/branches/{branch}', UpdateBranchController::class)
        ->middleware('throttle:20,1')
        ->name('branches.update');
    Route::delete('/branches/{branch}', DeleteBranchController::class)
        ->middleware('throttle:10,1')
        ->name('branches.destroy');
    Route::put('/organizations/{organization}', UpdateOrganizationController::class)
        ->middleware('throttle:15,1')
        ->name('organizations.update');

    Route::get('/workspaces/{workspace}/financial-accounts', [WorkspaceFinancialAccountController::class, 'index'])->name('workspaces.financial-accounts.index');
    Route::post('/workspaces/{workspace}/financial-accounts', [WorkspaceFinancialAccountController::class, 'store'])->middleware('throttle:20,1')->name('workspaces.financial-accounts.store');
    Route::patch('/workspaces/{workspace}/financial-accounts/{account}', [WorkspaceFinancialAccountController::class, 'update'])->middleware('throttle:20,1')->name('workspaces.financial-accounts.update');
    Route::patch('/workspaces/{workspace}/financial-accounts/{account}/status', [WorkspaceFinancialAccountController::class, 'updateStatus'])->middleware('throttle:20,1')->name('workspaces.financial-accounts.status');

    Route::get('/workspaces/{workspace}/financial-reports/export', [WorkspaceFinancialReportController::class, 'export'])->middleware('throttle:10,1')->name('workspaces.financial-reports.export');
    Route::get('/workspaces/{workspace}/financial-reports', WorkspaceFinancialReportController::class)->name('workspaces.financial-reports.index');
    Route::get('/workspaces/{workspace}/budgets', [WorkspaceBudgetController::class, 'index'])->name('workspaces.budgets.index');
    Route::post('/workspaces/{workspace}/budgets', [WorkspaceBudgetController::class, 'store'])->middleware('throttle:20,1')->name('workspaces.budgets.store');
    Route::patch('/workspaces/{workspace}/budgets/{budget}', [WorkspaceBudgetController::class, 'updateStatus'])->middleware('throttle:20,1')->name('workspaces.budgets.status');
    Route::get('/workspaces/{workspace}/ledger', [WorkspaceLedgerController::class, 'index'])->name('workspaces.ledger.index');
    Route::post('/workspaces/{workspace}/ledger', [WorkspaceLedgerController::class, 'store'])->middleware('throttle:30,1')->name('workspaces.ledger.store');
    Route::post('/workspaces/{workspace}/ledger/{entry}/reverse', [WorkspaceLedgerController::class, 'reverse'])->middleware('throttle:10,1')->name('workspaces.ledger.reverse');
    Route::post('/workspaces/{workspace}/financial-categories', [WorkspaceLedgerController::class, 'storeCategory'])->middleware('throttle:20,1')->name('workspaces.financial-categories.store');
    Route::post('/workspaces/{workspace}/cost-centers', [WorkspaceLedgerController::class, 'storeCostCenter'])->middleware('throttle:20,1')->name('workspaces.cost-centers.store');
    Route::patch('/workspaces/{workspace}/financial-categories/{category}', [WorkspaceLedgerController::class, 'updateCategoryStatus'])->middleware('throttle:20,1')->name('workspaces.financial-categories.status');
    Route::patch('/workspaces/{workspace}/cost-centers/{costCenter}', [WorkspaceLedgerController::class, 'updateCostCenterStatus'])->middleware('throttle:20,1')->name('workspaces.cost-centers.status');

    Route::get('/workspaces/{workspace}/members', [WorkspaceMembersController::class, 'index'])->name('workspaces.members.index');
    Route::post('/workspaces/{workspace}/members', [WorkspaceMembersController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('workspaces.members.store');
    Route::post('/workspaces/{workspace}/roles', [WorkspaceMembersController::class, 'storeRole'])
        ->middleware('throttle:10,1')
        ->name('workspaces.roles.store');
    Route::delete('/workspaces/{workspace}/roles/{roleKey}', [WorkspaceMembersController::class, 'destroyRole'])
        ->middleware('throttle:10,1')
        ->name('workspaces.roles.destroy');
    Route::post('/workspaces/{workspace}/roles', [WorkspaceMembersController::class, 'storeRole'])
        ->middleware('throttle:10,1')
        ->name('workspaces.roles.store');
    Route::delete('/workspaces/{workspace}/roles/{roleKey}', [WorkspaceMembersController::class, 'destroyRole'])
        ->middleware('throttle:10,1')
        ->name('workspaces.roles.destroy');
    Route::delete('/workspaces/{workspace}/invitations/{invitation}', [WorkspaceMembersController::class, 'revokeInvitation'])
        ->middleware('throttle:10,1')
        ->name('workspaces.invitations.destroy');
    Route::post('/workspaces/{workspace}/invitations/{invitation}/resend', [WorkspaceMembersController::class, 'resendInvitation'])
        ->middleware('throttle:5,1')
        ->name('workspaces.invitations.resend');
    Route::post('/workspaces/{workspace}/leave', [WorkspaceMembersController::class, 'leave'])
        ->middleware('throttle:5,1')
        ->name('workspaces.leave');
    Route::post('/workspaces/{workspace}/members/{user}/transfer-ownership', [WorkspaceMembersController::class, 'transferOwnership'])
        ->middleware('throttle:5,1')
        ->name('workspaces.members.transfer-ownership');
    Route::post('/workspaces/{workspace}/ownership-transfers/{transfer}/cancel', [WorkspaceOwnershipTransferController::class, 'cancel'])
        ->middleware('throttle:5,1')
        ->name('workspaces.ownership-transfers.cancel');
    Route::patch('/workspaces/{workspace}/members/{user}', [WorkspaceMembersController::class, 'update'])
        ->middleware('throttle:20,1')
        ->name('workspaces.members.update');
    Route::delete('/workspaces/{workspace}/members/{user}', [WorkspaceMembersController::class, 'destroy'])
        ->middleware('throttle:20,1')
        ->name('workspaces.members.destroy');
});

require __DIR__.'/operations.php';

require __DIR__.'/business-finance.php';

require __DIR__.'/advanced-finance.php';

require __DIR__.'/store-catalog.php';

require __DIR__.'/hospitality.php';

require __DIR__.'/personal-finance-recurring.php';

require __DIR__.'/restaurant.php';

require __DIR__.'/gaming.php';

require __DIR__.'/settings.php';

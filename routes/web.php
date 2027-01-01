<?php

use App\Http\Controllers\Announcements\AnnouncementInboxController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\Invitations\WorkspaceInvitationController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LenyaClubController;
use App\Http\Controllers\LenyaClubFlameLabController;
use App\Http\Controllers\LenyaClubGamesController;
use App\Http\Controllers\LenyaClubLearningGuideController;
use App\Http\Controllers\LenyaClubPosterController;
use App\Http\Controllers\LenyaClubQrController;
use App\Http\Controllers\PersonalFinance\PersonalFinanceAccountController;
use App\Http\Controllers\PersonalFinance\PersonalFinanceBudgetController;
use App\Http\Controllers\PersonalFinance\PersonalFinanceCalendarController;
use App\Http\Controllers\PersonalFinance\PersonalFinanceReportController;
use App\Http\Controllers\PersonalFinance\PersonalFinanceSavingGoalController;
use App\Http\Controllers\PersonalFinance\PersonalFinanceTransactionController;
use App\Http\Controllers\PersonalFinance\ShowPersonalFinanceDashboardController;
use App\Http\Controllers\Plans\ShowPlansController;
use App\Http\Controllers\Plans\ShowPublicPlansController;
use App\Http\Controllers\PlatformMissionsController;
use App\Http\Controllers\Subscriptions\DowngradeSubscriptionController;
use App\Http\Controllers\Subscriptions\ShowCurrentSubscriptionController;
use App\Http\Controllers\Subscriptions\SubscriptionCancellationController;
use App\Http\Controllers\Tenancy\OpenPersonalAccountPageController;
use App\Http\Controllers\Tenancy\SwitchCurrentTenantController;
use App\Http\Controllers\Tenancy\TenantMembersController;
use App\Http\Controllers\UnifiedSearchController;
use App\Http\Controllers\UserActivity\UpdateUserActivityTimezoneController;
use App\Http\Controllers\UserActivity\UserActivityController;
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
use App\Http\Controllers\Workspaces\WorkspaceBrandController;
use App\Http\Controllers\Workspaces\WorkspaceBudgetController;
use App\Http\Controllers\Workspaces\WorkspaceFinancialAccountController;
use App\Http\Controllers\Workspaces\WorkspaceFinancialReportController;
use App\Http\Controllers\Workspaces\WorkspaceIndustryPackController;
use App\Http\Controllers\Workspaces\WorkspaceLedgerController;
use App\Http\Controllers\Workspaces\WorkspaceMembersController;
use App\Http\Controllers\Workspaces\WorkspaceOwnershipTransferController;
use App\Http\Controllers\Workspaces\WorkspaceSettingsController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', LandingController::class)->name('home');

// Public product documentation; intentionally outside authenticated route groups.
Route::middleware('throttle:120,1')->group(function () {
    Route::get('/docs', [DocsController::class, 'index'])->name('docs.index');
    Route::get('/docs/{slug}', [DocsController::class, 'show'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->name('docs.show');
    Route::post('/docs/{slug}/feedback', [DocsController::class, 'feedback'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->name('docs.feedback');
});
Route::get('/pricing', ShowPublicPlansController::class)->name('pricing.index');

$dashboardMiddleware = ['auth'];

if (config('auth.email_verification_required', true)) {
    $dashboardMiddleware[] = 'verified';
}

Route::middleware($dashboardMiddleware)->group(function () {
    Route::get('/search', UnifiedSearchController::class)
        ->middleware('throttle:60,1')
        ->name('search.index');

    Route::get('/personal-account/open/{target}', OpenPersonalAccountPageController::class)
        ->where('target', '[A-Za-z0-9._-]{1,80}')
        ->middleware(['signed:relative', 'throttle:10,1'])
        ->name('personal-account.open');

    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('/features', fn () => Inertia::render('features/index'))
        ->name('features.index');
    Route::get('/workspaces', fn () => Inertia::render('workspaces/index'))
        ->name('workspaces.index');

    Route::get('/club', LenyaClubController::class)->middleware('throttle:60,1')->name('club.index');
    Route::get('/club/guide', [LenyaClubLearningGuideController::class, 'index'])
        ->middleware('throttle:60,1')
        ->name('club.guide.index');
    Route::post('/club/guide/complete', [LenyaClubLearningGuideController::class, 'complete'])
        ->middleware('throttle:5,1')
        ->name('club.guide.complete');
    Route::get('/club/flame', LenyaClubFlameLabController::class)->middleware('throttle:30,1')->name('club.flame.index');
    Route::get('/club/flame/quota', [LenyaClubFlameLabController::class, 'quota'])->middleware('throttle:60,1')->name('club.flame.quota');
    Route::post('/club/flame/reserve', [LenyaClubFlameLabController::class, 'reserve'])->middleware('throttle:30,1')->name('club.flame.reserve');
    Route::get('/club/qr', [LenyaClubQrController::class, 'index'])->middleware('throttle:60,1')->name('club.qr.index');
    Route::post('/club/qr', [LenyaClubQrController::class, 'store'])->middleware('throttle:10,1')->name('club.qr.store');
    Route::get('/club/qr/{qr}/download', [LenyaClubQrController::class, 'download'])->whereNumber('qr')->middleware('throttle:30,1')->name('club.qr.download');
    Route::delete('/club/qr/{qr}', [LenyaClubQrController::class, 'destroy'])->whereNumber('qr')->middleware('throttle:10,1')->name('club.qr.destroy');
    Route::get('/club/posters', [LenyaClubPosterController::class, 'index'])->middleware('throttle:60,1')->name('club.poster.index');
    Route::post('/club/posters', [LenyaClubPosterController::class, 'store'])->middleware('throttle:10,1')->name('club.poster.store');
    Route::get('/club/posters/{poster}/download', [LenyaClubPosterController::class, 'download'])->whereNumber('poster')->middleware('throttle:30,1')->name('club.poster.download');
    Route::delete('/club/posters/{poster}', [LenyaClubPosterController::class, 'destroy'])->whereNumber('poster')->middleware('throttle:10,1')->name('club.poster.destroy');
    Route::get('/club/games', [LenyaClubGamesController::class, 'index'])->middleware('throttle:60,1')->name('club.games.index');
    Route::get('/club/games/{game}', [LenyaClubGamesController::class, 'show'])->whereIn('game', ['inventory', 'financial'])->middleware('throttle:60,1')->name('club.games.show');
    Route::post('/club/games/{game}/start', [LenyaClubGamesController::class, 'start'])->whereIn('game', ['inventory', 'financial'])->middleware('throttle:10,1')->name('club.games.start');
    Route::get('/club/games/{game}/attempts/{attempt}', [LenyaClubGamesController::class, 'attempt'])->whereIn('game', ['inventory', 'financial'])->whereNumber('attempt')->middleware('throttle:60,1')->name('club.games.attempt');
    Route::post('/club/games/{game}/attempts/{attempt}/submit', [LenyaClubGamesController::class, 'submit'])->whereIn('game', ['inventory', 'financial'])->whereNumber('attempt')->middleware('throttle:10,1')->name('club.games.submit');

    Route::get('/dashboard/activity', [UserActivityController::class, 'index'])
        ->middleware('throttle:60,1')
        ->name('dashboard.activity.index');
    Route::get('/dashboard/activity/day', [UserActivityController::class, 'showDay'])
        ->middleware('throttle:60,1')
        ->name('dashboard.activity.day');
    Route::patch('/dashboard/activity/timezone', UpdateUserActivityTimezoneController::class)
        ->middleware('throttle:10,1')
        ->name('dashboard.activity.timezone');

    Route::get('/announcements', [AnnouncementInboxController::class, 'index'])->name('announcements.index');
    Route::patch('/announcements/read-selected', [AnnouncementInboxController::class, 'markSelectedRead'])->middleware('throttle:10,1')->name('announcements.read-selected');
    Route::patch('/announcements/archive-selected', [AnnouncementInboxController::class, 'archiveSelected'])->middleware('throttle:10,1')->name('announcements.archive-selected');
    Route::patch('/announcements/{announcement}/archive', [AnnouncementInboxController::class, 'archive'])->whereNumber('announcement')->middleware('throttle:30,1')->name('announcements.archive');
    Route::patch('/announcements/{announcement}/restore', [AnnouncementInboxController::class, 'restore'])->whereNumber('announcement')->middleware('throttle:30,1')->name('announcements.restore');
    Route::patch('/announcements/{announcement}/read', [AnnouncementInboxController::class, 'markRead'])->whereNumber('announcement')->middleware('throttle:60,1')->name('announcements.read');
    Route::patch('/announcements/read-all', [AnnouncementInboxController::class, 'markAllRead'])->middleware('throttle:10,1')->name('announcements.read-all');

    Route::get('/club/missions', [PlatformMissionsController::class, 'index'])
        ->middleware('throttle:60,1')
        ->name('club.missions.index');
    Route::get('/missions', [PlatformMissionsController::class, 'index'])->name('missions.index');
    Route::post('/missions/{mission}/submissions', [PlatformMissionsController::class, 'submit'])
        ->whereNumber('mission')
        ->middleware('throttle:10,1')
        ->name('missions.submissions.store');
    Route::post('/rewards/{reward}/redemptions', [PlatformMissionsController::class, 'redeem'])
        ->whereNumber('reward')
        ->middleware('throttle:5,1')
        ->name('rewards.redemptions.store');
    Route::post('/rewards/redemptions/{redemption}/activate', [PlatformMissionsController::class, 'activate'])
        ->whereNumber('redemption')
        ->middleware('throttle:5,1')
        ->name('rewards.redemptions.activate');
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
    Route::get('/api/subscription/current', ShowCurrentSubscriptionController::class)
        ->middleware('throttle:60,1')
        ->name('subscription.current');
    Route::post('/subscription/downgrade', DowngradeSubscriptionController::class)
        ->middleware('throttle:5,1')
        ->name('subscription.downgrade');

    Route::post('/subscription/cancellation', [SubscriptionCancellationController::class, 'schedule'])
        ->middleware('throttle:5,1')
        ->name('subscription.cancellation.schedule');
    Route::post('/subscription/cancellation/resume', [SubscriptionCancellationController::class, 'resume'])
        ->middleware('throttle:5,1')
        ->name('subscription.cancellation.resume');

    Route::post('/tenant/switch', SwitchCurrentTenantController::class)
        ->middleware('throttle:10,1')
        ->name('tenant.switch');
    Route::get('/tenant/members', [TenantMembersController::class, 'index'])
        ->name('tenant.members.index');
    Route::patch('/tenant/members/{member}/status', [TenantMembersController::class, 'updateStatus'])
        ->whereNumber('member')
        ->middleware('throttle:15,1')
        ->name('tenant.members.status');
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
    Route::get('/workspaces/{workspace}/industry-pack', [WorkspaceIndustryPackController::class, 'index'])->name('workspaces.industry-packs.index');
    Route::patch('/workspaces/{workspace}/industry-pack/settings', [WorkspaceIndustryPackController::class, 'updateSettings'])
        ->middleware('throttle:10,1')
        ->name('workspaces.industry-packs.settings');
    Route::patch('/workspaces/{workspace}/industry-pack/configure', [WorkspaceIndustryPackController::class, 'configure'])
        ->middleware('throttle:10,1')
        ->name('workspaces.industry-packs.configure');
    Route::post('/workspaces/{workspace}/industry-pack/enable', [WorkspaceIndustryPackController::class, 'enable'])
        ->middleware('throttle:10,1')
        ->name('workspaces.industry-packs.enable');
    Route::post('/workspaces/{workspace}/industry-pack/disable', [WorkspaceIndustryPackController::class, 'disable'])
        ->middleware('throttle:10,1')
        ->name('workspaces.industry-packs.disable');
    Route::get('/workspaces/{workspace}/branding', [WorkspaceBrandController::class, 'edit'])->name('workspaces.branding.edit');
    Route::patch('/workspaces/{workspace}/branding', [WorkspaceBrandController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('workspaces.branding.update');
    Route::post('/workspaces/{workspace}/branding/assets', [WorkspaceBrandController::class, 'uploadLogo'])
        ->middleware('throttle:6,1')
        ->name('workspaces.branding.assets.store');
    Route::get('/workspaces/{workspace}/branding/assets/{asset}', [WorkspaceBrandController::class, 'asset'])
        ->whereNumber('asset')
        ->name('workspaces.branding.assets.show');
    Route::middleware('workspace.module:branches')->group(function (): void {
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
        Route::post('/branches/{branch}/members/bulk-status', [BranchMembersController::class, 'bulkUpdateStatus'])->middleware('throttle:10,1')->name('branches.members.bulk-status');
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
    });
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
    Route::post('/workspaces/{workspace}/permissions', [WorkspaceMembersController::class, 'storePermissionDefinition'])
        ->middleware('throttle:10,1')
        ->name('workspaces.permissions.store');
    Route::delete('/workspaces/{workspace}/permissions/{permissionDefinition}', [WorkspaceMembersController::class, 'destroyPermissionDefinition'])
        ->middleware('throttle:10,1')
        ->name('workspaces.permissions.destroy');
    Route::delete('/workspaces/{workspace}/roles/{roleKey}', [WorkspaceMembersController::class, 'destroyRole'])
        ->middleware('throttle:10,1')
        ->name('workspaces.roles.destroy');
    Route::patch('/workspaces/{workspace}/roles/{roleKey}', [WorkspaceMembersController::class, 'updateRole'])
        ->middleware('throttle:10,1')
        ->name('workspaces.roles.update');
    Route::post('/workspaces/{workspace}/roles/{roleKey}/copy', [WorkspaceMembersController::class, 'copyRole'])
        ->middleware('throttle:10,1')
        ->name('workspaces.roles.copy');
    Route::post('/workspaces/{workspace}/roles', [WorkspaceMembersController::class, 'storeRole'])
        ->middleware('throttle:10,1')
        ->name('workspaces.roles.store');
    Route::delete('/workspaces/{workspace}/roles/{roleKey}', [WorkspaceMembersController::class, 'destroyRole'])
        ->middleware('throttle:10,1')
        ->name('workspaces.roles.destroy');
    Route::post('/workspaces/{workspace}/invitations/bulk-revoke', [WorkspaceMembersController::class, 'bulkRevokeInvitations'])
        ->middleware('throttle:10,1')
        ->name('workspaces.invitations.bulk-revoke');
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
    Route::post('/workspaces/{workspace}/members/bulk-status', [WorkspaceMembersController::class, 'bulkUpdateStatus'])
        ->middleware('throttle:10,1')
        ->name('workspaces.members.bulk-status');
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

require __DIR__.'/payroll.php';

require __DIR__.'/store-catalog.php';

require __DIR__.'/hospitality.php';

require __DIR__.'/rental.php';
require __DIR__.'/industry-workflows.php';

require __DIR__.'/personal-finance-recurring.php';

require __DIR__.'/restaurant.php';

require __DIR__.'/gaming.php';

require __DIR__.'/settings.php';

require __DIR__.'/payments.php';
require __DIR__.'/manufacturing.php';
require __DIR__.'/projects.php';

require __DIR__.'/loyalty.php';

require __DIR__.'/api-tokens.php';

require __DIR__.'/sms.php';

require __DIR__.'/data-exchange.php';

require __DIR__.'/webhooks.php';

require __DIR__.'/integration-health.php';

require __DIR__.'/growth.php';

<?php

namespace App\Ai\Actions;

use App\Ai\Actions\Providers\ActionsToolProvider;
use App\Ai\Actions\Providers\LoyaltyActionToolProvider;
use App\Ai\Actions\Providers\LoyaltyReadToolProvider;
use App\Ai\Actions\Providers\ManufacturingActionToolProvider;
use App\Ai\Actions\Providers\PayrollActionToolProvider;
use App\Ai\Actions\Providers\PersonalFinanceAccountActionToolProvider;
use App\Ai\Actions\Providers\PersonalFinanceActionToolProvider;
use App\Ai\Actions\Providers\PersonalFinancePageReadToolProvider;
use App\Ai\Actions\Providers\PersonalFinancePlanningActionToolProvider;
use App\Ai\Actions\Providers\PersonalFinanceReadToolProvider;
use App\Ai\Actions\Providers\PersonalMemoryActionToolProvider;
use App\Ai\Actions\Providers\PersonalMemorySearchToolProvider;
use App\Ai\Actions\Providers\PersonalProfileReadToolProvider;
use App\Ai\Actions\Providers\ProjectAccountingActionToolProvider;
use App\Ai\Actions\Providers\RestaurantReservationToolProvider;
use App\Ai\Actions\Providers\SharedOperationsActionToolProvider;
use App\Ai\Actions\Providers\VerticalOperationsActionToolProvider;
use App\Ai\Actions\Providers\VerticalOperationsReadToolProvider;
use App\Ai\Actions\Providers\WorkflowSequenceToolProvider;
use App\Ai\Actions\Providers\WorkspaceApiTokenStatusReadToolProvider;
use App\Ai\Actions\Providers\WorkspaceCostCenterToolProvider;
use App\Ai\Actions\Providers\WorkspaceDataExchangeStatusReadToolProvider;
use App\Ai\Actions\Providers\WorkspaceFinancialDocumentsReadToolProvider;
use App\Ai\Actions\Providers\WorkspaceInvitationSummaryReadToolProvider;
use App\Ai\Actions\Providers\WorkspaceKnowledgeSearchToolProvider;
use App\Ai\Actions\Providers\WorkspaceKnowledgeSourceManagementToolProvider;
use App\Ai\Actions\Providers\WorkspaceKnowledgeSourcesReadToolProvider;
use App\Ai\Actions\Providers\WorkspaceLedgerReadToolProvider;
use App\Ai\Actions\Providers\WorkspaceMemoryActionToolProvider;
use App\Ai\Actions\Providers\WorkspaceMemorySearchToolProvider;
use App\Ai\Actions\Providers\WorkspaceOwnershipTransferSummaryReadToolProvider;
use App\Ai\Actions\Providers\WorkspaceSettingsReadToolProvider;
use App\Ai\Actions\Providers\WorkspaceSmsStatusReadToolProvider;
use App\Ai\Actions\Providers\WorkspaceSubscriptionReadToolProvider;
use App\Ai\Actions\Providers\WorkspaceWebhookStatusReadToolProvider;
use App\Ai\Contracts\AiActionLifecycleProvider;
use App\Ai\Forms\FormCatalogContextProvider;
use App\Ai\Forms\FormDraftService;
use App\Ai\Forms\FormRegistry;
use App\Ai\Forms\FormsToolProvider;
use App\Ai\Knowledge\NavigationToolProvider;
use App\Ai\Providers\GrowthPlatformAdminToolProvider;
use App\Services\Financial\FinancialDocumentService;
use Illuminate\Support\ServiceProvider;

final class ActionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ToolSchemaValidator::class);
        $this->app->singleton(ToolPermissionGuard::class);
        $this->app->singleton(ToolRegistry::class);
        $this->app->singleton(ActionsContextFactory::class);
        $this->app->singleton(ActionLifecycleService::class);
        $this->app->singleton(AiActionLifecycleProvider::class, ActionLifecycleService::class);
        $this->app->singleton(FormRegistry::class);
        $this->app->singleton(FormDraftService::class);
        $this->app->singleton(ActionsToolProvider::class);
        $this->app->singleton(RestaurantReservationToolProvider::class);
        $this->app->singleton(GrowthPlatformAdminToolProvider::class);
        $this->app->singleton(VerticalOperationsReadToolProvider::class);
        $this->app->singleton(AiActionWorkflowService::class);
        $this->app->singleton(WorkflowSequenceToolProvider::class);
        $this->app->singleton(VerticalOperationsActionToolProvider::class);
        $this->app->singleton(PersonalFinanceReadToolProvider::class);
        $this->app->singleton(PersonalFinancePageReadToolProvider::class);
        $this->app->singleton(PersonalFinanceActionToolProvider::class);
        $this->app->singleton(PersonalFinanceAccountActionToolProvider::class);
        $this->app->singleton(PersonalFinancePlanningActionToolProvider::class);
        $this->app->singleton(PersonalProfileReadToolProvider::class);
        $this->app->singleton(SharedOperationsActionToolProvider::class);
        $this->app->singleton(LoyaltyActionToolProvider::class);
        $this->app->singleton(LoyaltyReadToolProvider::class);
        $this->app->singleton(ProjectAccountingActionToolProvider::class);
        $this->app->singleton(ManufacturingActionToolProvider::class);
        $this->app->singleton(WorkspaceLedgerReadToolProvider::class);
        $this->app->singleton(WorkspaceFinancialDocumentsReadToolProvider::class);
        $this->app->singleton(WorkspaceInvitationSummaryReadToolProvider::class);
        $this->app->singleton(WorkspaceOwnershipTransferSummaryReadToolProvider::class);
        $this->app->singleton(WorkspaceCostCenterToolProvider::class);
        $this->app->singleton(WorkspaceDataExchangeStatusReadToolProvider::class);
        $this->app->singleton(WorkspaceWebhookStatusReadToolProvider::class);
        $this->app->singleton(WorkspaceSmsStatusReadToolProvider::class);
        $this->app->singleton(WorkspaceApiTokenStatusReadToolProvider::class);
        $this->app->singleton(WorkspaceSettingsReadToolProvider::class);
        $this->app->singleton(WorkspaceKnowledgeSourcesReadToolProvider::class);
        $this->app->singleton(WorkspaceKnowledgeSourceManagementToolProvider::class);
        $this->app->singleton(WorkspaceMemoryActionToolProvider::class);
        $this->app->singleton(WorkspaceMemorySearchToolProvider::class);
        $this->app->singleton(WorkspaceKnowledgeSearchToolProvider::class);
        $this->app->singleton(PersonalMemoryActionToolProvider::class);
        $this->app->singleton(PersonalMemorySearchToolProvider::class);
        $this->app->singleton(WorkspaceSubscriptionReadToolProvider::class);
        $this->app->singleton(FinancialDocumentService::class);
        $this->app->singleton(PayrollActionToolProvider::class);
        $this->app->singleton(FormsToolProvider::class);
        $this->app->scoped(FormCatalogContextProvider::class);
        // Navigation is a core assistant capability; register it before optional business tools
        // so bounded model tool catalogs do not silently omit safe page navigation.
        $this->app->tag(
            [NavigationToolProvider::class, WorkspaceKnowledgeSourcesReadToolProvider::class, WorkspaceKnowledgeSearchToolProvider::class, WorkspaceKnowledgeSourceManagementToolProvider::class, PersonalMemoryActionToolProvider::class, WorkspaceMemoryActionToolProvider::class, WorkspaceMemorySearchToolProvider::class, PersonalMemorySearchToolProvider::class],
            ToolRegistry::PROVIDER_TAG,
        );
        $this->app->tag(
            [
                ActionsToolProvider::class,
                RestaurantReservationToolProvider::class,
                GrowthPlatformAdminToolProvider::class,
                FormsToolProvider::class,
                PersonalFinanceReadToolProvider::class,
                PersonalFinancePageReadToolProvider::class,
                PersonalFinanceActionToolProvider::class,
                PersonalFinanceAccountActionToolProvider::class,
                PersonalFinancePlanningActionToolProvider::class,
                PersonalProfileReadToolProvider::class,
                VerticalOperationsReadToolProvider::class,
                VerticalOperationsActionToolProvider::class,
                SharedOperationsActionToolProvider::class,
                LoyaltyActionToolProvider::class,
                LoyaltyReadToolProvider::class,
                ProjectAccountingActionToolProvider::class,
                ManufacturingActionToolProvider::class,
                WorkspaceLedgerReadToolProvider::class,
                WorkspaceFinancialDocumentsReadToolProvider::class,
                WorkspaceInvitationSummaryReadToolProvider::class,
                WorkspaceOwnershipTransferSummaryReadToolProvider::class,
                WorkspaceCostCenterToolProvider::class,
                WorkspaceDataExchangeStatusReadToolProvider::class,
                WorkspaceWebhookStatusReadToolProvider::class,
                WorkspaceSmsStatusReadToolProvider::class,
                WorkspaceApiTokenStatusReadToolProvider::class,
                WorkspaceSettingsReadToolProvider::class,
                WorkspaceSubscriptionReadToolProvider::class,
                PayrollActionToolProvider::class,
                WorkflowSequenceToolProvider::class,
            ],
            ToolRegistry::PROVIDER_TAG,
        );
        $this->app->tag(
            [FormCatalogContextProvider::class],
            'lenya.ai.context-providers',
        );
    }
}

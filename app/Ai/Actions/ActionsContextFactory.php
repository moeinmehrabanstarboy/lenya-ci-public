<?php

namespace App\Ai\Actions;

use App\Ai\Actions\Models\AiActionRun;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ActionsContextFactory
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    /** @return array<string, mixed> */
    public function fromRequest(Request $request, ?string $actionPublicId = null): array
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            throw new AuthorizationException('An authenticated user is required for AI actions.');
        }

        if (! DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists()) {
            throw new AuthorizationException('Disabled accounts cannot access AI actions.');
        }

        if (is_string($actionPublicId) && $actionPublicId !== '') {
            $action = AiActionRun::query()
                ->where('public_id', $actionPublicId)
                ->where('user_id', $actor->getKey())
                ->first();

            $personalFinancePrivateAction = $action !== null
                && str_starts_with((string) $action->tool_key, 'personal.finance.');
            $personalMemoryPrivateAction = $action !== null
                && str_starts_with((string) $action->tool_key, 'personal.memory.');

            if ($personalFinancePrivateAction || $personalMemoryPrivateAction) {
                $tenant = $actor->personalTenant()->first();

                if (! $tenant instanceof Tenant || (int) $tenant->personal_owner_id !== (int) $actor->getKey()) {
                    throw new AuthorizationException('The authenticated user does not own this Personal Finance action scope.');
                }

                $workspace = Workspace::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('personal_tenant_id', $tenant->getKey())
                    ->where('type', 'personal')
                    ->whereNull('archived_at')
                    ->first();

                if (! $workspace instanceof Workspace
                    || (int) $action->tenant_id !== (int) $tenant->getKey()
                    || (int) $action->workspace_id !== (int) $workspace->getKey()
                    || ! $tenant->users()->whereKey($actor->getKey())->wherePivot('role', 'owner')->wherePivot('status', 'active')->exists()
                    || ! $workspace->users()
                        ->whereKey($actor->getKey())
                        ->wherePivot('tenant_id', $tenant->getKey())
                        ->wherePivot('role', 'owner')
                        ->wherePivot('status', 'active')
                        ->exists()) {
                    throw new AuthorizationException('The Personal Finance action is not available in the authenticated owner scope.');
                }

                $this->currentTenant->set($tenant);
                $this->currentWorkspace->set($workspace);

                return $this->context($actor, $tenant, $workspace, $request, $personalFinancePrivateAction, $personalMemoryPrivateAction);
            }
        }

        $tenant = $this->currentTenant->require();
        $workspace = $this->currentWorkspace->require();

        if ((int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException('An authenticated user in the active tenant and workspace is required.');
        }

        return $this->context($actor, $tenant, $workspace, $request, false, false);
    }

    /** @return array<string, mixed> */
    private function context(
        User $actor,
        Tenant $tenant,
        Workspace $workspace,
        Request $request,
        bool $personalFinancePrivateAction,
        bool $personalMemoryPrivateAction,
    ): array {
        $requestId = $request->attributes->get('ai_request_id');
        if (! is_string($requestId) || trim($requestId) === '') {
            $requestId = (string) Str::uuid();
            $request->attributes->set('ai_request_id', $requestId);
        }

        $scope = ($personalFinancePrivateAction || $personalMemoryPrivateAction)
            ? 'private'
            : 'workspace';

        return [
            'user' => $actor,
            'user_id' => (int) $actor->getKey(),
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => $scope,
            'request_id' => $requestId,
            'personal_finance_private_action' => $personalFinancePrivateAction,
            'personal_memory_private_action' => $personalMemoryPrivateAction,
        ];
    }
}

<?php

namespace App\Ai\Actions;

use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ActionsContextFactory
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    /** @return array<string, mixed> */
    public function fromRequest(Request $request): array
    {
        $actor = $request->user();
        $tenant = $this->currentTenant->require();
        $workspace = $this->currentWorkspace->require();

        if (! $actor instanceof User
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            throw new AuthorizationException('An authenticated user in the active tenant and workspace is required.');
        }

        $requestId = $request->attributes->get('ai_request_id');
        if (! is_string($requestId) || trim($requestId) === '') {
            $requestId = (string) Str::uuid();
            $request->attributes->set('ai_request_id', $requestId);
        }

        return [
            'user' => $actor,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => $requestId,
        ];
    }
}

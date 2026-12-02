<?php

namespace App\Services\Audit;

use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Database\Eloquent\Collection;

class ListWorkspaceAuditEvents
{
    public function __construct(
        private readonly WorkspaceAuthorization $authorization,
    ) {
    }

    /**
     * @return Collection<int, AuditEvent>
     */
    public function execute(Workspace $workspace, Tenant $tenant, User $actor): Collection
    {
        $this->authorization->assertCanManage($workspace, $tenant, $actor, false, 'members.view');

        return AuditEvent::query()
            ->with('actor:id,name')
            ->where('workspace_id', $workspace->getKey())
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get();
    }
}
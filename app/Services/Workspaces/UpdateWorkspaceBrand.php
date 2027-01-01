<?php

namespace App\Services\Workspaces;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceBrand;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Support\Facades\DB;

final class UpdateWorkspaceBrand
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * @param  array{display_name:?string,slogan:?string,description:?string}  $data
     */
    public function execute(Workspace $workspace, User $actor, array $data): WorkspaceBrand
    {
        $tenant = $this->currentTenant->require();

        if ((int) $workspace->tenant_id !== (int) $tenant->getKey()) {
            abort(404);
        }

        return DB::transaction(function () use ($workspace, $actor, $tenant, $data): WorkspaceBrand {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            $brand = WorkspaceBrand::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->lockForUpdate()
                ->first();

            $before = [
                'display_name' => $brand?->display_name,
                'slogan' => $brand?->slogan,
                'description' => $brand?->description,
            ];

            if (! $brand) {
                $brand = WorkspaceBrand::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $lockedWorkspace->getKey(),
                    ...$data,
                    'revision' => 1,
                    'created_by' => $actor->getKey(),
                    'updated_by' => $actor->getKey(),
                ]);
            } else {
                $brand->fill($data);
                $brand->revision = (int) $brand->revision + 1;
                $brand->updated_by = $actor->getKey();
                $brand->save();
            }

            $changedFields = [];

            foreach (array_keys($data) as $field) {
                if (($before[$field] ?? null) !== ($data[$field] ?? null)) {
                    $changedFields[] = $field;
                }
            }

            if ($changedFields !== []) {
                $this->audit->execute(
                    $tenant,
                    $lockedWorkspace,
                    $actor,
                    'workspace.brand.updated',
                    (int) $brand->getKey(),
                    ['changed_fields' => $changedFields],
                );
            }

            return $brand->refresh();
        });
    }
}

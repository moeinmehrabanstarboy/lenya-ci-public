<?php

namespace App\Services\Workspaces;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Services\Subscriptions\EntitlementService;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateBranch
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspaceAuthorization $authorization,
        private readonly EntitlementService $entitlements,
        private readonly RecordAuditEvent $auditEvents,
        private readonly AutomaticBusinessResourceCodeGenerator $resourceCodes,
    ) {}

    public function execute(
        Workspace $workspace,
        User $user,
        array $data
    ): Branch {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $user,
            $data
        ): Branch {
            // Lock the workspace first, then its organization. Every branch mutation
            // uses this same lock order, serializing main-branch changes.
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage(
                $lockedWorkspace,
                $tenant,
                $user,
                true,
                'branches.manage',
            );

            $organization = Organization::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->lockForUpdate()
                ->first();

            if (! $organization) {
                throw ValidationException::withMessages([
                    'workspace' => 'The workspace does not have an organization.',
                ]);
            }

            if (! $organization->isActive()) {
                throw ValidationException::withMessages([
                    'workspace' => 'برای ایجاد شعبه جدید، ابتدا سازمان را فعال کنید.',
                ]);
            }

            $this->entitlements->assertCanCreateBranch($tenant, $lockedWorkspace);

            $hasMainBranch = Branch::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('organization_id', $organization->getKey())
                ->where('is_main', true)
                ->exists();

            // The first branch is always the main branch, even if the client
            // omits the flag or submits false.
            $isMain = ! $hasMainBranch || (bool) ($data['is_main'] ?? false);
            $branchStatus = $data['status'] ?? 'active';

            if ($isMain && $branchStatus !== 'active') {
                throw ValidationException::withMessages([
                    'status' => 'شعبه اصلی باید فعال باشد.',
                ]);
            }

            if ($isMain) {
                $previousMainBranches = Branch::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('organization_id', $organization->getKey())
                    ->where('is_main', true)
                    ->lockForUpdate()
                    ->get();

                Branch::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('organization_id', $organization->getKey())
                    ->where('is_main', true)
                    ->update(['is_main' => false]);

                foreach ($previousMainBranches as $previousMainBranch) {
                    $this->auditEvents->execute(
                        $tenant,
                        $lockedWorkspace,
                        $user,
                        'workspace.branch.updated',
                        (int) $previousMainBranch->getKey(),
                        [
                            'before' => [
                                'status' => $previousMainBranch->status,
                                'is_main' => true,
                            ],
                            'after' => [
                                'status' => $previousMainBranch->status,
                                'is_main' => false,
                            ],
                            'changed_fields' => ['is_main'],
                        ],
                    );
                }
            }

            $branchCode = $this->resourceCodes->next(
                (int) $tenant->getKey(),
                (int) $lockedWorkspace->getKey(),
                'organization:'.$organization->getKey(),
                'workspace.branch',
                'BR',
                'branches',
                'code',
                ['organization_id' => (int) $organization->getKey()],
            );

            $branch = Branch::create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'organization_id' => $organization->getKey(),
                'name' => $data['name'],
                'code' => $branchCode,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'country_code' => $data['country_code'] ?? 'IR',
                'province' => $data['province'] ?? null,
                'city' => $data['city'] ?? null,
                'address' => $data['address'] ?? null,
                'postal_code' => $data['postal_code'] ?? null,
                'is_main' => $isMain,
                'status' => $branchStatus,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $user,
                'workspace.branch.created',
                (int) $branch->getKey(),
                [
                    'status' => $branch->status,
                    'is_main' => $branch->is_main,
                ],
            );

            app(RecordPlatformIntelligenceEvent::class)->record(
                eventName: 'feature.used',
                userId: (int) $user->getKey(),
                tenantId: (int) $tenant->getKey(),
                workspaceId: (int) $lockedWorkspace->getKey(),
                module: 'workspace',
                properties: ['feature_key' => 'workspace.branch.create'],
            );

            return $branch;
        });
    }
}

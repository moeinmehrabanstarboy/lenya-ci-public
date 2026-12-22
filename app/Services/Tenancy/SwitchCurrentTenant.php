<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SwitchCurrentTenant
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly RecordAuditEvent $auditEvents,
    ) {
    }

    public function execute(
        User $user,
        int $tenantId,
        Request $request
    ): Tenant {
        [$tenant, $isTenantChange] = DB::transaction(function () use ($user, $tenantId): array {
            $account = DB::table('users')
                ->where('id', $user->getKey())
                ->lockForUpdate()
                ->first(['id', 'disabled_at']);

            $membership = DB::table('tenant_user')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $user->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['id']);

            if ($account === null || $account->disabled_at !== null || $membership === null) {
                throw new AuthorizationException('An enabled account with active membership is required to switch Tenant context.');
            }

            $tenant = Tenant::query()
                ->whereKey($tenantId)
                ->lockForUpdate()
                ->firstOrFail();
            $isTenantChange = $this->currentTenant->id() !== (int) $tenant->getKey();

            if ($isTenantChange) {
                $personalWorkspace = Workspace::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('type', 'personal')
                    ->firstOrFail();

                $this->auditEvents->execute(
                    $tenant,
                    $personalWorkspace,
                    $user,
                    'tenant.switched',
                    (int) $tenant->getKey(),
                );
            }

            return [$tenant, $isTenantChange];
        }, 3);

        if ($isTenantChange) {
            $request->session()->forget('current_workspace_id');
        }

        $request->session()->put('current_tenant_id', $tenant->getKey());

        if ($isTenantChange) {
            $request->session()->regenerate();
        }

        $this->currentTenant->set($tenant);

        return $tenant;
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateApiToken
{
    public function __construct(private readonly WorkspacePermission $permissions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $currentTenant = app(CurrentTenant::class);
        $currentTenant->set(null);
        $previousUser = Auth::user();

        try {
            $presented = $request->bearerToken();

            if (! is_string($presented) || ! str_contains($presented, '.')) {
                return new JsonResponse(['error' => ['code' => 'unauthenticated', 'message' => 'توکن API معتبر نیست.']], 401);
            }

            [$prefix, $secret] = explode('.', $presented, 2);
            if (! preg_match('/^[a-z0-9]{12}$/', $prefix) || strlen($secret) !== 64) {
                return new JsonResponse(['error' => ['code' => 'unauthenticated', 'message' => 'توکن API معتبر نیست.']], 401);
            }

            $token = DB::table('api_tokens')
                ->where('token_prefix', $prefix)
                ->whereNull('revoked_at')
                ->first();

            if (! $token || ($token->expires_at !== null && now()->greaterThanOrEqualTo($token->expires_at)) || ! Hash::check($secret, $token->token_hash)) {
                return new JsonResponse(['error' => ['code' => 'unauthenticated', 'message' => 'توکن API معتبر نیست یا منقضی شده است.']], 401);
            }

            $workspaceId = (int) $request->route('workspace');
            if ($workspaceId !== (int) $token->workspace_id) {
                return new JsonResponse(['error' => ['code' => 'workspace_scope_mismatch', 'message' => 'این توکن به فضای کاری درخواست‌شده دسترسی ندارد.']], 403);
            }

            $tenant = Tenant::query()->find((int) $token->tenant_id);
            if (! $tenant) {
                return new JsonResponse(['error' => ['code' => 'unauthenticated', 'message' => 'مالک یا فضای کاری توکن دیگر فعال نیست.']], 401);
            }

            // Workspace has a fail-closed TenantScope. Establish the tenant from
            // the verified token before resolving any tenant-scoped model.
            $currentTenant->set($tenant);

            $workspace = Workspace::query()
                ->where('tenant_id', (int) $token->tenant_id)
                ->whereKey((int) $token->workspace_id)
                ->whereNull('archived_at')
                ->first();
            $user = User::query()
                ->whereKey((int) $token->user_id)
                ->whereNull('disabled_at')
                ->first();

            if (! $workspace || ! $user) {
                return new JsonResponse(['error' => ['code' => 'unauthenticated', 'message' => 'مالک یا فضای کاری توکن دیگر فعال نیست.']], 401);
            }

            $tenantMembership = DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $user->getKey())
                ->where('status', 'active')
                ->exists();
            $workspaceMembership = DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('user_id', $user->getKey())
                ->where('status', 'active')
                ->first(['role']);

            if (! $tenantMembership || ! $workspaceMembership) {
                return new JsonResponse(['error' => ['code' => 'unauthenticated', 'message' => 'عضویت مالک توکن دیگر فعال نیست.']], 401);
            }

            $key = 'public-api-token:'.$token->id;
            if (RateLimiter::tooManyAttempts($key, 120)) {
                return new JsonResponse(
                    ['error' => ['code' => 'rate_limited', 'message' => 'تعداد درخواست‌های این توکن از حد مجاز بیشتر است.']],
                    429,
                    ['Retry-After' => (string) RateLimiter::availableIn($key)],
                );
            }
            RateLimiter::hit($key, 60);

            Auth::setUser($user);
            $request->setUserResolver(static fn () => $user);
            $request->attributes->set('api_token', $token);
            $request->attributes->set('api_scopes', is_array($token->scopes) ? $token->scopes : (json_decode((string) $token->scopes, true) ?: []));
            $request->attributes->set('api_workspace_id', (int) $workspace->getKey());
            $request->attributes->set('api_tenant_id', (int) $tenant->getKey());
            $request->attributes->set('api_workspace_role', (string) $workspaceMembership->role);

            $role = (string) $workspaceMembership->role;
            $allWorkspaceAccess = in_array($role, ['owner', 'admin', 'manager'], true);
            $branchMemberships = DB::table('branch_memberships as memberships')
                ->join('branches', function ($join): void {
                    $join->on('branches.id', '=', 'memberships.branch_id')
                        ->on('branches.tenant_id', '=', 'memberships.tenant_id')
                        ->on('branches.workspace_id', '=', 'memberships.workspace_id');
                })
                ->where('memberships.tenant_id', $tenant->getKey())
                ->where('memberships.workspace_id', $workspace->getKey())
                ->where('memberships.user_id', $user->getKey())
                ->where('memberships.status', 'active')
                ->where('branches.status', 'active')
                ->get(['memberships.branch_id', 'memberships.role', 'branches.organization_id']);

            $organizationManager = $branchMemberships->firstWhere('role', 'organization_manager');
            if ($allWorkspaceAccess) {
                $allowedBranches = null;
            } elseif ($organizationManager) {
                $allowedBranches = DB::table('branches')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('organization_id', $organizationManager->organization_id)
                    ->where('status', 'active')
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();
            } elseif ($branchMemberships->isNotEmpty()) {
                $allowedBranches = $branchMemberships
                    ->pluck('branch_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
            } elseif ($this->permissions->allows($role, 'operations.view', (int) $workspace->getKey(), (int) $tenant->getKey())) {
                $allowedBranches = null;
            } else {
                $allowedBranches = [];
            }

            $request->attributes->set('api_allowed_branch_ids', $allowedBranches);

            DB::table('api_tokens')
                ->where('id', (int) $token->id)
                ->update(['last_used_at' => now(), 'updated_at' => now()]);

            AuditEvent::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'actor_user_id' => $user->getKey(),
                'event_key' => 'api.request.authenticated',
                'subject_type' => 'api_token',
                'subject_id' => (int) $token->id,
                'metadata' => [
                    'method' => $request->method(),
                    'route' => $request->route()?->getName() ?? $request->path(),
                ],
                'occurred_at' => now(),
            ]);

            return $next($request);
        } finally {
            $currentTenant->set(null);

            if ($previousUser !== null) {
                Auth::setUser($previousUser);
            } else {
                Auth::forgetGuards();
            }
        }
    }
}

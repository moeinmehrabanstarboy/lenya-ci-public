<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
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
    public function handle(Request $request, Closure $next): Response
    {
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
        $workspace = Workspace::query()
            ->where('tenant_id', (int) $token->tenant_id)
            ->whereKey((int) $token->workspace_id)
            ->whereNull('archived_at')
            ->first();
        $user = User::query()->find((int) $token->user_id);

        if (! $tenant || ! $workspace || ! $user) {
            return new JsonResponse(['error' => ['code' => 'unauthenticated', 'message' => 'مالک یا فضای کاری توکن دیگر فعال نیست.']], 401);
        }

        $tenantMembership = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $user->getKey())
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

        $currentTenant = app(CurrentTenant::class);
        $currentTenant->set($tenant);
        Auth::setUser($user);
        $request->setUserResolver(static fn () => $user);
        $request->attributes->set('api_token', $token);
        $request->attributes->set('api_scopes', is_array($token->scopes) ? $token->scopes : (json_decode((string) $token->scopes, true) ?: []));
        $request->attributes->set('api_workspace_id', (int) $workspace->getKey());
        $request->attributes->set('api_workspace_role', (string) $workspaceMembership->role);

        DB::table('api_tokens')
            ->where('id', (int) $token->id)
            ->update(['last_used_at' => now(), 'updated_at' => now()]);

        try {
            return $next($request);
        } finally {
            $currentTenant->set(null);
        }
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Integrations\ApiTokenService;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class EnsureApiTokenActiveForMutation
{
    public function __construct(private readonly ApiTokenService $tokens) {}

    public function handle(Request $request, Closure $next, string $requiredScope): Response
    {
        $token = $request->attributes->get('api_token');
        $actor = $request->user();
        $workspaceId = (int) $request->route('workspace');

        if (
            ! is_object($token)
            || ! isset($token->id)
            || ! $actor instanceof User
            || $workspaceId < 1
        ) {
            return $this->unauthenticated();
        }

        try {
            return DB::transaction(function () use ($request, $next, $token, $actor, $workspaceId, $requiredScope): Response {
                // Recheck the persisted account and both memberships first.
                // Then lock the token, matching ApiTokenService::revoke order.
                [$tenant, $workspace] = $this->tokens->lockMutationIdentity($workspaceId, $actor);

                $lockedToken = DB::table('api_tokens')
                    ->where('id', (int) $token->id)
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('user_id', $actor->getKey())
                    ->lockForUpdate()
                    ->first();

                if (
                    ! $lockedToken
                    || $lockedToken->revoked_at !== null
                    || ($lockedToken->expires_at !== null && now()->greaterThanOrEqualTo($lockedToken->expires_at))
                ) {
                    return $this->unauthenticated();
                }

                $scopes = is_array($lockedToken->scopes)
                    ? $lockedToken->scopes
                    : (json_decode((string) $lockedToken->scopes, true) ?: []);

                if (! is_array($scopes) || ! in_array($requiredScope, $scopes, true)) {
                    return new JsonResponse([
                        'error' => [
                            'code' => 'insufficient_scope',
                            'message' => 'توکن برای این عملیات مجوز لازم را ندارد.',
                            'required_scope' => $requiredScope,
                        ],
                    ], Response::HTTP_FORBIDDEN);
                }

                return $next($request);
            }, 3);
        } catch (AuthorizationException) {
            return $this->unauthenticated();
        }
    }

    private function unauthenticated(): JsonResponse
    {
        return new JsonResponse([
            'error' => [
                'code' => 'unauthenticated',
                'message' => 'توکن API دیگر معتبر نیست یا دسترسی مالک آن لغو شده است.',
            ],
        ], Response::HTTP_UNAUTHORIZED);
    }
}

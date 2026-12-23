<?php

namespace App\Http\Middleware;

use App\Support\Workspaces\WorkspacePermission;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireApiScope
{
    public function __construct(private readonly WorkspacePermission $permissions) {}

    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $scopes = $request->attributes->get('api_scopes', []);
        if (! is_array($scopes) || ! in_array($scope, $scopes, true)) {
            return new JsonResponse([
                'error' => [
                    'code' => 'insufficient_scope',
                    'message' => 'توکن برای این عملیات مجوز لازم را ندارد.',
                    'required_scope' => $scope,
                ],
            ], 403);
        }

        $role = (string) $request->attributes->get('api_workspace_role', '');
        $workspaceId = (int) $request->attributes->get('api_workspace_id', 0);
        $tenantId = (int) $request->attributes->get('api_tenant_id', 0);

        if ($role === '' || $workspaceId < 1 || $tenantId < 1) {
            return new JsonResponse([
                'error' => [
                    'code' => 'workspace_permission_denied',
                    'message' => 'زمینه Tenant و فضای کاری برای این توکن معتبر نیست.',
                ],
            ], 403);
        }

        $requiredPermission = match ($scope) {
            'parties:write', 'products:write', 'imports:write', 'webhooks:manage' => 'operations.manage',
            'sales:read' => 'finance.view',
            'loyalty:write' => 'operations.manage',
            'loyalty:read' => 'operations.view',
            'parties:read', 'products:read', 'imports:read', 'exports:request', 'exports:read' => 'operations.view',
            default => null,
        };

        if ($requiredPermission === null) {
            return new JsonResponse([
                'error' => [
                    'code' => 'unsupported_scope',
                    'message' => 'Scope درخواست پشتیبانی نمی‌شود.',
                ],
            ], 403);
        }

        try {
            $this->permissions->assert($role, $requiredPermission, $workspaceId, $tenantId);
        } catch (AuthorizationException) {
            return new JsonResponse([
                'error' => [
                    'code' => 'workspace_permission_denied',
                    'message' => 'نقش فعلی مالک توکن اجازه انجام این عملیات را نمی‌دهد.',
                ],
            ], 403);
        }

        return $next($request);
    }
}

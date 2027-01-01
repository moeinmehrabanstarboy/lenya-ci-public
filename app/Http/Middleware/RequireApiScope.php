<?php

namespace App\Http\Middleware;

use App\Models\Workspace;
use App\Support\Workspaces\WorkspacePermission;
use App\Support\Workspaces\WorkspaceProfileAccess;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireApiScope
{
    public function __construct(
        private readonly WorkspacePermission $permissions,
        private readonly WorkspaceProfileAccess $profileAccess,
    ) {}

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
            $this->permissions->assert($role, $requiredPermission, $workspaceId);

            $workspace = Workspace::query()->whereKey($workspaceId)->first();
            if (! $workspace || $workspace->isArchived()) {
                return new JsonResponse([
                    'error' => [
                        'code' => 'workspace_unavailable',
                        'message' => 'فضای کاری در دسترس نیست.',
                    ],
                ], 404);
            }

            if ($scope === 'sales:read') {
                $this->profileAccess->assertSupportsModule($workspace, 'finance');
                $this->profileAccess->assertSupportsModule($workspace, 'store');
            } else {
                $modules = match ($scope) {
                    'parties:read', 'parties:write' => ['operations', 'inventory'],
                    'products:read', 'products:write' => ['operations', 'inventory'],
                    'loyalty:read', 'loyalty:write', 'webhooks:manage' => ['operations'],
                    'imports:read', 'imports:write', 'exports:request', 'exports:read' => [
                        'finance',
                        'operations',
                        'inventory',
                        'store',
                        'projects',
                    ],
                    default => [],
                };

                if ($modules === []) {
                    return new JsonResponse([
                        'error' => [
                            'code' => 'unsupported_scope',
                            'message' => 'Scope درخواست پشتیبانی نمی‌شود.',
                        ],
                    ], 403);
                }

                $this->profileAccess->assertSupportsAnyModule($workspace, $modules);
            }
        } catch (AuthorizationException) {
            return new JsonResponse([
                'error' => [
                    'code' => 'workspace_permission_denied',
                    'message' => 'نقش فعلی مالک توکن یا ماژول‌های فعال اجازه انجام این عملیات را نمی‌دهد.',
                ],
            ], 403);
        }

        return $next($request);
    }
}

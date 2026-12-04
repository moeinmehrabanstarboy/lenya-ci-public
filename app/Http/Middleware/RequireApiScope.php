<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireApiScope
{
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

        return $next($request);
    }
}

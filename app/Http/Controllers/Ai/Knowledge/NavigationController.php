<?php

namespace App\Http\Controllers\Ai\Knowledge;

use App\Ai\Knowledge\AiApiResponse;
use App\Ai\Knowledge\NavigationTargetRegistry;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NavigationController extends Controller
{
    public function index(Request $request, NavigationTargetRegistry $registry): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return AiApiResponse::error('unauthenticated', 'Authentication is required.', 401);
        }

        $workspaceId = null;
        $targets = [];

        try {
            $workspace = $registry->forUser($user);
            $workspaceId = $workspace['workspace_id'];
            $targets = $workspace['targets'];
        } catch (AuthorizationException) {
            // Private navigation is still available when no Workspace is active.
        }

        $private = $registry->forPrivateUser($user);

        return AiApiResponse::success([
            'workspace_id' => $workspaceId,
            'targets' => [...$targets, ...$private['targets']],
        ]);
    }
}

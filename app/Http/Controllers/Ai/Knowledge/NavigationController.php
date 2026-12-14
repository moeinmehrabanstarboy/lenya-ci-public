<?php

namespace App\Http\Controllers\Ai\Knowledge;

use App\Ai\Knowledge\AiApiResponse;
use App\Ai\Knowledge\NavigationTargetRegistry;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NavigationController extends Controller
{
    public function index(Request $request, NavigationTargetRegistry $registry): JsonResponse
    {
        return AiApiResponse::success($registry->forUser($request->user()));
    }
}

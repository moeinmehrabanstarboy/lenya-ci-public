<?php

namespace App\Http\Controllers\Ai\Core;

use App\Ai\Core\Http\AiApiResponse;
use App\Ai\Core\Runtime\LocalModelRuntime;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class AiRuntimeHealthController extends Controller
{
    public function __invoke(Request $request, LocalModelRuntime $runtime): JsonResponse
    {
        try {
            $health = $runtime->health();
        } catch (Throwable) {
            $health = ['status' => 'unavailable'];
        }

        $ready = ($health['status'] ?? null) === 'ready';

        return AiApiResponse::success($request, [
            'ready' => $ready,
            'runtime' => $health,
        ], $ready ? 200 : 503);
    }
}

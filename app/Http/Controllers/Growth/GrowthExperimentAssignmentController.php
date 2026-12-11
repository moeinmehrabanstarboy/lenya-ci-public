<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Services\Growth\GrowthExperimentAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GrowthExperimentAssignmentController extends Controller
{
    public function __invoke(
        Request $request,
        string $slug,
        GrowthExperimentAssignmentService $assignments,
    ): JsonResponse {
        $validated = $request->validate([
            'visitor_key' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/i'],
        ]);

        $variant = $assignments->assign($slug, $validated['visitor_key']);

        if (! $variant) {
            return response()->json(['assigned' => false], 200);
        }

        return response()->json([
            'assigned' => true,
            'variant' => [
                'key' => $variant->variant_key,
                'name' => $variant->name,
                'content' => $variant->content,
            ],
        ]);
    }
}

<?php

namespace App\Http\Controllers\Ai\Actions;

use App\Ai\Actions\ActionsContextFactory;
use App\Ai\Actions\ToolRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ToolController
{
    public function __invoke(
        Request $request,
        ActionsContextFactory $contextFactory,
        ToolRegistry $tools,
    ): JsonResponse {
        $context = $contextFactory->fromRequest($request);

        return response()->json([
            'data' => $tools->availableTo($context),
            'meta' => [
                'request_id' => $context['request_id'],
            ],
            'errors' => [],
        ]);
    }
}

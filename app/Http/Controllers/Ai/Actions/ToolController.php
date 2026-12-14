<?php

namespace App\Http\Controllers\Ai\Actions;

use App\Ai\Actions\ActionsContextFactory;
use App\Ai\Actions\Http\ActionApiResponse;
use App\Ai\Actions\ToolRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

final class ToolController
{
    public function __invoke(Request $request, ActionsContextFactory $contextFactory, ToolRegistry $tools): JsonResponse
    {
        try {
            $context = $contextFactory->fromRequest($request);

            return response()->json([
                'data' => $tools->availableTo($context),
                'meta' => ['request_id' => $context['request_id']],
                'errors' => [],
            ]);
        } catch (Throwable $exception) {
            return ActionApiResponse::exception($request, $exception);
        }
    }
}

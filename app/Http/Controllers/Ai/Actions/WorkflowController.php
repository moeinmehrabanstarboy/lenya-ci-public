<?php

namespace App\Http\Controllers\Ai\Actions;

use App\Ai\Actions\ActionsContextFactory;
use App\Ai\Actions\AiActionWorkflowService;
use App\Ai\Actions\Http\ActionApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

final class WorkflowController
{
    public function show(
        Request $request,
        string $workflow,
        ActionsContextFactory $contextFactory,
        AiActionWorkflowService $workflows,
    ): JsonResponse {
        try {
            $context = $contextFactory->fromRequest($request);

            return $this->response($workflows->show($workflow, $context), $context['request_id']);
        } catch (Throwable $exception) {
            return ActionApiResponse::exception($request, $exception);
        }
    }

    public function approveStep(
        Request $request,
        string $workflow,
        string $step,
        ActionsContextFactory $contextFactory,
        AiActionWorkflowService $workflows,
    ): JsonResponse {
        try {
            $validated = $request->validate([
                'snapshot_hash' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            ]);
            $context = $contextFactory->fromRequest($request);

            return $this->response(
                $workflows->approveStep($workflow, $step, $validated['snapshot_hash'], $context),
                $context['request_id'],
            );
        } catch (Throwable $exception) {
            return ActionApiResponse::exception($request, $exception);
        }
    }

    public function executeStep(
        Request $request,
        string $workflow,
        string $step,
        ActionsContextFactory $contextFactory,
        AiActionWorkflowService $workflows,
    ): JsonResponse {
        try {
            $context = $contextFactory->fromRequest($request);

            return $this->response(
                $workflows->executeStep($workflow, $step, $context),
                $context['request_id'],
            );
        } catch (Throwable $exception) {
            return ActionApiResponse::exception($request, $exception);
        }
    }

    public function cancel(
        Request $request,
        string $workflow,
        ActionsContextFactory $contextFactory,
        AiActionWorkflowService $workflows,
    ): JsonResponse {
        try {
            $context = $contextFactory->fromRequest($request);

            return $this->response($workflows->cancel($workflow, $context), $context['request_id']);
        } catch (Throwable $exception) {
            return ActionApiResponse::exception($request, $exception);
        }
    }

    /** @param array<string, mixed> $workflowData */
    private function response(array $workflowData, string $requestId): JsonResponse
    {
        return response()->json([
            'data' => $workflowData,
            'meta' => ['request_id' => $requestId],
            'errors' => [],
        ]);
    }
}

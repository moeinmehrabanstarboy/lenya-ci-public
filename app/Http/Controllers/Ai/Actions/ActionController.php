<?php

namespace App\Http\Controllers\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsContextFactory;
use App\Ai\Actions\Http\ActionApiResponse;
use App\Ai\Actions\Models\AiActionRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class ActionController
{
    public function preview(
        Request $request,
        ActionsContextFactory $contextFactory,
        ActionLifecycleService $actions,
    ): JsonResponse {
        try {
            $validated = $request->validate([
                'tool_key' => ['required', 'string', 'max:100'],
                'arguments' => ['required', 'array'],
                'idempotency_key' => ['required', 'string', 'min:16', 'max:128'],
            ]);
            $context = $contextFactory->fromRequest($request);
            $action = $actions->createPreview(
                $validated['tool_key'],
                $validated['arguments'],
                $validated['idempotency_key'],
                $context,
            );

            return $this->response($action, $context['request_id'], 201);
        } catch (ValidationException $exception) {
            return ActionApiResponse::validation($request, $exception);
        }
    }

    public function show(
        Request $request,
        string $action,
        ActionsContextFactory $contextFactory,
        ActionLifecycleService $actions,
    ): JsonResponse {
        $context = $contextFactory->fromRequest($request);

        return $this->response(
            $actions->find($action, $context),
            $context['request_id'],
        );
    }

    public function approve(
        Request $request,
        string $action,
        ActionsContextFactory $contextFactory,
        ActionLifecycleService $actions,
    ): JsonResponse {
        try {
            $validated = $request->validate([
                'snapshot_hash' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            ]);
            $context = $contextFactory->fromRequest($request);

            return $this->response(
                $actions->approve($action, $validated['snapshot_hash'], $context),
                $context['request_id'],
            );
        } catch (ValidationException $exception) {
            return ActionApiResponse::validation($request, $exception);
        }
    }

    public function cancel(
        Request $request,
        string $action,
        ActionsContextFactory $contextFactory,
        ActionLifecycleService $actions,
    ): JsonResponse {
        $context = $contextFactory->fromRequest($request);

        return $this->response(
            $actions->cancel($action, $context),
            $context['request_id'],
        );
    }

    public function execute(
        Request $request,
        string $action,
        ActionsContextFactory $contextFactory,
        ActionLifecycleService $actions,
    ): JsonResponse {
        try {
            $validated = $request->validate([
                'snapshot_hash' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            ]);
            $context = $contextFactory->fromRequest($request);

            return $this->response(
                $actions->execute($action, $validated['snapshot_hash'], $context),
                $context['request_id'],
            );
        } catch (ValidationException $exception) {
            return ActionApiResponse::validation($request, $exception);
        }
    }

    private function response(AiActionRun $action, string $requestId, int $status = 200): JsonResponse
    {
        return response()->json([
            'data' => [
                'id' => $action->public_id,
                'tool_key' => $action->tool_key,
                'tool_version' => $action->tool_version,
                'status' => $action->status,
                'preview' => $action->preview,
                'snapshot_hash' => $action->snapshot_hash,
                'expires_at' => $action->expires_at?->toIso8601String(),
                'approved_at' => $action->approved_at?->toIso8601String(),
                'approval_expires_at' => $action->approval_expires_at?->toIso8601String(),
                'completed_at' => $action->completed_at?->toIso8601String(),
                'result' => $action->result,
                'failure_code' => $action->failure_code,
            ],
            'meta' => [
                'request_id' => $requestId,
            ],
            'errors' => [],
        ], $status);
    }
}

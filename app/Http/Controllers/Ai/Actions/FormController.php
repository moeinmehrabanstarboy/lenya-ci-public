<?php

namespace App\Http\Controllers\Ai\Actions;

use App\Ai\Actions\ActionsContextFactory;
use App\Ai\Actions\Http\ActionApiResponse;
use App\Ai\Actions\Models\AiActionRun;
use App\Ai\Actions\ToolRegistry;
use App\Ai\Forms\FormDraftService;
use App\Ai\Forms\FormRegistry;
use App\Ai\Forms\Models\AiFormDraft;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

final class FormController
{
    public function index(Request $request, ActionsContextFactory $contextFactory, FormRegistry $forms): JsonResponse
    {
        try {
            $context = $contextFactory->fromRequest($request);

            return response()->json([
                'data' => $forms->availableTo($context),
                'meta' => ['request_id' => $context['request_id']],
                'errors' => [],
            ]);
        } catch (Throwable $exception) {
            return ActionApiResponse::exception($request, $exception);
        }
    }

    public function show(Request $request, string $formKey, ActionsContextFactory $contextFactory, FormRegistry $forms, ToolRegistry $tools): JsonResponse
    {
        try {
            $context = $contextFactory->fromRequest($request);
            $form = $forms->definition($formKey);
            $tools->assertCanUse($form['tool_key'], $context);

            return response()->json([
                'data' => $form,
                'meta' => ['request_id' => $context['request_id']],
                'errors' => [],
            ]);
        } catch (Throwable $exception) {
            return ActionApiResponse::exception($request, $exception);
        }
    }

    public function createDraft(Request $request, string $formKey, ActionsContextFactory $contextFactory, FormDraftService $drafts): JsonResponse
    {
        try {
            $validated = $request->validate([
                'idempotency_key' => ['required', 'string', 'min:16', 'max:128'],
                'fields' => ['sometimes', 'array'],
            ]);
            $context = $contextFactory->fromRequest($request);
            $draft = $drafts->create($formKey, $validated['fields'] ?? [], $validated['idempotency_key'], $context);

            return response()->json([
                'data' => $this->draftPayload($draft, $drafts, $context),
                'meta' => ['request_id' => $context['request_id']],
                'errors' => [],
            ], 201);
        } catch (Throwable $exception) {
            return ActionApiResponse::exception($request, $exception);
        }
    }

    public function updateDraft(Request $request, string $draft, ActionsContextFactory $contextFactory, FormDraftService $drafts): JsonResponse
    {
        try {
            $validated = $request->validate([
                'fields' => ['required', 'array'],
            ]);
            $context = $contextFactory->fromRequest($request);
            $updated = $drafts->update($draft, $validated['fields'], $context);

            return response()->json([
                'data' => $this->draftPayload($updated, $drafts, $context),
                'meta' => ['request_id' => $context['request_id']],
                'errors' => [],
            ]);
        } catch (Throwable $exception) {
            return ActionApiResponse::exception($request, $exception);
        }
    }

    public function previewDraft(Request $request, string $draft, ActionsContextFactory $contextFactory, FormDraftService $drafts, ToolRegistry $tools): JsonResponse
    {
        try {
            $context = $contextFactory->fromRequest($request);
            $result = $drafts->preview($draft, $context);

            return response()->json([
                'data' => [
                    'draft' => $this->draftPayload($result['draft'], $drafts, $context),
                    'action' => $this->actionPayload($result['action'], $tools),
                ],
                'meta' => ['request_id' => $context['request_id']],
                'errors' => [],
            ]);
        } catch (Throwable $exception) {
            return ActionApiResponse::exception($request, $exception);
        }
    }

    /** @return array<string, mixed> */
    private function draftPayload(AiFormDraft $draft, FormDraftService $drafts, array $trustedContext): array
    {
        return [
            'id' => $draft->public_id,
            'form_key' => $draft->form_key,
            'form_version' => $draft->form_version,
            'status' => $draft->status,
            'fields' => $draft->draft_data,
            'missing_fields' => $drafts->missingFieldsFor($draft, $trustedContext),
            'expires_at' => $draft->expires_at?->toIso8601String(),
            'action_id' => $draft->action_public_id,
            'snapshot_hash' => $draft->snapshot_hash,
        ];
    }

    /** @return array<string, mixed> */
    private function actionPayload(AiActionRun $action, ToolRegistry $tools): array
    {
        $definition = $tools->definition($action->tool_key);
        $preview = is_array($action->preview) ? $action->preview : [];
        $title = (string) ($definition['title'] ?? $action->tool_key);
        $summary = (string) ($preview['summary'] ?? $preview['message'] ?? $definition['description']);
        $risk = (string) ($definition['risk'] ?? 'high');

        return [
            'id' => $action->public_id,
            'tool_key' => $action->tool_key,
            'title' => $title,
            'summary' => $summary,
            'risk' => $risk,
            'status' => $action->status,
            'preview' => array_merge($preview, [
                'title' => $title,
                'summary' => $summary,
                'risk' => $risk,
            ]),
            'snapshot_hash' => $action->snapshot_hash,
            'expires_at' => $action->expires_at?->toIso8601String(),
            'approval_expires_at' => $action->approval_expires_at?->toIso8601String(),
            'result' => $action->result,
        ];
    }
}

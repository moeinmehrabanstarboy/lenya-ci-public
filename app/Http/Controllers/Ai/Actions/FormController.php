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
use Illuminate\Validation\ValidationException;

final class FormController
{
    public function index(
        Request $request,
        ActionsContextFactory $contextFactory,
        FormRegistry $forms,
    ): JsonResponse {
        $context = $contextFactory->fromRequest($request);

        return response()->json([
            'data' => $forms->availableTo($context),
            'meta' => ['request_id' => $context['request_id']],
            'errors' => [],
        ]);
    }

    public function show(
        Request $request,
        string $formKey,
        ActionsContextFactory $contextFactory,
        FormRegistry $forms,
        ToolRegistry $tools,
    ): JsonResponse {
        $context = $contextFactory->fromRequest($request);
        $form = $forms->definition($formKey);
        $tools->assertCanUse($form['tool_key'], $context);

        return response()->json([
            'data' => $form,
            'meta' => ['request_id' => $context['request_id']],
            'errors' => [],
        ]);
    }

    public function createDraft(
        Request $request,
        string $formKey,
        ActionsContextFactory $contextFactory,
        FormDraftService $drafts,
    ): JsonResponse {
        try {
            $validated = $request->validate([
                'idempotency_key' => ['required', 'string', 'min:16', 'max:128'],
                'fields' => ['sometimes', 'array'],
            ]);
            $context = $contextFactory->fromRequest($request);
            $draft = $drafts->create(
                $formKey,
                $validated['fields'] ?? [],
                $validated['idempotency_key'],
                $context,
            );

            return response()->json([
                'data' => $this->draftPayload($draft, $drafts, $context),
                'meta' => ['request_id' => $context['request_id']],
                'errors' => [],
            ], 201);
        } catch (ValidationException $exception) {
            return ActionApiResponse::validation($request, $exception);
        }
    }

    public function updateDraft(
        Request $request,
        string $draft,
        ActionsContextFactory $contextFactory,
        FormDraftService $drafts,
    ): JsonResponse {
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
        } catch (ValidationException $exception) {
            return ActionApiResponse::validation($request, $exception);
        }
    }

    public function previewDraft(
        Request $request,
        string $draft,
        ActionsContextFactory $contextFactory,
        FormDraftService $drafts,
    ): JsonResponse {
        try {
            $context = $contextFactory->fromRequest($request);
            $result = $drafts->preview($draft, $context);

            return response()->json([
                'data' => [
                    'draft' => $this->draftPayload($result['draft'], $drafts, $context),
                    'action' => $this->actionPayload($result['action']),
                ],
                'meta' => ['request_id' => $context['request_id']],
                'errors' => [],
            ]);
        } catch (ValidationException $exception) {
            return ActionApiResponse::validation($request, $exception);
        }
    }

    /** @return array<string, mixed> */
    private function draftPayload(
        AiFormDraft $draft,
        FormDraftService $drafts,
        array $trustedContext,
    ): array {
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
    private function actionPayload(AiActionRun $action): array
    {
        return [
            'id' => $action->public_id,
            'tool_key' => $action->tool_key,
            'status' => $action->status,
            'preview' => $action->preview,
            'snapshot_hash' => $action->snapshot_hash,
            'expires_at' => $action->expires_at?->toIso8601String(),
            'approval_expires_at' => $action->approval_expires_at?->toIso8601String(),
            'result' => $action->result,
        ];
    }
}

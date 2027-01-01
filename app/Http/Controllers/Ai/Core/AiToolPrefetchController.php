<?php

namespace App\Http\Controllers\Ai\Core;

use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Ai\Core\Gateway\ConversationAccess;
use App\Ai\Core\Http\AiApiResponse;
use App\Ai\Core\Orchestration\AiQuickResponseMatcher;
use App\Ai\Core\Orchestration\AiToolIntentMatcher;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class AiToolPrefetchController extends Controller
{
    public function __construct(
        private readonly ConversationAccess $access,
        private readonly AiExtensionRegistry $extensions,
        private readonly CurrentTenant $currentTenant,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'content' => [
                'required',
                'string',
                'max:'.max(1, (int) config('ai.max_message_chars', 12000)),
            ],
            'scope' => ['sometimes', 'string', 'in:private,workspace'],
            'conversation_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        if ($validator->fails()) {
            return AiApiResponse::failure(
                $request,
                'validation_failed',
                'درخواست آماده‌سازی معتبر نیست.',
                422,
            );
        }

        $validated = $validator->validated();
        $content = trim((string) $validated['content']);

        // Short, generic and conversational inputs do not need a server round trip.
        if (mb_strlen($content, 'UTF-8') < 8
            || (new AiQuickResponseMatcher)->match($content) !== null
            || !(new AiToolIntentMatcher)->hasPotentialToolIntent($content)) {
            return AiApiResponse::success($request, ['prefetch_id' => null]);
        }

        $user = $request->user();
        if (!($user instanceof User)) {
            return AiApiResponse::success($request, ['prefetch_id' => null]);
        }

        $conversation = null;
        if (isset($validated['conversation_id'])) {
            try {
                $conversation = $this->access->findFor($user, (int) $validated['conversation_id']);
            } catch (ModelNotFoundException) {
                return AiApiResponse::success($request, ['prefetch_id' => null]);
            }
        }

        $scope = $conversation?->scope ?? ($validated['scope'] ?? 'private');
        $tenant = null;
        $workspace = null;
        $tenantId = null;
        $workspaceId = null;

        if ($scope === 'workspace') {
            $workspace = $this->access->currentWorkspaceFor($user);
            $tenant = $this->currentTenant->get();

            if (!($workspace instanceof Workspace) || !($tenant instanceof Tenant)
                || (int) $workspace->tenant_id !== (int) $tenant->getKey()) {
                return AiApiResponse::success($request, ['prefetch_id' => null]);
            }

            if ($conversation !== null
                && ((int) $conversation->workspace_id !== (int) $workspace->getKey()
                    || (int) $conversation->tenant_id !== (int) $tenant->getKey())) {
                return AiApiResponse::success($request, ['prefetch_id' => null]);
            }

            $tenantId = (int) $tenant->getKey();
            $workspaceId = (int) $workspace->getKey();
        } elseif ($conversation !== null && $conversation->scope !== 'private') {
            return AiApiResponse::success($request, ['prefetch_id' => null]);
        }

        $conversationTenantId = $conversation?->tenant_id !== null
            ? (int) $conversation->tenant_id
            : $tenantId;
        $conversationWorkspaceId = $conversation?->workspace_id !== null
            ? (int) $conversation->workspace_id
            : $workspaceId;

        $trustedContext = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $user->getKey(),
            'tenant_id' => $tenantId,
            'workspace_id' => $workspaceId,
            'conversation_tenant_id' => $conversationTenantId,
            'conversation_workspace_id' => $conversationWorkspaceId,
            'conversation_id' => $conversation ? (string) $conversation->getKey() : null,
            'conversation_scope' => $scope,
            'user' => $user,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'user_message' => $content,
            'prefetch_only' => true,
        ];

        try {
            $token = $this->extensions->prefetchToolDefinitions($trustedContext);
        } catch (Throwable $exception) {
            Log::debug('ai.tool_prefetch.skipped', [
                'request_id' => $trustedContext['request_id'],
                'exception' => $exception::class,
            ]);
            $token = null;
        }

        return AiApiResponse::success($request, ['prefetch_id' => $token]);
    }
}

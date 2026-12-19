<?php

namespace App\Http\Controllers\Ai\Core;

use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Ai\Core\Gateway\ConversationAccess;
use App\Ai\Core\Http\AiApiResponse;
use App\Ai\Core\Runtime\LocalModelRuntime;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class AiBootstrapController extends Controller
{
    public function __invoke(
        Request $request,
        LocalModelRuntime $runtime,
        AiExtensionRegistry $extensions,
        CurrentTenant $tenant,
        ConversationAccess $access,
    ): JsonResponse {
        try {
            $runtimeHealth = $runtime->health();
        } catch (Throwable) {
            $runtimeHealth = ['status' => 'unavailable'];
        }

        $extensionCounts = $extensions->counts();
        $activeWorkspace = $access->currentWorkspaceFor($request->user());

        return AiApiResponse::success($request, [
            'protocol_version' => '1',
            'language' => 'fa',
            'direction' => 'rtl',
            'current_context' => [
                'tenant_active' => $tenant->id() !== null,
                'workspace_active' => $activeWorkspace !== null,
            ],
            'runtime' => $runtimeHealth,
            'capabilities' => [
                'chat' => true,
                'streaming' => true,
                'conversation_scopes' => ['private', 'workspace'],
                'context_extensions' => $extensionCounts['context'],
                'tool_extensions' => $extensionCounts['tools'],
                'voice_extensions' => $extensionCounts['voice'],

            ],
            'stream_events' => [
                'message.started',
                'message.delta',
                'extension.started',
                'action.preview_ready',
                'citation',
                'flame.expression',
                'message.completed',
                'error',
            ],
            'limits' => [
                'max_message_chars' => (int) config('ai.max_message_chars', 12000),
                'max_concurrent_requests' => (int) config('ai.concurrency.max_requests', 200),
            ],
        ]);
    }
}

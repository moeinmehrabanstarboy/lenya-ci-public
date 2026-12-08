<?php

namespace App\Http\Controllers\Ai\Core;

use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Ai\Core\Gateway\ConversationAccess;
use App\Ai\Core\Http\AiApiResponse;
use App\Ai\Core\Runtime\LocalModelRuntime;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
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
        CurrentWorkspace $workspace,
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
                'tool_definitions' => array_map(
                    static fn (array $definition): array => [
                        'key' => $definition['key'] ?? $definition['name'] ?? null,
                        'description' => $definition['description'] ?? null,
                        'parameters' => $definition['parameters'] ?? $definition['input_schema'] ?? null,
                        'requires_approval' => (bool) ($definition['requires_approval'] ?? false),
                    ],
                    $extensions->toolDefinitions([
                        'user_id' => (int) $request->user()->getKey(),
                        'tenant_id' => $tenant->id(),
                        'workspace_id' => $activeWorkspace?->getKey(),
                    ]),
                ),
            ],
            'stream_events' => [
                'message.started',
                'message.delta',
                'extension.started',
                'action.preview_ready',
                'citation',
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

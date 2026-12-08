<?php

namespace App\Http\Controllers\Ai\Core;

use App\Ai\Contracts\AiContextProvider;
use App\Ai\Contracts\AiToolProvider;
use App\Ai\Contracts\AiVoiceProvider;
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
        CurrentTenant $tenant,
        CurrentWorkspace $workspace,
    ): JsonResponse {
        try {
            $runtimeHealth = $runtime->health();
        } catch (Throwable) {
            $runtimeHealth = ['status' => 'unavailable'];
        }

        return AiApiResponse::success($request, [
            'protocol_version' => '1',
            'language' => 'fa',
            'direction' => 'rtl',
            'current_context' => [
                'tenant_active' => $tenant->id() !== null,
                'workspace_active' => $workspace->id() !== null,
            ],
            'runtime' => $runtimeHealth,
            'capabilities' => [
                'chat' => true,
                'streaming' => true,
                'conversation_scopes' => ['private', 'workspace'],
                'context_extensions' => $this->taggedCount('lenya.ai.context-providers', AiContextProvider::class),
                'tool_extensions' => $this->taggedCount('lenya.ai.tool-providers', AiToolProvider::class),
                'voice_extensions' => $this->taggedCount('lenya.ai.voice-providers', AiVoiceProvider::class),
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

    private function taggedCount(string $tag, string $contract): int
    {
        try {
            return collect(app()->tagged($tag))
                ->filter(fn ($provider): bool => $provider instanceof $contract)
                ->count();
        } catch (Throwable) {
            return 0;
        }
    }
}

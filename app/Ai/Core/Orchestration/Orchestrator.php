<?php

namespace App\Ai\Core\Orchestration;

use App\Ai\Contracts\AiContextProvider;
use App\Ai\Core\Runtime\LocalModelRuntime;
use App\Models\AiConversation;
use App\Models\AiMessage;
use Illuminate\Support\Facades\Log;
use Throwable;

class Orchestrator
{
    public function __construct(
        private readonly LocalModelRuntime $runtime,
        private readonly PromptComposer $promptComposer,
    ) {}

    /**
     * @param array<string, mixed> $trustedContext
     * @return iterable<string>
     */
    public function stream(
        AiConversation $conversation,
        AiMessage $currentMessage,
        array $trustedContext,
    ): iterable {
        $history = $conversation->messages()
            ->whereIn('role', ['user', 'assistant'])
            ->where('status', 'completed')
            ->where('id', '<', $currentMessage->getKey())
            ->latest('id')
            ->limit((int) config('ai.history_messages', 20))
            ->get(['role', 'content'])
            ->reverse()
            ->map(fn (AiMessage $message): array => [
                'role' => $message->role,
                'content' => $message->content,
            ])
            ->values()
            ->all();

        $extensionContext = [];

        foreach (app()->tagged('lenya.ai.context-providers') as $provider) {
            if (! $provider instanceof AiContextProvider) {
                continue;
            }

            try {
                $provided = $provider->buildContext($trustedContext);

                if (is_array($provided) && $provided !== []) {
                    $extensionContext[$provider::class] = $provided;
                }
            } catch (Throwable) {
                Log::notice('ai.context_provider.failed', [
                    'provider' => $provider::class,
                    'request_id' => $trustedContext['request_id'] ?? null,
                ]);
            }
        }

        $context = array_merge($extensionContext, $trustedContext);
        $messages = $this->promptComposer->compose($history, $currentMessage->content, $context);

        return $this->runtime->stream($messages);
    }
}

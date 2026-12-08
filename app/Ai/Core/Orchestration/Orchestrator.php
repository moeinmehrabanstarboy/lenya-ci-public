<?php

namespace App\Ai\Core\Orchestration;

use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Ai\Core\Runtime\LocalModelRuntime;
use App\Models\AiConversation;
use App\Models\AiMessage;

class Orchestrator
{
    public function __construct(
        private readonly LocalModelRuntime $runtime,
        private readonly PromptComposer $promptComposer,
        private readonly AiExtensionRegistry $extensions,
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

        // Extension output is namespaced; it cannot overwrite trusted server context.
        $context = array_merge(
            $this->extensions->context($trustedContext),
            $trustedContext,
        );

        $messages = $this->promptComposer->compose($history, $currentMessage->content, $context);

        return $this->runtime->stream($messages);
    }
}

<?php

namespace App\Ai\Core\Orchestration;

use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Ai\Core\Runtime\LocalModelRuntime;
use App\Ai\Core\Runtime\RuntimeChunk;
use App\Ai\Core\Runtime\RuntimeUnavailableException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use Illuminate\Support\Facades\Log;

class Orchestrator
{
    public function __construct(
        private readonly LocalModelRuntime $runtime,
        private readonly PromptComposer $promptComposer,
        private readonly AiExtensionRegistry $extensions,
    ) {}

    /**
     * @param  array<string, mixed>  $trustedContext
     * @return iterable<RuntimeChunk>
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

        // Provider context is untrusted reference data; authority-bearing server context stays server-side.
        $extensionContext = $this->extensions->context($trustedContext);
        $messages = $this->promptComposer->compose(
            $history,
            $currentMessage->content,
            $extensionContext,
        );

        // Workspace Knowledge results become trusted-provenance Citation events.
        // Private conversations never receive Workspace RAG evidence.
        if (($trustedContext['conversation_scope'] ?? null) === 'workspace') {
            $citationCount = 0;

            foreach ($extensionContext as $providerContext) {
                $knowledge = is_array($providerContext)
                    ? ($providerContext['knowledge_context'] ?? null)
                    : null;
                $results = is_array($knowledge) ? ($knowledge['results'] ?? []) : [];

                if (! is_array($results)) {
                    continue;
                }

                foreach ($results as $result) {
                    if (! is_array($result)) {
                        continue;
                    }

                    yield RuntimeChunk::event('citation', $result);

                    if (++$citationCount >= 3) {
                        break 2;
                    }
                }
            }
        }
        $definitions = $this->extensions->toolDefinitions($trustedContext);
        $definitionByKey = [];

        foreach ($definitions as $definition) {
            $definitionByKey[$definition['key']] = $definition;
        }

        $tools = array_map(static fn (array $definition): array => [
            'type' => 'function',
            'function' => [
                'name' => $definition['key'],
                'description' => $definition['description'],
                'parameters' => $definition['parameters'],
            ],
        ], $definitions);

        foreach ($this->runtime->stream($messages, ['tools' => $tools]) as $chunk) {
            if (! $chunk instanceof RuntimeChunk) {
                throw new RuntimeUnavailableException('runtime_invalid_chunk');
            }

            if ($chunk->type === 'text') {
                if ($chunk->text !== '') {
                    yield $chunk;

                    continue;
                }

                continue;
            }

            if ($chunk->type === 'event') {
                if (in_array($chunk->eventName, ['citation'], true)) {
                    yield $chunk;
                }

                continue;
            }

            if ($chunk->type !== 'tool_call') {
                throw new RuntimeUnavailableException('runtime_invalid_chunk');
            }

            $toolKey = (string) $chunk->toolKey;

            if (! isset($definitionByKey[$toolKey])) {
                Log::warning('ai.tool_call.rejected', [
                    'tool_key' => mb_substr($toolKey, 0, 128, 'UTF-8'),
                    'request_id' => $trustedContext['request_id'] ?? null,
                ]);

                throw new RuntimeUnavailableException('unknown_tool');
            }

            yield RuntimeChunk::event('extension.started', [
                'tool_key' => $toolKey,
                'status' => 'previewing',
            ]);

            $preview = $this->extensions->preview($toolKey, $chunk->arguments, $trustedContext);

            yield RuntimeChunk::actionPreview(
                $toolKey,
                $preview,
                $definitionByKey[$toolKey]['requires_approval'],
            );

            return;
        }
    }
}

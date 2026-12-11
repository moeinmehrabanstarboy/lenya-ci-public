<?php

namespace App\Ai\Core\Orchestration;

use App\Ai\Contracts\AiActionLifecycleProvider;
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
        private readonly ?AiActionLifecycleProvider $actionLifecycle = null,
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
        $promptContext = $extensionContext;

        foreach ($promptContext as &$providerContext) {
            if (! is_array($providerContext)) {
                continue;
            }

            $knowledge = $providerContext['knowledge_context'] ?? null;

            if (is_array($knowledge) && is_array($knowledge['results'] ?? null)) {
                foreach ($knowledge['results'] as &$result) {
                    if (is_array($result)) {
                        unset($result['source_id'], $result['chunk_id']);
                    }
                }

                unset($result);
                $providerContext['knowledge_context'] = $knowledge;
            }

            if (is_array($providerContext['memory_context'] ?? null)) {
                unset($providerContext['memory_context']['conversation_id']);
            }
        }

        unset($providerContext);

        $messages = $this->promptComposer->compose(
            $history,
            $currentMessage->content,
            $promptContext,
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

            $requiresApproval = $definitionByKey[$toolKey]['requires_approval'];
            $preview = $requiresApproval
                && $this->actionLifecycle?->supports($toolKey)
                    ? $this->actionLifecycle->createForChat($toolKey, $chunk->arguments, $trustedContext)
                    : $this->extensions->preview($toolKey, $chunk->arguments, $trustedContext);

            if ($toolKey === 'forms.draft.create') {
                $formDraft = $preview['result']['draft'] ?? null;

                if (! is_array($formDraft) || ! is_string($formDraft['id'] ?? null)) {
                    throw new RuntimeUnavailableException('form_draft_invalid');
                }

                yield RuntimeChunk::formDraft($formDraft);

                return;
            }

            if ($toolKey === 'navigation.open') {
                $target = $preview['result']['target'] ?? null;

                if (
                    ! is_array($target)
                    || ! is_string($target['id'] ?? null)
                    || ! is_string($target['label'] ?? null)
                ) {
                    throw new RuntimeUnavailableException('navigation_target_invalid');
                }

                yield RuntimeChunk::event('navigation.target_ready', [
                    'target_id' => $target['id'],
                    'label' => $target['label'],
                ]);

                return;
            }

            yield RuntimeChunk::actionPreview(
                $toolKey,
                $preview,
                $requiresApproval,
            );

            return;
        }
    }
}

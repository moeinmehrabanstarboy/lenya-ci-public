<?php

namespace App\Ai\Core\Runtime;

final class RuntimeChunk
{
    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly string $type,
        public readonly string $text = '',
        public readonly ?string $toolKey = null,
        public readonly array $arguments = [],
        public readonly string $eventName = '',
        public readonly array $data = [],
        public readonly bool $requiresApproval = false,
    ) {}

    public static function text(string $text): self
    {
        return new self(type: 'text', text: $text);
    }

    /** @param array<string, mixed> $arguments */
    public static function toolCall(string $toolKey, array $arguments): self
    {
        return new self(type: 'tool_call', toolKey: $toolKey, arguments: $arguments);
    }

    /** @param array<string, mixed> $data */
    public static function event(string $eventName, array $data = []): self
    {
        return new self(type: 'event', eventName: $eventName, data: $data);
    }

    /** @param array<string, mixed> $draft */
    public static function formDraft(array $draft): self
    {
        return new self(type: 'form_draft', data: $draft);
    }

    /** @param array<string, mixed> $preview */
    public static function actionPreview(string $toolKey, array $preview, bool $requiresApproval): self
    {
        return new self(
            type: 'action_preview',
            toolKey: $toolKey,
            data: $preview,
            requiresApproval: $requiresApproval,
        );
    }
}

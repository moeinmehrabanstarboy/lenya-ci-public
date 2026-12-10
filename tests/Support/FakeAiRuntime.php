<?php

namespace Tests\Support;

use App\Ai\Core\Runtime\LocalModelRuntime;
use App\Ai\Core\Runtime\RuntimeChunk;

class FakeAiRuntime implements LocalModelRuntime
{
    public int $calls = 0;

    /** @var array<int, array{role: string, content: string}> */
    public array $lastMessages = [];

    /** @var array<int, RuntimeChunk> */
    public array $chunks = [];

    public function stream(array $messages, array $options = []): iterable
    {
        $this->calls++;
        $this->lastMessages = $messages;

        if (getenv('AI_BROWSER_QA') === 'true') {
            $lastUserMessage = collect($messages)
                ->where('role', 'user')
                ->last();
            $lastUserContent = is_array($lastUserMessage)
                ? (string) ($lastUserMessage['content'] ?? '')
                : '';

            if (str_contains($lastUserContent, '__AI_BROWSER_QA_CREATE_BRANCH__')) {
                yield RuntimeChunk::toolCall('workspace.branch.create', [
                    'name' => 'شعبه آزمون ابزار مرورگر',
                    'code' => 'AI-BROWSER-TOOL-001',
                ]);

                return;
            }
        }

        if (getenv('AI_BROWSER_QA') === 'true') {
            $lastUserMessage = collect($messages)
                ->where('role', 'user')
                ->last();
            $lastUserContent = is_array($lastUserMessage)
                ? (string) ($lastUserMessage['content'] ?? '')
                : '';

            if (str_contains($lastUserContent, '__AI_BROWSER_QA_CREATE_BRANCH__')) {
                yield RuntimeChunk::toolCall('workspace.branch.create', [
                    'name' => 'شعبه آزمون ابزار مرورگر',
                    'code' => 'AI-BROWSER-TOOL-001',
                ]);

                return;
            }
        }

        if ($this->chunks !== []) {
            yield from $this->chunks;

            return;
        }

        yield RuntimeChunk::text('پاسخ ');
        yield RuntimeChunk::text('آزمایشی لنیا');
    }

    public function health(): array
    {
        return ['status' => 'ready', 'driver' => 'test'];
    }
}

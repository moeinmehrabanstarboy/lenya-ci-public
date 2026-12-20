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

    private bool $browserQaToolCallEmitted = false;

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

            if (! $this->browserQaToolCallEmitted && str_contains($lastUserContent, '__AI_BROWSER_QA_CREATE_BRANCH__')) {
                $this->browserQaToolCallEmitted = true;
                yield RuntimeChunk::toolCall('workspace.branch.create', [
                    'name' => 'شعبه آزمون ابزار مرورگر',
                ]);

                return;
            }
        }

        if ($this->chunks !== []) {
            $chunks = $this->chunks;
            $this->chunks = [];
            yield from $chunks;

            return;
        }

        yield RuntimeChunk::text('پاسخ ');
        yield RuntimeChunk::text('آزمایشی فاکی');
    }

    public function health(): array
    {
        return ['status' => 'ready', 'driver' => 'test'];
    }
}

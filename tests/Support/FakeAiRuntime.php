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

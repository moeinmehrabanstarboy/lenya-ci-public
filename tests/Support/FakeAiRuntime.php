<?php

namespace Tests\Support;

use App\Ai\Core\Runtime\LocalModelRuntime;

class FakeAiRuntime implements LocalModelRuntime
{
    public int $calls = 0;

    public function stream(array $messages, array $options = []): iterable
    {
        $this->calls++;

        yield 'پاسخ ';
        yield 'آزمایشی لنیا';
    }

    public function health(): array
    {
        return ['status' => 'ready', 'driver' => 'test'];
    }
}

<?php

namespace App\Ai\Core\Runtime;

interface LocalModelRuntime
{
    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $options
     * @return iterable<RuntimeChunk>
     */
    public function stream(array $messages, array $options = []): iterable;

    /** @return array<string, mixed> */
    public function health(): array;
}

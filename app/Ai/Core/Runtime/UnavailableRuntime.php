<?php

namespace App\Ai\Core\Runtime;

class UnavailableRuntime implements LocalModelRuntime
{
    public function stream(array $messages, array $options = []): iterable
    {
        throw new RuntimeUnavailableException('runtime_not_configured');
    }

    public function health(): array
    {
        return [
            'status' => 'unconfigured',
            'driver' => 'none',
        ];
    }
}

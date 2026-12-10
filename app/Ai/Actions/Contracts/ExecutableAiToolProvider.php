<?php

namespace App\Ai\Actions\Contracts;

use App\Ai\Contracts\AiToolProvider;

interface ExecutableAiToolProvider extends AiToolProvider
{
    /**
     * Execute a write only after ActionLifecycleService verifies approval,
     * snapshot integrity, expiry, authorization and the execution lock.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(
        string $toolKey,
        array $arguments,
        array $trustedContext,
    ): array;
}

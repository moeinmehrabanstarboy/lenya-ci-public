<?php

namespace App\Ai\Contracts;

interface AiActionLifecycleProvider
{
    public function supports(string $toolKey): bool;

    /**
     * Create a persisted, approval-gated action preview for a chat tool call.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function createForChat(string $toolKey, array $arguments, array $trustedContext): array;
}

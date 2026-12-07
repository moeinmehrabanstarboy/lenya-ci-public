<?php

namespace App\Ai\Contracts;

interface AiToolProvider
{
    /** @param array<string, mixed> $trustedContext
     *  @return array<int, array<string, mixed>>
     */
    public function definitions(array $trustedContext): array;

    /** Preview only. This method must never execute a write operation.
     *  @param array<string, mixed> $arguments
     *  @param array<string, mixed> $trustedContext
     *  @return array<string, mixed>
     */
    public function preview(
        string $toolKey,
        array $arguments,
        array $trustedContext,
    ): array;
}

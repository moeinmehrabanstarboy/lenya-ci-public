<?php

namespace App\Ai\Contracts;

interface AiContextProvider
{
    /** @param array<string, mixed> $trustedContext
     *  @return array<string, mixed>
     */
    public function buildContext(array $trustedContext): array;
}

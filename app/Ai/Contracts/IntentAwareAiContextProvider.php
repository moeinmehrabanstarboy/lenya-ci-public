<?php

namespace App\Ai\Contracts;

interface IntentAwareAiContextProvider
{
    public function supportsContext(string $userMessage, string $conversationScope): bool;
}

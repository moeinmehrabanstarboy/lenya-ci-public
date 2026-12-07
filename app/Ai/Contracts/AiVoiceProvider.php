<?php

namespace App\Ai\Contracts;

interface AiVoiceProvider
{
    /** @param array<string, mixed> $options
     *  @return array<string, mixed>
     */
    public function transcribe(string $audioPath, array $options = []): array;

    /** @param array<string, mixed> $options
     *  @return iterable<string>|string
     */
    public function synthesize(string $text, array $options = []): iterable|string;
}

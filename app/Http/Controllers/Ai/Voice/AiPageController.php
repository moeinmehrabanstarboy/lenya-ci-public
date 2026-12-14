<?php

namespace App\Http\Controllers\Ai\Voice;

use Inertia\Inertia;
use Inertia\Response;

final class AiPageController
{
    public function __invoke(): Response
    {
        return Inertia::render('ai/index', [
            'voice' => [
                'transcriptionConfigured' => filled(config('ai_voice.asr_endpoint')),
                'speechConfigured' => filled(config('ai_voice.tts_endpoint')),
            ],
        ]);
    }
}

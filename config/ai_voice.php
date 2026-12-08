<?php

return [
    'asr_endpoint' => env('AI_VOICE_ASR_URL'),
    'tts_endpoint' => env('AI_VOICE_TTS_URL'),
    'timeout' => (int) env('AI_VOICE_TIMEOUT', 60),
    'connect_timeout' => (int) env('AI_VOICE_CONNECT_TIMEOUT', 5),
    'asr_language' => 'fa',
    'tts_format' => 'wav',
    'tts_mime_type' => 'audio/wav',
    'max_audio_kilobytes' => 20480,
    'max_text_characters' => 6000,
];

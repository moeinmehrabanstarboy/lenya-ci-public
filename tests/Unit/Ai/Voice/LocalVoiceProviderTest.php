<?php

namespace Tests\Unit\Ai\Voice;

use App\Ai\Voice\LocalVoiceProvider;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class LocalVoiceProviderTest extends TestCase
{
    public function test_public_asr_endpoint_is_rejected_before_network_access(): void
    {
        config([
            'ai_voice.asr_endpoint' => 'https://voice.example.com/v1/audio/transcriptions',
        ]);

        Http::fake();

        $this->expectException(RuntimeException::class);

        (new LocalVoiceProvider)->transcribe(__FILE__);
    }

    public function test_public_tts_endpoint_is_rejected_before_network_access(): void
    {
        config([
            'ai_voice.tts_endpoint' => 'https://voice.example.com/v1/audio/speech',
        ]);

        Http::fake();

        $this->expectException(RuntimeException::class);

        (new LocalVoiceProvider)->synthesize('سلام');
    }

    public function test_metadata_and_unlisted_internal_hostnames_are_rejected(): void
    {
        config([
            'ai_voice.tts_endpoint' => 'http://metadata.google.internal/computeMetadata/v1/',
        ]);

        Http::fake();

        $this->expectException(RuntimeException::class);

        (new LocalVoiceProvider)->synthesize('سلام');
    }

    public function test_an_exactly_allowlisted_private_service_hostname_is_accepted(): void
    {
        $audioPath = tempnam(sys_get_temp_dir(), 'lenya-ai-voice-');

        self::assertNotFalse($audioPath);
        file_put_contents($audioPath, 'temporary-test-audio');

        try {
            config([
                'ai_voice.allowed_hosts' => ['whisper'],
                'ai_voice.asr_endpoint' => 'http://whisper:8001/v1/audio/transcriptions',
            ]);

            Http::fake([
                'http://whisper:8001/*' => Http::response(['text' => 'سلام لنیا'], 200),
            ]);

            $result = (new LocalVoiceProvider)->transcribe($audioPath);

            self::assertSame('سلام لنیا', $result['text']);
            Http::assertSent(
                fn (ClientRequest $request): bool => $request->url() === 'http://whisper:8001/v1/audio/transcriptions',
            );
        } finally {
            @unlink($audioPath);
        }
    }

    public function test_browser_video_webm_uploads_are_forwarded_to_the_local_asr_service(): void
    {
        $audioPath = tempnam(sys_get_temp_dir(), 'lenya-ai-voice-');

        self::assertNotFalse($audioPath);
        file_put_contents($audioPath, 'temporary-test-audio');

        try {
            config([
                'ai_voice.asr_endpoint' => 'http://127.0.0.1:8001/asr/transcribe',
            ]);

            $videoWebmPartDetected = false;

            Http::fake(function (ClientRequest $request) use (&$videoWebmPartDetected) {
                $videoWebmPartDetected = str_contains($request->body(), 'Content-Type: video/webm');

                return Http::response(['text' => 'سلام لنیا'], 200);
            });

            $result = (new LocalVoiceProvider)->transcribe(
                $audioPath,
                ['mime_type' => 'video/webm'],
            );

            self::assertSame('سلام لنیا', $result['text']);
            Http::assertSent(
                fn (ClientRequest $request): bool => $request->url() === 'http://127.0.0.1:8001/asr/transcribe'
                    && $request->method() === 'POST',
            );
            self::assertTrue($videoWebmPartDetected);
        } finally {
            @unlink($audioPath);
        }
    }

    public function test_local_asr_endpoint_returns_persian_transcript_without_persisting_audio(): void
    {
        $audioPath = tempnam(sys_get_temp_dir(), 'lenya-ai-voice-');

        self::assertNotFalse($audioPath);
        file_put_contents($audioPath, 'temporary-test-audio');

        try {
            config([
                'ai_voice.asr_endpoint' => 'http://127.0.0.1:8001/v1/audio/transcriptions',
            ]);

            Http::fake([
                'http://127.0.0.1:8001/*' => Http::response(['text' => 'سلام لنیا'], 200),
            ]);

            $result = (new LocalVoiceProvider)->transcribe($audioPath);

            self::assertSame('سلام لنیا', $result['text']);
            self::assertSame('fa', $result['language']);
            self::assertSame('local', $result['provider']);
            self::assertFileExists($audioPath);

            Http::assertSent(
                fn (ClientRequest $request): bool => $request->url() === 'http://127.0.0.1:8001/v1/audio/transcriptions'
                    && $request->method() === 'POST',
            );
        } finally {
            @unlink($audioPath);
        }
    }

    public function test_local_tts_requires_an_audio_response_and_returns_binary_content(): void
    {
        config([
            'ai_voice.tts_endpoint' => 'http://127.0.0.1:8002/v1/audio/speech',
        ]);

        Http::fake([
            'http://127.0.0.1:8002/*' => Http::response(
                'RIFF-test-audio',
                200,
                ['Content-Type' => 'audio/wav'],
            ),
        ]);

        $audio = (new LocalVoiceProvider)->synthesize('سلام');

        self::assertSame('RIFF-test-audio', $audio);
        Http::assertSent(
            fn (ClientRequest $request): bool => $request->url() === 'http://127.0.0.1:8002/v1/audio/speech'
                && $request->method() === 'POST',
        );
    }

    public function test_local_tts_rejects_non_wav_audio_response(): void
    {
        config([
            'ai_voice.tts_endpoint' => 'http://127.0.0.1:8002/v1/audio/speech',
        ]);

        Http::fake([
            'http://127.0.0.1:8002/*' => Http::response(
                'audio-content',
                200,
                ['Content-Type' => 'audio/mpeg'],
            ),
        ]);

        $this->expectException(RuntimeException::class);

        (new LocalVoiceProvider)->synthesize('سلام');
    }

    public function test_local_voice_redirects_are_not_followed(): void
    {
        config([
            'ai_voice.tts_endpoint' => 'http://127.0.0.1:8002/v1/audio/speech',
        ]);

        Http::fake([
            'http://127.0.0.1:8002/*' => Http::response(
                '',
                302,
                ['Location' => 'https://voice.example.com/redirect'],
            ),
        ]);

        $this->expectException(RuntimeException::class);

        (new LocalVoiceProvider)->synthesize('سلام');
    }
}

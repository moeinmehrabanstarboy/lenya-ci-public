<?php

namespace App\Http\Controllers\Ai\Voice;

use App\Ai\Contracts\AiVoiceProvider;
use App\Ai\Core\Gateway\ConversationAccess;
use App\Ai\Voice\LiveVoiceTicketIssuer;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class VoiceController
{
    public function __construct(
        private readonly AiVoiceProvider $voiceProvider,
        private readonly LiveVoiceTicketIssuer $ticketIssuer,
        private readonly ConversationAccess $conversationAccess,
    ) {}

    public function createSession(Request $request): JsonResponse
    {
        $requestId = (string) Str::uuid();
        $user = $request->user();

        if (! $user instanceof User) {
            return $this->error($requestId, 'authentication_required', 'برای استفاده از مکالمه زنده وارد حساب کاربری شوید.', 401);
        }

        if (strlen((string) config('ai_voice.stream_secret', '')) < 32) {
            return $this->error(
                $requestId,
                'voice_secret_not_configured',
                'کلید امن گفتار تنظیم نشده است؛ مقدار AI_VOICE_STREAM_SECRET را در فایل .env قرار دهید و سپس پیکربندی Laravel را پاک کنید.',
                503,
            );
        }

        try {
            $session = $this->ticketIssuer->issue(
                $user,
                (string) $request->headers->get('Origin', ''),
            );

            return response()->json([
                'data' => $session,
                'meta' => ['request_id' => $requestId],
                'errors' => [],
            ], 201, [
                'Cache-Control' => 'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
            ]);
        } catch (AuthorizationException) {
            return $this->error($requestId, 'voice_origin_not_allowed', 'مبدأ مرورگر برای اتصال صوتی محلی مجاز نیست.', 403);
        } catch (Throwable $exception) {
            Log::warning('AI live voice session ticket could not be issued', [
                'request_id' => $requestId,
                'exception' => $exception::class,
            ]);

            return $this->error(
                $requestId,
                'voice_stream_unavailable',
                'سرویس WebSocket گفتار محلی آماده نیست؛ اجرای Python روی پورت 8090، AI_VOICE_WS_URL و AI_VOICE_ALLOWED_ORIGINS را بررسی کنید.',
                503,
            );
        }
    }

    public function transcribe(Request $request): JsonResponse
    {
        $requestId = (string) Str::uuid();
        $validator = Validator::make($request->all(), [
            'audio' => [
                'required',
                'file',
                'mimes:webm,wav,mp3,m4a,ogg,mp4',
                'max:'.(int) config('ai_voice.max_audio_kilobytes', 20480),
            ],
        ]);

        if ($validator->fails()) {
            return $this->error(
                $requestId,
                'invalid_audio',
                'فایل صوتی معتبر نیست یا حجم آن بیش از حد مجاز است.',
                422,
            );
        }

        $audio = $request->file('audio');

        if (trim((string) config('ai_voice.asr_endpoint', '')) === '') {
            return $this->error(
                $requestId,
                'voice_asr_not_configured',
                'نشانی سرویس تشخیص گفتار تنظیم نشده است؛ AI_VOICE_ASR_URL را در فایل .env وارد کنید.',
                503,
            );
        }

        try {
            $result = $this->voiceProvider->transcribe(
                (string) $audio->getRealPath(),
                ['mime_type' => $audio->getMimeType()],
            );

            $transcript = trim((string) ($result['text'] ?? $result['transcript'] ?? ''));
            if ($transcript === '') {
                return $this->error($requestId, 'empty_transcript', 'گفتاری برای تبدیل به متن شناسایی نشد.', 422);
            }

            return response()->json([
                'data' => ['transcript' => $transcript, 'language' => 'fa'],
                'meta' => ['request_id' => $requestId],
                'errors' => [],
            ]);
        } catch (Throwable $exception) {
            Log::warning('AI local voice transcription failed', [
                'request_id' => $requestId,
                'exception' => $exception::class,
            ]);

            return $this->error(
                $requestId,
                'voice_asr_unavailable',
                'سرویس تشخیص گفتار محلی پاسخ نمی‌دهد؛ Python روی پورت 8090، مدل Faster-Whisper و مسیر AI_VOICE_ASR_URL را بررسی کنید.',
                503,
            );
        }
    }

    public function speech(Request $request)
    {
        $requestId = (string) Str::uuid();
        $validator = Validator::make($request->all(), [
            'text' => [
                'required',
                'string',
                'max:'.(int) config('ai_voice.max_text_characters', 6000),
            ],
        ]);

        if ($validator->fails()) {
            return $this->error(
                $requestId,
                'invalid_speech_text',
                'متن ورودی برای تولید گفتار معتبر نیست.',
                422,
            );
        }

        if (trim((string) config('ai_voice.tts_endpoint', '')) === '') {
            return $this->error(
                $requestId,
                'voice_tts_not_configured',
                'نشانی سرویس تولید گفتار تنظیم نشده است؛ AI_VOICE_TTS_URL را در فایل .env وارد کنید.',
                503,
            );
        }

        try {
            $audio = $this->voiceProvider->synthesize(
                (string) $request->string('text'),
                ['language' => 'fa'],
            );

            if (! is_string($audio)) {
                $audio = implode('', iterator_to_array($audio));
            }
            if ($audio === '') {
                throw new \RuntimeException('The local TTS service returned no audio.');
            }

            return response($audio, 200, [
                'Content-Type' => (string) config('ai_voice.tts_mime_type', 'audio/wav'),
                'Cache-Control' => 'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
                'X-Request-ID' => $requestId,
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (Throwable $exception) {
            Log::warning('AI local voice synthesis failed', [
                'request_id' => $requestId,
                'exception' => $exception::class,
            ]);

            return $this->error(
                $requestId,
                'voice_tts_unavailable',
                'سرویس تولید گفتار محلی پاسخ نمی‌دهد؛ Python روی پورت 8090، مدل Piper و مسیر AI_VOICE_TTS_URL را بررسی کنید.',
                503,
            );
        }
    }


    public function storeMessageAudio(
        Request $request,
        int $conversation,
        int $message,
    ): JsonResponse {
        $requestId = (string) Str::uuid();
        $user = $request->user();

        if (! $user instanceof User) {
            return $this->error($requestId, 'authentication_required', 'برای ذخیره صدای پاسخ وارد حساب کاربری شوید.', 401);
        }

        $conversationRecord = $this->conversationAccess->findFor($user, $conversation);
        $messageRecord = $conversationRecord->messages()
            ->whereKey($message)
            ->where('role', 'assistant')
            ->where('status', 'completed')
            ->firstOrFail();

        $validator = Validator::make($request->all(), [
            'audio' => [
                'required',
                'file',
                'mimes:wav',
                'max:20480',
            ],
        ]);

        if ($validator->fails()) {
            return $this->error(
                $requestId,
                'invalid_voice_message_audio',
                'فایل صوتی پاسخ معتبر نیست یا حجم آن بیش از حد مجاز است.',
                422,
            );
        }

        $audio = $request->file('audio');
        $contents = is_object($audio)
            ? file_get_contents((string) $audio->getRealPath())
            : false;

        if (
            ! is_string($contents)
            || strlen($contents) < 44
            || substr($contents, 0, 4) !== 'RIFF'
            || substr($contents, 8, 4) !== 'WAVE'
        ) {
            return $this->error(
                $requestId,
                'invalid_voice_message_audio',
                'محتوای فایل باید یک جریان WAV معتبر باشد.',
                422,
            );
        }

        $path = $this->messageAudioPath(
            (int) $conversationRecord->getKey(),
            (int) $messageRecord->getKey(),
        );

        if (! Storage::disk('local')->put($path, $contents)) {
            return $this->error(
                $requestId,
                'voice_message_storage_failed',
                'ذخیره صدای پاسخ انجام نشد.',
                503,
            );
        }

        $metadata = is_array($messageRecord->metadata)
            ? $messageRecord->metadata
            : [];
        $metadata['voice_audio_path'] = $path;
        $metadata['voice_audio_mime_type'] = 'audio/wav';
        $metadata['voice_audio_size'] = strlen($contents);
        $metadata['voice_audio_sha256'] = hash('sha256', $contents);

        $messageRecord->forceFill(['metadata' => $metadata])->save();

        return response()->json([
            'data' => [
                'message_id' => (string) $messageRecord->getKey(),
                'audio_available' => true,
            ],
            'meta' => ['request_id' => $requestId],
            'errors' => [],
        ], 201, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function messageAudio(
        Request $request,
        int $conversation,
        int $message,
    ): JsonResponse|StreamedResponse {
        $requestId = (string) Str::uuid();
        $user = $request->user();

        if (! $user instanceof User) {
            return $this->error($requestId, 'authentication_required', 'برای پخش صدای پاسخ وارد حساب کاربری شوید.', 401);
        }

        $conversationRecord = $this->conversationAccess->findFor($user, $conversation);
        $messageRecord = $conversationRecord->messages()
            ->whereKey($message)
            ->where('role', 'assistant')
            ->where('status', 'completed')
            ->firstOrFail();

        $path = $this->messageAudioPath(
            (int) $conversationRecord->getKey(),
            (int) $messageRecord->getKey(),
        );
        $metadata = is_array($messageRecord->metadata)
            ? $messageRecord->metadata
            : [];

        if (
            ($metadata['voice_audio_path'] ?? null) !== $path
            || ! Storage::disk('local')->exists($path)
        ) {
            return $this->error(
                $requestId,
                'voice_message_audio_not_found',
                'صدای ذخیره‌شده برای این پاسخ پیدا نشد.',
                404,
            );
        }

        $stream = Storage::disk('local')->readStream($path);
        if (! is_resource($stream)) {
            return $this->error(
                $requestId,
                'voice_message_audio_not_found',
                'فایل صوتی در دسترس نیست.',
                404,
            );
        }

        $headers = [
            'Content-Type' => 'audio/wav',
            'Content-Length' => (string) ($metadata['voice_audio_size'] ?? Storage::disk('local')->size($path)),
            'Content-Disposition' => 'inline; filename="lenya-response.wav"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Request-ID' => $requestId,
        ];

        return response()->stream(
            static function () use ($stream): void {
                try {
                    fpassthru($stream);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            },
            200,
            $headers,
        );
    }

    private function messageAudioPath(int $conversationId, int $messageId): string
    {
        return "ai-voice/conversations/{$conversationId}/messages/{$messageId}.wav";
    }

    public function destroySession(string $session): JsonResponse
    {
        return response()->json([
            'data' => [
                'session_id' => $session,
                'closed' => true,
                'audio_retained' => false,
            ],
            'meta' => ['request_id' => (string) Str::uuid()],
            'errors' => [],
        ]);
    }

    private function error(
        string $requestId,
        string $code,
        string $message,
        int $status,
    ): JsonResponse {
        return response()->json([
            'data' => null,
            'meta' => ['request_id' => $requestId],
            'errors' => [[
                'code' => $code,
                'message' => $message,
            ]],
        ], $status);
    }
}

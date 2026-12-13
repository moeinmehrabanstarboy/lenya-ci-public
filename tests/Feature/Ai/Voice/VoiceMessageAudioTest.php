<?php

namespace Tests\Feature\Ai\Voice;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VoiceMessageAudioTest extends TestCase
{
    use RefreshDatabase;

    public function test_completed_assistant_audio_is_stored_privately_and_replayed_from_conversation_history(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $conversation = $this->createConversation($user);
        $message = $this->createAssistantMessage($conversation, $user);
        $wav = $this->validWav();

        $this->actingAs($user)
            ->post($this->audioUrl($conversation, $message), [
                'audio' => UploadedFile::fake()->createWithContent('answer.wav', $wav),
            ])
            ->assertCreated()
            ->assertJsonPath('data.message_id', (string) $message->getKey())
            ->assertJsonPath('data.audio_available', true);

        $path = $this->audioPath($conversation, $message);
        Storage::disk('local')->assertExists($path);

        $history = $this->getJson('/api/ai/v1/conversations/'.$conversation->getKey())
            ->assertOk()
            ->assertJsonPath('data.messages.items.0.metadata.voice_audio_available', true)
            ->assertJsonMissingPath('data.messages.items.0.metadata.voice_audio_path');

        $this->assertSame(
            $message->content,
            $history->json('data.messages.items.0.content'),
        );

        $playback = $this->get($this->audioUrl($conversation, $message))
            ->assertOk()
            ->assertHeader('Content-Type', 'audio/wav');

        $cacheControl = (string) $playback->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertSame($wav, $playback->streamedContent());
    }

    public function test_private_voice_audio_cannot_be_uploaded_or_read_by_another_user(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $conversation = $this->createConversation($owner);
        $message = $this->createAssistantMessage($conversation, $owner);
        $payload = [
            'audio' => UploadedFile::fake()->createWithContent(
                'answer.wav',
                $this->validWav(),
            ),
        ];

        $this->actingAs($otherUser)
            ->post($this->audioUrl($conversation, $message), $payload)
            ->assertNotFound();

        $this->getJson('/api/ai/v1/conversations/'.$conversation->getKey())
            ->assertNotFound();

        $this->get($this->audioUrl($conversation, $message))
            ->assertNotFound();

        Storage::disk('local')->assertMissing($this->audioPath($conversation, $message));
    }

    public function test_audio_is_rejected_for_user_messages_and_incomplete_assistant_messages(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $conversation = $this->createConversation($user);
        $userMessage = AiMessage::query()->create([
            'conversation_id' => $conversation->getKey(),
            'user_id' => $user->getKey(),
            'role' => 'user',
            'content' => 'سلام',
            'status' => 'completed',
        ]);
        $pendingAssistant = $this->createAssistantMessage($conversation, $user, 'processing');
        $payload = [
            'audio' => UploadedFile::fake()->createWithContent(
                'answer.wav',
                $this->validWav(),
            ),
        ];

        $this->actingAs($user)
            ->post($this->audioUrl($conversation, $userMessage), $payload)
            ->assertNotFound();

        $this->post($this->audioUrl($conversation, $pendingAssistant), $payload)
            ->assertNotFound();

        Storage::disk('local')->assertMissing($this->audioPath($conversation, $userMessage));
        Storage::disk('local')->assertMissing($this->audioPath($conversation, $pendingAssistant));
    }

    public function test_invalid_wav_content_is_rejected_and_never_saved(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $conversation = $this->createConversation($user);
        $message = $this->createAssistantMessage($conversation, $user);

        $this->actingAs($user)
            ->post($this->audioUrl($conversation, $message), [
                'audio' => UploadedFile::fake()->createWithContent(
                    'answer.wav',
                    'not-a-wave-file-'.str_repeat('x', 64),
                ),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'invalid_voice_message_audio');

        Storage::disk('local')->assertMissing($this->audioPath($conversation, $message));
    }

    public function test_missing_audio_is_hidden_from_history_and_returns_not_found(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $conversation = $this->createConversation($user);
        $message = $this->createAssistantMessage($conversation, $user);
        $path = $this->audioPath($conversation, $message);

        $message->forceFill([
            'metadata' => [
                'voice_audio_path' => $path,
                'voice_audio_mime_type' => 'audio/wav',
                'voice_audio_size' => 44,
            ],
        ])->save();

        $this->actingAs($user)
            ->getJson('/api/ai/v1/conversations/'.$conversation->getKey())
            ->assertOk()
            ->assertJsonPath('data.messages.items.0.metadata.voice_audio_available', false)
            ->assertJsonMissingPath('data.messages.items.0.metadata.voice_audio_path');

        $this->get($this->audioUrl($conversation, $message))->assertNotFound();
    }

    private function createConversation(User $user): AiConversation
    {
        return AiConversation::query()->create([
            'user_id' => $user->getKey(),
            'scope' => 'private',
        ]);
    }

    private function createAssistantMessage(
        AiConversation $conversation,
        User $user,
        string $status = 'completed',
    ): AiMessage {
        return AiMessage::query()->create([
            'conversation_id' => $conversation->getKey(),
            'user_id' => $user->getKey(),
            'role' => 'assistant',
            'content' => 'سلام، چطور می‌توانم کمک کنم؟',
            'status' => $status,
        ]);
    }

    private function audioUrl(AiConversation $conversation, AiMessage $message): string
    {
        return '/api/ai/v1/conversations/'.$conversation->getKey()
            .'/messages/'.$message->getKey().'/voice-audio';
    }

    private function audioPath(AiConversation $conversation, AiMessage $message): string
    {
        return 'ai-voice/conversations/'.$conversation->getKey()
            .'/messages/'.$message->getKey().'.wav';
    }

    private function validWav(): string
    {
        $format = 'fmt '.pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16);
        $data = 'data'.pack('V', 0);
        $body = 'WAVE'.$format.$data;

        return 'RIFF'.pack('V', strlen($body)).$body;
    }
}

<?php

namespace Tests\Feature\Ai\Voice;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LiveVoiceSessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'http://localhost:8000',
            'ai_voice.allowed_hosts' => ['127.0.0.1', 'localhost'],
            'ai_voice.allowed_origins' => ['http://localhost:8000'],
            'ai_voice.websocket_url' => 'ws://127.0.0.1:8090/live',
            'ai_voice.stream_secret' => str_repeat('voice-test-secret-', 4),
            'ai_voice.stream_ticket_ttl' => 45,
            'ai_voice.max_session_seconds' => 900,
        ]);
    }

    public function test_live_voice_ticket_is_short_lived_and_bound_to_the_authenticated_user_and_origin(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withHeader('Origin', 'http://localhost:8000')
            ->postJson('/api/ai/v1/voice/sessions')
            ->assertCreated()
            ->assertJsonPath('data.websocket_url', 'ws://127.0.0.1:8090/live')
            ->assertJsonPath('data.audio.encoding', 'pcm_s16le')
            ->assertJsonPath('data.audio.sample_rate', 16000)
            ->assertJsonPath('data.audio.channels', 1)
            ->assertJsonPath('data.audio.frame_samples', 320)
            ->assertJsonPath('data.max_session_seconds', 900);

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);

        $data = $response->json('data');
        $this->assertIsString($data['ticket']);
        $this->assertIsInt($data['expires_at']);

        [$payload, $signature] = explode('.', $data['ticket'], 2);
        $expectedSignature = hash_hmac(
            'sha256',
            $payload,
            config('ai_voice.stream_secret'),
            true,
        );

        $this->assertSame(
            $expectedSignature,
            $this->base64UrlDecode($signature),
            'The ticket signature must be verifiable by the local voice service.',
        );

        $claims = json_decode(
            $this->base64UrlDecode($payload),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame('lenya-app', $claims['iss']);
        $this->assertSame('lenya-local-voice', $claims['aud']);
        $this->assertSame(1, $claims['ver']);
        $this->assertSame((string) $user->getKey(), $claims['sub']);
        $this->assertSame('http://localhost:8000', $claims['origin']);
        $this->assertSame($data['session_id'], $claims['sid']);
        $this->assertNull($claims['tenant_id']);
        $this->assertNull($claims['workspace_id']);
        $this->assertSame(45, $claims['exp'] - $claims['iat']);
        $this->assertSame($data['expires_at'], $claims['exp']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $claims['jti']);
    }

    public function test_live_voice_ticket_accepts_the_explicit_127_loopback_origin_alias(): void
    {
        config([
            'ai_voice.allowed_origins' => [
                'http://localhost:8000',
                'http://127.0.0.1:8000',
            ],
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->withHeader('Origin', 'http://127.0.0.1:8000')
            ->postJson('/api/ai/v1/voice/sessions')
            ->assertCreated();

        $payload = explode('.', (string) $response->json('data.ticket'), 2)[0];
        $claims = json_decode(
            $this->base64UrlDecode($payload),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame('http://127.0.0.1:8000', $claims['origin']);
    }

    public function test_live_voice_ticket_carries_only_the_current_verified_tenant_and_workspace_scope(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'Voice Scope Tenant',
            'created_by' => $user->getKey(),
        ]);

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $user->getKey(),
            'role' => 'owner',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        $workspace = Workspace::query()->create([
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'name' => 'Voice Scope Workspace',
            'slug' => 'voice-scope-workspace',
            'personal_tenant_id' => null,
        ]);

        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => 'owner',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($user)
            ->withSession([
                'current_tenant_id' => $tenant->getKey(),
                'current_workspace_id' => $workspace->getKey(),
            ])
            ->withHeader('Origin', 'http://localhost:8000')
            ->postJson('/api/ai/v1/voice/sessions')
            ->assertCreated();

        $payload = explode('.', (string) $response->json('data.ticket'), 2)[0];
        $claims = json_decode(
            $this->base64UrlDecode($payload),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        $this->assertSame((int) $tenant->getKey(), $claims['tenant_id']);
        $this->assertSame((int) $workspace->getKey(), $claims['workspace_id']);
    }

    public function test_live_voice_ticket_rejects_an_unapproved_browser_origin(): void
    {
        $this->actingAs(User::factory()->create())
            ->withHeader('Origin', 'https://attacker.example')
            ->postJson('/api/ai/v1/voice/sessions')
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', 'voice_origin_not_allowed');
    }

    public function test_live_voice_ticket_fails_closed_when_the_shared_secret_is_missing_or_weak(): void
    {
        config(['ai_voice.stream_secret' => '']);

        $this->actingAs(User::factory()->create())
            ->withHeader('Origin', 'http://localhost:8000')
            ->postJson('/api/ai/v1/voice/sessions')
            ->assertStatus(503)
            ->assertJsonPath('errors.0.code', 'voice_secret_not_configured');

        config(['ai_voice.stream_secret' => str_repeat('x', 31)]);

        $this->actingAs(User::factory()->create())
            ->withHeader('Origin', 'http://localhost:8000')
            ->postJson('/api/ai/v1/voice/sessions')
            ->assertStatus(503);
    }

    public function test_wamp_root_origin_can_be_explicitly_allowed_for_a_subdirectory_install(): void
    {
        config(['ai_voice.allowed_origins' => ['http://localhost']]);

        $this->actingAs(User::factory()->create())
            ->withHeader('Origin', 'http://localhost')
            ->postJson('/api/ai/v1/voice/sessions')
            ->assertCreated()
            ->assertJsonPath('data.websocket_url', 'ws://127.0.0.1:8090/live');
    }

    public function test_transcription_reports_when_the_local_asr_endpoint_is_not_configured(): void
    {
        config(['ai_voice.asr_endpoint' => '']);

        $this->actingAs(User::factory()->create())
            ->post('/api/ai/v1/voice/transcriptions', [
                'audio' => UploadedFile::fake()->create('voice.wav', 1, 'audio/wav'),
            ])
            ->assertStatus(503)
            ->assertJsonPath('errors.0.code', 'voice_asr_not_configured');
    }

    public function test_speech_reports_when_the_local_tts_endpoint_is_not_configured(): void
    {
        config(['ai_voice.tts_endpoint' => '']);

        $this->actingAs(User::factory()->create())
            ->postJson('/api/ai/v1/voice/speech', ['text' => 'سلام لنیا'])
            ->assertStatus(503)
            ->assertJsonPath('errors.0.code', 'voice_tts_not_configured');
    }

    public function test_live_voice_ticket_rejects_a_public_websocket_host(): void
    {
        config(['ai_voice.websocket_url' => 'wss://public-voice.example/live']);

        $this->actingAs(User::factory()->create())
            ->withHeader('Origin', 'http://localhost:8000')
            ->postJson('/api/ai/v1/voice/sessions')
            ->assertStatus(503)
            ->assertJsonPath('errors.0.code', 'voice_stream_unavailable');
    }

    public function test_live_voice_ticket_endpoint_requires_authentication(): void
    {
        $this->withHeader('Origin', 'http://localhost:8000')
            ->postJson('/api/ai/v1/voice/sessions')
            ->assertUnauthorized()
            ->assertJsonPath('errors.0.code', 'authentication_required');
    }


    public function test_disabled_account_cannot_use_any_ai_voice_session_endpoint(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['disabled_at' => now()])->save();

        $this->actingAs($user)
            ->withHeader('Origin', 'http://localhost:8000')
            ->postJson('/api/ai/v1/voice/sessions')
            ->assertUnauthorized()
            ->assertJsonPath('errors.0.code', 'account_disabled');

        $this->actingAs($user)
            ->postJson('/api/ai/v1/voice/speech', ['text' => 'این درخواست نباید اجرا شود'])
            ->assertUnauthorized()
            ->assertJsonPath('errors.0.code', 'account_disabled');
    }

    private function base64UrlDecode(string $value): string
    {
        $padding = strlen($value) % 4;
        if ($padding !== 0) {
            $value .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        $this->assertNotFalse($decoded);

        return $decoded;
    }
}

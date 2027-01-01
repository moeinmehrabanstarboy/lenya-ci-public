<?php

namespace Tests\Feature\Ai;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Core\Runtime\LocalModelRuntime;
use App\Ai\Core\Runtime\RuntimeChunk;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiRequest;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MultiActionPreviewOrchestrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_independent_write_actions_are_previewed_together_and_replayed_without_execution(): void
    {
        config(['ai.orchestration.max_write_previews' => 3]);

        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری گردش‌کار چندمرحله‌ای', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان گردش‌کار چندمرحله‌ای', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $runtime = new class implements LocalModelRuntime
        {
            public int $calls = 0;

            public function stream(array $messages, array $options = []): iterable
            {
                $this->calls++;

                if ($this->calls === 1) {
                    yield RuntimeChunk::toolCall('workspace.branch.create', [
                        'name' => 'شعبه پیش‌نمایش مستقل',
                    ]);

                    return;
                }

                if ($this->calls === 2) {
                    yield RuntimeChunk::toolCall('operations.party.create', [
                        'name' => 'تأمین‌کننده پیش‌نمایش مستقل',
                        'type' => 'supplier',
                    ]);

                    return;
                }

                yield RuntimeChunk::text('دو پیش‌نمایش مستقل آماده بررسی هستند؛ هیچ‌کدام اجرا نشده‌اند.');
            }

            public function health(): array
            {
                return ['status' => 'ready', 'driver' => 'test'];
            }
        };
        $this->app->instance(LocalModelRuntime::class, $runtime);

        $this->actingAs($owner)->withSession([
            'current_tenant_id' => $tenant->getKey(),
            'current_workspace_id' => $workspace->getKey(),
        ]);
        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'scope' => 'workspace',
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
        ]);
        $clientRequestId = (string) Str::uuid();
        $url = '/api/ai/v1/conversations/'.$conversation->getKey().'/messages';
        $payload = [
            'content' => 'ایجاد یک شعبه و یک تأمین‌کننده جدید را آماده کن.',
            'client_request_id' => $clientRequestId,
        ];

        $first = $this->post($url, $payload, ['Accept' => 'text/event-stream']);
        $body = $first->streamedContent();

        $first->assertOk();
        $this->assertSame(2, substr_count($body, 'event: action.preview_ready'));
        $this->assertStringContainsString('event: message.completed', $body);
        $this->assertSame(3, $runtime->calls);
        $this->assertSame(1, AiRequest::query()->where('status', 'action_preview_ready')->count());
        $this->assertDatabaseCount('ai_action_runs', 2);
        $this->assertDatabaseMissing('branches', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'شعبه پیش‌نمایش مستقل',
        ]);
        $this->assertDatabaseMissing('operations_parties', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'تأمین‌کننده پیش‌نمایش مستقل',
        ]);

        $assistantMessage = AiMessage::query()
            ->where('conversation_id', $conversation->getKey())
            ->where('role', 'assistant')
            ->firstOrFail();
        $this->assertCount(2, data_get($assistantMessage->metadata, 'action_previews', []));
        $this->assertSame(
            'workspace.branch.create',
            data_get($assistantMessage->metadata, 'action_previews.0.tool_key'),
        );
        $this->assertSame(
            'operations.party.create',
            data_get($assistantMessage->metadata, 'action_previews.1.tool_key'),
        );

        $retry = $this->post($url, $payload, ['Accept' => 'text/event-stream']);
        $retryBody = $retry->streamedContent();
        $retry->assertOk();
        $this->assertSame(2, substr_count($retryBody, 'event: action.preview_ready'));
        $this->assertSame(3, $runtime->calls);
        $this->assertDatabaseCount('ai_action_runs', 2);
    }
}

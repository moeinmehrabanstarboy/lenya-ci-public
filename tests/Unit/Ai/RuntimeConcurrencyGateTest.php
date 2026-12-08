<?php

namespace Tests\Unit\Ai;

use App\Ai\Core\Gateway\ConversationRuntimeGate;
use App\Ai\Core\Gateway\RuntimeConcurrencyGate;
use App\Models\AiConversation;
use Tests\TestCase;

class RuntimeConcurrencyGateTest extends TestCase
{
    public function test_global_runtime_gate_enforces_its_configured_slot_limit(): void
    {
        config([
            'ai.concurrency.cache_store' => 'array',
            'ai.concurrency.max_requests' => 1,
        ]);

        $gate = app(RuntimeConcurrencyGate::class);
        $first = $gate->acquire();

        $this->assertNotNull($first);
        $this->assertNull($gate->acquire());

        $first->release();

        $second = $gate->acquire();
        $this->assertNotNull($second);
        $second->release();
    }

    public function test_conversation_gate_allows_only_one_active_stream_per_conversation(): void
    {
        config(['ai.concurrency.cache_store' => 'array']);

        $conversation = new AiConversation;
        $conversation->setAttribute('id', 42);

        $gate = app(ConversationRuntimeGate::class);
        $first = $gate->acquire($conversation);

        $this->assertNotNull($first);
        $this->assertNull($gate->acquire($conversation));

        $first->release();

        $second = $gate->acquire($conversation);
        $this->assertNotNull($second);
        $second->release();
    }
}

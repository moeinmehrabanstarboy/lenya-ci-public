<?php

namespace Tests\Unit\Ai;

use App\Ai\Core\Orchestration\PromptComposer;
use Tests\TestCase;

class PromptComposerTest extends TestCase
{
    public function test_system_prompt_requires_concise_final_answers_without_hidden_reasoning(): void
    {
        $messages = app(PromptComposer::class)->compose([], 'current');

        $this->assertSame('system', $messages[0]['role']);
        $this->assertStringContainsString('Never reveal hidden analysis', $messages[0]['content']);
        $this->assertStringContainsString('return exactly that value', $messages[0]['content']);
    }

    public function test_history_is_limited_and_the_most_recent_content_is_preserved(): void
    {
        config(['ai.max_history_chars' => 5]);

        $messages = app(PromptComposer::class)->compose([
            ['role' => 'user', 'content' => 'older'],
            ['role' => 'assistant', 'content' => 'abcdefgh'],
        ], 'current');

        $this->assertSame('system', $messages[0]['role']);
        $this->assertSame('assistant', $messages[1]['role']);
        $this->assertSame('defgh', $messages[1]['content']);
        $this->assertSame(['role' => 'user', 'content' => 'current'], $messages[2]);
    }

    public function test_unbounded_context_is_omitted_and_server_context_is_not_added_after_current_input(): void
    {
        config(['ai.max_context_chars' => 1024]);

        $messages = app(PromptComposer::class)->compose(
            [['role' => 'user', 'content' => 'earlier']],
            'current',
            ['reference' => str_repeat('x', 2048)],
        );

        $this->assertCount(3, $messages);
        $this->assertSame('earlier', $messages[1]['content']);
        $this->assertSame('current', $messages[2]['content']);
    }

    public function test_reference_context_is_positioned_between_history_and_current_input(): void
    {
        $messages = app(PromptComposer::class)->compose(
            [['role' => 'user', 'content' => 'earlier']],
            'current',
            ['workspace_id' => 42],
        );

        $this->assertSame('earlier', $messages[1]['content']);
        $this->assertStringContainsString('workspace_id', $messages[2]['content']);
        $this->assertSame('current', $messages[3]['content']);
    }

    public function test_final_answer_contract_is_last_system_instruction(): void
    {
        $messages = app(PromptComposer::class)->compose([], 'current');

        $systemPrompt = $messages[0]['content'];
        $this->assertStringContainsString('FINAL RESPONSE CONTRACT', $systemPrompt);
        $this->assertStringContainsString('output nothing else', $systemPrompt);
    }
}

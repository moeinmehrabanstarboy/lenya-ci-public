<?php

namespace Tests\Unit\Ai\Core\Orchestration;

use App\Ai\Core\Orchestration\PromptComposer;
use PHPUnit\Framework\TestCase;

final class PromptComposerVerticalGuidanceTest extends TestCase
{
    public function test_system_prompt_guides_bounded_vertical_reads_without_weakening_privacy_or_approval_rules(): void
    {
        $messages = (new PromptComposer())->compose([], 'گزارش رزروها را نمایش بده.');
        $system = $messages[0]['content'];

        self::assertSame('system', $messages[0]['role']);
        self::assertStringContainsString('vertical.records.read', $system);
        self::assertStringContainsString('exact module and section combination', $system);
        self::assertStringContainsString('bounded sample', $system);
        self::assertStringContainsString('never ask the user for an internal numeric ID', $system);
        self::assertStringContainsString('Do not expose guest/player identities', $system);
        self::assertStringContainsString('A tool preview is not an approval', $system);
        self::assertStringContainsString('Never claim to have performed a business operation', $system);
        self::assertStringContainsString('source sample may be truncated', $system);
        self::assertStringContainsString('Use vertical overview tools for aggregate status', $system);
    }
}

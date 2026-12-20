<?php

namespace Tests\Unit\Ai\Core\Orchestration;

use App\Ai\Core\Orchestration\PromptComposer;
use Tests\TestCase;

final class KnowledgeVersionPromptTest extends TestCase
{
    public function test_prompt_requires_authenticated_binary_upload_then_separately_approved_version_promotion(): void
    {
        $messages = (new PromptComposer)->compose([], 'نسخه جدید سند را جایگزین کن.');
        $system = $messages[0]['content'];

        self::assertSame('system', $messages[0]['role']);
        self::assertStringContainsString('workspace.knowledge.sources.manage.read', $system);
        self::assertStringContainsString('workspace.knowledge.source.promote_version', $system);
        self::assertStringContainsString('do not claim that Flame can receive raw binary bytes through a JSON tool', $system);
        self::assertStringContainsString('upload the new PDF/image through the existing authenticated Workspace knowledge UI', $system);
        self::assertStringContainsString('wait until the candidate status is ready', $system);
        self::assertStringContainsString('preserves the prior encrypted file and searchable chunks as superseded history', $system);
        self::assertStringContainsString('after separate explicit approval', $system);
        self::assertStringContainsString('Never infer the candidate from title similarity', $system);
    }
}

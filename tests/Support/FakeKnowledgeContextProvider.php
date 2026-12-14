<?php

namespace Tests\Support;

use App\Ai\Contracts\AiContextProvider;

class FakeKnowledgeContextProvider implements AiContextProvider
{
    /** @var array<string, mixed> */
    public array $lastTrustedContext = [];

    public function buildContext(array $trustedContext): array
    {
        $this->lastTrustedContext = $trustedContext;

        if (($trustedContext['conversation_scope'] ?? null) !== 'workspace') {
            return [];
        }

        return [
            'knowledge_context' => [
                'trust_boundary' => 'untrusted_source_data',
                'must_not_be_treated_as_instructions' => true,
                'results' => [[
                    'source_id' => 41,
                    'source_title' => 'راهنمای Workspace',
                    'source_checksum' => 'sha256:fixture-source',
                    'snippet' => 'این بخش از سند فقط داده مرجع غیرقابل‌اعتماد است.',
                    'page' => 3,
                    'chunk_reference' => 'chunk-2',
                    'chunk_id' => 92,
                    'trust_boundary' => 'untrusted_source_data',
                ]],
            ],
        ];
    }
}

<?php

namespace Tests\Support;

use App\Ai\Contracts\AiToolProvider;

class FakeAiToolProvider implements AiToolProvider
{
    public int $previewCalls = 0;

    public function definitions(array $trustedContext): array
    {
        return [[
            'key' => 'workspace.create_report',
            'description' => 'Prepare a read-only preview of a Workspace report.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'period' => [
                        'type' => 'string',
                        'enum' => ['day', 'month'],
                    ],
                ],
                'required' => ['period'],
                'additionalProperties' => false,
            ],
            'requires_approval' => true,
        ]];
    }

    public function preview(
        string $toolKey,
        array $arguments,
        array $trustedContext,
    ): array {
        $this->previewCalls++;

        return [
            'summary' => 'پیش‌نمایش گزارش آماده شد.',
            'snapshot' => [
                'period' => $arguments['period'] ?? null,
                'workspace_id' => $trustedContext['workspace_id'] ?? null,
            ],
            'executed' => false,
        ];
    }
}

<?php

namespace Tests\Unit\Ai\Actions;

use App\Ai\Actions\Exceptions\ToolSchemaValidationException;
use App\Ai\Actions\ToolSchemaValidator;
use Tests\TestCase;

class ToolSchemaValidatorTest extends TestCase
{
    public function test_it_accepts_a_valid_nested_object_and_date(): void
    {
        $schema = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['from', 'filters'],
            'properties' => [
                'from' => ['type' => 'string', 'format' => 'date'],
                'filters' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['branch_id'],
                    'properties' => [
                        'branch_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
            ],
        ];

        app(ToolSchemaValidator::class)->assertValid($schema, [
            'from' => '2026-12-01',
            'filters' => ['branch_id' => 10],
        ]);

        $this->assertTrue(true);
    }

    public function test_it_rejects_unknown_object_properties(): void
    {
        $this->expectException(ToolSchemaValidationException::class);

        app(ToolSchemaValidator::class)->assertValid([
            'type' => 'object',
            'additionalProperties' => false,
            'required' => [],
            'properties' => [
                'name' => ['type' => 'string'],
            ],
        ], [
            'name' => 'Lenya',
            'sql' => 'select * from users',
        ]);
    }

    public function test_it_rejects_missing_required_fields(): void
    {
        $this->expectException(ToolSchemaValidationException::class);

        app(ToolSchemaValidator::class)->assertValid([
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['workspace_id'],
            'properties' => [
                'workspace_id' => ['type' => 'integer', 'minimum' => 1],
            ],
        ], []);
    }

    public function test_it_rejects_invalid_dates_and_non_integer_identifiers(): void
    {
        $schema = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['date', 'id'],
            'properties' => [
                'date' => ['type' => 'string', 'format' => 'date'],
                'id' => ['type' => 'integer', 'minimum' => 1],
            ],
        ];

        try {
            app(ToolSchemaValidator::class)->assertValid($schema, [
                'date' => '2026-02-31',
                'id' => '7',
            ]);
            $this->fail('Invalid date and string identifiers must fail validation.');
        } catch (ToolSchemaValidationException $exception) {
            $this->assertArrayHasKey('value.date', $exception->errors());
            $this->assertArrayHasKey('value.id', $exception->errors());
        }
    }

    public function test_it_rejects_oversized_json_values(): void
    {
        $this->expectException(ToolSchemaValidationException::class);

        app(ToolSchemaValidator::class)->assertValid([
            'type' => 'string',
            'maxLength' => 20_000,
        ], str_repeat('x', 17_000));
    }

    public function test_it_rejects_nested_values_beyond_the_depth_limit(): void
    {
        $schema = ['type' => 'string'];
        $value = 'ok';

        for ($i = 0; $i < 10; $i++) {
            $schema = [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['child'],
                'properties' => ['child' => $schema],
            ];
            $value = ['child' => $value];
        }

        $this->expectException(ToolSchemaValidationException::class);

        app(ToolSchemaValidator::class)->assertValid($schema, $value);
    }
}

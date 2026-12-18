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

    public function test_it_accepts_delimited_and_plain_string_patterns(): void
    {
        $validator = app(ToolSchemaValidator::class);

        $validator->assertValid(['type' => 'string', 'pattern' => '^[A-Z0-9_-]{2,24}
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
], 'GOLD-1');
        $validator->assertValid(['type' => 'string', 'pattern' => '/^[A-Z]{3}$/'], 'IRR');

        try {
            $validator->assertValid(['type' => 'string', 'pattern' => '^[A-Z]{3}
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
], 'irr');
            $this->fail('A lowercase currency code must fail the registered pattern.');
        } catch (ToolSchemaValidationException $exception) {
            $this->assertArrayHasKey('value', $exception->errors());
        }
    }

    public function test_it_validates_rfc3339_date_time_values(): void
    {
        $validator = app(ToolSchemaValidator::class);
        $schema = ['type' => 'string', 'format' => 'date-time'];

        $validator->assertValid($schema, '2027-01-03T18:00:00+03:30');
        $validator->assertValid($schema, '2027-01-03T14:30:00Z');

        foreach (['2027-01-03 18:00:00', '2027-02-31T18:00:00Z'] as $invalidDateTime) {
            try {
                $validator->assertValid($schema, $invalidDateTime);
                $this->fail('An invalid RFC 3339 date-time must fail validation.');
            } catch (ToolSchemaValidationException $exception) {
                $this->assertArrayHasKey('value', $exception->errors());
            }
        }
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

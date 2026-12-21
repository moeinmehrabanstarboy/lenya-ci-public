<?php

namespace App\Support\IndustryPacks;

use InvalidArgumentException;

/**
 * Server-owned allow-list for data-only Workspace settings schemas.
 *
 * The registry deliberately contains no executable callbacks or user-supplied
 * validation rules. A manifest can reference only an identifier defined here.
 */
final class IndustryPackSettingsSchemaRegistry
{
    /**
     * Schema definitions use a deliberately small, auditable JSON-schema subset.
     *
     * @var array<string, array{label:string,fields:array<string,array<string,mixed>>}>
     */
    private const SCHEMAS = [
        'workspace.reporting_preferences' => [
            'label' => 'پیش‌فرض‌های گزارش',
            'fields' => [
                'default_period' => [
                    'type' => 'enum',
                    'label' => 'بازه پیش‌فرض گزارش',
                    'values' => ['week', 'month', 'quarter'],
                    'default' => 'month',
                ],
                'compare_previous_period' => [
                    'type' => 'boolean',
                    'label' => 'مقایسه با دوره قبل',
                    'default' => false,
                ],
            ],
        ],
    ];

    public static function has(string $schemaId): bool
    {
        return isset(self::SCHEMAS[$schemaId]);
    }

    /**
     * @return array{label:string,fields:array<string,array<string,mixed>>}
     */
    public static function find(string $schemaId): array
    {
        $schema = self::SCHEMAS[$schemaId] ?? null;

        if (! is_array($schema)) {
            throw new InvalidArgumentException('Industry pack settings schema is not registered.');
        }

        self::assertSafeSchema($schema);

        return $schema;
    }

    /**
     * Return a normalized settings object with all schema defaults.
     *
     * @param  array<string,mixed>  $settings
     * @return array<string,bool|string>
     */
    public static function normalize(string $schemaId, array $settings): array
    {
        $schema = self::find($schemaId);
        $fields = $schema['fields'];
        $unknownKeys = array_diff(array_keys($settings), array_keys($fields));

        if ($unknownKeys !== []) {
            throw new InvalidArgumentException('Settings contain keys that are not declared in the selected schema.');
        }

        $normalized = [];

        foreach ($fields as $key => $field) {
            $value = array_key_exists($key, $settings)
                ? $settings[$key]
                : $field['default'];

            if ($field['type'] === 'boolean') {
                if (! is_bool($value)) {
                    throw new InvalidArgumentException("Setting [{$key}] must be a boolean.");
                }
            } elseif ($field['type'] === 'enum') {
                if (! is_string($value) || ! in_array($value, $field['values'], true)) {
                    throw new InvalidArgumentException("Setting [{$key}] must use a registered option.");
                }
            }

            $normalized[$key] = $value;
        }

        return $normalized;
    }

    /**
     * @return array<string,bool|string>
     */
    public static function defaults(string $schemaId): array
    {
        return self::normalize($schemaId, []);
    }

    /**
     * @return list<string>
     */
    public static function ids(): array
    {
        return array_keys(self::SCHEMAS);
    }

    /**
     * Validate the registry's declarative contract during manifest loading.
     *
     * @param  array<string,mixed>  $schema
     */
    private static function assertSafeSchema(array $schema): void
    {
        if (array_diff(['label', 'fields'], array_keys($schema)) !== []
            || array_diff(array_keys($schema), ['label', 'fields']) !== []
            || ! is_string($schema['label'])
            || trim($schema['label']) === ''
            || ! is_array($schema['fields'])
            || $schema['fields'] === []) {
            throw new InvalidArgumentException('Industry pack settings schema definition is malformed.');
        }

        foreach ($schema['fields'] as $key => $field) {
            if (! is_string($key)
                || preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $key) !== 1
                || ! is_array($field)
                || ! is_string($field['label'] ?? null)
                || trim($field['label']) === '') {
                throw new InvalidArgumentException('Industry pack settings field definition is malformed.');
            }

            $type = $field['type'] ?? null;

            if ($type === 'boolean') {
                if (! is_bool($field['default'] ?? null)) {
                    throw new InvalidArgumentException('Boolean settings require a boolean default.');
                }

                continue;
            }

            if ($type === 'enum') {
                $values = $field['values'] ?? null;

                if (! is_array($values)
                    || ! array_is_list($values)
                    || $values === []
                    || count($values) !== count(array_unique($values))
                    || ! is_string($field['default'] ?? null)
                    || ! in_array($field['default'], $values, true)) {
                    throw new InvalidArgumentException('Enum settings require unique options and a valid default.');
                }

                foreach ($values as $value) {
                    if (! is_string($value) || $value === '') {
                        throw new InvalidArgumentException('Enum setting options must be non-empty strings.');
                    }
                }

                continue;
            }

            throw new InvalidArgumentException('Industry pack settings schema uses an unsupported field type.');
        }
    }
}

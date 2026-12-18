<?php

namespace App\Ai\Actions;

use App\Ai\Actions\Exceptions\ToolSchemaValidationException;
use JsonException;

final class ToolSchemaValidator
{
    private const MAX_JSON_BYTES = 16_384;

    private const MAX_DEPTH = 8;

    private const MAX_OBJECT_PROPERTIES = 32;

    private const MAX_ARRAY_ITEMS = 100;

    private const MAX_STRING_LENGTH = 4_096;

    /** @param array<string, mixed> $schema */
    public function assertValid(array $schema, mixed $value, string $path = 'value'): void
    {
        try {
            $encoded = json_encode($value, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ToolSchemaValidationException([
                $path => 'The value must be valid JSON data.',
            ]);
        }

        if (strlen($encoded) > self::MAX_JSON_BYTES) {
            throw new ToolSchemaValidationException([
                $path => 'The value exceeds the maximum allowed size.',
            ]);
        }

        $errors = [];
        $this->validateNode($schema, $value, $path, 0, $errors);

        if ($errors !== []) {
            throw new ToolSchemaValidationException($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, string>  $errors
     */
    private function validateNode(
        array $schema,
        mixed $value,
        string $path,
        int $depth,
        array &$errors,
    ): void {
        if ($depth > self::MAX_DEPTH) {
            $errors[$path] = 'The value is nested too deeply.';

            return;
        }

        $type = $schema['type'] ?? null;

        if (! is_string($type) || ! in_array($type, ['object', 'array', 'string', 'integer', 'number', 'boolean'], true)) {
            $errors[$path] = 'The registered schema has an unsupported type.';

            return;
        }

        if (! $this->matchesType($type, $value)) {
            $errors[$path] = "Expected {$type}.";

            return;
        }

        if (isset($schema['enum']) && is_array($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            $errors[$path] = 'The value is not one of the allowed values.';

            return;
        }

        if ($type === 'object') {
            $this->validateObject($schema, $value, $path, $depth, $errors);

            return;
        }

        if ($type === 'array') {
            $this->validateArray($schema, $value, $path, $depth, $errors);

            return;
        }

        if ($type === 'string') {
            $length = mb_strlen($value);

            if ($length > self::MAX_STRING_LENGTH
                || (isset($schema['minLength']) && $length < (int) $schema['minLength'])
                || (isset($schema['maxLength']) && $length > (int) $schema['maxLength'])) {
                $errors[$path] = 'The string length is outside the allowed range.';

                return;
            }

            if (isset($schema['pattern'])) {
                $pattern = $schema['pattern'];
                $regex = is_string($pattern) && preg_match('/^[~#%\\/!;@].*[~#%\\/!;@][imsxADSUXJu]*$/s', $pattern) === 1
                    ? $pattern
                    : (is_string($pattern) ? '~'.str_replace('~', '\\~', $pattern).'~u' : '');

                if ($regex === '' || @preg_match($regex, $value) !== 1) {
                    $errors[$path] = 'The string format is invalid.';

                    return;
                }
            }

            if (($schema['format'] ?? null) === 'date') {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                $dateErrors = \DateTimeImmutable::getLastErrors();

                if ($date === false
                    || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
                    || $date->format('Y-m-d') !== $value) {
                    $errors[$path] = 'Expected a valid ISO date (YYYY-MM-DD).';
                }
            }

            if (($schema['format'] ?? null) === 'date-time') {
                $dateTimePattern = '/^\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2}(?:\\.\\d+)?(?:Z|[+-]\\d{2}:\\d{2})$/D';
                $dateTime = false;
                if (preg_match($dateTimePattern, $value) === 1) {
                    try {
                        $parsedDateTime = new \\DateTimeImmutable($value);
                        $dateTime = $parsedDateTime->format('Y-m-d\\\\TH:i:s') === substr($value, 0, 19)
                            ? $parsedDateTime
                            : false;
                    } catch (\\Throwable) {
                        $dateTime = false;
                    }
                }

                if ($dateTime === false) {
                    $errors[$path] = 'Expected a valid RFC 3339 date-time.';
                }
            }

            if (($schema['format'] ?? null) === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                $errors[$path] = 'Expected a valid email address.';
            }

            return;
        }

        if (in_array($type, ['integer', 'number'], true)) {
            if (isset($schema['minimum']) && $value < $schema['minimum']) {
                $errors[$path] = 'The number is below the allowed minimum.';
            } elseif (isset($schema['maximum']) && $value > $schema['maximum']) {
                $errors[$path] = 'The number exceeds the allowed maximum.';
            }
        }
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<mixed>  $value
     * @param  array<string, string>  $errors
     */
    private function validateObject(array $schema, array $value, string $path, int $depth, array &$errors): void
    {
        if ($value !== [] && array_is_list($value)) {
            $errors[$path] = 'Expected an object with named properties.';

            return;
        }

        if (count($value) > self::MAX_OBJECT_PROPERTIES) {
            $errors[$path] = 'The object contains too many properties.';

            return;
        }

        $properties = $schema['properties'] ?? [];
        $required = $schema['required'] ?? [];

        if (! is_array($properties) || ! is_array($required)) {
            $errors[$path] = 'The registered object schema is invalid.';

            return;
        }

        foreach ($required as $requiredKey) {
            if (! is_string($requiredKey) || ! array_key_exists($requiredKey, $value)) {
                $errors[$path.'.'.(string) $requiredKey] = 'This field is required.';
            }
        }

        foreach ($value as $key => $child) {
            if (! is_string($key) || ! array_key_exists($key, $properties)) {
                if (($schema['additionalProperties'] ?? false) !== true) {
                    $errors[$path.'.'.(string) $key] = 'This field is not allowed.';
                }

                continue;
            }

            if (! is_array($properties[$key])) {
                $errors[$path.'.'.$key] = 'The registered field schema is invalid.';

                continue;
            }

            $this->validateNode($properties[$key], $child, $path.'.'.$key, $depth + 1, $errors);
        }
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  list<mixed>  $value
     * @param  array<string, string>  $errors
     */
    private function validateArray(array $schema, array $value, string $path, int $depth, array &$errors): void
    {
        if (! array_is_list($value)) {
            $errors[$path] = 'Expected a list.';

            return;
        }

        if (count($value) > min(self::MAX_ARRAY_ITEMS, (int) ($schema['maxItems'] ?? self::MAX_ARRAY_ITEMS))) {
            $errors[$path] = 'The list contains too many items.';

            return;
        }

        if (isset($schema['minItems']) && count($value) < (int) $schema['minItems']) {
            $errors[$path] = 'The list contains too few items.';

            return;
        }

        $items = $schema['items'] ?? null;

        if (! is_array($items)) {
            $errors[$path] = 'The registered list schema is invalid.';

            return;
        }

        foreach ($value as $index => $child) {
            $this->validateNode($items, $child, $path.'.'.$index, $depth + 1, $errors);
        }
    }

    private function matchesType(string $type, mixed $value): bool
    {
        return match ($type) {
            'object', 'array' => is_array($value),
            'string' => is_string($value),
            'integer' => is_int($value),
            'number' => (is_int($value) || is_float($value)) && is_finite((float) $value),
            'boolean' => is_bool($value),
            default => false,
        };
    }
}

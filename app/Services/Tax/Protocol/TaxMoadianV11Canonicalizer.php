<?php

namespace App\Services\Tax\Protocol;

use InvalidArgumentException;
use stdClass;

/**
 * Canonical JSON-to-string conversion for the historical RC_TICS.IS_V1.1 guide.
 *
 * Keep this implementation versioned: do not reuse it for a newer protocol
 * unless the newer official guide explicitly confirms identical rules.
 */
final class TaxMoadianV11Canonicalizer
{
    public function normalize(mixed $payload): string
    {
        if ($payload instanceof stdClass) {
            $payload = get_object_vars($payload);
        }

        if (! is_array($payload)) {
            throw new InvalidArgumentException('A JSON object or array is required for Self-TSP normalization.');
        }

        if (array_is_list($payload)) {
            $payload = ['packets' => $payload];
        }

        $flattened = [];
        $this->flatten($flattened, null, $payload);

        if ($flattened === []) {
            throw new InvalidArgumentException('The normalized Self-TSP payload cannot be empty.');
        }

        if (! class_exists(\\Collator::class)) {
            throw new \\LogicException('The PHP intl extension is required for RC_TICS.IS_V1.1 canonicalization.');
        }

        $collator = new \\Collator('en');

        uksort($flattened, static function (string $left, string $right) use ($collator): int {
            $comparison = $collator->compare($left, $right);

            if ($comparison === false) {
                throw new \\LogicException('The RC_TICS.IS_V1.1 English key collation failed.');
            }

            return $comparison;
        });

        $normalized = '';

        foreach ($flattened as $value) {
            $text = $this->stringify($value);
            $text = $text === null || $text === '' ? '#' : str_replace('#', '##', $text);
            $normalized .= $text.'#';
        }

        return substr($normalized, 0, -1);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function flatten(array &$result, ?string $rootKey, mixed $value): void
    {
        if ($value instanceof stdClass) {
            $value = get_object_vars($value);
        }

        if (is_array($value)) {
            if ($value === []) {
                return;
            }

            if (array_is_list($value)) {
                foreach ($value as $index => $item) {
                    $this->flatten($result, $this->join($rootKey, 'E'.$index), $item);
                }

                return;
            }

            foreach ($value as $key => $item) {
                if (! is_string($key) && ! is_int($key)) {
                    throw new InvalidArgumentException('Self-TSP JSON object keys must be strings or integers.');
                }

                $key = (string) $key;

                if ($key === '') {
                    throw new InvalidArgumentException('Self-TSP JSON object keys cannot be empty.');
                }

                $this->flatten($result, $this->join($rootKey, $key), $item);
            }

            return;
        }

        if ($rootKey === null) {
            throw new InvalidArgumentException('A scalar cannot be used as a Self-TSP JSON root.');
        }

        if (array_key_exists($rootKey, $result)) {
            throw new InvalidArgumentException('The Self-TSP payload contains duplicate flattened keys.');
        }

        $result[$rootKey] = $value;
    }

    private function join(?string $rootKey, string $key): string
    {
        return $rootKey === null ? $key : $rootKey.'.'.$key;
    }

    private function stringify(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_string($value) || is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        }

        throw new InvalidArgumentException('Nested Self-TSP values must be JSON scalars, arrays, or objects.');
    }
}

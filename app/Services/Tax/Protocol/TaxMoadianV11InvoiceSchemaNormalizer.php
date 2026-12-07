<?php

namespace App\Services\Tax\Protocol;

use InvalidArgumentException;

/**
 * Normalizes the historical RC_TICS.IS_V1.1 invoice field inventory.
 *
 * The connection guide requires empty invoice parameters to be serialized as
 * null. It does not define all pattern-specific mandatory-field rules; those
 * remain the responsibility of a separately verified issuance specification.
 */
final class TaxMoadianV11InvoiceSchemaNormalizer
{
    private const HEADER_FIELDS = [
        'taxid', 'indatim', 'Indati2m', 'inty', 'inno', 'irtaxid', 'inp', 'ins',
        'tins', 'tob', 'bid', 'tinb', 'sbc', 'bpc', 'bbc', 'ft', 'bpn', 'scln',
        'scc', 'crn', 'billid', 'tprdis', 'tdis', 'tadis', 'tvam', 'todam',
        'tbill', 'setm', 'cap', 'insp', 'tvop', 'Tax17',
    ];

    private const BODY_FIELDS = [
        'sstid', 'sstt', 'am', 'mu', 'fee', 'cfee', 'cut', 'exr', 'prdis', 'dis',
        'adis', 'vra', 'vam', 'odt', 'odr', 'odam', 'olt', 'olr', 'olam',
        'consfee', 'spro', 'bros', 'tcpbs', 'cop', 'vop', 'bsrn', 'tsstam',
    ];

    private const PAYMENT_FIELDS = [
        'iinn', 'acn', 'trmn', 'trn', 'pcn', 'pid', 'pdt',
    ];

    private const ENUM_FIELDS = [
        'inty' => ['1', '2', '3'],
        'inp' => ['1', '2', '3', '4', '5', '6'],
        'ins' => ['1', '2', '3', '4'],
        'tob' => ['1', '2', '3', '4', '5'],
        'ft' => ['1', '2'],
        'setm' => ['1', '2', '3'],
    ];

    private const NUMERIC_FIELDS = [
        'indatim', 'Indati2m', 'inty', 'inp', 'ins', 'tob', 'sbc', 'bpc', 'bbc',
        'ft', 'scln', 'scc', 'crn', 'billid', 'tprdis', 'tdis', 'tadis', 'tvam',
        'todam', 'tbill', 'setm', 'cap', 'insp', 'tvop', 'Tax17',
        'am', 'fee', 'cfee', 'exr', 'prdis', 'dis', 'adis', 'vra', 'vam', 'odr',
        'odam', 'olr', 'olam', 'consfee', 'spro', 'bros', 'tcpbs', 'cop', 'vop',
        'bsrn', 'tsstam', 'iinn', 'acn', 'trmn', 'trn', 'pcn', 'pid', 'pdt',
        'bid', 'tins', 'tinb',
    ];

    private const INTEGER_FIELDS = [
        'indatim', 'Indati2m', 'inty', 'inp', 'ins', 'tob', 'bid', 'tins', 'tinb',
        'sbc', 'bpc', 'bbc', 'ft', 'scln', 'scc', 'crn', 'billid', 'setm',
        'sstid', 'am', 'bsrn', 'iinn', 'acn', 'trmn', 'trn', 'pcn', 'pid', 'pdt',
    ];

    private const STRING_FIELDS = [
        'taxid', 'inno', 'irtaxid', 'bpn', 'sstt', 'mu', 'cut', 'odt', 'olt',
    ];

    private const MAX_LENGTH_FIELDS = [
        'taxid' => 22,
        'inno' => 10,
        'irtaxid' => 22,
        'tins' => 10,
        'tinb' => 10,
        'bpc' => 10,
        'scln' => 14,
        'sstid' => 13,
        'mu' => 3,
    ];

    private const EXACT_LENGTH_FIELDS = [
        'indatim' => 14,
        'Indati2m' => 14,
        'pdt' => 14,
    ];

    /**
     * @return array{
     *   header: array<string, mixed>,
     *   body: array<int, array<string, mixed>>,
     *   payments: array<int, array<string, mixed>>|null
     * }
     */
    public function normalize(array $invoice): array
    {
        $this->assertOnlyKeys($invoice, ['header', 'body', 'payments'], 'invoice');

        $header = $invoice['header'] ?? null;
        $body = $invoice['body'] ?? null;
        $payments = $invoice['payments'] ?? null;

        if (! is_array($header) || ($header !== [] && array_is_list($header))) {
            throw new InvalidArgumentException('The RC_TICS.IS_V1.1 invoice header must be a JSON object.');
        }

        if (! is_array($body) || ! array_is_list($body) || $body === []) {
            throw new InvalidArgumentException('The RC_TICS.IS_V1.1 invoice body must be a non-empty list.');
        }

        $normalizedBody = [];

        foreach ($body as $index => $line) {
            if (! is_array($line) || array_is_list($line)) {
                throw new InvalidArgumentException("Invoice body item {$index} must be a JSON object.");
            }

            $normalizedBody[] = $this->normalizeObject(
                $line,
                self::BODY_FIELDS,
                "body[{$index}]",
            );
        }

        $normalizedPayments = null;

        if ($payments !== null) {
            if (! is_array($payments) || ! array_is_list($payments)) {
                throw new InvalidArgumentException('Invoice payments must be null or a JSON array.');
            }

            $normalizedPayments = [];

            foreach ($payments as $index => $payment) {
                if (! is_array($payment) || array_is_list($payment)) {
                    throw new InvalidArgumentException("Invoice payment item {$index} must be a JSON object.");
                }

                $normalizedPayments[] = $this->normalizeObject(
                    $payment,
                    self::PAYMENT_FIELDS,
                    "payments[{$index}]",
                );
            }
        }

        return [
            'header' => $this->normalizeObject($header, self::HEADER_FIELDS, 'header'),
            'body' => $normalizedBody,
            'payments' => $normalizedPayments,
        ];
    }

    /**
     * @param  array<string, mixed>  $value
     * @param  array<int, string>  $allowedFields
     * @return array<string, mixed>
     */
    private function normalizeObject(array $value, array $allowedFields, string $path): array
    {
        $this->assertOnlyKeys($value, $allowedFields, $path);

        $normalized = [];

        foreach ($allowedFields as $field) {
            $fieldValue = array_key_exists($field, $value)
                ? $value[$field]
                : null;

            $this->assertFieldValue($field, $fieldValue, $path);
            $normalized[$field] = $fieldValue;
        }

        return $normalized;
    }

    private function assertFieldValue(string $field, mixed $value, string $path): void
    {
        if ($value === null) {
            return;
        }

        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            throw new InvalidArgumentException("Invalid scalar value for {$path}.{$field}.");
        }

        if (is_float($value) && ! is_finite($value)) {
            throw new InvalidArgumentException("Non-finite numeric value for {$path}.{$field}.");
        }

        if (in_array($field, self::STRING_FIELDS, true) && ! is_string($value)) {
            throw new InvalidArgumentException("A string value is required for {$path}.{$field}.");
        }

        if (in_array($field, self::NUMERIC_FIELDS, true)) {
            $isNumeric = is_int($value)
                || (is_float($value) && is_finite($value))
                || (is_string($value) && preg_match('/^-?[0-9]+(?:\\.[0-9]+)?$/D', $value) === 1);

            if (! $isNumeric) {
                throw new InvalidArgumentException("A numeric value is required for {$path}.{$field}.");
            }
        }

        if (isset(self::ENUM_FIELDS[$field])
            && ! in_array((string) $value, self::ENUM_FIELDS[$field], true)) {
            throw new InvalidArgumentException("Unsupported historical enum value for {$path}.{$field}.");
        }

        if (in_array($field, self::INTEGER_FIELDS, true)) {
            $isInteger = is_int($value)
                || (is_float($value) && floor($value) === $value)
                || (is_string($value) && preg_match('/^-?[0-9]+$/D', $value) === 1);

            if (! $isInteger) {
                throw new InvalidArgumentException("An integer value is required for {$path}.{$field}.");
            }
        }

        $valueLength = strlen((string) $value);

        if (isset(self::MAX_LENGTH_FIELDS[$field])
            && $valueLength > self::MAX_LENGTH_FIELDS[$field]) {
            throw new InvalidArgumentException("The value for {$path}.{$field} exceeds its documented field length.");
        }

        if (isset(self::EXACT_LENGTH_FIELDS[$field])
            && $valueLength !== self::EXACT_LENGTH_FIELDS[$field]) {
            throw new InvalidArgumentException("The value for {$path}.{$field} must have exactly the documented field length.");
        }
    }

    /**
     * @param  array<mixed>  $value
     * @param  array<int, string>  $allowedKeys
     */
    private function assertOnlyKeys(array $value, array $allowedKeys, string $path): void
    {
        foreach (array_keys($value) as $key) {
            if (! is_string($key) || ! in_array($key, $allowedKeys, true)) {
                throw new InvalidArgumentException("Unsupported field in RC_TICS.IS_V1.1 {$path}.");
            }
        }
    }
}

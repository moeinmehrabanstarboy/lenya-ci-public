<?php

namespace App\Services\Tax\Protocol;

use InvalidArgumentException;

/**
 * Normalizes the issuance RC_IITP.IS_V7.9 invoice field inventory.
 *
 * The connection guide requires empty invoice parameters to be serialized as
 * null. It does not define all pattern-specific mandatory-field rules; those
 * remain the responsibility of a separately verified issuance specification.
 */
final class TaxIitpV79InvoiceSchemaNormalizer
{
    private const HEADER_FIELDS = [
        'taxid', 'indatim', 'indati2m', 'inty', 'inno', 'irtaxid', 'inp', 'ins',
        'tins', 'tob', 'bid', 'tinb', 'sbc', 'bpc', 'bbc', 'ft', 'bpn', 'scln',
        'scc', 'cdcn', 'cdcd', 'crn', 'billid', 'tprdis', 'tdis', 'tadis', 'tvam',
        'todam', 'tbill', 'tonw', 'torv', 'tocv', 'setm', 'cap', 'insp', 'tvop',
        'tax17', 'tinc', 'lno', 'lrno', 'ocu', 'oci', 'dco', 'dci', 'tid', 'rid',
        'lt', 'cno', 'did', 'sg', 'sgid', 'sgt', 'asn', 'asd', 'in', 'an', 'insr',
        'nti1', 'nti2',
    ];

    private const BODY_FIELDS = [
        'sstid', 'sstt', 'am', 'mu', 'nw', 'fee', 'cfee', 'cut', 'exr', 'ssrv',
        'sscv', 'prdis', 'dis', 'adis', 'vra', 'vam', 'odt', 'odr', 'odam', 'olt',
        'olr', 'olam', 'consfee', 'spro', 'bros', 'tcpbs', 'cop', 'vop', 'bsrn',
        'tsstam', 'cui', 'cpr', 'sovat', 'vba',
    ];

    private const PAYMENT_FIELDS = [
        'iinn', 'acn', 'trmn', 'pmt', 'trn', 'pcn', 'pid', 'pdt', 'pv',
    ];

    private const ENUM_FIELDS = [
        'inty' => ['1', '2', '3'],
        'ins' => ['1', '2', '3', '4'],
        'tob' => ['1', '2', '3', '4', '5'],
        'ft' => ['1', '2'],
        'setm' => ['1', '2', '3'],
    ];

    private const NUMERIC_FIELDS = [
        'indatim', 'indati2m', 'inty', 'inp', 'ins', 'tob', 'bid', 'sbc', 'bpc',
        'bbc', 'ft', 'scln', 'scc', 'cdcn', 'cdcd', 'crn', 'billid', 'tprdis',
        'tdis', 'tadis', 'tvam', 'todam', 'tbill', 'tonw', 'torv', 'tocv', 'setm',
        'cap', 'insp', 'tvop', 'tax17', 'tinc', 'lno', 'lrno', 'ocu', 'oci', 'dco',
        'dci', 'tid', 'rid', 'lt', 'cno', 'did', 'sg', 'sgid', 'sgt', 'asn', 'asd',
        'in', 'an', 'nti1', 'nti2', 'am', 'nw', 'fee', 'cfee', 'exr', 'ssrv',
        'sscv', 'prdis', 'dis', 'adis', 'vra', 'vam', 'odr', 'odam', 'olr', 'olam',
        'consfee', 'spro', 'bros', 'tcpbs', 'cop', 'vop', 'bsrn', 'tsstam', 'sovat',
        'vba', 'iinn', 'acn', 'trmn', 'pmt', 'trn', 'pcn', 'pid', 'pdt', 'pv',
    ];

    private const INTEGER_FIELDS = [
        'indatim', 'indati2m', 'inty', 'inp', 'ins', 'tob', 'bid', 'sbc', 'bpc',
        'bbc', 'ft', 'scln', 'scc', 'cdcn', 'cdcd', 'crn', 'billid', 'setm', 'lno',
        'lrno', 'ocu', 'oci', 'dco', 'dci', 'tid', 'rid', 'lt', 'cno', 'did', 'sg',
        'sgid', 'sgt', 'asn', 'asd', 'in', 'an', 'nti1', 'nti2', 'am', 'bsrn',
        'iinn', 'acn', 'trmn', 'pmt', 'trn', 'pcn', 'pid', 'pdt',
    ];

    private const STRING_FIELDS = [
        'taxid', 'inno', 'irtaxid', 'tins', 'tinb', 'bpn', 'sstid', 'sstt', 'mu',
        'cut', 'odt', 'olt', 'cui', 'cpr',
    ];

    private const MAX_LENGTH_FIELDS = [
        'taxid' => 22,
        'irtaxid' => 22,
        'inno' => 10,
        'tins' => 10,
        'tinb' => 10,
        'bpc' => 10,
        'scln' => 14,
        'sstid' => 13,
        'mu' => 3,
    ];

    private const EXACT_LENGTH_FIELDS = [
        'indatim' => 13,
        'indati2m' => 13,
        'pdt' => 13,
    ];

    /**
     * @return array{
     *   header: array<string, mixed>,
     *   body: array<int, array<string, mixed>>,
     *   payments: array<int, array<string, mixed>>|null,
     *   extension?: array{key: string|int|float|bool|null, value: string|int|float|bool|null}|null
     * }
     */
    public function normalize(array $invoice): array
    {
        $this->assertOnlyKeys($invoice, ['header', 'body', 'payments', 'extension'], 'invoice');

        $header = $invoice['header'] ?? null;
        $body = $invoice['body'] ?? null;
        $payments = $invoice['payments'] ?? null;
        $extension = $invoice['extension'] ?? null;

        if (! is_array($header) || ($header !== [] && array_is_list($header))) {
            throw new InvalidArgumentException('The RC_IITP.IS_V7.9 invoice header must be a JSON object.');
        }

        if (! is_array($body) || ! array_is_list($body) || $body === []) {
            throw new InvalidArgumentException('The RC_IITP.IS_V7.9 invoice body must be a non-empty list.');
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

        $normalizedExtension = null;

        if ($extension !== null) {
            if (! is_array($extension) || array_is_list($extension)) {
                throw new InvalidArgumentException('Invoice extension must be null or a JSON object.');
            }

            $this->assertOnlyKeys($extension, ['key', 'value'], 'extension');
            $normalizedExtension = [
                'key' => $this->normalizeExtensionValue($extension['key'] ?? null, 'key'),
                'value' => $this->normalizeExtensionValue($extension['value'] ?? null, 'value'),
            ];
        }

        $normalizedInvoice = [
            'header' => $this->normalizeObject($header, self::HEADER_FIELDS, 'header'),
            'body' => $normalizedBody,
            'payments' => $normalizedPayments,
        ];

        $taxId = $normalizedInvoice['header']['taxid'];
        $issueTime = $normalizedInvoice['header']['indatim'];

        if (! is_string($taxId) || preg_match('/^[A-Fa-f0-9]{22}$/D', $taxId) !== 1) {
            throw new InvalidArgumentException('V7.9 taxid must be a 22-character hexadecimal invoice identifier.');
        }

        if ((! is_string($issueTime) && ! is_int($issueTime))
            || preg_match('/^[0-9]{13}$/D', (string) $issueTime) !== 1) {
            throw new InvalidArgumentException('V7.9 indatim must be a 13-digit Unix-millisecond timestamp.');
        }

        $invoiceSubject = $normalizedInvoice['header']['ins'];

        // RC_IITP.IS_V7.9 error catalogue: correction, void and return invoices
        // must identify the original invoice through irtaxid.
        if (in_array((string) $invoiceSubject, ['2', '3', '4'], true)
            && (! is_string($normalizedInvoice['header']['irtaxid'])
                || trim($normalizedInvoice['header']['irtaxid']) === '')) {
            throw new InvalidArgumentException('A reference tax ID is required for correction, void and return invoices.');
        }

        if (in_array((string) $invoiceSubject, ['2', '3', '4'], true)) {
            $referenceTaxId = $normalizedInvoice['header']['irtaxid'];

            if (! is_string($referenceTaxId)
                || preg_match('/^[A-Fa-f0-9]{22}$/D', $referenceTaxId) !== 1
                || hash_equals(strtoupper($taxId), strtoupper($referenceTaxId))) {
                throw new InvalidArgumentException('A lifecycle invoice must have a new taxid distinct from its referenced irtaxid.');
            }
        }

        // Keep the issuance RC_IITP.IS_V7.9 payload unchanged unless an
        // explicitly versioned caller supplies the optional extension object.
        if (array_key_exists('extension', $invoice)) {
            $normalizedInvoice['extension'] = $normalizedExtension;
        }

        return $normalizedInvoice;
    }

    private function normalizeExtensionValue(mixed $value, string $field): string|int|float|bool|null
    {
        if ($value !== null
            && ! is_string($value)
            && ! is_int($value)
            && ! is_float($value)
            && ! is_bool($value)) {
            throw new InvalidArgumentException("Invoice extension {$field} must be a JSON scalar or null.");
        }

        if (is_float($value) && ! is_finite($value)) {
            throw new InvalidArgumentException("Invoice extension {$field} must be finite.");
        }

        return $value;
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

    /**
     * Encode numeric decimal strings as JSON numbers without converting through binary floats.
     *
     * Encode a normalized invoice while preserving decimal precision for
     * monetary fields stored by PHP/database layers as decimal strings.
     *
     * @param  array<string, mixed>  $invoice
     */
    public function encodeNormalized(array $invoice): string
    {
        return $this->encodeValue($invoice);
    }

    private function encodeValue(mixed $value, ?string $field = null): string
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                return '['.implode(',', array_map(
                    fn (mixed $item): string => $this->encodeValue($item),
                    $value,
                )).']';
            }

            $properties = [];

            foreach ($value as $key => $item) {
                if (! is_string($key)) {
                    throw new InvalidArgumentException('Invoice JSON object keys must be strings.');
                }

                $properties[] = json_encode($key, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
                    .':'.$this->encodeValue($item, $key);
            }

            return '{'.implode(',', $properties).'}';
        }

        if ($value === null) {
            return 'null';
        }

        if (is_string($value) && in_array($field, self::NUMERIC_FIELDS, true)) {
            return $this->normalizeNumericLexeme($value, $field);
        }

        return json_encode(
            $value,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION,
        );
    }

    private function normalizeNumericLexeme(string $value, string $field): string
    {
        if (preg_match('/^(-?)([0-9]+)(?:\\.([0-9]+))?$/D', $value, $matches) !== 1) {
            throw new InvalidArgumentException("Invalid numeric JSON value for {$field}.");
        }

        $whole = ltrim($matches[2], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = $matches[3] ?? '';
        $isZero = $whole === '0' && ($fraction === '' || preg_match('/[1-9]/', $fraction) !== 1);
        $sign = ($matches[1] ?? '') === '-' && ! $isZero ? '-' : '';

        return $sign.$whole.($fraction === '' ? '' : '.'.$fraction);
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
            throw new InvalidArgumentException("Unsupported issuance enum value for {$path}.{$field}.");
        }

        if (in_array($field, self::INTEGER_FIELDS, true)) {
            $isInteger = is_int($value)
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
                throw new InvalidArgumentException("Unsupported field in RC_IITP.IS_V7.9 {$path}.");
            }
        }
    }
}

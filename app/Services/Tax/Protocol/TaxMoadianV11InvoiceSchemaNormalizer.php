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
        'tbill', 'setm', 'cap', 'insp', 'tvop', 'tax17',
    ];

    private const BODY_FIELDS = [
        'sstid', 'sstt', 'am', 'mu', 'fee', 'cfee', 'cut', 'exr', 'prdis', 'dis',
        'adis', 'vra', 'vam', 'odt', 'odr', 'odam', 'olt', 'olr', 'olam',
        'consfee', 'spro', 'bros', 'tcpbs', 'cop', 'vop', 'bsrn', 'tsstam',
    ];

    private const PAYMENT_FIELDS = [
        'iinn', 'acn', 'trmn', 'trn', 'pcn', 'pid', 'pdt',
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
     * @param array<string, mixed> $value
     * @param array<int, string> $allowedFields
     * @return array<string, mixed>
     */
    private function normalizeObject(array $value, array $allowedFields, string $path): array
    {
        $this->assertOnlyKeys($value, $allowedFields, $path);

        $normalized = [];

        foreach ($allowedFields as $field) {
            $normalized[$field] = array_key_exists($field, $value)
                ? $value[$field]
                : null;
        }

        return $normalized;
    }

    /**
     * @param array<mixed> $value
     * @param array<int, string> $allowedKeys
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

<?php

namespace App\Services\Tax\Protocol;

use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;

/**
 * Builds the encrypted INVOICE.V01 packet used by RC_TICS.IS_V1.1.
 *
 * It validates only the transport envelope. Full invoice-pattern and field
 * validation belongs to the separate, versioned invoice-issuance guideline.
 */
final class TaxMoadianV11InvoicePacketBuilder
{
    public function __construct(
        private readonly TaxMoadianV11Canonicalizer $canonicalizer,
        private readonly TaxMoadianV11RequestSigner $signer,
        private readonly TaxMoadianV11PayloadEncryptor $encryptor,
    ) {}

    /**
     * @throws JsonException
     */
    public function build(
        array $invoice,
        string $uid,
        string $fiscalId,
        string $signingKeyReference,
        string $serverPublicKey,
        string $encryptionKeyId,
        bool $retry = false,
        string $invoiceSchemaVersion = 'RC_TICS.IS_V1.1',
    ): array {
        if (! Str::isUuid($uid)) {
            throw new InvalidArgumentException('The Self-TSP submission UID must be a UUID.');
        }

        if (trim($fiscalId) === '' || strlen($fiscalId) > 128) {
            throw new InvalidArgumentException('A valid fiscal-memory identifier is required.');
        }

        if (! isset($invoice['header'], $invoice['body'])
            || ! is_array($invoice['header'])
            || ! is_array($invoice['body'])
            || ! array_is_list($invoice['body'])
            || $invoice['body'] === []) {
            throw new InvalidArgumentException('The invoice must contain a header object and a non-empty body array.');
        }

        // The transport envelope and invoice-issuance schema are versioned independently.
        // Normalize before signing and encryption so both cover the exact transmitted payload.
        $normalizer = match ($invoiceSchemaVersion) {
            'RC_IITP.IS_V7.9' => new TaxIitpV79InvoiceSchemaNormalizer,
            'RC_TICS.IS_V1.1' => new TaxMoadianV11InvoiceSchemaNormalizer,
            default => throw new InvalidArgumentException('Unsupported invoice-issuance schema version.'),
        };
        $invoice = $normalizer->normalize($invoice);

        // Verify that the normalized shape is canonical before any cryptographic call.
        $this->canonicalizer->normalize($invoice);

        $json = $normalizer->encodeNormalized($invoice);

        $dataSignature = $this->signer->signInvoice($invoice, $signingKeyReference);
        $encrypted = $this->encryptor->encrypt($json, $serverPublicKey, $encryptionKeyId);

        return [
            'uid' => $uid,
            'packetType' => 'INVOICE.V01',
            'retry' => $retry,
            'data' => $encrypted['data'],
            'encryptionKeyId' => $encrypted['encryptionKeyId'],
            'symmetricKey' => $encrypted['symmetricKey'],
            'iv' => $encrypted['iv'],
            'fiscalId' => $fiscalId,
            'dataSignature' => $dataSignature,
        ];
    }
}

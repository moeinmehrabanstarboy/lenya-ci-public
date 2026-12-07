<?php

namespace App\Services\Tax\Protocol;

use InvalidArgumentException;
use RuntimeException;

/**
 * Payload encryption described by the historical RC_TICS.IS_V1.1 guide.
 *
 * The guide specifies AES-256-GCM with a 128-bit tag, XOR of 256-bit blocks
 * using the random AES key, and RSA-OAEP-SHA256 wrapping of that key with the
 * Tax Administration's 4096-bit public key.
 */
final class TaxMoadianV11PayloadEncryptor
{
    private const AES_KEY_BYTES = 32;

    private const IV_BYTES = 32;

    private const TAG_BYTES = 16;

    private const OAEP_HASH_BYTES = 32;

    private const MINIMUM_RSA_BITS = 4096;

    /**
     * @return array{data: string, symmetricKey: string, iv: string, encryptionKeyId: string}
     */
    public function encrypt(string $jsonPayload, string $serverPublicKey, string $encryptionKeyId): array
    {
        if ($jsonPayload === '' || strlen($jsonPayload) > 1_000_000) {
            throw new InvalidArgumentException('The Self-TSP invoice payload is empty or exceeds the supported local size limit.');
        }

        json_decode($jsonPayload, true, 512, JSON_THROW_ON_ERROR);

        if (trim($encryptionKeyId) === '' || strlen($encryptionKeyId) > 255) {
            throw new InvalidArgumentException('A valid Tax Administration encryption-key identifier is required.');
        }

        if (! extension_loaded('openssl')) {
            throw new RuntimeException('The OpenSSL extension is required for Self-TSP payload encryption.');
        }

        $publicKey = $this->loadPublicKey($serverPublicKey);
        $details = openssl_pkey_get_details($publicKey);

        if (! is_array($details)
            || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_RSA
            || (int) ($details['bits'] ?? 0) < self::MINIMUM_RSA_BITS) {
            throw new InvalidArgumentException('The RC_TICS.IS_V1.1 server encryption key must be RSA with at least 4096 bits.');
        }

        $key = random_bytes(self::AES_KEY_BYTES);
        $iv = random_bytes(self::IV_BYTES);
        $xoredPayload = $this->xorWithRepeatedKey($jsonPayload, $key);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $xoredPayload,
            'aes-256-gcm',
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::TAG_BYTES,
        );

        if (! is_string($ciphertext) || strlen($tag) !== self::TAG_BYTES) {
            throw new RuntimeException('The Self-TSP invoice payload could not be encrypted.');
        }

        $wrappedKey = $this->rsaOaepSha256Encrypt($key, $publicKey, (int) $details['bits']);

        return [
            'data' => base64_encode($ciphertext.$tag),
            'symmetricKey' => base64_encode($wrappedKey),
            'iv' => bin2hex($iv),
            'encryptionKeyId' => $encryptionKeyId,
        ];
    }

    private function loadPublicKey(string $value): \OpenSSLAsymmetricKey
    {
        $value = trim($value);

        if ($value === '' || strlen($value) > 100_000 || str_contains($value, 'PRIVATE KEY')) {
            throw new InvalidArgumentException('A public RSA key is required; private-key material is never accepted.');
        }

        $pem = $value;

        if (! str_contains($pem, '-----BEGIN')) {
            $decoded = base64_decode(preg_replace('/\s+/', '', $pem) ?? '', true);

            if (! is_string($decoded) || $decoded === '') {
                throw new InvalidArgumentException('The Tax Administration public key is not valid PEM or Base64 DER.');
            }

            $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($decoded), 64, "\n").'-----END PUBLIC KEY-----';
        }

        $key = openssl_pkey_get_public($pem);

        if (! $key instanceof \OpenSSLAsymmetricKey) {
            throw new InvalidArgumentException('The Tax Administration public key could not be parsed.');
        }

        return $key;
    }

    private function xorWithRepeatedKey(string $payload, string $key): string
    {
        if (strlen($key) !== self::AES_KEY_BYTES) {
            throw new InvalidArgumentException('The RC_TICS.IS_V1.1 XOR key must contain exactly 256 bits.');
        }

        $output = '';
        $length = strlen($payload);

        for ($offset = 0; $offset < $length; $offset += self::AES_KEY_BYTES) {
            $block = substr($payload, $offset, self::AES_KEY_BYTES);
            $output .= $block ^ substr($key, 0, strlen($block));
        }

        return $output;
    }

    private function rsaOaepSha256Encrypt(
        string $message,
        \OpenSSLAsymmetricKey $publicKey,
        int $modulusBits,
    ): string {
        $modulusBytes = intdiv($modulusBits, 8);
        $hashBytes = self::OAEP_HASH_BYTES;

        if (strlen($message) > $modulusBytes - (2 * $hashBytes) - 2) {
            throw new InvalidArgumentException('The symmetric key is too large for RSA-OAEP-SHA256.');
        }

        $labelHash = hash('sha256', '', true);
        $padding = str_repeat("\0", $modulusBytes - strlen($message) - (2 * $hashBytes) - 2);
        $dataBlock = $labelHash.$padding."\x01".$message;
        $expectedDataBlockBytes = $modulusBytes - $hashBytes - 1;

        if (strlen($dataBlock) !== $expectedDataBlockBytes) {
            throw new RuntimeException('The Self-TSP RSA-OAEP data block has an invalid length.');
        }

        $seed = random_bytes($hashBytes);
        $maskedDataBlock = $dataBlock ^ $this->mgf1($seed, $expectedDataBlockBytes);
        $maskedSeed = $seed ^ $this->mgf1($maskedDataBlock, $hashBytes);
        $encodedMessage = "\0".$maskedSeed.$maskedDataBlock;

        if (strlen($encodedMessage) !== $modulusBytes
            || ! openssl_public_encrypt($encodedMessage, $encrypted, $publicKey, OPENSSL_NO_PADDING)) {
            throw new RuntimeException('The Self-TSP AES key could not be wrapped with RSA-OAEP-SHA256.');
        }

        return $encrypted;
    }

    private function mgf1(string $seed, int $length): string
    {
        $mask = '';

        for ($counter = 0; strlen($mask) < $length; $counter++) {
            $mask .= hash('sha256', $seed.pack('N', $counter), true);
        }

        return substr($mask, 0, $length);
    }
}

<?php

namespace App\Services\Tax\Protocol;

use Illuminate\Support\Str;
use OpenSSLAsymmetricKey;
use UnexpectedValueException;

final class TaxMoadianV11ServerInformationParser
{
    /** @return array{serverTime:int, encryptionKeyId:string, publicKey:string, keyBits:int} */
    public function parse(array $response): array
    {
        $result = $response['result'] ?? null;

        if (! is_array($result) || ($result['packetType'] ?? null) !== 'SERVER_INFORMATION') {
            throw new UnexpectedValueException('The response is not a SERVER_INFORMATION packet.');
        }

        $data = $result['data'] ?? null;
        $serverTime = is_array($data) ? ($data['serverTime'] ?? null) : null;
        $publicKeys = is_array($data) ? ($data['publicKeys'] ?? null) : null;

        if (! is_numeric($serverTime) || (int) $serverTime <= 0) {
            throw new UnexpectedValueException('The server information response contains an invalid server timestamp.');
        }

        if (! is_array($publicKeys) || ! array_is_list($publicKeys)) {
            throw new UnexpectedValueException('The server information response does not contain a public-key list.');
        }

        $candidates = array_values(array_filter(
            $publicKeys,
            static fn ($key): bool => is_array($key)
                && ($key['algorithm'] ?? null) === 'RSA'
                && ($key['purpose'] ?? null) === 1,
        ));

        if (count($candidates) !== 1) {
            throw new UnexpectedValueException('Exactly one RSA purpose=1 server encryption key is required.');
        }

        $candidate = $candidates[0];
        $keyId = $candidate['id'] ?? null;
        $publicKey = $candidate['key'] ?? null;

        if (! is_string($keyId) || ! Str::isUuid($keyId)) {
            throw new UnexpectedValueException('The server encryption-key identifier is invalid.');
        }

        if (! is_string($publicKey) || $publicKey === '' || strlen($publicKey) > 20_000) {
            throw new UnexpectedValueException('The server encryption public key is missing or too large.');
        }

        $decoded = base64_decode(preg_replace('/\s+/', '', $publicKey) ?? '', true);

        if (! is_string($decoded) || $decoded === '') {
            throw new UnexpectedValueException('The server encryption public key is not valid Base64 DER.');
        }

        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($decoded), 64, "\n")."-----END PUBLIC KEY-----";
        $key = openssl_pkey_get_public($pem);

        if (! $key instanceof OpenSSLAsymmetricKey) {
            throw new UnexpectedValueException('The server encryption public key could not be parsed.');
        }

        $details = openssl_pkey_get_details($key);

        if (! is_array($details)
            || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_RSA
            || (int) ($details['bits'] ?? 0) < 4096) {
            throw new UnexpectedValueException('The RC_TICS.IS_V1.1 server encryption key must be RSA with at least 4096 bits.');
        }

        return [
            'serverTime' => (int) $serverTime,
            'encryptionKeyId' => $keyId,
            'publicKey' => $publicKey,
            'keyBits' => (int) $details['bits'],
        ];
    }
}

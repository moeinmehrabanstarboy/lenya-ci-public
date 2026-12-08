<?php

namespace App\Services\Tax\Protocol;

use UnexpectedValueException;

final class TaxMoadianV11TokenResponseParser
{
    /** @return array{token:string, expiresAt:int} */
    public function parse(array $response, ?int $now = null): array
    {
        $now ??= time();
        $result = $response['result'] ?? null;

        if (! is_array($result) || ($result['packetType'] ?? null) !== 'TOKEN_RESULT') {
            throw new UnexpectedValueException('The response is not a TOKEN_RESULT packet.');
        }

        $data = $result['data'] ?? null;
        $token = is_array($data) ? ($data['token'] ?? null) : null;
        $expiresIn = is_array($data) ? ($data['expiresIn'] ?? null) : null;

        if (! is_string($token)
            || strlen($token) > 16_384
            || preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/', $token) !== 1) {
            throw new UnexpectedValueException('The Moadian token response does not contain a valid compact JWT.');
        }

        if (! is_numeric($expiresIn) || (float) $expiresIn <= 0) {
            throw new UnexpectedValueException('The Moadian token response contains an invalid expiry value.');
        }

        $responseExpiry = $this->normalizeExpiry((float) $expiresIn, $now);
        $jwtExpiry = $this->readJwtExpiry($token);
        $expiresAt = $jwtExpiry === null ? $responseExpiry : min($responseExpiry, $jwtExpiry);

        if ($expiresAt <= $now + 30) {
            throw new UnexpectedValueException('The Moadian access token is already expired or too close to expiry.');
        }

        return ['token' => $token, 'expiresAt' => $expiresAt];
    }

    private function normalizeExpiry(float $value, int $now): int
    {
        if ($value >= 1_000_000_000_000) {
            return (int) floor($value / 1000);
        }

        if ($value >= 1_000_000_000) {
            return (int) floor($value);
        }

        return $now + (int) floor($value);
    }

    private function readJwtExpiry(string $token): ?int
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            throw new UnexpectedValueException('The Moadian access token is not a compact JWT.');
        }

        $payload = $parts[1];
        $padding = strlen($payload) % 4;

        if ($padding !== 0) {
            $payload .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode(strtr($payload, '-_', '+/'), true);

        if (! is_string($decoded)) {
            throw new UnexpectedValueException('The Moadian access token payload is not valid Base64URL.');
        }

        try {
            $claims = json_decode($decoded, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new UnexpectedValueException('The Moadian access token payload is not valid JSON.');
        }

        if (! is_array($claims)) {
            throw new UnexpectedValueException('The Moadian access token payload is not a JSON object.');
        }

        $expiry = $claims['exp'] ?? null;

        if ($expiry === null) {
            return null;
        }

        if (! is_numeric($expiry) || (int) $expiry <= 0) {
            throw new UnexpectedValueException('The Moadian access token contains an invalid exp claim.');
        }

        return (int) $expiry;
    }
}

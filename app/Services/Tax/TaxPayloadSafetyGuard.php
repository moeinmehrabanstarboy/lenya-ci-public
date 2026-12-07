<?php

namespace App\Services\Tax;

use Illuminate\Validation\ValidationException;

final class TaxPayloadSafetyGuard
{
    /**
     * Reject key material and secret-manager references from immutable invoice
     * snapshots and outbox payloads. Public signatures/certificates remain
     * separate protocol fields and are not inferred by this guard.
     */
    public function assertSafe(array $payload): void
    {
        $this->inspect($payload);
    }

    private function inspect(mixed $value): void
    {
        if (is_string($value)) {
            if (preg_match(
                '/-----BEGIN [A-Z0-9 ]*PRIVATE KEY-----/i',
                $value,
            ) === 1 || preg_match(
                '/(?:\\b(?:vault|secret|secretsmanager|aws-secretsmanager|azure-keyvault|gcp-secret|keyvault|sm):\\/\\/[^\\s"\\']+|\\barn:aws:(?:secretsmanager|ssm|kms):[^\\s"\\']+|\\bprojects\\/[a-z0-9._-]+\\/secrets\\/[a-z0-9._-]+)/i',
                $value,
            ) === 1) {
                $this->reject();
            }

            if (strlen($value) <= 1_000_000 && in_array(substr(ltrim($value), 0, 1), ['{', '['], true)) {
                $decoded = json_decode($value, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $this->inspect($decoded);
                }
            }

            return;
        }

        if ($value instanceof \JsonSerializable) {
            $this->inspect($value->jsonSerialize());

            return;
        }

        if (is_object($value)) {
            $this->inspect(get_object_vars($value));

            return;
        }

        if (! is_array($value)) {
            return;
        }

        foreach ($value as $key => $child) {
            if (is_string($key)) {
                $normalizedKey = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $key));

                if (str_contains($normalizedKey, 'privatekey')
                    || (str_contains($normalizedKey, 'secret') && ! str_contains($normalizedKey, 'secretprovider'))
                    || in_array($normalizedKey, [
                        'secret',
                        'password',
                        'passwd',
                        'apikey',
                        'clientsecret',
                        'accesstoken',
                        'refreshtoken',
                        'authorization',
                        'authorizationheader',
                    ], true)) {
                    $this->reject();
                }
            }

            $this->inspect($child);
        }
    }

    private function reject(): never
    {
        throw ValidationException::withMessages([
            'payload' => 'Snapshot مالیاتی نمی‌تواند شامل کلید خصوصی، گذرواژه یا ارجاع Secret Manager باشد.',
        ]);
    }
}

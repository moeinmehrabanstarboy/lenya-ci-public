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
                '/-----BEGIN (?:ENCRYPTED )?(?:(?:RSA|EC) )?PRIVATE KEY-----|-----BEGIN OPENSSH PRIVATE KEY-----/i',
                $value,
            ) === 1) {
                $this->reject();
            }

            return;
        }

        if (! is_array($value)) {
            return;
        }

        foreach ($value as $key => $child) {
            if (is_string($key)) {
                $normalizedKey = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $key));

                if (str_contains($normalizedKey, 'privatekey')
                    || str_contains($normalizedKey, 'secretreference')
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

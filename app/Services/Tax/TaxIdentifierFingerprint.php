<?php

namespace App\Services\Tax;

use Illuminate\Validation\ValidationException;

final class TaxIdentifierFingerprint
{
    public function make(string $identifier): string
    {
        $key = config('tax.self_tsp.identifier_hmac_key');

        if (! is_string($key) || strlen($key) < 32) {
            throw ValidationException::withMessages([
                'fiscal_memory_identifier' => 'زیرساخت اثرانگشت امن شناسه مالیاتی آماده نیست؛ تنظیمات امنیتی سرور باید تکمیل شود.',
            ]);
        }

        $normalized = trim($identifier);

        if ($normalized === '') {
            throw ValidationException::withMessages([
                'fiscal_memory_identifier' => 'شناسه حافظه مالیاتی الزامی است.',
            ]);
        }

        return hash_hmac('sha256', $normalized, $key);
    }
}

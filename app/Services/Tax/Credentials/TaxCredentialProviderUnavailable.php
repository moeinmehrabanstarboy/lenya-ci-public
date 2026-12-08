<?php

namespace App\Services\Tax\Credentials;

use RuntimeException;

final class TaxCredentialProviderUnavailable extends RuntimeException
{
    public static function notConfigured(): self
    {
        return new self(
            'No secure tax credential provider is configured. Register an HSM/KMS-backed provider before validating or using taxpayer signing keys.',
        );
    }
}

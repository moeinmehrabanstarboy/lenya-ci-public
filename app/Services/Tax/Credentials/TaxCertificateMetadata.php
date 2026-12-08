<?php

namespace App\Services\Tax\Credentials;

use Carbon\CarbonImmutable;

final readonly class TaxCertificateMetadata
{
    public function __construct(
        public string $fingerprint,
        public string $serialNumber,
        public CarbonImmutable $validFrom,
        public CarbonImmutable $validUntil,
    ) {}
}

<?php

namespace App\Contracts\Tax;

use App\Models\TaxCredential;

interface TaxCredentialProvider
{
    /**
     * Sign bytes inside the provider boundary. Implementations must not return,
     * log, cache or otherwise expose private-key material to the application.
     *
     * The algorithm identifier and parameters must come from the verified
     * protocol adapter; this contract deliberately does not choose either.
     *
     * @param array<string, scalar|null> $parameters
     * @return string Raw signature bytes.
     */
    public function sign(
        TaxCredential $credential,
        string $message,
        string $algorithm,
        array $parameters = [],
    ): string;

    /**
     * Return the public certificate only. Private key material is never returned.
     */
    public function publicCertificate(TaxCredential $credential): string;
}

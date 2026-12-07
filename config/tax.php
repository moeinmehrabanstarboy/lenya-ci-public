<?php

use App\Services\Tax\Credentials\UnconfiguredTaxCredentialKeyProvider;

return [
    'self_tsp' => [
        'enabled' => (bool) env('TAX_SELF_TSP_ENABLED', false),
        'environment' => env('TAX_SELF_TSP_ENVIRONMENT', 'sandbox'),
        'sandbox_base_url' => env('TAX_SELF_TSP_SANDBOX_BASE_URL'),
        'production_base_url' => env('TAX_SELF_TSP_PRODUCTION_BASE_URL'),
        'identifier_hmac_key' => env('TAX_IDENTIFIER_HMAC_KEY'),
        'credentials' => [
            'provider_class' => env(
                'TAX_SELF_TSP_CREDENTIAL_PROVIDER',
                UnconfiguredTaxCredentialKeyProvider::class,
            ),
        ],
    ],
];

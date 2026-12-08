<?php

use App\Services\Tax\Credentials\UnconfiguredTaxCredentialKeyProvider;

return [
    'self_tsp' => [
        'enabled' => (bool) env('TAX_SELF_TSP_ENABLED', false),
        'protocol_approved' => (bool) env('TAX_SELF_TSP_PROTOCOL_APPROVED', false),
        'production_approved' => (bool) env('TAX_SELF_TSP_PRODUCTION_APPROVED', false),
        'environment' => env('TAX_SELF_TSP_ENVIRONMENT', 'sandbox'),
        'protocol_version' => env('TAX_SELF_TSP_PROTOCOL_VERSION', 'RC_TICS.IS_V1.1'),
        'invoice_schema_version' => env('TAX_SELF_TSP_INVOICE_SCHEMA_VERSION', 'RC_IITP.IS_V7.9'),
        'client_type' => env('TAX_SELF_TSP_CLIENT_TYPE', 'self-tsp'),
        'username' => env('TAX_SELF_TSP_USERNAME'),
        'sandbox_base_url' => env('TAX_SELF_TSP_SANDBOX_BASE_URL'),
        'production_base_url' => env('TAX_SELF_TSP_PRODUCTION_BASE_URL'),
        'timeout' => (int) env('TAX_SELF_TSP_TIMEOUT', 30),
        'identifier_hmac_key' => env('TAX_IDENTIFIER_HMAC_KEY'),
        'credentials' => [
            'provider_class' => env('TAX_SELF_TSP_CREDENTIAL_PROVIDER')
                ?: UnconfiguredTaxCredentialKeyProvider::class,
        ],
    ],
];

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
            'pkcs11' => [
                'enabled' => (bool) env('TAX_SELF_TSP_PKCS11_ENABLED', false),
                'openssl_binary' => env('TAX_SELF_TSP_OPENSSL_BINARY', 'openssl'),
                'openssl_conf' => env('TAX_SELF_TSP_OPENSSL_CONF'),
                'provider' => env('TAX_SELF_TSP_PKCS11_PROVIDER', 'pkcs11'),
                'ca_bundle' => env('TAX_SELF_TSP_CA_BUNDLE'),
                'crl_bundle' => env('TAX_SELF_TSP_CRL_BUNDLE'),
                'revocation_mode' => env('TAX_SELF_TSP_CRL_MODE', 'leaf'),
                'timeout' => (int) env('TAX_SELF_TSP_PKCS11_TIMEOUT', 15),
            ],
        ],
    ],
];

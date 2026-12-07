<?php

$identifierIndexKeys = json_decode(
    (string) env('TAX_IDENTIFIER_INDEX_KEYS', '{}'),
    true,
);

return [
    'identifier_index' => [
        'current_version' => (string) env('TAX_IDENTIFIER_INDEX_CURRENT_VERSION', 'v1'),
        'keys' => is_array($identifierIndexKeys) ? $identifierIndexKeys : [],
    ],

    // Map provider IDs to classes that implement TaxCredentialProvider.
    // No provider is enabled by default; signing must fail closed until an
    // external HSM/KMS/Secret Manager adapter is installed and configured.
    'credential_providers' => [],

    // Protocol execution stays disabled until the current official contract,
    // certificate trust policy and versioned adapter have been verified.
    'protocol' => [
        'signing_enabled' => (bool) env('TAX_PROTOCOL_SIGNING_ENABLED', false),
        'submission_enabled' => (bool) env('TAX_PROTOCOL_SUBMISSION_ENABLED', false),
    ],
];

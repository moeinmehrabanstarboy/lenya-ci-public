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
];

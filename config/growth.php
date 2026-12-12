<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Platform Growth Administration
    |--------------------------------------------------------------------------
    |
    | Growth is a platform-level control plane. Never derive this allowlist
    | from tenant or workspace membership. Configure immutable user IDs in
    | GROWTH_PLATFORM_ADMIN_IDS (comma-separated) outside source control.
    |
    */
    'platform_admin_ids' => array_values(array_unique(array_filter(
        array_map(
            static fn (string $id): int => (int) trim($id),
            explode(',', (string) env('GROWTH_PLATFORM_ADMIN_IDS', '')),
        ),
        static fn (int $id): bool => $id > 0,
    ))),

    'tracking' => [
        'retention_days' => (int) env('GROWTH_TRACKING_RETENTION_DAYS', 365),
        'max_payload_bytes' => (int) env('GROWTH_TRACKING_MAX_PAYLOAD_BYTES', 8192),
    ],

    'demo' => [
        'enabled' => (bool) env('GROWTH_DEMO_ENABLED', true),
    ],
];

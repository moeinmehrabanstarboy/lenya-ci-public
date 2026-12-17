<?php

return [
    'timezone' => env('PLATFORM_MISSIONS_TIMEZONE', 'Asia/Tehran'),
    'points_expire_days' => (int) env('PLATFORM_POINTS_EXPIRE_DAYS', 365),
    'evidence_consent_version' => '2026-12-17-v1',
    'evidence_max_kilobytes' => 5120,
    'evidence_allowed_mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
    'evidence_prune_batch' => 100,
];

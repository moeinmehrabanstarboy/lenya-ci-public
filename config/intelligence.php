<?php

return [
    'retention_days' => max(30, min(730, (int) env('LENYA_INTELLIGENCE_RETENTION_DAYS', 180))),
    'max_payload_bytes' => max(256, min(4096, (int) env('LENYA_INTELLIGENCE_MAX_PAYLOAD_BYTES', 1024))),
];

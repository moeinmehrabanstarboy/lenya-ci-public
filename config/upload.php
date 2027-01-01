<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Shared Server Upload Quota
    |--------------------------------------------------------------------------
    |
    | Project documents and Growth media share one private server-side quota.
    | The default is 200 MiB (200 * 1024 * 1024 bytes). Individual upload
    | limits remain enforced by their respective domain services.
    |
    */
    'server_quota_bytes' => (int) env('SERVER_UPLOAD_QUOTA_BYTES', 209715200),
];

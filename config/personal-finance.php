<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Automatic personal recurring transaction posting
    |--------------------------------------------------------------------------
    |
    | A user-level consent is not sufficient on its own. This environment flag
    | must also be enabled by an operator after the feature has been reviewed.
    | Keep it disabled by default; enabling it never initiates a bank payment.
    |
    */
    'automatic_posting_enabled' => (bool) env('LENYA_PERSONAL_FINANCE_AUTOMATIC_POSTING', false),
];

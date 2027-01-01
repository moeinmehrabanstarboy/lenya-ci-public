<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'stripe' => [
        'checkout_enabled' => (bool) env('STRIPE_CHECKOUT_ENABLED', false),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'vandar' => [
        'checkout_enabled' => (bool) env('VANDAR_CHECKOUT_ENABLED', false),
        'api_key' => env('VANDAR_API_KEY'),
        'business' => env('VANDAR_BUSINESS'),
        'subscription_token' => env('VANDAR_SUBSCRIPTION_TOKEN'),
        'direct_debit_enabled' => env('VANDAR_DIRECT_DEBIT_ENABLED', false),
        'tax_policy_confirmed' => env('VANDAR_TAX_POLICY_CONFIRMED', false),
    ],

    'api_webhooks' => [
        'allowed_hosts' => array_values(array_filter(array_map(
            static fn (string $host): string => trim($host),
            explode(',', (string) env('API_WEBHOOK_ALLOWED_HOSTS', '')),
        ))),
    ],

    'sms' => [
        'enabled' => (bool) env('SMS_ENABLED', false),
        'provider' => env('SMS_PROVIDER', 'generic_http'),
        // Enable only after the selected SMS Provider contract guarantees
        // idempotent message creation for this key across the retry window.
        'idempotency_supported' => (bool) env('SMS_PROVIDER_IDEMPOTENCY_SUPPORTED', false),
        'api_url' => env('SMS_API_URL'),
        'allowed_hosts' => array_values(array_filter(array_map(
            static fn (string $host): string => strtolower(rtrim(trim($host), '.')),
            explode(',', (string) env('SMS_ALLOWED_HOSTS', '')),
        ))),
        'api_key' => env('SMS_API_KEY'),
        'sender_id' => env('SMS_SENDER_ID'),
        'delivery_secret' => env('SMS_DLR_SECRET'),
        'timeout' => (int) env('SMS_TIMEOUT', 10),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];

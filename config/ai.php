<?php

return [
    'history_messages' => (int) env('AI_HISTORY_MESSAGES', 20),
    'max_message_chars' => (int) env('AI_MAX_MESSAGE_CHARS', 12000),
    'max_response_chars' => (int) env('AI_MAX_RESPONSE_CHARS', 60000),
    'max_tool_preview_bytes' => (int) env('AI_MAX_TOOL_PREVIEW_BYTES', env('AI_MAX_TOOL_PREVIEW_CHARS', 20000)),
    'max_tool_arguments_bytes' => (int) env('AI_MAX_TOOL_ARGUMENTS_BYTES', env('AI_MAX_TOOL_ARGUMENTS_CHARS', 12000)),
    'max_context_chars' => (int) env('AI_MAX_CONTEXT_CHARS', 16000),
    'max_context_provider_chars' => (int) env('AI_MAX_CONTEXT_PROVIDER_CHARS', 8000),
    'max_history_chars' => (int) env('AI_MAX_HISTORY_CHARS', 24000),
    'max_tool_definitions' => (int) env('AI_MAX_TOOL_DEFINITIONS', 32),
    'max_tool_definitions_bytes' => (int) env('AI_MAX_TOOL_DEFINITIONS_BYTES', env('AI_MAX_TOOL_DEFINITIONS_CHARS', 24000)),

    'rate_limit' => [
        'per_user_per_minute' => (int) env('AI_RATE_LIMIT_PER_USER', 30),
        'global_per_minute' => (int) env('AI_RATE_LIMIT_GLOBAL', 2400),
    ],

    'concurrency' => [
        'max_requests' => (int) env('AI_MAX_CONCURRENT_REQUESTS', 200),
        'lock_ttl_seconds' => (int) env('AI_CONCURRENCY_LOCK_TTL', 180),
        'cache_store' => env('AI_CACHE_STORE'),
    ],

    'runtime' => [
        'driver' => env('AI_RUNTIME_DRIVER', 'ollama'),
        'base_url' => env('AI_RUNTIME_BASE_URL', 'http://127.0.0.1:11434'),
        'max_nodes' => (int) env('AI_RUNTIME_MAX_NODES', 8),
        'nodes' => (static function (): array {
            $nodes = json_decode((string) env('AI_RUNTIME_NODES', '[]'), true);

            return is_array($nodes) ? $nodes : [];
        })(),
        'allowed_hosts' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('AI_RUNTIME_ALLOWED_HOSTS', '')),
        ))),
        'model' => env('AI_RUNTIME_MODEL'),
        'model_discovery' => filter_var(env('AI_RUNTIME_MODEL_DISCOVERY', true), FILTER_VALIDATE_BOOLEAN),
        'preferred_models' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('AI_RUNTIME_PREFERRED_MODELS', 'qwen3.5:4b,qwen3.5:2b,qwen3:4b')),
        ))),
        'discovery_cache_seconds' => (int) env('AI_RUNTIME_DISCOVERY_CACHE_SECONDS', 30),
        'connect_timeout' => (int) env('AI_RUNTIME_CONNECT_TIMEOUT', 3),
        'timeout' => (int) env('AI_RUNTIME_TIMEOUT', 60),
        'health_timeout' => (int) env('AI_RUNTIME_HEALTH_TIMEOUT', 2),
        'max_tokens' => (int) env('AI_RUNTIME_MAX_TOKENS', 1024),
        'context_tokens' => (int) env('AI_RUNTIME_CONTEXT_TOKENS', 8192),
        'temperature' => (float) env('AI_RUNTIME_TEMPERATURE', 0.2),
        'think' => (static function (): ?bool {
            $value = env('AI_RUNTIME_THINK');

            return $value === null || $value === ''
                ? null
                : filter_var($value, FILTER_VALIDATE_BOOLEAN);
        })(),
    ],

    'api' => [
        'provider_order' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('AI_API_PROVIDER_ORDER', 'openrouter,gemini,groq_qwen,groq_oss120b,groq,cloudflare,cloudflare_gemma')),
        ))),
        'data_processing_approved' => filter_var(
            env('AI_API_DATA_PROCESSING_APPROVED', false),
            FILTER_VALIDATE_BOOLEAN,
        ),
        'connect_timeout' => (int) env('AI_API_CONNECT_TIMEOUT', 5),
        'timeout' => (int) env('AI_API_TIMEOUT', 90),
        'providers' => [
            'openrouter' => [
                'base_url' => 'https://openrouter.ai/api/v1',
                'model' => env('OPENROUTER_FREE_MODEL', 'openrouter/free'),
                'api_key' => env('OPENROUTER_API_KEY'),
                'free_tier_confirmed' => true,
            ],
            'gemini' => [
                'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
                'model' => env('GEMINI_API_MODEL', 'gemini-3.8-flash'),
                'api_key' => env('GEMINI_API_KEY'),
                'free_tier_confirmed' => filter_var(env('AI_GEMINI_FREE_TIER_CONFIRMED', false), FILTER_VALIDATE_BOOLEAN),
            ],
            'groq' => [
                'base_url' => 'https://api.groq.com/openai/v1',
                'model' => env('GROQ_API_MODEL', 'openai/gpt-oss-20b'),
                'api_key' => env('GROQ_API_KEY'),
                'free_tier_confirmed' => filter_var(env('AI_GROQ_FREE_TIER_CONFIRMED', false), FILTER_VALIDATE_BOOLEAN),
            ],
            'groq_oss120b' => [
                'base_url' => 'https://api.groq.com/openai/v1',
                'model' => env('GROQ_OSS120B_MODEL', 'openai/gpt-oss-120b'),
                'api_key' => env('GROQ_API_KEY'),
                'free_tier_confirmed' => filter_var(env('AI_GROQ_FREE_TIER_CONFIRMED', false), FILTER_VALIDATE_BOOLEAN),
            ],
            'groq_qwen' => [
                'base_url' => 'https://api.groq.com/openai/v1',
                'model' => env('GROQ_QWEN_MODEL', 'qwen/qwen3.8-27b'),
                'api_key' => env('GROQ_API_KEY'),
                'free_tier_confirmed' => filter_var(env('AI_GROQ_FREE_TIER_CONFIRMED', false), FILTER_VALIDATE_BOOLEAN),
            ],
            'cloudflare' => [
                'base_url' => env('CLOUDFLARE_ACCOUNT_ID')
                    ? 'https://api.cloudflare.com/client/v4/accounts/'.trim((string) env('CLOUDFLARE_ACCOUNT_ID')).'/ai/v1'
                    : null,
                'model' => env('CLOUDFLARE_AI_MODEL', '@cf/zai-org/glm-4.7-flash'),
                'api_key' => env('CLOUDFLARE_API_TOKEN'),
                'free_tier_confirmed' => filter_var(env('AI_CLOUDFLARE_FREE_PLAN_CONFIRMED', false), FILTER_VALIDATE_BOOLEAN),
            ],
            'cloudflare_gemma' => [
                'base_url' => env('CLOUDFLARE_ACCOUNT_ID')
                    ? 'https://api.cloudflare.com/client/v4/accounts/'.trim((string) env('CLOUDFLARE_ACCOUNT_ID')).'/ai/v1'
                    : null,
                'model' => env('CLOUDFLARE_GEMMA_MODEL', '@cf/google/gemma-4-26b-a4b-it'),
                'api_key' => env('CLOUDFLARE_API_TOKEN'),
                'free_tier_confirmed' => filter_var(env('AI_CLOUDFLARE_FREE_PLAN_CONFIRMED', false), FILTER_VALIDATE_BOOLEAN),
            ],
        ],
    ],
];

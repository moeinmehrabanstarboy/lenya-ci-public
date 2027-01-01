<?php

return [
    'history_messages' => (int) env('AI_HISTORY_MESSAGES', 10),
    'max_message_chars' => (int) env('AI_MAX_MESSAGE_CHARS', 12000),
    'max_response_chars' => (int) env('AI_MAX_RESPONSE_CHARS', 60000),
    'max_tool_preview_bytes' => (int) env('AI_MAX_TOOL_PREVIEW_BYTES', env('AI_MAX_TOOL_PREVIEW_CHARS', 20000)),
    'max_tool_arguments_bytes' => (int) env('AI_MAX_TOOL_ARGUMENTS_BYTES', env('AI_MAX_TOOL_ARGUMENTS_CHARS', 12000)),
    'max_context_chars' => (int) env('AI_MAX_CONTEXT_CHARS', 10000),
    'max_context_provider_chars' => (int) env('AI_MAX_CONTEXT_PROVIDER_CHARS', 5000),
    'max_prompt_chars' => (int) env('AI_MAX_PROMPT_CHARS', 14000),
    'max_system_prompt_chars' => (int) env('AI_MAX_SYSTEM_PROMPT_CHARS', 9000),
    'max_history_chars' => (int) env('AI_MAX_HISTORY_CHARS', 8000),
    'max_tool_definitions' => (int) env('AI_MAX_TOOL_DEFINITIONS', 192),
    'max_tool_definitions_bytes' => (int) env('AI_MAX_TOOL_DEFINITIONS_BYTES', env('AI_MAX_TOOL_DEFINITIONS_CHARS', 192000)),

    'orchestration' => [
        'max_read_tool_calls' => (int) env('AI_MAX_READ_TOOL_CALLS', 5),
        'max_write_previews' => (int) env('AI_MAX_WRITE_PREVIEWS', 3),
    ],

    'rate_limit' => [
        'per_user_per_minute' => (int) env('AI_RATE_LIMIT_PER_USER', 30),
        'global_per_minute' => (int) env('AI_RATE_LIMIT_GLOBAL', 2400),
    ],

    'concurrency' => [
        'max_requests' => (int) env('AI_MAX_CONCURRENT_REQUESTS', 200),
        'lock_ttl_seconds' => (int) env('AI_CONCURRENCY_LOCK_TTL', 180),
        'cache_store' => env('AI_CACHE_STORE'),
    ],

    'document' => [
        'python_binary' => env('AI_DOCUMENT_PYTHON', 'python'),
        'worker_path' => env('AI_DOCUMENT_WORKER_PATH', base_path('workers/document-intelligence/worker.py')),
        'tesseract_binary' => env('AI_DOCUMENT_TESSERACT_PATH', 'tesseract'),
        'timeout_seconds' => (int) env('AI_DOCUMENT_WORKER_TIMEOUT', 180),
        'max_pages' => (int) env('AI_DOCUMENT_MAX_PAGES', 100),
        'max_image_pixels' => (int) env('AI_DOCUMENT_MAX_IMAGE_PIXELS', 40000000),
        'sandbox_runtime' => env('AI_DOCUMENT_SANDBOX_RUNTIME', 'docker'),
        'sandbox_image' => env('AI_DOCUMENT_SANDBOX_IMAGE', 'lenya-ai-document-worker:2026-12-11'),
        'sandbox_required' => filter_var(
            env('AI_DOCUMENT_SANDBOX_REQUIRED', in_array((string) env('APP_ENV', 'production'), ['production', 'staging'], true)),
            FILTER_VALIDATE_BOOLEAN,
        ),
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
        'keep_alive' => env('AI_RUNTIME_KEEP_ALIVE', '10m'),
        'health_timeout' => (int) env('AI_RUNTIME_HEALTH_TIMEOUT', 2),
        'max_tokens' => (int) env('AI_RUNTIME_MAX_TOKENS', 512),
        'max_tools_per_request' => (int) env('AI_RUNTIME_MAX_TOOLS_PER_REQUEST', 8),
        'context_tokens' => (int) env('AI_RUNTIME_CONTEXT_TOKENS', 8192),
        'temperature' => (float) env('AI_RUNTIME_TEMPERATURE', 0.2),
        'think' => (static function (): ?bool {
            $value = env('AI_RUNTIME_THINK');

            return $value === null || $value === ''
                ? null
                : filter_var($value, FILTER_VALIDATE_BOOLEAN);
        })(),
    ],

];

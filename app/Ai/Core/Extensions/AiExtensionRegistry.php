<?php

namespace App\Ai\Core\Extensions;

use App\Ai\Contracts\AiContextProvider;
use App\Ai\Contracts\IntentAwareAiContextProvider;
use App\Ai\Contracts\AiToolProvider;
use App\Ai\Contracts\AiVoiceProvider;
use App\Ai\Core\Gateway\ConversationAccess;
use App\Ai\Core\Orchestration\AiToolIntentMatcher;
use App\Ai\Core\Runtime\RuntimeUnavailableException;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class AiExtensionRegistry
{
    /** @var array<string, array<string, array{0: AiToolProvider, 1: array<string, mixed>}>> */
    private array $toolProviderCacheByRequest = [];

    /** @var array<string, array<string, bool>> */
    private array $ambiguousToolKeysByRequest = [];

    public function __construct(
        private readonly ConversationAccess $conversationAccess,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return array<string, array<string, mixed>>
     */
    public function context(array $trustedContext): array
    {
        $this->assertTrustedContext($trustedContext);

        $contexts = [];
        $contextChars = 0;
        $userMessage = is_string($trustedContext['user_message'] ?? null) ? $trustedContext['user_message'] : '';
        $conversationScope = is_string($trustedContext['conversation_scope'] ?? null) ? $trustedContext['conversation_scope'] : '';
        $providerCount = 0;
        $selectedProviderCount = 0;
        $skippedProviderCount = 0;
        $maxContextChars = max(1024, (int) config('ai.max_context_chars', 16000));

        foreach ($this->tagged('lenya.ai.context-providers') as $provider) {
            if (! $provider instanceof AiContextProvider) {
                continue;
            }

            $providerCount++;

            try {
                if ($provider instanceof IntentAwareAiContextProvider
                    && ! $provider->supportsContext($userMessage, $conversationScope)) {
                    $skippedProviderCount++;

                    continue;
                }

                $selectedProviderCount++;
                $provided = $provider->buildContext($trustedContext);

                if (! is_array($provided) || $provided === []) {
                    continue;
                }

                $encoded = json_encode(
                    $provided,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
                );

                if (! is_string($encoded)) {
                    continue;
                }

                $size = mb_strlen($encoded, 'UTF-8');

                if ($size > max(512, (int) config('ai.max_context_provider_chars', 8000))
                    || $contextChars + $size > $maxContextChars) {
                    Log::notice('ai.context_provider.output_limited', [
                        'provider' => $provider::class,
                        'request_id' => $trustedContext['request_id'] ?? null,
                    ]);

                    continue;
                }

                $contexts[$provider::class] = $provided;
                $contextChars += $size;
            } catch (Throwable $exception) {
                Log::notice('ai.context_provider.failed', [
                    'provider' => $provider::class,
                    'exception' => $exception::class,
                    'exception_file' => basename($exception->getFile()),
                    'exception_line' => $exception->getLine(),
                    'request_id' => $trustedContext['request_id'] ?? null,
                ]);
            }
        }

        Log::debug('ai.context_provider.selection', [
            'request_id' => $trustedContext['request_id'] ?? null,
            'provider_count' => $providerCount,
            'selected_provider_count' => $selectedProviderCount,
            'skipped_provider_count' => $skippedProviderCount,
        ]);

        return $contexts;
    }

    /**
     * The returned shape is the stable cross-assistant tool definition contract.
     *
     * @param  array<string, mixed>  $trustedContext
     * @return array<int, array{key: string, description: string, parameters: array<string, mixed>, requires_approval: bool, operation: string|null}>
     */
    public function toolDefinitions(array $trustedContext): array
    {
        $this->assertTrustedContext($trustedContext);

        $prefetched = $this->consumePrefetchedToolDefinitions($trustedContext);
        if ($prefetched !== null) {
            return $prefetched;
        }

        $candidates = [];
        $seenKeys = [];
        $ambiguousKeys = [];

        foreach ($this->tagged('lenya.ai.tool-providers') as $provider) {
            if (! $provider instanceof AiToolProvider) continue;

            try {
                foreach ($provider->definitions($trustedContext) as $rawDefinition) {
                    $definition = $this->normalizeToolDefinition($rawDefinition);
                    if ($definition === null) continue;
                    $key = $definition['key'];

                    if (isset($ambiguousKeys[$key])) continue;
                    if (isset($seenKeys[$key])) {
                        unset($candidates[$key]);
                        $ambiguousKeys[$key] = true;
                        Log::warning('ai.tool_definition.ambiguous', [
                            'tool_key' => $key,
                            'request_id' => $trustedContext['request_id'] ?? null,
                        ]);
                        continue;
                    }

                    $seenKeys[$key] = true;
                    $candidates[$key] = [$provider, $definition];
                }
            } catch (Throwable $exception) {
                Log::notice('ai.tool_provider.failed', [
                    'provider' => $provider::class,
                    'request_id' => $trustedContext['request_id'] ?? null,
                    'exception' => $exception::class,
                ]);
            }
        }

        $input = is_string($trustedContext['user_message'] ?? null) ? $trustedContext['user_message'] : '';
        $definitionsByKey = [];
        foreach ($candidates as $key => [, $definition]) $definitionsByKey[$key] = $definition;

        $prioritized = (new AiToolIntentMatcher)->prioritizeCatalog($definitionsByKey, $input);
        $definitions = [];
        $previewCache = [];
        $definitionBytes = 0;
        $omittedDefinitions = 0;
        $maximumDefinitions = max(1, (int) config('ai.max_tool_definitions', 192));
        $maximumDefinitionBytes = max(1024, (int) config('ai.max_tool_definitions_bytes', 192000));

        foreach ($prioritized as $key => $definition) {
            $encodedDefinition = json_encode($definition, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if (count($definitions) >= $maximumDefinitions || ! is_string($encodedDefinition)
                || $definitionBytes + strlen($encodedDefinition) > $maximumDefinitionBytes) {
                $omittedDefinitions++;
                continue;
            }

            $definitions[$key] = $definition;
            $previewCache[$key] = $candidates[$key];
            $definitionBytes += strlen($encodedDefinition);
        }

        $requestId = (string) $trustedContext['request_id'];
        $this->toolProviderCacheByRequest[$requestId] = $previewCache;
        $this->ambiguousToolKeysByRequest[$requestId] = $ambiguousKeys;

        if (count($this->toolProviderCacheByRequest) > 16) {
            $oldestRequestId = array_key_first($this->toolProviderCacheByRequest);

            if ($oldestRequestId !== null) {
                unset(
                    $this->toolProviderCacheByRequest[$oldestRequestId],
                    $this->ambiguousToolKeysByRequest[$oldestRequestId],
                );
            }
        }

        if ($omittedDefinitions > 0) {
            Log::notice('ai.tool_definition.catalog_limited', [
                'included_count' => count($definitions),
                'omitted_count' => $omittedDefinitions,
                'definition_limit' => $maximumDefinitions,
                'byte_limit' => $maximumDefinitionBytes,
                'request_id' => $requestId,
            ]);
        }

        return array_values($definitions);
    }

    /**
     * Prepare a short-lived, permission-filtered tool catalogue while the user is typing.
     * Only tool schemas and provider class names are cached; no business records or actions
     * are executed. The original provider permission checks still run before the model uses it.
     *
     * @param array<string, mixed> $trustedContext
     */
    public function prefetchToolDefinitions(array $trustedContext): ?string
    {
        $this->assertTrustedContext($trustedContext);
        $input = is_string($trustedContext['user_message'] ?? null)
            ? trim($trustedContext['user_message'])
            : '';
        $matcher = new AiToolIntentMatcher;

        if ($input === '' || ! $matcher->hasPotentialToolIntent($input)) {
            return null;
        }

        $available = $this->toolDefinitions($trustedContext);
        $selected = $matcher->selectRelevantToolDefinitions($available, $input);
        $requestId = (string) $trustedContext['request_id'];
        $providerSnapshot = $this->toolProviderCacheByRequest[$requestId] ?? [];

        if ($selected === [] || $providerSnapshot === []) {
            return null;
        }

        $providerClasses = [];
        foreach ($selected as $definition) {
            $key = (string) ($definition['key'] ?? '');
            $entry = $providerSnapshot[$key] ?? null;

            if ($key === '' || ! is_array($entry)
                || !(($entry[0] ?? null) instanceof AiToolProvider)) {
                return null;
            }

            $providerClasses[$key] = $entry[0]::class;
        }

        $token = (string) Str::uuid();
        $conversationId = $trustedContext['conversation_id'] ?? null;
        Cache::put('ai.tool_prefetch.'.$token, [
            'user_id' => (int) $trustedContext['user_id'],
            'tenant_id' => $this->nullableContextId($trustedContext['tenant_id'] ?? null),
            'workspace_id' => $this->nullableContextId($trustedContext['workspace_id'] ?? null),
            'conversation_id' => is_numeric($conversationId) && (int) $conversationId > 0
                ? (string) $conversationId
                : null,
            'conversation_scope' => (string) $trustedContext['conversation_scope'],
            'content_hash' => hash('sha256', $input),
            'definitions' => array_values($selected),
            'provider_classes' => $providerClasses,
        ], now()->addSeconds(12));

        return $token;
    }

    /**
     * Consume and revalidate a prefetch snapshot. A cached schema is never trusted
     * for authorization: each selected provider rebuilds its own current definitions.
     *
     * @param array<string, mixed> $trustedContext
     * @return array<int, array<string, mixed>>|null
     */
    private function consumePrefetchedToolDefinitions(array $trustedContext): ?array
    {
        $token = $trustedContext['prefetch_id'] ?? null;
        if (! is_string($token)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $token) !== 1) {
            return null;
        }

        $snapshot = Cache::pull('ai.tool_prefetch.'.$token);
        if (! is_array($snapshot)) {
            return null;
        }

        $input = is_string($trustedContext['user_message'] ?? null)
            ? trim($trustedContext['user_message'])
            : '';
        $cachedConversationId = $snapshot['conversation_id'] ?? null;
        $actualConversationId = $trustedContext['conversation_id'] ?? null;
        $identityMatches = (int) ($snapshot['user_id'] ?? 0) === (int) ($trustedContext['user_id'] ?? 0)
            && ($snapshot['tenant_id'] ?? null) === $this->nullableContextId($trustedContext['tenant_id'] ?? null)
            && ($snapshot['workspace_id'] ?? null) === $this->nullableContextId($trustedContext['workspace_id'] ?? null)
            && ($snapshot['conversation_scope'] ?? null) === ($trustedContext['conversation_scope'] ?? null)
            && is_string($snapshot['content_hash'] ?? null)
            && hash_equals($snapshot['content_hash'], hash('sha256', $input))
            && ($cachedConversationId === null || (string) $cachedConversationId === (string) $actualConversationId);

        if (!$identityMatches
            || !is_array($snapshot['definitions'] ?? null)
            || !is_array($snapshot['provider_classes'] ?? null)) {
            return null;
        }

        $providersByClass = [];
        foreach ($this->tagged('lenya.ai.tool-providers') as $provider) {
            if ($provider instanceof AiToolProvider) {
                $providersByClass[$provider::class][] = $provider;
            }
        }

        $definitions = [];
        $providerCache = [];
        $revalidatedByClass = [];

        foreach ($snapshot['definitions'] as $rawDefinition) {
            $cachedDefinition = $this->normalizeToolDefinition($rawDefinition);
            if ($cachedDefinition === null) {
                return null;
            }

            $key = $cachedDefinition['key'];
            $providerClass = $snapshot['provider_classes'][$key] ?? null;
            $providers = is_string($providerClass) ? ($providersByClass[$providerClass] ?? []) : [];

            // Never hydrate a provider that is no longer registered or is ambiguous.
            if (count($providers) !== 1 || isset($definitions[$key])) {
                return null;
            }

            $provider = $providers[0];
            if (!array_key_exists($providerClass, $revalidatedByClass)) {
                try {
                    $currentByKey = [];
                    foreach ($provider->definitions($trustedContext) as $rawCurrentDefinition) {
                        $current = $this->normalizeToolDefinition($rawCurrentDefinition);
                        if ($current !== null) {
                            $currentByKey[$current['key']][] = $current;
                        }
                    }
                    $revalidatedByClass[$providerClass] = $currentByKey;
                } catch (Throwable $exception) {
                    Log::notice('ai.tool_prefetch.revalidation_failed', [
                        'provider' => $providerClass,
                        'request_id' => $trustedContext['request_id'] ?? null,
                        'exception' => $exception::class,
                    ]);
                    return null;
                }
            }

            $currentMatches = $revalidatedByClass[$providerClass][$key] ?? [];
            if (count($currentMatches) !== 1) {
                return null;
            }

            // Use the provider's current schema, not a possibly stale cached schema.
            $definitions[$key] = $currentMatches[0];
            $providerCache[$key] = [$provider, $currentMatches[0]];
        }

        if ($definitions === []) {
            return null;
        }

        $requestId = (string) $trustedContext['request_id'];
        $this->toolProviderCacheByRequest[$requestId] = $providerCache;
        $this->ambiguousToolKeysByRequest[$requestId] = [];

        Log::debug('ai.tool_prefetch.consumed', [
            'request_id' => $requestId,
            'tool_count' => count($definitions),
        ]);

        return array_values($definitions);
    }

    /**
     * Invokes exactly one registered provider's read-only preview method.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        $this->assertTrustedContext($trustedContext);

        $matches = [];
        $requestId = (string) $trustedContext['request_id'];

        if (array_key_exists($requestId, $this->toolProviderCacheByRequest)) {
            if (isset($this->ambiguousToolKeysByRequest[$requestId][$toolKey])) {
                throw new RuntimeUnavailableException('ambiguous_tool');
            }

            if (isset($this->toolProviderCacheByRequest[$requestId][$toolKey])) {
                [$cachedProvider] = $this->toolProviderCacheByRequest[$requestId][$toolKey];
                $currentDefinitions = [];

                try {
                    foreach ($cachedProvider->definitions($trustedContext) as $rawDefinition) {
                        $currentDefinition = $this->normalizeToolDefinition($rawDefinition);

                        if ($currentDefinition !== null && $currentDefinition['key'] === $toolKey) {
                            $currentDefinitions[] = $currentDefinition;
                        }
                    }
                } catch (Throwable $exception) {
                    Log::notice('ai.tool_provider.revalidation_failed', [
                        'provider' => $cachedProvider::class,
                        'tool_key' => $toolKey,
                        'request_id' => $requestId,
                        'exception' => $exception::class,
                    ]);

                    throw new RuntimeUnavailableException('unknown_tool');
                }

                if (count($currentDefinitions) !== 1) {
                    throw new RuntimeUnavailableException(
                        count($currentDefinitions) === 0 ? 'unknown_tool' : 'ambiguous_tool',
                    );
                }

                $matches[] = [$cachedProvider, $currentDefinitions[0]];
            }
        } else {
            foreach ($this->tagged('lenya.ai.tool-providers') as $provider) {
                if (! $provider instanceof AiToolProvider) continue;

                try {
                    foreach ($provider->definitions($trustedContext) as $rawDefinition) {
                        $definition = $this->normalizeToolDefinition($rawDefinition);
                        if ($definition !== null && $definition['key'] === $toolKey) {
                            $matches[] = [$provider, $definition];
                        }
                    }
                } catch (Throwable $exception) {
                    Log::notice('ai.tool_provider.failed', [
                        'provider' => $provider::class,
                        'request_id' => $requestId,
                        'exception' => $exception::class,
                    ]);
                }
            }
        }

        if (count($matches) !== 1) {
            throw new RuntimeUnavailableException(
                count($matches) === 0 ? 'unknown_tool' : 'ambiguous_tool',
            );
        }

        [$provider, $definition] = $matches[0];

        $argumentsJson = json_encode(
            $arguments,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
        );

        if (! is_string($argumentsJson)
            || strlen($argumentsJson) > max(256, (int) config('ai.max_tool_arguments_bytes', 12000))) {
            throw new RuntimeUnavailableException('tool_arguments_too_large');
        }

        try {
            $preview = $provider->preview($toolKey, $arguments, $trustedContext);

            if (! is_array($preview)) {
                throw new RuntimeUnavailableException('tool_preview_invalid');
            }

            $encoded = json_encode(
                $preview,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
            );

            if (! is_string($encoded)) {
                throw new RuntimeUnavailableException('tool_preview_invalid');
            }

            if (strlen($encoded) > max(256, (int) config('ai.max_tool_preview_bytes', 20000))) {
                throw new RuntimeUnavailableException('tool_preview_too_large');
            }

            return [
                'tool_key' => $toolKey,
                'requires_approval' => $definition['requires_approval'],
                'result' => $preview,
            ];
        } catch (RuntimeUnavailableException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::warning('ai.tool_preview.failed', [
                'provider' => $provider::class,
                'tool_key' => $toolKey,
                'request_id' => $trustedContext['request_id'] ?? null,
                'exception' => $exception::class,
            ]);

            throw new RuntimeUnavailableException('tool_preview_failed');
        }
    }

    /** @return array<int, AiVoiceProvider> */
    public function voiceProviders(): array
    {
        return array_values(array_filter(
            $this->tagged('lenya.ai.voice-providers'),
            fn ($provider): bool => $provider instanceof AiVoiceProvider,
        ));
    }

    /** @return array{context: int, tools: int, voice: int} */
    public function counts(): array
    {
        $contextProviders = array_filter(
            $this->tagged('lenya.ai.context-providers'),
            fn ($provider): bool => $provider instanceof AiContextProvider,
        );
        $toolProviders = array_filter(
            $this->tagged('lenya.ai.tool-providers'),
            fn ($provider): bool => $provider instanceof AiToolProvider,
        );

        return [
            'context' => count($contextProviders),
            'tools' => count($toolProviders),
            'voice' => count($this->voiceProviders()),
        ];
    }

    /**
     * Provider code may only receive a server-authenticated, currently accessible
     * conversation context constructed by ChatGateway. Untrusted or incomplete
     * contexts are rejected before any extension is invoked.
     *
     * @param  array<string, mixed>  $trustedContext
     */
    private function assertTrustedContext(array $trustedContext): void
    {
        if (($trustedContext['prefetch_only'] ?? false) === true) {
            $this->assertTrustedPrefetchContext($trustedContext);
            return;
        }

        $requiredKeys = [
            'request_id',
            'user_id',
            'tenant_id',
            'workspace_id',
            'conversation_tenant_id',
            'conversation_workspace_id',
            'conversation_id',
            'conversation_scope',
            'user',
            'tenant',
            'workspace',
            'user_message',
        ];

        foreach ($requiredKeys as $key) {
            if (! array_key_exists($key, $trustedContext)) {
                throw new RuntimeUnavailableException('ai_context_invalid');
            }
        }

        $user = $trustedContext['user'];
        $userId = filter_var($trustedContext['user_id'], FILTER_VALIDATE_INT);
        $conversationId = filter_var($trustedContext['conversation_id'], FILTER_VALIDATE_INT);
        $requestId = $trustedContext['request_id'];
        $scope = $trustedContext['conversation_scope'];
        $message = $trustedContext['user_message'];

        if (
            ! $user instanceof User
            || ! is_int($userId)
            || $userId < 1
            || (int) $user->getKey() !== $userId
            || ! is_int($conversationId)
            || $conversationId < 1
            || ! is_string($requestId)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $requestId) !== 1
            || ! in_array($scope, ['private', 'workspace'], true)
            || ! is_string($message)
            || trim($message) === ''
        ) {
            throw new RuntimeUnavailableException('ai_context_invalid');
        }

        try {
            $conversation = $this->conversationAccess->findFor($user, $conversationId);
        } catch (Throwable $exception) {
            Log::notice('ai.extension.context_rejected', [
                'request_id' => $requestId,
                'exception' => $exception::class,
            ]);

            throw new RuntimeUnavailableException('ai_context_invalid');
        }

        $conversationTenantId = $conversation->tenant_id === null
            ? null
            : (int) $conversation->tenant_id;
        $conversationWorkspaceId = $conversation->workspace_id === null
            ? null
            : (int) $conversation->workspace_id;

        $tenantId = $this->nullableContextId($trustedContext['tenant_id']);
        $workspaceId = $this->nullableContextId($trustedContext['workspace_id']);
        $recordTenantId = $this->nullableContextId($trustedContext['conversation_tenant_id']);
        $recordWorkspaceId = $this->nullableContextId($trustedContext['conversation_workspace_id']);

        if (
            $conversation->scope !== $scope
            || ($scope === 'private' && (int) $conversation->user_id !== $userId)
            || $tenantId !== $conversationTenantId
            || $workspaceId !== $conversationWorkspaceId
            || $recordTenantId !== $conversationTenantId
            || $recordWorkspaceId !== $conversationWorkspaceId
        ) {
            throw new RuntimeUnavailableException('ai_context_invalid');
        }

        if ($scope === 'workspace') {
            $tenant = $trustedContext['tenant'];
            $workspace = $trustedContext['workspace'];

            if (
                ! $tenant instanceof Tenant
                || ! $workspace instanceof Workspace
                || $conversationTenantId === null
                || $conversationWorkspaceId === null
                || (int) $tenant->getKey() !== $conversationTenantId
                || (int) $workspace->getKey() !== $conversationWorkspaceId
                || (int) $workspace->tenant_id !== $conversationTenantId
            ) {
                throw new RuntimeUnavailableException('ai_context_invalid');
            }

            return;
        }

        if ($trustedContext['tenant'] !== null || $trustedContext['workspace'] !== null) {
            throw new RuntimeUnavailableException('ai_context_invalid');
        }
    }

    /**
     * Validate an authenticated prefetch request without creating a conversation.
     * Workspace prefetch still requires a currently valid Workspace membership.
     *
     * @param array<string, mixed> $trustedContext
     */
    private function assertTrustedPrefetchContext(array $trustedContext): void
    {
        foreach ([
            'request_id', 'user_id', 'tenant_id', 'workspace_id',
            'conversation_tenant_id', 'conversation_workspace_id', 'conversation_id',
            'conversation_scope', 'user', 'tenant', 'workspace', 'user_message',
        ] as $key) {
            if (!array_key_exists($key, $trustedContext)) {
                throw new RuntimeUnavailableException('ai_context_invalid');
            }
        }

        $user = $trustedContext['user'];
        $userId = filter_var($trustedContext['user_id'], FILTER_VALIDATE_INT);
        $requestId = $trustedContext['request_id'];
        $scope = $trustedContext['conversation_scope'];
        $message = $trustedContext['user_message'];
        $conversationId = $trustedContext['conversation_id'];

        if (!($user instanceof User)
            || !is_int($userId) || $userId < 1 || (int) $user->getKey() !== $userId
            || !is_string($requestId)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $requestId) !== 1
            || !in_array($scope, ['private', 'workspace'], true)
            || !is_string($message) || trim($message) === '') {
            throw new RuntimeUnavailableException('ai_context_invalid');
        }

        $tenantId = $this->nullableContextId($trustedContext['tenant_id']);
        $workspaceId = $this->nullableContextId($trustedContext['workspace_id']);
        $conversationTenantId = $this->nullableContextId($trustedContext['conversation_tenant_id']);
        $conversationWorkspaceId = $this->nullableContextId($trustedContext['conversation_workspace_id']);

        if ($scope === 'private') {
            if ($tenantId !== null || $workspaceId !== null
                || $conversationTenantId !== null || $conversationWorkspaceId !== null
                || $trustedContext['tenant'] !== null || $trustedContext['workspace'] !== null) {
                throw new RuntimeUnavailableException('ai_context_invalid');
            }
        } else {
            $tenant = $trustedContext['tenant'];
            $workspace = $trustedContext['workspace'];
            $activeWorkspace = $this->conversationAccess->currentWorkspaceFor($user);

            if (!($tenant instanceof Tenant) || !($workspace instanceof Workspace) || !$activeWorkspace
                || $tenantId === null || $workspaceId === null
                || $tenantId !== $conversationTenantId || $workspaceId !== $conversationWorkspaceId
                || (int) $tenant->getKey() !== $tenantId
                || (int) $workspace->getKey() !== $workspaceId
                || (int) $workspace->tenant_id !== $tenantId
                || (int) $activeWorkspace->getKey() !== $workspaceId) {
                throw new RuntimeUnavailableException('ai_context_invalid');
            }
        }

        if ($conversationId !== null) {
            $id = filter_var($conversationId, FILTER_VALIDATE_INT);
            if (!is_int($id) || $id < 1) {
                throw new RuntimeUnavailableException('ai_context_invalid');
            }

            try {
                $conversation = $this->conversationAccess->findFor($user, $id);
            } catch (Throwable $exception) {
                Log::notice('ai.extension.prefetch_context_rejected', [
                    'request_id' => $requestId,
                    'exception' => $exception::class,
                ]);
                throw new RuntimeUnavailableException('ai_context_invalid');
            }

            if ($conversation->scope !== $scope
                || $this->nullableContextId($conversation->tenant_id) !== $tenantId
                || $this->nullableContextId($conversation->workspace_id) !== $workspaceId) {
                throw new RuntimeUnavailableException('ai_context_invalid');
            }
        }
    }

    private function nullableContextId(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT);

        return is_int($id) && $id > 0 ? $id : -1;
    }

    /**
     * @return array{key: string, description: string, parameters: array<string, mixed>, requires_approval: bool, operation: string|null}|null
     */
    private function normalizeToolDefinition(mixed $definition): ?array
    {
        if (! is_array($definition)) {
            return null;
        }

        $key = $definition['key'] ?? $definition['name'] ?? null;
        $description = $definition['description'] ?? null;
        $parameters = $definition['parameters'] ?? $definition['input_schema'] ?? null;

        if (! is_string($key)
            || preg_match('/^[A-Za-z][A-Za-z0-9._-]{0,127}$/D', $key) !== 1
            || ! is_string($description)
            || trim($description) === ''
            || ! is_array($parameters)
            || ($parameters['type'] ?? null) !== 'object'
            || ! is_array($parameters['properties'] ?? null)) {
            return null;
        }

        $required = $parameters['required'] ?? [];

        if (! is_array($required)
            || array_filter($required, fn ($field): bool => ! is_string($field)) !== []) {
            return null;
        }

        $parameters['required'] = array_values(array_unique($required));
        $parameters['additionalProperties'] = false;

        $operation = $definition['operation'] ?? null;
        if (! is_string($operation) || ! in_array($operation, ['read', 'write'], true)) {
            $operation = null;
        }

        return [
            'key' => $key,
            'description' => mb_substr(trim($description), 0, 500, 'UTF-8'),
            'parameters' => $parameters,
            'requires_approval' => (bool) ($definition['requires_approval'] ?? true),
            'operation' => $operation,
        ];
    }

    /** @return array<int, mixed> */
    private function tagged(string $tag): array
    {
        try {
            $services = app()->tagged($tag);

            if (is_array($services)) {
                return array_values($services);
            }

            if ($services instanceof \Traversable) {
                return iterator_to_array($services, false);
            }

            return [];
        } catch (Throwable) {
            return [];
        }
    }
}

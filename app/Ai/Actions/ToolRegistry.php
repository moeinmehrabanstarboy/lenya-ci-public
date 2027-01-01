<?php

namespace App\Ai\Actions;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Ai\Actions\Exceptions\ToolSchemaValidationException;
use App\Ai\Contracts\AiToolProvider;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

final class ToolRegistry
{
    public const PROVIDER_TAG = 'lenya.ai.tool-providers';

    /** @var array<string, array{definition: array<string, mixed>, provider: AiToolProvider}>|null */
    private ?array $registered = null;

    public function __construct(
        private readonly Application $app,
        private readonly ToolSchemaValidator $validator,
        private readonly ToolPermissionGuard $permissionGuard,
    ) {}

    /** @return list<array<string, mixed>> */
    public function definitions(): array
    {
        return array_values(array_map(
            static fn (array $entry): array => $entry['definition'],
            $this->registeredTools(),
        ));
    }

    /** @return array<string, mixed> */
    public function definition(string $toolKey): array
    {
        $entry = $this->registeredTools()[$toolKey] ?? null;

        if ($entry === null) {
            throw (new ModelNotFoundException)->setModel('AI tool', [$toolKey]);
        }

        return $entry['definition'];
    }

    /** @param array<string, mixed> $trustedContext */
    public function assertCanUse(string $toolKey, array $trustedContext): void
    {
        $definition = $this->definition($toolKey);
        $this->permissionGuard->assertCanUse($definition, $trustedContext);
    }

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function availableTo(array $trustedContext): array
    {
        $available = [];
        $contextualKeysByProvider = [];

        foreach ($this->registeredTools() as $toolKey => $entry) {
            $provider = $entry['provider'];
            $providerId = spl_object_id($provider);

            if (! array_key_exists($providerId, $contextualKeysByProvider)) {
                try {
                    $contextualDefinitions = $provider->definitions($trustedContext);
                } catch (AuthorizationException|ModelNotFoundException) {
                    $contextualDefinitions = [];
                }

                $contextualKeysByProvider[$providerId] = [];
                foreach ($contextualDefinitions as $contextualDefinition) {
                    $contextualKey = $contextualDefinition['key'] ?? null;
                    if (is_string($contextualKey) && $contextualKey !== '') {
                        $contextualKeysByProvider[$providerId][$contextualKey] = true;
                    }
                }
            }

            if (! isset($contextualKeysByProvider[$providerId][$toolKey])) {
                continue;
            }

            if ($this->permissionGuard->allows($entry['definition'], $trustedContext)) {
                $available[] = $entry['definition'];
            }
        }

        return $available;
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(
        string $toolKey,
        array $arguments,
        array $trustedContext,
        bool $countAgainstRateLimit = true,
    ): array {
        $entry = $this->registeredTools()[$toolKey] ?? null;

        if ($entry === null) {
            throw new InvalidArgumentException('Unknown or unavailable tool.');
        }

        $definition = $entry['definition'];
        $this->permissionGuard->assertCanUse($definition, $trustedContext);
        $this->assertInputValid($definition['input_schema'], $arguments, 'arguments');

        if ($countAgainstRateLimit) {
            $this->assertWithinRateLimit($definition, $trustedContext, 'preview');
        }

        $result = $entry['provider']->preview($toolKey, $arguments, $trustedContext);
        $previewSchema = $definition['preview_schema'] ?? $definition['output_schema'];
        $this->validator->assertValid($previewSchema, $result, 'preview');

        return $result;
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        $entry = $this->registeredTools()[$toolKey] ?? null;

        if ($entry === null) {
            throw new InvalidArgumentException('Unknown or unavailable tool.');
        }

        $definition = $entry['definition'];
        $this->permissionGuard->assertCanUse($definition, $trustedContext);

        if (($definition['operation'] ?? null) !== 'write'
            || ($definition['requires_approval'] ?? false) !== true
            || ! $entry['provider'] instanceof ExecutableAiToolProvider) {
            throw new AuthorizationException('This tool is not enabled for approved execution.');
        }

        ToolRiskPolicy::assertApprovalAllowed($definition);
        $this->assertInputValid($definition['input_schema'], $arguments, 'arguments');
        $this->assertWithinRateLimit($definition, $trustedContext, 'execute');

        $result = $entry['provider']->execute($toolKey, $arguments, $trustedContext);

        try {
            $this->validator->assertValid($definition['output_schema'], $result, 'output');
        } catch (ToolSchemaValidationException $exception) {
            throw ValidationException::withMessages($exception->errors());
        }

        return $result;
    }

    /**
     * @return array<string, array{definition: array<string, mixed>, provider: AiToolProvider}>
     */
    private function registeredTools(): array
    {
        if ($this->registered !== null) {
            return $this->registered;
        }

        $registered = [];

        foreach ($this->app->tagged(self::PROVIDER_TAG) as $provider) {
            if (! $provider instanceof AiToolProvider) {
                throw new LogicException('Every tagged AI tool provider must implement AiToolProvider.');
            }

            if (! $provider instanceof ExecutableAiToolProvider) {
                continue;
            }

            foreach ($provider->definitions([]) as $definition) {
                $this->assertDefinition($definition);
                $key = $definition['key'];

                if (array_key_exists($key, $registered)) {
                    throw new LogicException("Duplicate AI tool key [{$key}].");
                }

                $registered[$key] = [
                    'definition' => $definition,
                    'provider' => $provider,
                ];
            }
        }

        return $this->registered = $registered;
    }

    /** @param array<string, mixed> $definition
     * @param  array<string, mixed>  $trustedContext
     */
    private function assertWithinRateLimit(array $definition, array $trustedContext, string $stage): void
    {
        $actor = $trustedContext['user'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (! $actor instanceof User || ! $workspace instanceof Workspace) {
            throw new AuthorizationException('A trusted user and workspace context is required for tool rate limiting.');
        }

        $limit = (int) $definition['rate_limit_per_minute'];
        $key = implode(':', [
            'lenya-ai-tool',
            (int) $actor->getAuthIdentifier(),
            (int) $workspace->getKey(),
            (string) $definition['key'],
            $stage,
        ]);

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            throw ValidationException::withMessages([
                'tool_key' => 'تعداد فراخوانی این ابزار در بازه زمانی اخیر به سقف مجاز رسیده است.',
            ]);
        }

        RateLimiter::hit($key, 60);
    }

    /** @param array<string, mixed> $schema
     * @param  array<string, mixed>  $value
     */
    private function assertInputValid(array $schema, array $value, string $path): void
    {
        try {
            $this->validator->assertValid($schema, $value, $path);
        } catch (ToolSchemaValidationException $exception) {
            throw ValidationException::withMessages($exception->errors());
        }
    }

    /** @param array<string, mixed> $definition */
    private function assertDefinition(array $definition): void
    {
        $key = $definition['key'] ?? null;
        $version = $definition['version'] ?? null;
        $operation = $definition['operation'] ?? null;
        $permissions = $definition['permissions'] ?? null;

        if (! is_string($key)
            || preg_match('/^[a-z][a-z0-9_.-]{1,79}$/', $key) !== 1
            || ! is_string($version)
            || preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', $version) !== 1
            || ! is_string($operation)
            || ! in_array($operation, ['read', 'write'], true)
            || ! is_array($definition['input_schema'] ?? null)
            || ! is_array($definition['output_schema'] ?? null)
            || ($operation === 'write' && ! is_array($definition['preview_schema'] ?? null))
            || ! is_array($permissions)
            || $permissions === []
            || ! is_bool($definition['requires_approval'] ?? null)
            || ($operation === 'write' && $definition['requires_approval'] !== true)
            || ($operation === 'read' && $definition['requires_approval'] !== false)) {
            throw new LogicException('A registered AI tool has an incomplete or invalid definition.');
        }

        if (! is_string($definition['description'] ?? null)
            || trim($definition['description']) === ''
            || ! is_string($definition['scope'] ?? null)
            || ! in_array($definition['scope'], ['workspace', 'branch'], true)
            || ! is_string($definition['sensitivity'] ?? null)
            || ! is_int($definition['timeout_ms'] ?? null)
            || $definition['timeout_ms'] < 100
            || $definition['timeout_ms'] > 30_000
            || ! is_int($definition['rate_limit_per_minute'] ?? null)
            || $definition['rate_limit_per_minute'] < 1
            || $definition['rate_limit_per_minute'] > 120) {
            throw new LogicException("The AI tool definition [{$key}] has invalid metadata.");
        }
    }
}

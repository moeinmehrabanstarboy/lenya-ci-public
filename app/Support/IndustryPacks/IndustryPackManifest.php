<?php

namespace App\Support\IndustryPacks;

use App\Support\Workspaces\WorkspaceProfileCatalog;
use InvalidArgumentException;
use JsonSerializable;

final readonly class IndustryPackManifest implements JsonSerializable
{
    private const KEYS = [
        'id',
        'profile_id',
        'version',
        'name',
        'name_en',
        'family',
        'description',
        'required_modules',
        'optional_modules',
        'dependencies',
        'capabilities',
        'routes',
        'navigation',
        'dashboard',
        'permissions',
        'roles',
        'reports',
        'settings_schema',
        'onboarding_guide',
        'min_platform_version',
        'status',
    ];

    private function __construct(private array $data) {}

    /**
     * Construct a manifest from trusted, server-owned declarative data.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        if (array_diff(self::KEYS, array_keys($data)) !== []
            || array_diff(array_keys($data), self::KEYS) !== []) {
            throw new InvalidArgumentException('Industry pack manifest keys are incomplete or unsupported.');
        }

        foreach (['id', 'profile_id', 'family', 'dashboard', 'settings_schema', 'onboarding_guide'] as $key) {
            if ($data[$key] !== null && (! is_string($data[$key]) || ! self::isIdentifier($data[$key]))) {
                throw new InvalidArgumentException("Industry pack manifest field [{$key}] is invalid.");
            }
        }

        foreach (['version', 'min_platform_version'] as $key) {
            if (! is_string($data[$key]) || preg_match('/^\d+\.\d+\.\d+$/D', $data[$key]) !== 1) {
                throw new InvalidArgumentException("Industry pack manifest field [{$key}] must be a semantic version.");
            }
        }

        foreach (['name', 'name_en', 'description'] as $key) {
            if (! is_string($data[$key]) || trim($data[$key]) === '') {
                throw new InvalidArgumentException("Industry pack manifest field [{$key}] is required.");
            }
        }

        $profile = WorkspaceProfileCatalog::find((string) $data['profile_id']);

        if ($profile === null
            || $data['id'] !== $data['profile_id']
            || $data['family'] !== ($profile['family'] ?? null)) {
            throw new InvalidArgumentException('Industry pack identity does not match a supported Workspace profile.');
        }

        $listFields = [
            'required_modules',
            'optional_modules',
            'capabilities',
            'routes',
            'navigation',
            'permissions',
            'roles',
            'reports',
        ];

        foreach ($listFields as $field) {
            self::assertIdentifierList($data[$field], $field);
        }

        $knownModules = WorkspaceProfileCatalog::moduleIds();
        $profileModules = array_values($profile['modules'] ?? []);

        foreach (['required_modules', 'optional_modules'] as $field) {
            foreach ($data[$field] as $module) {
                if (! in_array($module, $knownModules, true)) {
                    throw new InvalidArgumentException("Industry pack manifest contains an unknown module in [{$field}].");
                }
            }
        }

        if (array_diff($data['required_modules'], $profileModules) !== []
            || array_diff($data['optional_modules'], $profileModules) !== []
            || array_intersect($data['required_modules'], $data['optional_modules']) !== []) {
            throw new InvalidArgumentException('Industry pack modules exceed or conflict with the selected Workspace profile.');
        }

        IndustryPackContributionCatalog::assertMatches(
            [...$data['required_modules'], ...$data['optional_modules']],
            $data,
        );

        if (! is_array($data['dependencies']) || ! array_is_list($data['dependencies'])) {
            throw new InvalidArgumentException('Industry pack dependencies must be a list.');
        }

        foreach ($data['dependencies'] as $dependency) {
            if (! is_array($dependency)
                || array_diff(['id', 'version'], array_keys($dependency)) !== []
                || array_diff(array_keys($dependency), ['id', 'version']) !== []
                || ! is_string($dependency['id'])
                || ! self::isIdentifier($dependency['id'])
                || ! is_string($dependency['version'])
                || preg_match('/^\d+\.\d+\.\d+$/D', $dependency['version']) !== 1) {
                throw new InvalidArgumentException('Industry pack dependency definition is invalid.');
            }
        }

        $dependencyIds = array_column($data['dependencies'], 'id');

        if (count($dependencyIds) !== count(array_unique($dependencyIds))) {
            throw new InvalidArgumentException('Industry pack dependencies contain duplicates.');
        }

        if (! in_array($data['status'], ['active', 'compatibility'], true)) {
            throw new InvalidArgumentException('Industry pack status is invalid.');
        }

        return new self($data);
    }

    private static function assertIdentifierList(mixed $value, string $field): void
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new InvalidArgumentException("Industry pack manifest field [{$field}] must be a list.");
        }

        foreach ($value as $identifier) {
            if (! is_string($identifier) || ! self::isIdentifier($identifier)) {
                throw new InvalidArgumentException("Industry pack manifest field [{$field}] contains an invalid identifier.");
            }
        }

        if (count($value) !== count(array_unique($value))) {
            throw new InvalidArgumentException("Industry pack manifest field [{$field}] contains duplicates.");
        }
    }

    private static function isIdentifier(string $value): bool
    {
        return preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)*$/D', $value) === 1;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->data;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->data;
    }

    public function id(): string
    {
        return $this->data['id'];
    }

    public function profileId(): string
    {
        return $this->data['profile_id'];
    }

    public function version(): string
    {
        return $this->data['version'];
    }

    public function family(): string
    {
        return $this->data['family'];
    }

    /**
     * Report compatibility without preventing the registry from loading
     * unrelated packs. Incompatible packs remain visible for safe diagnosis
     * and deactivation, but cannot be installed or used.
     */
    public function isPlatformCompatible(?string $platformVersion = null): bool
    {
        $platformVersion ??= (string) config('industry-packs.platform_version', '1.0.0');

        return version_compare($platformVersion, $this->data['min_platform_version'], '>=');
    }

    /** @return list<string> */
    public function requiredModules(): array
    {
        return $this->data['required_modules'];
    }

    /** @return list<array{id: string, version: string}> */
    public function dependencies(): array
    {
        return $this->data['dependencies'];
    }

    public function hash(): string
    {
        return hash(
            'sha256',
            json_encode($this->data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }
}

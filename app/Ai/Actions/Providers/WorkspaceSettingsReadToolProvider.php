<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Models\Organization;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Workspaces\ReadWorkspaceOrganizationSummary;
use App\Services\Workspaces\UpdateBusinessWorkspace;
use App\Services\Workspaces\UpdateOrganization;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

final class WorkspaceSettingsReadToolProvider implements ExecutableAiToolProvider
{
    private const READ_KEY = 'workspace.settings.summary.read';

    private const UPDATE_KEY = 'workspace.settings.name.update';

    private const ORGANIZATION_KEY = 'workspace.organization.summary.read';

    private const ORGANIZATION_UPDATE_KEY = 'workspace.organization.name.update';

    private const AI_CONFIGURATION_KEY = 'workspace.ai.configuration.read';

    public function __construct(
        private readonly WorkspaceAuthorization $authorization,
        private readonly UpdateBusinessWorkspace $updateWorkspace,
        private readonly ReadWorkspaceOrganizationSummary $organizationSummary,
        private readonly UpdateOrganization $updateOrganization,
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext = []): array
    {
        if ($trustedContext !== [] && $this->workspaceScope($trustedContext) === null) {
            return [];
        }

        return [
            [
                'key' => self::READ_KEY,
                'version' => '1.0.0',
                'title' => 'خلاصه تنظیمات فضای کاری',
                'description' => 'Read the active business Workspace identity settings for a user who has workspace.manage. Returns only the Workspace display name, slug, type and whether the current user is the owner who can archive it. It does not return organization legal/tax identifiers, contact details, addresses, billing data or internal IDs, and it cannot update, archive or restore a Workspace.',
                'operation' => 'read',
                'permissions' => ['workspace.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'risk' => 'low',
                'requires_approval' => false,
                'timeout_ms' => 10_000,
                'rate_limit_per_minute' => 6,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'workspace_slug', 'workspace_type', 'can_archive'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'workspace_slug' => ['type' => 'string', 'maxLength' => 180],
                        'workspace_type' => ['type' => 'string', 'maxLength' => 40],
                        'can_archive' => ['type' => 'boolean'],
                    ],
                ],
            ],
            [
                'key' => self::ORGANIZATION_KEY,
                'version' => '1.0.0',
                'title' => 'خلاصه اطلاعات سازمان',
                'description' => 'Read the active Workspace organization summary for a user with workspace.manage. Returns only organization display name, business type, country code, timezone, base currency and status. Legal name, registration/tax identifiers, email, phone, website, exact address, postal code and internal IDs are never returned. This read tool cannot change organization settings.',
                'operation' => 'read',
                'permissions' => ['workspace.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'risk' => 'low',
                'requires_approval' => false,
                'timeout_ms' => 10_000,
                'rate_limit_per_minute' => 6,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['organization_name', 'business_type', 'country_code', 'timezone', 'currency', 'status'],
                    'properties' => [
                        'organization_name' => ['type' => 'string', 'maxLength' => 180],
                        'business_type' => ['type' => 'string', 'maxLength' => 50],
                        'country_code' => ['type' => 'string', 'maxLength' => 2],
                        'timezone' => ['type' => 'string', 'maxLength' => 64],
                        'currency' => ['type' => 'string', 'maxLength' => 3],
                        'status' => ['type' => 'string', 'maxLength' => 20],
                    ],
                ],
            ],
            [
                'key' => self::ORGANIZATION_UPDATE_KEY,
                'version' => '1.0.0',
                'title' => 'تغییر نام نمایشی سازمان',
                'description' => 'Propose a change to the organization display name only. The existing UpdateOrganization service locks and rechecks the exact Workspace and Tenant, applies business authorization and write entitlement, and records an audit event. Explicit preview and approval are required, and the preview is revalidated before execution. Legal name, registration/tax identifiers, contact details, currency, status and other organization settings cannot be changed through this action.',
                'operation' => 'write',
                'permissions' => ['workspace.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'risk' => 'medium',
                'requires_approval' => true,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 3,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['new_name'],
                    'properties' => [
                        'new_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                    ],
                ],
                'preview_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['operation', 'workspace_name', 'current_name', 'proposed_name', 'summary'],
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['organization_name_update']],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'current_name' => ['type' => 'string', 'maxLength' => 180],
                        'proposed_name' => ['type' => 'string', 'maxLength' => 150],
                        'summary' => ['type' => 'string', 'maxLength' => 400],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['organization_name'],
                    'properties' => [
                        'organization_name' => ['type' => 'string', 'maxLength' => 180],
                    ],
                ],
            ],
            [
                'key' => self::UPDATE_KEY,
                'version' => '1.0.0',
                'title' => 'تغییر نام فضای کاری',
                'description' => 'Propose a Workspace name change for a user with workspace.manage. The existing UpdateBusinessWorkspace domain service locks the Workspace, rechecks authorization and entitlement, regenerates the slug, rejects duplicate names and records an audit event. Every change requires explicit approval and is re-previewed before execution; this does not rename the organization or modify legal/tax details.',
                'operation' => 'write',
                'permissions' => ['workspace.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'risk' => 'medium',
                'requires_approval' => true,
                'timeout_ms' => 15_000,
                'rate_limit_per_minute' => 3,
                'idempotency' => 'required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['new_name'],
                    'properties' => [
                        'new_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 150],
                    ],
                ],
                'preview_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['operation', 'workspace_name', 'current_slug', 'proposed_name', 'summary'],
                    'properties' => [
                        'operation' => ['type' => 'string', 'enum' => ['workspace_name_update']],
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'current_slug' => ['type' => 'string', 'maxLength' => 180],
                        'proposed_name' => ['type' => 'string', 'maxLength' => 150],
                        'summary' => ['type' => 'string', 'maxLength' => 400],
                    ],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['workspace_name', 'workspace_slug'],
                    'properties' => [
                        'workspace_name' => ['type' => 'string', 'maxLength' => 180],
                        'workspace_slug' => ['type' => 'string', 'maxLength' => 180],
                    ],
                ],
            ],
            [
                'key' => self::AI_CONFIGURATION_KEY,
                'version' => '1.0.0',
                'title' => 'وضعیت پیکربندی امن دستیار هوشمند',
                'description' => 'Read a sanitized summary of the local AI and voice configuration for the active business Workspace. Requires workspace.manage. Returns only the runtime driver, configured local model name or automatic-selection mode, safe token limits and boolean readiness flags for local ASR, TTS, live voice and document sandboxing. Never returns URLs, hostnames, file paths, API keys, stream secrets, credentials, raw headers or environment values. This tool is strictly read-only.',
                'operation' => 'read',
                'permissions' => ['workspace.manage'],
                'scope' => 'workspace',
                'sensitivity' => 'business_operational',
                'risk' => 'low',
                'requires_approval' => false,
                'timeout_ms' => 5_000,
                'rate_limit_per_minute' => 6,
                'idempotency' => 'not_required',
                'input_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [],
                    'properties' => [],
                ],
                'output_schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => [
                        'runtime_driver', 'model_selection', 'model_name',
                        'model_discovery_enabled', 'max_output_tokens', 'context_tokens',
                        'voice_asr_configured', 'voice_tts_configured',
                        'live_voice_configured', 'document_sandbox_required',
                    ],
                    'properties' => [
                        'runtime_driver' => ['type' => 'string', 'maxLength' => 40],
                        'model_selection' => ['type' => 'string', 'enum' => ['configured', 'automatic', 'unconfigured']],
                        'model_name' => ['type' => 'string', 'maxLength' => 120],
                        'model_discovery_enabled' => ['type' => 'boolean'],
                        'max_output_tokens' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 32768],
                        'context_tokens' => ['type' => 'integer', 'minimum' => 512, 'maximum' => 1048576],
                        'voice_asr_configured' => ['type' => 'boolean'],
                        'voice_tts_configured' => ['type' => 'boolean'],
                        'live_voice_configured' => ['type' => 'boolean'],
                        'document_sandbox_required' => ['type' => 'boolean'],
                    ],
                ],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if (! in_array($toolKey, [self::READ_KEY, self::UPDATE_KEY, self::ORGANIZATION_KEY, self::ORGANIZATION_UPDATE_KEY, self::AI_CONFIGURATION_KEY], true)) {
            throw new AuthorizationException('The requested Workspace settings tool is unavailable.');
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);
        $this->authorization->assertCanManage($workspace, $tenant, $actor);

        if ($toolKey === self::AI_CONFIGURATION_KEY) {
            $configuredModel = trim((string) config('ai.runtime.model', ''));
            $modelDiscoveryEnabled = (bool) config('ai.runtime.model_discovery', true);
            $maxOutputTokens = max(1, min(32_768, (int) config('ai.runtime.max_tokens', 1024)));
            $contextTokens = max(512, min(1_048_576, (int) config('ai.runtime.context_tokens', 8192)));

            return [
                'runtime_driver' => mb_substr((string) config('ai.runtime.driver', 'ollama'), 0, 40, 'UTF-8'),
                'model_selection' => $configuredModel !== ''
                    ? 'configured'
                    : ($modelDiscoveryEnabled ? 'automatic' : 'unconfigured'),
                'model_name' => $configuredModel !== '' ? mb_substr($configuredModel, 0, 120, 'UTF-8') : 'automatic',
                'model_discovery_enabled' => $modelDiscoveryEnabled,
                'max_output_tokens' => $maxOutputTokens,
                'context_tokens' => $contextTokens,
                'voice_asr_configured' => filled(config('ai_voice.asr_endpoint')),
                'voice_tts_configured' => filled(config('ai_voice.tts_endpoint')),
                'live_voice_configured' => strlen((string) config('ai_voice.stream_secret', '')) >= 32,
                'document_sandbox_required' => (bool) config('ai.document.sandbox_required', true),
            ];
        }

        if ($toolKey === self::ORGANIZATION_UPDATE_KEY) {
            $organization = Organization::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->firstOrFail();
            $newName = trim((string) ($arguments['new_name'] ?? ''));

            if ($newName === '') {
                throw ValidationException::withMessages([
                    'new_name' => 'نام نمایشی جدید سازمان را وارد کنید.',
                ]);
            }

            return [
                'operation' => 'organization_name_update',
                'workspace_name' => (string) $workspace->name,
                'current_name' => (string) $organization->name,
                'proposed_name' => $newName,
                'summary' => 'نام نمایشی سازمان از «'.(string) $organization->name.'» به «'.$newName.'» تغییر می‌کند.',
            ];
        }

        if ($toolKey === self::ORGANIZATION_KEY) {
            $summary = $this->organizationSummary->execute($workspace, $actor);

            return [
                'organization_name' => $summary['name'],
                'business_type' => $summary['business_type'],
                'country_code' => $summary['country_code'],
                'timezone' => $summary['timezone'],
                'currency' => $summary['currency'],
                'status' => $summary['status'],
            ];
        }

        if ($toolKey === self::READ_KEY) {
            $membership = $workspace->users()
                ->whereKey($actor->getKey())
                ->wherePivot('tenant_id', $tenant->getKey())
                ->wherePivot('status', 'active')
                ->firstOrFail();

            return [
                'workspace_name' => (string) $workspace->name,
                'workspace_slug' => (string) $workspace->slug,
                'workspace_type' => (string) $workspace->type,
                'can_archive' => $membership->pivot->role === 'owner',
            ];
        }

        $newName = trim((string) ($arguments['new_name'] ?? ''));

        if ($newName === '') {
            throw ValidationException::withMessages([
                'new_name' => 'نام جدید فضای کاری را وارد کنید.',
            ]);
        }

        return [
            'operation' => 'workspace_name_update',
            'workspace_name' => (string) $workspace->name,
            'current_slug' => (string) $workspace->slug,
            'proposed_name' => $newName,
            'summary' => 'نام و شناسه نشانی فضای کاری از «'.(string) $workspace->name.'» به «'.$newName.'» تغییر می‌کند.',
        ];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        if (! in_array($toolKey, [self::UPDATE_KEY, self::ORGANIZATION_UPDATE_KEY], true)) {
            throw new AuthorizationException('Workspace settings read tools cannot execute write operations.');
        }

        [$actor, $tenant, $workspace] = $this->workspaceScopeOrFail($trustedContext);

        if ($toolKey === self::ORGANIZATION_UPDATE_KEY) {
            $organization = Organization::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->firstOrFail();
            $updatedOrganization = $this->updateOrganization->execute(
                $organization,
                $actor,
                ['name' => trim((string) ($arguments['new_name'] ?? ''))],
            );

            return ['organization_name' => (string) $updatedOrganization->name];
        }
        $updated = $this->updateWorkspace->execute(
            $workspace,
            $actor,
            ['name' => trim((string) ($arguments['new_name'] ?? ''))],
        );

        return [
            'workspace_name' => (string) $updated->name,
            'workspace_slug' => (string) $updated->slug,
        ];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}|null
     */
    private function workspaceScope(array $trustedContext): ?array
    {
        $actor = $trustedContext['user'] ?? null;
        $tenant = $trustedContext['tenant'] ?? null;
        $workspace = $trustedContext['workspace'] ?? null;

        if (($trustedContext['conversation_scope'] ?? null) !== 'workspace'
            || ! $actor instanceof User
            || ! $tenant instanceof Tenant
            || ! $workspace instanceof Workspace
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || $this->currentTenant->id() !== (int) $tenant->getKey()
            || $this->currentWorkspace->id() !== (int) $workspace->getKey()) {
            return null;
        }

        // Resolve the Workspace again instead of trusting a potentially stale
        // Eloquent instance retained by the conversation context.
        $activeWorkspace = Workspace::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($workspace->getKey())
            ->first();

        if (! $activeWorkspace || ! $activeWorkspace->isBusiness() || $activeWorkspace->isArchived()) {
            return null;
        }

        return [$actor, $tenant, $activeWorkspace];
    }

    /** @param array<string, mixed> $trustedContext
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function workspaceScopeOrFail(array $trustedContext): array
    {
        return $this->workspaceScope($trustedContext)
            ?? throw new AuthorizationException('A trusted active business Workspace is required.');
    }
}

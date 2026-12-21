<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Contracts\AiToolProvider;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PersonalProfileReadToolProvider implements AiToolProvider
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly CurrentWorkspace $currentWorkspace,
    ) {}

    /**
     * @param  array<string, mixed>  $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext): array
    {
        try {
            $this->assertPrivateContext($trustedContext);
        } catch (AuthorizationException) {
            return [];
        }

        return [[
            'key' => 'personal.profile.summary.read',
            'description' => 'Read only the authenticated user’s own profile display name and email-verification status. Available only in a private conversation. Never expose the email address, passwords, security settings, sessions, account-deletion eligibility or other profile fields. No profile writes or verification messages are performed.',
            'operation' => 'read',
            'requires_approval' => false,
            'parameters' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [],
                'properties' => [],
            ],
        ]];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        $actor = $this->assertPrivateContext($trustedContext);

        if ($toolKey !== 'personal.profile.summary.read') {
            throw new AuthorizationException('The requested personal profile read tool is unavailable.');
        }

        if ($arguments !== []) {
            throw ValidationException::withMessages([
                'arguments' => 'این ابزار فقط نام نمایشی و وضعیت تأیید ایمیل حساب خودتان را می‌خواند.',
            ]);
        }

        return [
            'module' => 'personal_account',
            'resource' => 'profile',
            'profile_name' => mb_substr((string) $actor->name, 0, 120, 'UTF-8'),
            'email_verified' => $actor->email_verified_at !== null,
            'read_only' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $trustedContext
     */
    private function assertPrivateContext(array $trustedContext): User
    {
        $actor = $trustedContext['user'] ?? null;

        if (
            ! $actor instanceof User
            || ($trustedContext['conversation_scope'] ?? null) !== 'private'
            || $this->currentTenant->id() !== null
            || $this->currentWorkspace->id() !== null
        ) {
            throw new AuthorizationException('A private personal-account context is required.');
        }

        $contextUserId = filter_var($trustedContext['user_id'] ?? $actor->getKey(), FILTER_VALIDATE_INT);

        if (! is_int($contextUserId) || $contextUserId !== (int) $actor->getKey()) {
            throw new AuthorizationException('The private profile context does not match the authenticated user.');
        }

        foreach ([
            'tenant_id',
            'workspace_id',
            'conversation_tenant_id',
            'conversation_workspace_id',
            'tenant',
            'workspace',
        ] as $key) {
            if (($trustedContext[$key] ?? null) !== null) {
                throw new AuthorizationException('Workspace context is not allowed for this personal profile read.');
            }
        }

        $accountIsEnabled = DB::table('users')
            ->where('id', $actor->getKey())
            ->whereNull('disabled_at')
            ->exists();

        if (! $accountIsEnabled) {
            throw new AuthorizationException('Disabled accounts cannot read personal profile data through AI.');
        }

        return $actor;
    }
}

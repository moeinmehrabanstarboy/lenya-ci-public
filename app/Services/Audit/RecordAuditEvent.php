<?php

namespace App\Services\Audit;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

class RecordAuditEvent
{
    private const SUBJECT_TYPES = [
        'workspace.member.added' => 'user',
        'workspace.member.updated' => 'user',
        'workspace.member.removed' => 'user',
        'workspace.invitation.created' => 'workspace_invitation',
        'workspace.invitation.accepted' => 'workspace_invitation',
        'workspace.invitation.revoked' => 'workspace_invitation',
        'workspace.invitation.delivery_failed' => 'workspace_invitation',
    ];

    private const METADATA_KEYS = [
        'workspace.member.added' => ['role', 'status'],
        'workspace.member.updated' => ['before', 'after'],
        'workspace.member.removed' => ['role', 'status'],
        'workspace.invitation.created' => ['email', 'role', 'expires_at'],
        'workspace.invitation.accepted' => ['role'],
        'workspace.invitation.revoked' => ['email', 'role'],
        'workspace.invitation.delivery_failed' => ['email', 'role'],
    ];

    /**
     * @param array<string, mixed> $metadata
     *
     * @throws JsonException
     */
    public function execute(
        Tenant $tenant,
        Workspace $workspace,
        User $actor,
        string $eventKey,
        int $subjectId,
        array $metadata = [],
    ): void {
        $subjectType = self::SUBJECT_TYPES[$eventKey]
            ?? throw new InvalidArgumentException('Unsupported audit event.');

        if ($subjectId < 1) {
            throw new InvalidArgumentException('An audit subject is required.');
        }

        if ((int) $workspace->tenant_id !== (int) $tenant->getKey()
            || ! DB::table('workspaces')
                ->where('id', $workspace->getKey())
                ->where('tenant_id', $tenant->getKey())
                ->exists()) {
            throw new AuthorizationException('The workspace does not belong to this tenant.');
        }

        if (! DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->exists()) {
            throw new AuthorizationException('The audit actor is not a member of this tenant.');
        }

        $subjectExists = $subjectType === 'user'
            ? DB::table('tenant_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('user_id', $subjectId)
                ->exists()
            : DB::table('workspace_invitations')
                ->where('id', $subjectId)
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->exists();

        if (! $subjectExists) {
            throw new AuthorizationException('The audit subject does not belong to this workspace context.');
        }

        $unknownKeys = array_diff(
            array_keys($metadata),
            self::METADATA_KEYS[$eventKey],
        );

        if ($unknownKeys !== []) {
            throw new InvalidArgumentException('Audit metadata contains unsupported fields.');
        }

        $safeMetadata = $this->normalizeMetadata($eventKey, $metadata);
        $encodedMetadata = json_encode(
            $safeMetadata,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        if (strlen($encodedMetadata) > 2048) {
            throw new InvalidArgumentException('Audit metadata is too large.');
        }

        $timestamp = now();

        DB::table('audit_events')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'actor_user_id' => $actor->getKey(),
            'event_key' => $eventKey,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'metadata' => $encodedMetadata,
            'occurred_at' => $timestamp,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    /**
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    private function normalizeMetadata(string $eventKey, array $metadata): array
    {
        if (in_array($eventKey, [
            'workspace.member.added',
            'workspace.member.removed',
        ], true)) {
            return [
                'role' => $this->role($metadata['role'] ?? null),
                'status' => $this->status($metadata['status'] ?? null),
            ];
        }

        if ($eventKey === 'workspace.member.updated') {
            return [
                'before' => $this->accessState($metadata['before'] ?? null),
                'after' => $this->accessState($metadata['after'] ?? null),
            ];
        }

        $normalized = [
            'role' => $this->role($metadata['role'] ?? null),
        ];

        if (array_key_exists('email', $metadata)) {
            $normalized['email'] = $this->maskEmail($metadata['email']);
        }

        if ($eventKey === 'workspace.invitation.created') {
            $expiresAt = $metadata['expires_at'] ?? null;

            if (! is_string($expiresAt) || strlen($expiresAt) > 40) {
                throw new InvalidArgumentException('Invalid invitation expiry metadata.');
            }

            $normalized['expires_at'] = $expiresAt;
        }

        return $normalized;
    }

    /**
     * @return array{role: string, status: string}
     */
    private function accessState(mixed $state): array
    {
        if (! is_array($state)) {
            throw new InvalidArgumentException('Invalid access state metadata.');
        }

        return [
            'role' => $this->role($state['role'] ?? null),
            'status' => $this->status($state['status'] ?? null),
        ];
    }

    private function role(mixed $role): string
    {
        if (! is_string($role) || ! in_array($role, ['owner', 'manager', 'member'], true)) {
            throw new InvalidArgumentException('Invalid audit role metadata.');
        }

        return $role;
    }

    private function status(mixed $status): string
    {
        if (! is_string($status) || ! in_array($status, ['active', 'inactive'], true)) {
            throw new InvalidArgumentException('Invalid audit status metadata.');
        }

        return $status;
    }

    private function maskEmail(mixed $email): string
    {
        if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Invalid invitation email metadata.');
        }

        [$localPart, $domain] = explode('@', mb_strtolower(trim($email)), 2);

        return mb_substr($localPart, 0, 1).'***@'.$domain;
    }
}
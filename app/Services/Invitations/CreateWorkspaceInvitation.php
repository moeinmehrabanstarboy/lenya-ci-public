<?php

namespace App\Services\Invitations;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvitationNotification;
use App\Support\Workspaces\WorkspaceAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CreateWorkspaceInvitation
{
    public function __construct(
        private readonly WorkspaceAuthorization $authorization,
    ) {
    }

    /**
     * @return array{invitation: WorkspaceInvitation, acceptanceUrl: string}
     */
    public function execute(
        Workspace $workspace,
        Tenant $tenant,
        User $actor,
        string $email,
        string $role,
    ): array {
        $email = Str::lower(trim($email));

        if (! in_array($role, ['member', 'manager'], true)) {
            throw ValidationException::withMessages([
                'role' => 'نقش انتخاب‌شده برای دعوت معتبر نیست.',
            ]);
        }

        if ($email === Str::lower(trim($actor->email))) {
            throw ValidationException::withMessages([
                'email' => 'نمی‌توانید خودتان را به فضای کاری دعوت کنید.',
            ]);
        }

        [$invitation, $token] = DB::transaction(function () use (
            $workspace,
            $tenant,
            $actor,
            $email,
            $role,
        ): array {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor);

            $existingUser = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();

            if (
                $existingUser
                && $lockedWorkspace->users()
                    ->whereKey($existingUser->getKey())
                    ->wherePivot('tenant_id', $tenant->getKey())
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'email' => 'این کاربر از قبل عضو این فضای کاری است.',
                ]);
            }

            $pendingInvitation = WorkspaceInvitation::query()
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('email', $email)
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->exists();

            if ($pendingInvitation) {
                throw ValidationException::withMessages([
                    'email' => 'برای این ایمیل دعوت فعال وجود دارد.',
                ]);
            }

            $token = Str::random(64);
            $invitation = WorkspaceInvitation::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'email' => $email,
                'role' => $role,
                'token_hash' => hash('sha256', $token),
                'invited_by' => $actor->getKey(),
                'expires_at' => now()->addHours(72),
            ]);

            return [$invitation, $token];
        });

        $acceptanceUrl = route('invitations.show', ['token' => $token]);

        try {
            Notification::route('mail', $email)->notify(
                new WorkspaceInvitationNotification(
                    $invitation->workspace()->firstOrFail(),
                    $actor->name,
                    $role,
                    $acceptanceUrl,
                    $invitation->expires_at->toDateTimeString(),
                )
            );
        } catch (Throwable $exception) {
            $invitation->forceFill(['revoked_at' => now()])->save();

            throw $exception;
        }

        return [
            'invitation' => $invitation,
            'acceptanceUrl' => $acceptanceUrl,
        ];
    }
}

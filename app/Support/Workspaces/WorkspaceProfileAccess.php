<?php

namespace App\Support\Workspaces;

use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;

final class WorkspaceProfileAccess
{
    /**
     * Resolve the profile from the persisted Workspace profile, falling back
     * only to the six canonical commercial business types for legacy rows.
     *
     * @return array<string, mixed>
     */
    public function profile(Workspace $workspace): array
    {
        if (! $workspace->isBusiness()) {
            throw new AuthorizationException('This module requires a business workspace.');
        }

        $profileId = $workspace->workspace_profile;

        if (! is_string($profileId) || $profileId === '') {
            $businessType = $workspace->organization()->value('business_type');
            $profileId = WorkspaceProfileCatalog::profileForBusinessType(
                is_string($businessType) ? $businessType : null,
            );
        }

        $profile = WorkspaceProfileCatalog::find($profileId);

        if ($profile === null) {
            throw new AuthorizationException('The workspace profile is not supported.');
        }

        return $profile;
    }

    public function assertFamily(Workspace $workspace, string $family): void
    {
        $profile = $this->profile($workspace);

        if (($profile['family'] ?? null) !== $family) {
            throw new AuthorizationException(
                'The selected workspace profile does not support this activity family.'
            );
        }
    }

    public function assertSupportsModule(Workspace $workspace, string $module): void
    {
        $profile = $this->profile($workspace);

        if (! in_array($module, $profile['modules'] ?? [], true)) {
            throw new AuthorizationException(
                'The selected workspace profile does not support this module.'
            );
        }
    }
}

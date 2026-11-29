<?php

namespace App\Services\Workspaces;

use App\Models\Organization;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateBusinessWorkspace
{
    public function __construct(
        private readonly CurrentTenant $currentTenant
    ) {
    }

    public function execute(
        User $owner,
        array $workspaceData,
        array $organizationData
    ): Workspace {
        $tenant = $this->currentTenant->require();

        abort_unless(
            $tenant->users()->whereKey($owner->id)->exists(),
            403,
            'The user is not a member of this tenant.'
        );

        return DB::transaction(function () use (
            $tenant,
            $owner,
            $workspaceData,
            $organizationData
        ): Workspace {
            $name = trim($workspaceData['name']);

            $slug = Str::slug($name);

            if ($slug === '') {
                $slug = preg_replace(
                    '/[^\p{Arabic}\p{L}\p{N}]+/u',
                    '-',
                    $name
                );

                $slug = trim($slug ?? '', '-');
            }

            if ($slug === '') {
                throw ValidationException::withMessages([
                    'name' => 'The workspace name is invalid.',
                ]);
            }

            $slugExists = Workspace::query()
                ->where('slug', $slug)
                ->exists();

            if ($slugExists) {
                throw ValidationException::withMessages([
                    'name' => 'A workspace with this name already exists.',
                ]);
            }

            $workspace = Workspace::create([
                'tenant_id' => $tenant->id,
                'type' => 'business',
                'name' => $name,
                'slug' => $slug,
                'personal_tenant_id' => null,
            ]);

            Organization::create([
                ...$organizationData,
                'tenant_id' => $tenant->id,
                'workspace_id' => $workspace->id,
            ]);

            $workspace->users()->attach($owner->id, [
                'tenant_id' => $tenant->id,
                'role' => 'owner',
                'status' => 'active',
            ]);

            return $workspace->load([
                'organization',
                'branches',
            ]);
        });
    }
}
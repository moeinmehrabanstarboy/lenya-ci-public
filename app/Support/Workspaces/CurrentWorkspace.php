<?php

namespace App\\Support\\Workspaces;

use App\\Models\\Workspace;
use Illuminate\\Auth\\Access\\AuthorizationException;

class CurrentWorkspace
{
    private ?int $workspaceId = null;

    public function id(): ?int
    {
        return $this->workspaceId;
    }

    public function get(): ?Workspace
    {
        $id = $this->id();

        return $id ? Workspace::query()->find($id) : null;
    }

    public function set(?Workspace $workspace): void
    {
        $this->workspaceId = $workspace === null
            ? null
            : (int) $workspace->getKey();
    }

    public function require(): Workspace
    {
        return $this->get()
            ?? throw new AuthorizationException(
                'An active workspace is required to access this resource.'
            );
    }
}

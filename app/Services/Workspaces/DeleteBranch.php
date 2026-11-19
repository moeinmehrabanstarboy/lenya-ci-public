<?php

namespace App\Services\Workspaces;

use App\Models\Branch;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteBranch
{
    public function __construct(
        private readonly CurrentTenant $currentTenant
    ) {
    }

    public function execute(Branch $branch): void
    {
        $tenant = $this->currentTenant->require();

        abort_unless(
            (int) $branch->tenant_id === (int) $tenant->id,
            403,
            'You cannot delete a branch outside the active tenant.'
        );

        if ($branch->is_main) {
            throw ValidationException::withMessages([
                'branch' => 'The main branch cannot be deleted.',
            ]);
        }

        DB::transaction(function () use ($branch): void {
            $branch->delete();
        });
    }
}
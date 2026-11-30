<?php

namespace App\Services\Financial;

use App\Models\FinancialCategory;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateFinancialCategory
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
    ) {
    }

    public function execute(Workspace $workspace, User $actor, string $type, string $name): FinancialCategory
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($workspace, $actor, $type, $name, $tenant): FinancialCategory {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            $name = trim($name);

            if (! in_array($type, FinancialCategory::TYPES, true)) {
                throw ValidationException::withMessages([
                    'type' => 'نوع دسته‌بندی معتبر نیست.',
                ]);
            }

            $duplicate = FinancialCategory::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('type', $type)
                ->whereRaw('LOWER(name) = ?', [Str::lower($name)])
                ->lockForUpdate()
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'name' => 'این دسته‌بندی از قبل وجود دارد.',
                ]);
            }

            return FinancialCategory::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'type' => $type,
                'name' => $name,
                'is_active' => true,
            ]);
        });
    }
}

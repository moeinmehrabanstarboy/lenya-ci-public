<?php

namespace App\Services\Financial;

use App\Models\FinancialCategory;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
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
        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        $name = trim($name);

        if (! in_array($type, FinancialCategory::TYPES, true)) {
            throw ValidationException::withMessages([
                'type' => 'نوع دسته‌بندی معتبر نیست.',
            ]);
        }

        $duplicate = FinancialCategory::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('type', $type)
            ->whereRaw('LOWER(name) = ?', [Str::lower($name)])
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'name' => 'این دسته‌بندی از قبل وجود دارد.',
            ]);
        }

        return FinancialCategory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'type' => $type,
            'name' => $name,
            'is_active' => true,
        ]);
    }
}

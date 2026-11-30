<?php

namespace App\Services\Financial;

use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateCostCenter
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
    ) {
    }

    public function execute(Workspace $workspace, User $actor, string $code, string $name, ?int $branchId = null): CostCenter
    {
        $tenant = $this->currentTenant->require();
        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);

        $code = Str::upper(trim($code));
        $name = trim($name);

        if ($branchId !== null) {
            $branchExists = Branch::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->whereKey($branchId)
                ->exists();

            if (! $branchExists) {
                throw ValidationException::withMessages([
                    'branch_id' => 'شعبه انتخاب‌شده فعال نیست یا متعلق به این فضای کاری نیست.',
                ]);
            }
        }

        $duplicate = CostCenter::query()
            ->where('workspace_id', $workspace->getKey())
            ->whereRaw('UPPER(code) = ?', [$code])
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'code' => 'کد این مرکز هزینه قبلاً ثبت شده است.',
            ]);
        }

        return CostCenter::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branchId,
            'code' => $code,
            'name' => $name,
            'is_active' => true,
        ]);
    }
}

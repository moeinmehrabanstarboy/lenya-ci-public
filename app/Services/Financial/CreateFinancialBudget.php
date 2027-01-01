<?php

namespace App\Services\Financial;

use App\Models\Branch;
use App\Models\FinancialBudget;
use App\Models\FinancialCategory;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Support\Financial\DecimalAmount;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateFinancialBudget
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    public function execute(Workspace $workspace, User $actor, array $data): FinancialBudget
    {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use ($tenant, $workspace, $actor, $data): FinancialBudget {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            $category = FinancialCategory::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('type', 'expense')
                ->where('is_active', true)
                ->whereKey($data['category_id'])
                ->lockForUpdate()
                ->first();

            if (! $category) {
                throw ValidationException::withMessages([
                    'category_id' => 'دسته‌بندی هزینه معتبر یا فعال نیست.',
                ]);
            }

            $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
            $this->authorization->assertCanAccessBranch(
                $lockedWorkspace,
                $tenant,
                $actor,
                $branchId,
            );

            if ($branchId !== null) {
                $branchExists = Branch::query()
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('status', 'active')
                    ->whereKey($branchId)
                    ->lockForUpdate()
                    ->exists();

                if (! $branchExists) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'شعبه انتخاب‌شده فعال یا متعلق به این فضای کاری نیست.',
                    ]);
                }
            }

            $targetAmountInput = $data['target_amount'] ?? null;

            if (! is_string($targetAmountInput) && ! is_int($targetAmountInput)) {
                throw ValidationException::withMessages([
                    'target_amount' => 'سقف بودجه باید به‌صورت مقدار ده‌دهی دقیق ارسال شود.',
                ]);
            }

            $targetAmount = trim((string) $targetAmountInput);
            $currency = strtoupper(trim((string) $data['currency']));
            $startsOn = (string) $data['starts_on'];
            $endsOn = (string) $data['ends_on'];

            if (
                ! preg_match('/^(?:0|[1-9][0-9]{0,15})(?:\\.[0-9]{1,4})?$/', $targetAmount)
                || ! preg_match('/[1-9]/', $targetAmount)
            ) {
                throw ValidationException::withMessages([
                    'target_amount' => 'سقف بودجه باید بزرگ‌تر از صفر و حداکثر با چهار رقم اعشار باشد.',
                ]);
            }

            if (! preg_match('/^[A-Z]{3}$/', $currency)) {
                throw ValidationException::withMessages([
                    'currency' => 'واحد پول بودجه معتبر نیست.',
                ]);
            }

            $targetAmount = DecimalAmount::format($targetAmount);

            if ($startsOn > $endsOn) {
                throw ValidationException::withMessages([
                    'ends_on' => 'تاریخ پایان بودجه باید برابر یا بعد از تاریخ شروع باشد.',
                ]);
            }

            $overlappingQuery = FinancialBudget::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('category_id', $category->getKey())
                ->where('currency', $currency)
                ->where('is_active', true)
                ->whereDate('starts_on', '<=', $endsOn)
                ->whereDate('ends_on', '>=', $startsOn);

            if ($branchId === null) {
                $overlappingQuery->whereNull('branch_id');
            } else {
                $overlappingQuery->where('branch_id', $branchId);
            }

            if ($overlappingQuery->lockForUpdate()->exists()) {
                throw ValidationException::withMessages([
                    'starts_on' => 'برای این دسته‌بندی، ارز و محدوده‌ی شعبه در این بازه بودجه‌ی فعالی وجود دارد.',
                ]);
            }

            $budget = FinancialBudget::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'category_id' => $category->getKey(),
                'created_by' => $actor->getKey(),
                'name' => trim($data['name']),
                'target_amount' => $targetAmount,
                'currency' => $currency,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'is_active' => true,
            ]);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'financial.budget.created',
                (int) $budget->getKey(),
                [
                    'currency' => $budget->currency,
                    'starts_on' => $budget->starts_on->toDateString(),
                    'ends_on' => $budget->ends_on->toDateString(),
                    'branch_scoped' => $budget->branch_id !== null,
                ],
            );

            app(RecordPlatformIntelligenceEvent::class)->record(
                eventName: 'feature.used',
                userId: (int) $actor->getKey(),
                tenantId: (int) $tenant->getKey(),
                workspaceId: (int) $lockedWorkspace->getKey(),
                module: $lockedWorkspace->isPersonal() ? 'personal-finance' : 'workspace',
                properties: ['feature_key' => 'financial.budget.create'],
            );

            return $budget;
        });
    }
}

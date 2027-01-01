<?php

namespace App\Services\Financial;

use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\PlatformIntelligence\RecordPlatformIntelligenceEvent;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateFinancialAccount
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
        private readonly ChartOfAccounts $chart,
    ) {}

    public function execute(
        Workspace $workspace,
        User $actor,
        array $data,
    ): FinancialAccount {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $actor,
            $data,
        ): FinancialAccount {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage(
                $lockedWorkspace,
                $tenant,
                $actor,
                true,
            );

            $name = trim((string) ($data['name'] ?? ''));
            $type = (string) ($data['type'] ?? '');
            $currency = strtoupper(trim((string) ($data['currency'] ?? '')));
            $branchId = isset($data['branch_id']) && $data['branch_id'] !== ''
                ? (int) $data['branch_id']
                : null;

            $this->authorization->assertCanAccessBranch(
                $lockedWorkspace,
                $tenant,
                $actor,
                $branchId,
            );

            if ($name === '' || mb_strlen($name) > 120) {
                throw ValidationException::withMessages([
                    'name' => 'نام حساب مالی معتبر نیست.',
                ]);
            }

            if (! in_array($type, FinancialAccount::TYPES, true)) {
                throw ValidationException::withMessages([
                    'type' => 'نوع حساب مالی معتبر نیست.',
                ]);
            }

            if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                throw ValidationException::withMessages([
                    'currency' => 'واحد پول حساب معتبر نیست.',
                ]);
            }

            if ($branchId !== null && $branchId < 1) {
                throw ValidationException::withMessages([
                    'branch_id' => 'شعبه انتخاب‌شده معتبر نیست.',
                ]);
            }

            if ($branchId !== null) {
                $branchExists = Branch::query()
                    ->where('workspace_id', $lockedWorkspace->getKey())
                    ->where('status', 'active')
                    ->whereKey($branchId)
                    ->lockForUpdate()
                    ->exists();

                if (! $branchExists) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'شعبه انتخاب‌شده فعال نیست یا متعلق به این فضای کاری نیست.',
                    ]);
                }
            }

            $sharedAccountId = null;
            if ($lockedWorkspace->isPersonal()) {
                if (! empty($data['shared_account_id'])) {
                    throw ValidationException::withMessages([
                        'shared_account_id' => 'حساب فضای شخصی نمی‌تواند به حساب دیگری پیوند داده شود.',
                    ]);
                }
            } elseif (! empty($data['shared_account_id'])) {
                $personalWorkspace = $tenant->personalWorkspace()->firstOrFail();
                $membership = DB::table('workspace_user')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $personalWorkspace->getKey())
                    ->where('user_id', $actor->getKey())
                    ->where('status', 'active')
                    ->first();
                if (! $membership || ! $this->authorization->canManage($personalWorkspace, $tenant, $actor)) {
                    throw ValidationException::withMessages([
                        'shared_account_id' => 'برای پیوند حساب کسب‌وکار، دسترسی مدیریت حساب‌های فضای شخصی لازم است.',
                    ]);
                }

                $sharedAccount = FinancialAccount::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $personalWorkspace->getKey())
                    ->whereNull('branch_id')
                    ->where('is_active', true)
                    ->whereKey((int) $data['shared_account_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $sharedAccount
                    || (int) $sharedAccount->shared_account_id !== (int) $sharedAccount->getKey()
                    || $sharedAccount->type !== $type
                    || $sharedAccount->currency !== $currency) {
                    throw ValidationException::withMessages([
                        'shared_account_id' => 'حساب مشترک باید حساب فعال فضای شخصی با نوع و ارز یکسان باشد.',
                    ]);
                }

                $sharedAccountId = (int) $sharedAccount->getKey();
            } elseif (! $lockedWorkspace->isPersonal()
                && filled($data['institution_name'] ?? null)
                && filled($data['reference_hint'] ?? null)) {
                $personalWorkspace = $tenant->personalWorkspace()
                    ->lockForUpdate()
                    ->first();
                $membership = $personalWorkspace
                    ? DB::table('workspace_user')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $personalWorkspace->getKey())
                        ->where('user_id', $actor->getKey())
                        ->where('status', 'active')
                        ->first()
                    : null;

                if ($personalWorkspace && $membership
                    && $this->authorization->canManage($personalWorkspace, $tenant, $actor)) {
                    $matches = FinancialAccount::query()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $personalWorkspace->getKey())
                        ->where('is_active', true)
                        ->where('type', $type)
                        ->where('currency', $currency)
                        ->whereRaw('LOWER(TRIM(institution_name)) = LOWER(TRIM(?))', [trim((string) $data['institution_name'])])
                        ->whereRaw('LOWER(TRIM(reference_hint)) = LOWER(TRIM(?))', [trim((string) $data['reference_hint'])])
                        ->lockForUpdate()
                        ->pluck('id');

                    if ($matches->count() === 1) {
                        $sharedAccountId = (int) $matches->first();
                    }
                }
            }

            $account = FinancialAccount::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $lockedWorkspace->getKey(),
                'branch_id' => $branchId,
                'shared_account_id' => $sharedAccountId,
                'name' => $name,
                'type' => $type,
                'currency' => $currency,
                'institution_name' => isset($data['institution_name'])
                    ? trim($data['institution_name'])
                    : null,
                'reference_hint' => isset($data['reference_hint'])
                    ? trim($data['reference_hint'])
                    : null,
                'is_active' => true,
            ]);

            if ($lockedWorkspace->isPersonal()) {
                // A personal account is the canonical identity reused by business aliases.
                $account->forceFill(['shared_account_id' => $account->getKey()])->save();
            }

            // Keep every newly created financial account mapped in the ledger chart.
            $this->chart->ensure($lockedWorkspace, $actor);

            $this->auditEvents->execute(
                $tenant,
                $lockedWorkspace,
                $actor,
                'financial.account.created',
                (int) $account->getKey(),
                [
                    'type' => $account->type,
                    'currency' => $account->currency,
                    'is_active' => $account->is_active,
                    'branch_scoped' => $account->branch_id !== null,
                ],
            );

            app(RecordPlatformIntelligenceEvent::class)->record(
                eventName: 'feature.used',
                userId: (int) $actor->getKey(),
                tenantId: (int) $tenant->getKey(),
                workspaceId: (int) $lockedWorkspace->getKey(),
                module: $lockedWorkspace->isPersonal() ? 'personal-finance' : 'workspace',
                properties: ['feature_key' => 'financial.account.create'],
            );

            return $account;
        });
    }
}

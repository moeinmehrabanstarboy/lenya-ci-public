<?php

namespace App\Services\Financial;

use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\LedgerLine;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateFinancialAccount
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly RecordAuditEvent $auditEvents,
    ) {}

    public function execute(
        Workspace $workspace,
        FinancialAccount $account,
        User $actor,
        array $data,
        ?string $expectedRevision = null,
    ): FinancialAccount {
        $tenant = $this->currentTenant->require();

        return DB::transaction(function () use (
            $tenant,
            $workspace,
            $account,
            $actor,
            $data,
            $expectedRevision,
        ): FinancialAccount {
            $lockedWorkspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorization->assertCanManage($lockedWorkspace, $tenant, $actor, true);

            $lockedAccount = FinancialAccount::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->whereKey($account->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($expectedRevision !== null
                && ! hash_equals($lockedAccount->revisionFingerprint(), $expectedRevision)) {
                throw ValidationException::withMessages([
                    'expected_revision' => 'حساب مالی پس از پیش‌نمایش تغییر کرده است؛ پیش‌نمایش جدید بگیرید.',
                ]);
            }

            $this->authorization->assertCanAccessBranch(
                $lockedWorkspace,
                $tenant,
                $actor,
                $lockedAccount->branch_id === null ? null : (int) $lockedAccount->branch_id,
            );

            $hasTransactions = LedgerLine::query()
                ->where('workspace_id', $lockedWorkspace->getKey())
                ->where('financial_account_id', $lockedAccount->getKey())
                ->exists();

            $name = trim((string) ($data['name'] ?? ''));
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
            $type = (string) ($data['type'] ?? '');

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

            if ($hasTransactions) {
                if ($currency !== $lockedAccount->currency) {
                    throw ValidationException::withMessages([
                        'currency' => 'پس از ثبت تراکنش، واحد پول حساب قابل تغییر نیست.',
                    ]);
                }

                if ($branchId !== $lockedAccount->branch_id) {
                    throw ValidationException::withMessages([
                        'branch_id' => 'پس از ثبت تراکنش، شعبه‌ی حساب قابل تغییر نیست.',
                    ]);
                }

                if ($type !== $lockedAccount->type) {
                    throw ValidationException::withMessages([
                        'type' => 'پس از ثبت تراکنش، نوع حساب قابل تغییر نیست.',
                    ]);
                }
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
                        'branch_id' => 'شعبه انتخاب‌شده فعال یا متعلق به این فضای کاری نیست.',
                    ]);
                }
            }

            $sharedAccountId = $lockedAccount->shared_account_id;
            if ($lockedWorkspace->isPersonal()) {
                $sharedAccountId = (int) $lockedAccount->getKey();
            } elseif (array_key_exists('shared_account_id', $data)) {
                $submittedSharedAccountId = $data['shared_account_id'] !== null && $data['shared_account_id'] !== ''
                    ? (int) $data['shared_account_id']
                    : null;
                $currentSharedAccountId = $lockedAccount->shared_account_id !== null
                    ? (int) $lockedAccount->shared_account_id
                    : null;

                if ($submittedSharedAccountId !== $currentSharedAccountId) {
                    $personalWorkspace = $tenant->personalWorkspace()->firstOrFail();
                    $membership = DB::table('workspace_user')
                        ->where('tenant_id', $tenant->getKey())
                        ->where('workspace_id', $personalWorkspace->getKey())
                        ->where('user_id', $actor->getKey())
                        ->where('status', 'active')
                        ->first();

                    if (! $membership || ! $this->authorization->canManage($personalWorkspace, $tenant, $actor)) {
                        throw ValidationException::withMessages([
                            'shared_account_id' => 'برای تغییر پیوند حساب کسب‌وکار، دسترسی مدیریت حساب‌های فضای شخصی لازم است.',
                        ]);
                    }

                    if ($submittedSharedAccountId !== null) {
                        $sharedAccount = FinancialAccount::query()
                            ->where('tenant_id', $tenant->getKey())
                            ->where('workspace_id', $personalWorkspace->getKey())
                            ->whereNull('branch_id')
                            ->where('is_active', true)
                            ->whereKey($submittedSharedAccountId)
                            ->lockForUpdate()
                            ->first();

                        if (! $sharedAccount
                            || (int) $sharedAccount->shared_account_id !== (int) $sharedAccount->getKey()
                            || $sharedAccount->type !== $type
                            || $sharedAccount->currency !== $currency) {
                            throw ValidationException::withMessages([
                                'shared_account_id' => 'حساب شخصی انتخاب‌شده باید فعال باشد و نوع و ارز آن با حساب کسب‌وکار یکسان باشد.',
                            ]);
                        }
                    }

                    $sharedAccountId = $submittedSharedAccountId;
                }
            }

            if ($sharedAccountId !== null) {
                $personalWorkspace = $tenant->personalWorkspace()->firstOrFail();
                $canonicalAccount = FinancialAccount::query()
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $personalWorkspace->getKey())
                    ->whereNull('branch_id')
                    ->whereKey($sharedAccountId)
                    ->lockForUpdate()
                    ->first();

                if (! $canonicalAccount
                    || (int) $canonicalAccount->shared_account_id !== (int) $canonicalAccount->getKey()
                    || $canonicalAccount->type !== $type
                    || $canonicalAccount->currency !== $currency) {
                    throw ValidationException::withMessages([
                        'shared_account_id' => 'حساب پیوندخورده باید حساب اصلی فضای شخصی با نوع و واحد پول یکسان باشد.',
                    ]);
                }
            }

            $before = [
                'type' => $lockedAccount->type,
                'currency' => $lockedAccount->currency,
                'is_active' => $lockedAccount->is_active,
                'branch_scoped' => $lockedAccount->branch_id !== null,
            ];

            $lockedAccount->fill([
                'name' => $name,
                'type' => $type,
                'currency' => $currency,
                'branch_id' => $branchId,
                'shared_account_id' => $sharedAccountId,
                'institution_name' => isset($data['institution_name'])
                    ? trim((string) $data['institution_name'])
                    : null,
                'reference_hint' => isset($data['reference_hint'])
                    ? trim((string) $data['reference_hint'])
                    : null,
            ]);
            $changedFields = array_keys($lockedAccount->getDirty());
            $lockedAccount->save();
            $lockedAccount->refresh();

            if ($changedFields !== []) {
                $this->auditEvents->execute(
                    $tenant,
                    $lockedWorkspace,
                    $actor,
                    'financial.account.updated',
                    (int) $lockedAccount->getKey(),
                    [
                        'before' => $before,
                        'after' => [
                            'type' => $lockedAccount->type,
                            'currency' => $lockedAccount->currency,
                            'is_active' => $lockedAccount->is_active,
                            'branch_scoped' => $lockedAccount->branch_id !== null,
                        ],
                        'changed_fields' => $changedFields,
                    ],
                );
            }

            return $lockedAccount;
        });
    }
}

<?php

namespace App\Services\Rental;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\ChartOfAccounts;
use App\Services\Financial\PostFinancialJournalEntry;
use App\Support\Financial\CurrencyPolicy;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RentalFinancialService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly ChartOfAccounts $chart,
        private readonly PostFinancialJournalEntry $journals,
        private readonly CurrencyPolicy $currencyPolicy,
    ) {}

    public function postDeposit(
        Workspace $workspace,
        User $actor,
        int $branchId,
        int $financialAccountId,
        string $amount,
        string $currency,
        int $contractId,
        string $idempotencyKey,
    ): int {
        return DB::transaction(function () use (
            $workspace, $actor, $branchId, $financialAccountId, $amount,
            $currency, $contractId, $idempotencyKey,
        ): int {
            [$tenant, $organization] = $this->financialContext($workspace, $actor, $branchId, $currency);
            $account = $this->financialAccount($workspace, $tenant, $actor, $branchId, $financialAccountId, $currency);
            $cashChartId = $this->financialAccountChartId($workspace, $actor, $tenant, $account);
            $depositChartId = $this->chartAccountId($workspace, $actor, $tenant, '2200');
            $normalized = $this->normalize($amount, $organization);

            $this->assertPositive($normalized, 'deposit_amount');

            return $this->journals->execute($workspace, $actor, [
                'branch_id' => $branchId,
                'currency' => $currency,
                'description' => 'دریافت سپرده تضمین قرارداد اجاره '.$contractId,
                'source_type' => 'rental_contract_deposit',
                'source_id' => $contractId,
                'idempotency_key' => $idempotencyKey,
                'lines' => [
                    ['chart_account_id' => $cashChartId, 'side' => 'debit', 'amount' => $normalized],
                    ['chart_account_id' => $depositChartId, 'side' => 'credit', 'amount' => $normalized],
                ],
            ]);
        });
    }

    public function postReturnSettlement(
        Workspace $workspace,
        User $actor,
        int $branchId,
        int $contractId,
        string $depositApplied,
        string $outstanding,
        string $rentAmount,
        string $penaltyAndDamage,
        string $currency,
        string $idempotencyKey,
    ): int {
        return DB::transaction(function () use (
            $workspace, $actor, $branchId, $contractId, $depositApplied,
            $outstanding, $rentAmount, $penaltyAndDamage, $currency, $idempotencyKey,
        ): int {
            [$tenant, $organization] = $this->financialContext($workspace, $actor, $branchId, $currency);
            $depositApplied = $this->normalize($depositApplied, $organization);
            $outstanding = $this->normalize($outstanding, $organization);
            $rentAmount = $this->normalize($rentAmount, $organization);
            $penaltyAndDamage = $this->normalize($penaltyAndDamage, $organization);

            $lines = [];
            $depositChartId = $this->chartAccountId($workspace, $actor, $tenant, '2200');
            $receivableChartId = $this->chartAccountId($workspace, $actor, $tenant, '1100');
            $rentIncomeChartId = $this->chartAccountId($workspace, $actor, $tenant, '4200');
            $penaltyChartId = $this->chartAccountId($workspace, $actor, $tenant, '4100');

            if (Decimal::compare($depositApplied, '0') > 0) {
                $lines[] = ['chart_account_id' => $depositChartId, 'side' => 'debit', 'amount' => $depositApplied];
            }
            if (Decimal::compare($outstanding, '0') > 0) {
                $lines[] = ['chart_account_id' => $receivableChartId, 'side' => 'debit', 'amount' => $outstanding];
            }
            if (Decimal::compare($rentAmount, '0') > 0) {
                $lines[] = ['chart_account_id' => $rentIncomeChartId, 'side' => 'credit', 'amount' => $rentAmount];
            }
            if (Decimal::compare($penaltyAndDamage, '0') > 0) {
                $lines[] = ['chart_account_id' => $penaltyChartId, 'side' => 'credit', 'amount' => $penaltyAndDamage];
            }

            return $this->journals->execute($workspace, $actor, [
                'branch_id' => $branchId,
                'currency' => $currency,
                'description' => 'تسویه درآمد و بدهی قرارداد اجاره '.$contractId,
                'source_type' => 'rental_contract_return',
                'source_id' => $contractId,
                'idempotency_key' => $idempotencyKey,
                'lines' => $lines,
            ]);
        });
    }

    public function postDepositRefund(
        Workspace $workspace,
        User $actor,
        int $branchId,
        int $financialAccountId,
        int $contractId,
        string $amount,
        string $currency,
        string $idempotencyKey,
    ): int {
        return DB::transaction(function () use (
            $workspace, $actor, $branchId, $financialAccountId,
            $contractId, $amount, $currency, $idempotencyKey,
        ): int {
            [$tenant, $organization] = $this->financialContext($workspace, $actor, $branchId, $currency);
            $account = $this->financialAccount($workspace, $tenant, $actor, $branchId, $financialAccountId, $currency);
            $cashChartId = $this->financialAccountChartId($workspace, $actor, $tenant, $account);
            $depositChartId = $this->chartAccountId($workspace, $actor, $tenant, '2200');
            $normalized = $this->normalize($amount, $organization);
            $this->assertPositive($normalized, 'amount');

            return $this->journals->execute($workspace, $actor, [
                'branch_id' => $branchId,
                'currency' => $currency,
                'description' => 'استرداد سپرده قرارداد اجاره '.$contractId,
                'source_type' => 'rental_contract_refund',
                'source_id' => $contractId,
                'idempotency_key' => $idempotencyKey,
                'lines' => [
                    ['chart_account_id' => $depositChartId, 'side' => 'debit', 'amount' => $normalized],
                    ['chart_account_id' => $cashChartId, 'side' => 'credit', 'amount' => $normalized],
                ],
            ]);
        });
    }

    public function postBalancePayment(
        Workspace $workspace,
        User $actor,
        int $branchId,
        int $financialAccountId,
        int $contractId,
        string $amount,
        string $currency,
        string $idempotencyKey,
    ): int {
        return DB::transaction(function () use (
            $workspace, $actor, $branchId, $financialAccountId,
            $contractId, $amount, $currency, $idempotencyKey,
        ): int {
            [$tenant, $organization] = $this->financialContext($workspace, $actor, $branchId, $currency);
            $account = $this->financialAccount($workspace, $tenant, $actor, $branchId, $financialAccountId, $currency);
            $cashChartId = $this->financialAccountChartId($workspace, $actor, $tenant, $account);
            $receivableChartId = $this->chartAccountId($workspace, $actor, $tenant, '1100');
            $normalized = $this->normalize($amount, $organization);
            $this->assertPositive($normalized, 'amount');

            return $this->journals->execute($workspace, $actor, [
                'branch_id' => $branchId,
                'currency' => $currency,
                'description' => 'دریافت مانده قرارداد اجاره '.$contractId,
                'source_type' => 'rental_contract_payment',
                'source_id' => $contractId,
                'idempotency_key' => $idempotencyKey,
                'lines' => [
                    ['chart_account_id' => $cashChartId, 'side' => 'debit', 'amount' => $normalized],
                    ['chart_account_id' => $receivableChartId, 'side' => 'credit', 'amount' => $normalized],
                ],
            ]);
        });
    }

    /** @return array{0: \App\Models\Tenant, 1: object} */
    private function financialContext(Workspace $workspace, User $actor, int $branchId, string $currency): array
    {
        $tenant = $this->currentTenant->require();
        $this->authorization->assertCanManage($workspace, $tenant, $actor, true);
        $this->authorization->assertCanAccessBranch($workspace, $tenant, $actor, $branchId);

        $organization = DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->lockForUpdate()
            ->first(['currency', 'currency_precision', 'rounding_mode', 'status']);

        if (! $organization || $organization->status !== 'active') {
            throw ValidationException::withMessages(['workspace' => 'سازمان برای ثبت عملیات مالی فعال نیست.']);
        }

        $expectedCurrency = $this->currencyPolicy->assertCurrency((string) $organization->currency);
        if ($this->currencyPolicy->assertCurrency($currency) !== $expectedCurrency) {
            throw ValidationException::withMessages(['currency' => 'ارز قرارداد باید با ارز مبنای سازمان یکسان باشد.']);
        }

        return [$tenant, $organization];
    }

    private function financialAccount(
        Workspace $workspace,
        \App\Models\Tenant $tenant,
        User $actor,
        int $branchId,
        int $accountId,
        string $currency,
    ): object {
        $account = DB::table('financial_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $accountId)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first(['id', 'branch_id', 'currency']);

        if (! $account) {
            throw ValidationException::withMessages(['financial_account_id' => 'حساب مالی فعال در این فضای کاری پیدا نشد.']);
        }

        if (strtoupper((string) $account->currency) !== strtoupper($currency)) {
            throw ValidationException::withMessages(['financial_account_id' => 'ارز حساب مالی با قرارداد یکسان نیست.']);
        }

        if ($account->branch_id !== null && (int) $account->branch_id !== $branchId) {
            throw ValidationException::withMessages(['financial_account_id' => 'حساب مالی متعلق به شعبه دیگری است.']);
        }

        $scope = $this->authorization->branchScope($workspace, $tenant, $actor);
        if ($scope !== null && (int) ($account->branch_id ?? 0) !== $branchId) {
            throw ValidationException::withMessages(['financial_account_id' => 'کاربر شعبه‌ای فقط می‌تواند از حساب مالی همان شعبه استفاده کند.']);
        }

        return $account;
    }

    private function financialAccountChartId(Workspace $workspace, User $actor, \App\Models\Tenant $tenant, object $account): int
    {
        $this->chart->ensure($workspace, $actor);
        $id = $this->chart->idForFinancialAccount(
            (int) $tenant->getKey(),
            (int) $workspace->getKey(),
            (int) $account->id,
        );

        if ($id < 1) {
            throw ValidationException::withMessages(['financial_account_id' => 'حساب مالی به کدینگ دفترکل متصل نیست.']);
        }

        return $id;
    }

    private function chartAccountId(Workspace $workspace, User $actor, \App\Models\Tenant $tenant, string $code): int
    {
        $this->chart->ensure($workspace, $actor);
        $id = $this->chart->idForCode((int) $tenant->getKey(), (int) $workspace->getKey(), $code);

        if ($id < 1) {
            throw ValidationException::withMessages(['chart_account_id' => 'سرفصل موردنیاز در کدینگ مالی وجود ندارد.']);
        }

        return $id;
    }

    private function normalize(string $amount, object $organization): string
    {
        return $this->currencyPolicy->normalize(
            $amount,
            (int) $organization->currency_precision,
            (string) $organization->rounding_mode,
        );
    }

    private function assertPositive(string $amount, string $field): void
    {
        if (Decimal::compare($amount, '0') <= 0) {
            throw ValidationException::withMessages([$field => 'مبلغ باید بیشتر از صفر باشد.']);
        }
    }
}

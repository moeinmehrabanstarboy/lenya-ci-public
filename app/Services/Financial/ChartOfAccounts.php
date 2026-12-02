<?php

namespace App\Services\Financial;

use App\Models\FinancialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

class ChartOfAccounts
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
    ) {
    }

    public function ensure(Workspace $workspace, User $actor): array
    {
        $tenant = $this->currentTenant->require();
        $this->authorization->assertCanManage($workspace, $tenant, $actor);

        return DB::transaction(function () use ($workspace, $actor, $tenant): array {
            $definitions = [
                ['code' => '1100', 'name' => 'حساب‌های دریافتنی', 'account_type' => 'asset', 'normal_side' => 'debit'],
                ['code' => '1200', 'name' => 'موجودی کالا', 'account_type' => 'asset', 'normal_side' => 'debit'],
                ['code' => '1300', 'name' => 'سایر دارایی‌های جاری', 'account_type' => 'asset', 'normal_side' => 'debit'],
                ['code' => '1500', 'name' => 'دارایی‌های ثابت', 'account_type' => 'asset', 'normal_side' => 'debit'],
                ['code' => '2000', 'name' => 'حساب‌های پرداختنی', 'account_type' => 'liability', 'normal_side' => 'credit'],
                ['code' => '2100', 'name' => 'سایر بدهی‌ها', 'account_type' => 'liability', 'normal_side' => 'credit'],
                ['code' => '3000', 'name' => 'حقوق مالکانه', 'account_type' => 'equity', 'normal_side' => 'credit'],
                ['code' => '4000', 'name' => 'درآمد فروش', 'account_type' => 'income', 'normal_side' => 'credit'],
                ['code' => '5000', 'name' => 'بهای تمام‌شده کالا', 'account_type' => 'expense', 'normal_side' => 'debit'],
                ['code' => '6000', 'name' => 'هزینه‌های عملیاتی', 'account_type' => 'expense', 'normal_side' => 'debit'],
                ['code' => '7000', 'name' => 'سود تسعیر ارز', 'account_type' => 'income', 'normal_side' => 'credit'],
                ['code' => '7100', 'name' => 'زیان تسعیر ارز', 'account_type' => 'expense', 'normal_side' => 'debit'],
            ];

            foreach ($definitions as $definition) {
                DB::table('financial_chart_accounts')->insertOrIgnore([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    ...$definition,
                    'parent_account_id' => null,
                    'financial_account_id' => null,
                    'is_system' => true,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $financialAccounts = FinancialAccount::query()
                ->where('workspace_id', $workspace->getKey())
                ->orderBy('id')
                ->get();

            foreach ($financialAccounts as $financialAccount) {
                $code = '10'.str_pad((string) $financialAccount->getKey(), 8, '0', STR_PAD_LEFT);
                DB::table('financial_chart_accounts')->insertOrIgnore([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'financial_account_id' => $financialAccount->getKey(),
                    'parent_account_id' => null,
                    'code' => $code,
                    'name' => $financialAccount->name,
                    'account_type' => 'asset',
                    'normal_side' => 'debit',
                    'is_system' => false,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $categories = DB::table('financial_categories')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereIn('type', ['income', 'expense'])
                ->orderBy('id')
                ->get(['id', 'type', 'name']);

            foreach ($categories as $category) {
                $prefix = $category->type === 'income' ? 'I-' : 'E-';
                DB::table('financial_chart_accounts')->insertOrIgnore([
                    'tenant_id' => $tenant->getKey(),
                    'workspace_id' => $workspace->getKey(),
                    'financial_account_id' => null,
                    'financial_category_id' => $category->id,
                    'parent_account_id' => null,
                    'code' => $prefix.$category->id,
                    'name' => $category->name,
                    'account_type' => $category->type,
                    'normal_side' => $category->type === 'income' ? 'credit' : 'debit',
                    'is_system' => false,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $financialAccountMap = DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereNotNull('financial_account_id')
                ->pluck('id', 'financial_account_id')
                ->all();

            $financialCategoryMap = DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereNotNull('financial_category_id')
                ->pluck('id', 'financial_category_id')
                ->all();

            DB::table('ledger_lines')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->whereNull('chart_account_id')
                ->orderBy('id')
                ->chunkById(500, function ($lines) use ($tenant, $workspace, $financialAccountMap, $financialCategoryMap): void {
                    foreach ($lines as $line) {
                        $chartAccountId = $line->financial_account_id !== null
                            ? ($financialAccountMap[(int) $line->financial_account_id] ?? null)
                            : ($line->category_id !== null ? ($financialCategoryMap[(int) $line->category_id] ?? null) : null);

                        if ($chartAccountId !== null) {
                            DB::table('ledger_lines')
                                ->where('tenant_id', $tenant->getKey())
                                ->where('workspace_id', $workspace->getKey())
                                ->where('id', $line->id)
                                ->whereNull('chart_account_id')
                                ->update(['chart_account_id' => $chartAccountId]);
                        }
                    }
                }, 'id');

            return DB::table('financial_chart_accounts')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('is_active', true)
                ->orderBy('code')
                ->get()
                ->all();
        });
    }

    public function idForCode(int $tenantId, int $workspaceId, string $code): int
    {
        return (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('code', $code)
            ->where('is_active', true)
            ->value('id');
    }

    public function idForFinancialAccount(int $tenantId, int $workspaceId, int $financialAccountId): int
    {
        return (int) DB::table('financial_chart_accounts')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspaceId)
            ->where('financial_account_id', $financialAccountId)
            ->where('is_active', true)
            ->value('id');
    }
}

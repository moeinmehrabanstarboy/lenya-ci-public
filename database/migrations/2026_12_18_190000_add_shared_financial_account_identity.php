<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_accounts', function (Blueprint $table): void {
            $table->unsignedBigInteger('shared_account_id')->nullable()->after('branch_id');
            $table->index(
                ['tenant_id', 'workspace_id', 'shared_account_id', 'branch_id'],
                'financial_accounts_shared_scope_index',
            );
            $table->foreign('shared_account_id', 'financial_accounts_shared_account_fk')
                ->references('id')
                ->on('financial_accounts')
                ->restrictOnDelete();
        });

        $personalAccounts = DB::table('financial_accounts as accounts')
            ->join('workspaces', function ($join): void {
                $join->on('workspaces.tenant_id', '=', 'accounts.tenant_id')
                    ->on('workspaces.id', '=', 'accounts.workspace_id');
            })
            ->where('workspaces.type', 'personal')
            ->get(['accounts.id']);

        foreach ($personalAccounts as $account) {
            DB::table('financial_accounts')
                ->where('id', $account->id)
                ->whereNull('shared_account_id')
                ->update(['shared_account_id' => $account->id]);
        }

        // Link legacy business rows only when one exact personal account matches.
        // Ambiguous and incomplete records stay separate for explicit review.
        $businessAccounts = DB::table('financial_accounts as accounts')
            ->join('workspaces as source_workspace', function ($join): void {
                $join->on('source_workspace.tenant_id', '=', 'accounts.tenant_id')
                    ->on('source_workspace.id', '=', 'accounts.workspace_id');
            })
            ->where('source_workspace.type', 'business')
            ->whereNotNull('accounts.institution_name')
            ->whereRaw("TRIM(accounts.institution_name) <> ''")
            ->whereNotNull('accounts.reference_hint')
            ->whereRaw("TRIM(accounts.reference_hint) <> ''")
            ->whereNull('accounts.shared_account_id')
            ->get([
                'accounts.id',
                'accounts.tenant_id',
                'accounts.type',
                'accounts.currency',
                'accounts.institution_name',
                'accounts.reference_hint',
            ]);

        foreach ($businessAccounts as $businessAccount) {
            $matches = DB::table('financial_accounts as masters')
                ->join('workspaces as personal_workspace', function ($join): void {
                    $join->on('personal_workspace.tenant_id', '=', 'masters.tenant_id')
                        ->on('personal_workspace.id', '=', 'masters.workspace_id');
                })
                ->where('masters.tenant_id', $businessAccount->tenant_id)
                ->where('personal_workspace.type', 'personal')
                ->where('masters.type', $businessAccount->type)
                ->where('masters.currency', $businessAccount->currency)
                ->whereRaw('LOWER(TRIM(masters.institution_name)) = LOWER(TRIM(?))', [$businessAccount->institution_name])
                ->whereRaw('LOWER(TRIM(masters.reference_hint)) = LOWER(TRIM(?))', [$businessAccount->reference_hint])
                ->pluck('masters.id');

            if ($matches->count() === 1) {
                DB::table('financial_accounts')
                    ->where('id', $businessAccount->id)
                    ->whereNull('shared_account_id')
                    ->update(['shared_account_id' => $matches->first()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('financial_accounts', function (Blueprint $table): void {
            $table->dropForeign('financial_accounts_shared_account_fk');
            $table->dropIndex('financial_accounts_shared_scope_index');
            $table->dropColumn('shared_account_id');
        });
    }
};

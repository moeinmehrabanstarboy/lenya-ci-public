<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_supplier_settlements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('supplier_party_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->char('currency', 3);
            $table->decimal('exchange_rate', 20, 4);
            $table->decimal('total_amount', 20, 4);
            $table->decimal('base_total', 20, 4);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamp('paid_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_supplier_settlements_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'supplier_party_id'], 'fin_supplier_settlements_supplier_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_supplier_settlements_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'fin_supplier_settlements_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'fin_supplier_settlements_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_supplier_settlements_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_supplier_settlements_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'supplier_party_id', 'paid_at'], 'fin_supplier_settlements_supplier_date_index');
        });

        Schema::table('financial_payable_payments', function (Blueprint $table): void {
            $table->unsignedBigInteger('settlement_id')->nullable()->after('payable_id');
            $table->foreign(['tenant_id', 'workspace_id', 'settlement_id'], 'fin_payable_payments_settlement_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_supplier_settlements')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'settlement_id'], 'fin_payable_payments_settlement_index');
        });
    }

    public function down(): void
    {
        if (DB::table('financial_supplier_settlements')->exists()) {
            throw new RuntimeException('Supplier settlements exist; reverse them before rolling back their payment links.');
        }

        Schema::table('financial_payable_payments', function (Blueprint $table): void {
            $table->dropForeign('fin_payable_payments_settlement_fk');
            $table->dropIndex('fin_payable_payments_settlement_index');
            $table->dropColumn('settlement_id');
        });

        Schema::dropIfExists('financial_supplier_settlements');
    }
};

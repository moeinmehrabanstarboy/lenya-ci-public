<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_payables', function (Blueprint $table): void {
            $table->decimal('credited_amount', 20, 4)->default(0)->after('paid_amount');
        });

        Schema::create('financial_supplier_credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('purchase_return_id');
            $table->unsignedBigInteger('purchase_order_id');
            $table->unsignedBigInteger('supplier_party_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->char('currency', 3);
            $table->decimal('total_amount', 20, 4);
            $table->decimal('base_total', 20, 4);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('credited_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_supplier_credit_notes_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'purchase_return_id'], 'fin_supplier_credit_notes_return_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_returns')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'purchase_order_id'], 'fin_supplier_credit_notes_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'supplier_party_id'], 'fin_supplier_credit_notes_supplier_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_supplier_credit_notes_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'fin_supplier_credit_notes_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_supplier_credit_notes_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'purchase_return_id'], 'fin_supplier_credit_notes_return_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_supplier_credit_notes_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'supplier_party_id', 'credited_at'], 'fin_supplier_credit_notes_supplier_date_index');
        });

        Schema::create('financial_supplier_credit_note_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('credit_note_id');
            $table->unsignedBigInteger('payable_id');
            $table->decimal('amount', 20, 4);
            $table->decimal('base_amount', 20, 4);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'credit_note_id'], 'fin_supplier_credit_alloc_note_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_supplier_credit_notes')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'payable_id'], 'fin_supplier_credit_alloc_payable_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_payables')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'credit_note_id', 'payable_id'], 'fin_supplier_credit_alloc_unique');
            $table->index(['tenant_id', 'workspace_id', 'payable_id'], 'fin_supplier_credit_alloc_payable_index');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('financial_supplier_credit_notes')
            && DB::table('financial_supplier_credit_notes')->exists()) {
            throw new RuntimeException(
                'Supplier credit notes are immutable accounting history and cannot be rolled back destructively.',
            );
        }

        Schema::dropIfExists('financial_supplier_credit_note_allocations');
        Schema::dropIfExists('financial_supplier_credit_notes');

        Schema::table('financial_payables', function (Blueprint $table): void {
            $table->dropColumn('credited_amount');
        });
    }
};

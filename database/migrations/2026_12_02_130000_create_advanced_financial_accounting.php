<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            if (! Schema::hasColumn('organizations', 'currency_precision')) {
                $table->unsignedTinyInteger('currency_precision')->default(2);
            }
            if (! Schema::hasColumn('organizations', 'rounding_mode')) {
                $table->string('rounding_mode', 16)->default('half_up');
            }
        });

        DB::table('organizations')->where('currency', 'IRR')->update(['currency_precision' => 0]);
        DB::table('organizations')->whereIn('currency', ['JPY', 'KRW', 'CLP', 'VND'])->update(['currency_precision' => 0]);
        DB::table('organizations')->whereIn('currency', ['BHD', 'KWD', 'OMR', 'JOD', 'TND'])->update(['currency_precision' => 3]);

        Schema::create('financial_chart_accounts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('parent_account_id')->nullable();
            $table->unsignedBigInteger('financial_account_id')->nullable();
            $table->string('code', 40);
            $table->string('name', 140);
            $table->string('account_type', 20);
            $table->string('normal_side', 6);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_chart_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'parent_account_id'], 'fin_chart_parent_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_chart_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'fin_chart_cash_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_chart_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'code'], 'fin_chart_code_unique');
            $table->unique(['tenant_id', 'workspace_id', 'financial_account_id'], 'fin_chart_cash_mapping_unique');
            $table->index(['tenant_id', 'workspace_id', 'account_type', 'is_active'], 'fin_chart_type_status_index');
        });

        Schema::create('financial_journal_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('journal_number', 64);
            $table->string('source_type', 48)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('description', 255);
            $table->char('currency', 3);
            $table->decimal('total_debit', 20, 4);
            $table->decimal('total_credit', 20, 4);
            $table->timestamp('occurred_at');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_journal_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_journal_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_journal_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'journal_number'], 'fin_journal_number_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_journal_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'occurred_at'], 'fin_journal_date_index');
            $table->index(['tenant_id', 'workspace_id', 'source_type', 'source_id'], 'fin_journal_source_index');
        });

        Schema::create('financial_journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->unsignedBigInteger('chart_account_id');
            $table->unsignedTinyInteger('line_number');
            $table->string('side', 6);
            $table->decimal('amount', 20, 4);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'fin_journal_lines_entry_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_journal_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'chart_account_id'], 'fin_journal_lines_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_chart_accounts')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'journal_entry_id', 'line_number'], 'fin_journal_line_number_unique');
            $table->index(['tenant_id', 'workspace_id', 'chart_account_id'], 'fin_journal_line_account_index');
        });

        Schema::create('financial_payables', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('supplier_party_id');
            $table->unsignedBigInteger('purchase_order_id');
            $table->unsignedBigInteger('purchase_receipt_id');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->string('document_number', 64);
            $table->date('issue_date');
            $table->date('due_date');
            $table->char('currency', 3);
            $table->decimal('exchange_rate', 20, 4)->nullable();
            $table->decimal('total_amount', 20, 4);
            $table->decimal('base_total', 20, 4)->default(0);
            $table->decimal('paid_amount', 20, 4)->default(0);
            $table->string('status', 20)->default('draft');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_payables_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_payables_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'supplier_party_id'], 'fin_payables_supplier_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'purchase_order_id'], 'fin_payables_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'purchase_receipt_id'], 'fin_payables_receipt_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_receipts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'fin_payables_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_journal_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_payables_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'purchase_receipt_id'], 'fin_payables_receipt_unique');
            $table->unique(['tenant_id', 'workspace_id', 'document_number'], 'fin_payables_number_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_payables_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'due_date'], 'fin_payables_due_index');
        });

        Schema::create('financial_payable_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('payable_id');
            $table->unsignedBigInteger('purchase_receipt_item_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('description', 180);
            $table->decimal('quantity', 20, 4);
            $table->decimal('unit_price', 20, 4);
            $table->decimal('total_amount', 20, 4);
            $table->boolean('is_inventory')->default(false);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'payable_id'], 'fin_payable_items_doc_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_payables')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'purchase_receipt_item_id'], 'fin_payable_items_receipt_item_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_receipt_items')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'fin_payable_items_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'payable_id'], 'fin_payable_items_doc_index');
        });

        Schema::create('financial_payable_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('payable_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->decimal('amount', 20, 4);
            $table->decimal('base_amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamp('paid_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'payable_id'], 'fin_payable_payments_doc_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_payables')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'fin_payable_payments_cash_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'fin_payable_payments_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_journal_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_payable_payments_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'payable_id', 'paid_at'], 'fin_payable_payments_date_index');
        });

        Schema::create('financial_receivables', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('customer_party_id')->nullable();
            $table->unsignedBigInteger('sale_order_id');
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->string('document_number', 64);
            $table->date('issue_date');
            $table->date('due_date');
            $table->char('currency', 3);
            $table->decimal('exchange_rate', 20, 4)->nullable();
            $table->decimal('total_amount', 20, 4);
            $table->decimal('base_total', 20, 4)->default(0);
            $table->decimal('received_amount', 20, 4)->default(0);
            $table->string('status', 20)->default('draft');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_receivables_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_receivables_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'customer_party_id'], 'fin_receivables_customer_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'sale_order_id'], 'fin_receivables_sale_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_sales_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'fin_receivables_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_journal_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_receivables_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'sale_order_id'], 'fin_receivables_sale_unique');
            $table->unique(['tenant_id', 'workspace_id', 'document_number'], 'fin_receivables_number_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_receivables_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'due_date'], 'fin_receivables_due_index');
        });

        Schema::create('financial_receivable_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('receivable_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->decimal('amount', 20, 4);
            $table->decimal('base_amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamp('received_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'receivable_id'], 'fin_receivable_payments_doc_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_receivables')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'fin_receivable_payments_cash_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'fin_receivable_payments_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_journal_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_receivable_payments_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'receivable_id', 'received_at'], 'fin_receivable_payments_date_index');
        });

        Schema::create('financial_bank_imports', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->string('file_name', 180);
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedInteger('imported_count')->default(0);
            $table->unsignedInteger('duplicate_count')->default(0);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('imported_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_bank_imports_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'fin_bank_imports_cash_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_bank_imports_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'imported_at'], 'fin_bank_imports_date_index');
        });

        Schema::create('financial_bank_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('import_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('matched_ledger_entry_id')->nullable();
            $table->date('transaction_date');
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('description', 255)->nullable();
            $table->string('external_reference', 120)->nullable();
            $table->char('fingerprint', 64);
            $table->string('status', 16)->default('unmatched');
            $table->unsignedBigInteger('matched_by')->nullable();
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'import_id'], 'fin_bank_tx_import_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_bank_imports')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'fin_bank_tx_cash_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'matched_ledger_entry_id'], 'fin_bank_tx_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('matched_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'fingerprint'], 'fin_bank_tx_fingerprint_unique');
            $table->unique(['tenant_id', 'workspace_id', 'matched_ledger_entry_id'], 'fin_bank_tx_ledger_unique');
            $table->index(['tenant_id', 'workspace_id', 'financial_account_id', 'transaction_date'], 'fin_bank_tx_account_date_index');
            $table->index(['tenant_id', 'workspace_id', 'status'], 'fin_bank_tx_status_index');
        });

        Schema::create('financial_balance_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('counter_chart_account_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->string('kind', 12);
            $table->string('name', 180);
            $table->string('reference', 100)->nullable();
            $table->char('currency', 3);
            $table->decimal('amount', 20, 4);
            $table->date('effective_date');
            $table->string('status', 16)->default('active');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_balance_items_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_balance_items_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'account_id'], 'fin_balance_items_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_chart_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'counter_chart_account_id'], 'fin_balance_items_counter_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_chart_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'fin_balance_items_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_journal_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_balance_items_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'kind', 'status'], 'fin_balance_items_kind_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_balance_items');
        Schema::dropIfExists('financial_bank_transactions');
        Schema::dropIfExists('financial_bank_imports');
        Schema::dropIfExists('financial_receivable_payments');
        Schema::dropIfExists('financial_receivables');
        Schema::dropIfExists('financial_payable_payments');
        Schema::dropIfExists('financial_payable_items');
        Schema::dropIfExists('financial_payables');
        Schema::dropIfExists('financial_journal_lines');
        Schema::dropIfExists('financial_journal_entries');
        Schema::dropIfExists('financial_chart_accounts');

        Schema::table('organizations', function (Blueprint $table): void {
            if (Schema::hasColumn('organizations', 'rounding_mode')) {
                $table->dropColumn('rounding_mode');
            }
            if (Schema::hasColumn('organizations', 'currency_precision')) {
                $table->dropColumn('currency_precision');
            }
        });
    }
};

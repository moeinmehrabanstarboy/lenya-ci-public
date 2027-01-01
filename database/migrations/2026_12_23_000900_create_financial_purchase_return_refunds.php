<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_purchase_return_refunds', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('purchase_return_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->char('currency', 3);
            $table->char('account_currency', 3);
            $table->decimal('amount', 20, 4);
            $table->decimal('base_amount', 20, 4);
            $table->decimal('inventory_cost', 20, 4);
            $table->decimal('purchase_price_variance', 20, 4);
            $table->string('reason', 180);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_purchase_refund_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_purchase_refund_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'purchase_return_id'], 'fin_purchase_refund_return_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_returns')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'fin_purchase_refund_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'fin_purchase_refund_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_purchase_refund_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'purchase_return_id'], 'fin_purchase_refund_return_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_purchase_refund_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'financial_account_id', 'created_at'], 'fin_purchase_refund_account_date_index');
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_purchase_return_refunds_no_update
BEFORE UPDATE ON financial_purchase_return_refunds
BEGIN
    SELECT RAISE(ABORT, 'financial purchase return refunds are immutable');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_purchase_return_refunds_no_delete
BEFORE DELETE ON financial_purchase_return_refunds
BEGIN
    SELECT RAISE(ABORT, 'financial purchase return refunds are immutable');
END;
SQL);
        } elseif (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_purchase_return_refunds_no_update
BEFORE UPDATE ON financial_purchase_return_refunds
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'financial purchase return refunds are immutable'
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_purchase_return_refunds_no_delete
BEFORE DELETE ON financial_purchase_return_refunds
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'financial purchase return refunds are immutable'
SQL);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('financial_purchase_return_refunds')
            && DB::table('financial_purchase_return_refunds')->exists()) {
            throw new RuntimeException(
                'Purchase return refund evidence is immutable accounting state; retain or export it before rollback.',
            );
        }

        if (in_array(DB::getDriverName(), ['sqlite', 'mysql'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS financial_purchase_return_refunds_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS financial_purchase_return_refunds_no_delete');
        }

        Schema::dropIfExists('financial_purchase_return_refunds');
    }
};

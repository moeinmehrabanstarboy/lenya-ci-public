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
            if (DB::getDriverName() === 'sqlite') {
                $table->dropForeign(['supplier_party_id']);
                $table->dropForeign(['purchase_order_id']);
                $table->dropForeign(['purchase_receipt_id']);
            } else {
                $table->dropForeign('fin_payables_supplier_fk');
                $table->dropForeign('fin_payables_order_fk');
                $table->dropForeign('fin_payables_receipt_fk');
            }

            $table->unsignedBigInteger('supplier_party_id')->nullable()->change();
            $table->unsignedBigInteger('purchase_order_id')->nullable()->change();
            $table->unsignedBigInteger('purchase_receipt_id')->nullable()->change();
            $table->unsignedBigInteger('payroll_slip_id')->nullable()->after('purchase_receipt_id');

            $table->foreign(['tenant_id', 'workspace_id', 'supplier_party_id'], 'fin_payables_supplier_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'purchase_order_id'], 'fin_payables_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'purchase_receipt_id'], 'fin_payables_receipt_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_receipts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'payroll_slip_id'], 'fin_payables_payroll_slip_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_slips')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'payroll_slip_id'], 'fin_payables_payroll_slip_unique');
        });

        Schema::create('payroll_payable_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('payable_id');
            $table->unsignedBigInteger('payroll_slip_id');
            $table->string('event_type', 40);
            $table->decimal('from_amount', 20, 4)->nullable();
            $table->decimal('to_amount', 20, 4);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->unsignedBigInteger('journal_entry_id');
            $table->unsignedBigInteger('actor_user_id');
            $table->string('reason', 180);
            $table->timestamp('occurred_at');
            $table->timestamp('created_at');

            $table->foreign(['tenant_id', 'workspace_id', 'payable_id'], 'payroll_payable_event_doc_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_payables')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'payroll_slip_id'], 'payroll_payable_event_slip_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('payroll_slips')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'payroll_payable_event_journal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'payroll_slip_id', 'occurred_at'], 'payroll_payable_event_history_idx');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_payable_events_no_update
                BEFORE UPDATE ON payroll_payable_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Payroll payable events are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_payable_events_no_delete
                BEFORE DELETE ON payroll_payable_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Payroll payable events are append-only';
                END
            SQL);
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_payable_events_no_update
                BEFORE UPDATE ON payroll_payable_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Payroll payable events are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER payroll_payable_events_no_delete
                BEFORE DELETE ON payroll_payable_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Payroll payable events are append-only');
                END
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::table('financial_payables')->whereNotNull('payroll_slip_id')->exists()) {
            throw new RuntimeException('Payroll salary payables exist; reverse/remove them before rolling back their source link.');
        }

        DB::unprepared('DROP TRIGGER IF EXISTS payroll_payable_events_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS payroll_payable_events_no_delete');
        Schema::dropIfExists('payroll_payable_events');

        Schema::table('financial_payables', function (Blueprint $table): void {
            if (DB::getDriverName() === 'sqlite') {
                // Remove the dependent foreign key before its supporting unique index.
                $table->dropForeign(['tenant_id', 'workspace_id', 'payroll_slip_id']);
                $table->dropUnique('fin_payables_payroll_slip_unique');
                $table->dropForeign(['tenant_id', 'workspace_id', 'supplier_party_id']);
                $table->dropForeign(['tenant_id', 'workspace_id', 'purchase_order_id']);
                $table->dropForeign(['tenant_id', 'workspace_id', 'purchase_receipt_id']);
            } else {
                // MySQL rejects dropping an index while a foreign key still depends on it.
                $table->dropForeign('fin_payables_payroll_slip_fk');
                $table->dropUnique('fin_payables_payroll_slip_unique');
                $table->dropForeign('fin_payables_supplier_fk');
                $table->dropForeign('fin_payables_order_fk');
                $table->dropForeign('fin_payables_receipt_fk');
            }

            $table->dropColumn('payroll_slip_id');

            $table->unsignedBigInteger('supplier_party_id')->nullable(false)->change();
            $table->unsignedBigInteger('purchase_order_id')->nullable(false)->change();
            $table->unsignedBigInteger('purchase_receipt_id')->nullable(false)->change();

            $table->foreign(['tenant_id', 'workspace_id', 'supplier_party_id'], 'fin_payables_supplier_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'purchase_order_id'], 'fin_payables_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'purchase_receipt_id'], 'fin_payables_receipt_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_receipts')->restrictOnDelete();
        });
    }
};

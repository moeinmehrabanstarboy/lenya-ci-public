<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const NOTE_UPDATE = 'fin_supplier_credit_notes_immutable_update';

    private const NOTE_DELETE = 'fin_supplier_credit_notes_no_delete';

    private const ALLOCATION_INSERT = 'fin_supplier_credit_allocations_insert_after_post';

    private const ALLOCATION_UPDATE = 'fin_supplier_credit_allocations_no_update';

    private const ALLOCATION_DELETE = 'fin_supplier_credit_allocations_no_delete';

    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER fin_supplier_credit_notes_immutable_update
                BEFORE UPDATE ON financial_supplier_credit_notes
                FOR EACH ROW
                BEGIN
                    IF OLD.journal_entry_id IS NOT NULL
                       OR NEW.journal_entry_id IS NULL
                       OR NOT (NEW.id <=> OLD.id)
                       OR NOT (NEW.tenant_id <=> OLD.tenant_id)
                       OR NOT (NEW.workspace_id <=> OLD.workspace_id)
                       OR NOT (NEW.purchase_return_id <=> OLD.purchase_return_id)
                       OR NOT (NEW.purchase_order_id <=> OLD.purchase_order_id)
                       OR NOT (NEW.supplier_party_id <=> OLD.supplier_party_id)
                       OR NOT (NEW.branch_id <=> OLD.branch_id)
                       OR NOT (NEW.financial_account_id <=> OLD.financial_account_id)
                       OR NOT (NEW.currency <=> OLD.currency)
                       OR NOT (NEW.total_amount <=> OLD.total_amount)
                       OR NOT (NEW.cash_refund_amount <=> OLD.cash_refund_amount)
                       OR NOT (NEW.cash_refund_base_amount <=> OLD.cash_refund_base_amount)
                       OR NOT (NEW.base_total <=> OLD.base_total)
                       OR NOT (NEW.idempotency_key <=> OLD.idempotency_key)
                       OR NOT (NEW.payload_hash <=> OLD.payload_hash)
                       OR NOT (NEW.created_by <=> OLD.created_by)
                       OR NOT (NEW.credited_at <=> OLD.credited_at)
                       OR NOT (NEW.created_at <=> OLD.created_at) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Supplier credit notes are immutable except for the first journal link';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER fin_supplier_credit_notes_no_delete
                BEFORE DELETE ON financial_supplier_credit_notes
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Supplier credit notes cannot be deleted';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER fin_supplier_credit_allocations_insert_after_post
                BEFORE INSERT ON financial_supplier_credit_note_allocations
                FOR EACH ROW
                BEGIN
                    IF NOT EXISTS (
                        SELECT 1
                        FROM financial_supplier_credit_notes AS notes
                        WHERE notes.id = NEW.credit_note_id
                          AND notes.tenant_id = NEW.tenant_id
                          AND notes.workspace_id = NEW.workspace_id
                          AND notes.journal_entry_id IS NOT NULL
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Supplier credit allocations require a posted journal entry';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER fin_supplier_credit_allocations_no_update
                BEFORE UPDATE ON financial_supplier_credit_note_allocations
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Supplier credit allocations are immutable';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER fin_supplier_credit_allocations_no_delete
                BEFORE DELETE ON financial_supplier_credit_note_allocations
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Supplier credit allocations are immutable';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER fin_supplier_credit_notes_immutable_update
                BEFORE UPDATE ON financial_supplier_credit_notes
                FOR EACH ROW
                WHEN OLD.journal_entry_id IS NOT NULL
                  OR NEW.journal_entry_id IS NULL
                  OR NEW.id IS NOT OLD.id
                  OR NEW.tenant_id IS NOT OLD.tenant_id
                  OR NEW.workspace_id IS NOT OLD.workspace_id
                  OR NEW.purchase_return_id IS NOT OLD.purchase_return_id
                  OR NEW.purchase_order_id IS NOT OLD.purchase_order_id
                  OR NEW.supplier_party_id IS NOT OLD.supplier_party_id
                  OR NEW.branch_id IS NOT OLD.branch_id
                  OR NEW.financial_account_id IS NOT OLD.financial_account_id
                  OR NEW.currency IS NOT OLD.currency
                  OR NEW.total_amount IS NOT OLD.total_amount
                  OR NEW.cash_refund_amount IS NOT OLD.cash_refund_amount
                  OR NEW.cash_refund_base_amount IS NOT OLD.cash_refund_base_amount
                  OR NEW.base_total IS NOT OLD.base_total
                  OR NEW.idempotency_key IS NOT OLD.idempotency_key
                  OR NEW.payload_hash IS NOT OLD.payload_hash
                  OR NEW.created_by IS NOT OLD.created_by
                  OR NEW.credited_at IS NOT OLD.credited_at
                  OR NEW.created_at IS NOT OLD.created_at
                BEGIN
                    SELECT RAISE(ABORT, 'Supplier credit notes are immutable except for the first journal link');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER fin_supplier_credit_notes_no_delete
                BEFORE DELETE ON financial_supplier_credit_notes
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Supplier credit notes cannot be deleted');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER fin_supplier_credit_allocations_insert_after_post
                BEFORE INSERT ON financial_supplier_credit_note_allocations
                FOR EACH ROW
                WHEN NOT EXISTS (
                    SELECT 1
                    FROM financial_supplier_credit_notes AS notes
                    WHERE notes.id = NEW.credit_note_id
                      AND notes.tenant_id = NEW.tenant_id
                      AND notes.workspace_id = NEW.workspace_id
                      AND notes.journal_entry_id IS NOT NULL
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Supplier credit allocations require a posted journal entry');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER fin_supplier_credit_allocations_no_update
                BEFORE UPDATE ON financial_supplier_credit_note_allocations
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Supplier credit allocations are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER fin_supplier_credit_allocations_no_delete
                BEFORE DELETE ON financial_supplier_credit_note_allocations
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Supplier credit allocations are immutable');
                END
            SQL);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('financial_supplier_credit_notes')
            && DB::table('financial_supplier_credit_notes')->exists()) {
            throw new RuntimeException(
                'Supplier credit notes are immutable accounting history and cannot be rolled back destructively.',
            );
        }

        DB::unprepared('DROP TRIGGER IF EXISTS '.self::NOTE_UPDATE);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::NOTE_DELETE);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::ALLOCATION_INSERT);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::ALLOCATION_UPDATE);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::ALLOCATION_DELETE);
    }
};

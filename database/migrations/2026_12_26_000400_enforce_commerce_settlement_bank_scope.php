<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INSERT_TRIGGER = 'fin_commerce_settlement_bank_scope_insert';

    private const TRANSACTION_UPDATE_TRIGGER = 'fin_commerce_settlement_bank_transaction_update';

    private const REFUND_SOURCE_TRIGGER = 'fin_commerce_settlement_refund_source_insert';

    public function up(): void
    {
        $invalidEvidenceQuery = DB::table('financial_commerce_settlement_bank_matches as matches')
            ->join('financial_commerce_settlement_batches as batches', function ($join): void {
                $join->on('batches.id', '=', 'matches.batch_id')
                    ->on('batches.tenant_id', '=', 'matches.tenant_id')
                    ->on('batches.workspace_id', '=', 'matches.workspace_id');
            })
            ->leftJoin('financial_bank_transactions as transactions', 'transactions.id', '=', 'matches.bank_transaction_id')
            ->where(function ($query): void {
                $query->whereNull('transactions.id')
                    ->orWhereColumn('transactions.tenant_id', '<>', 'matches.tenant_id')
                    ->orWhereColumn('transactions.workspace_id', '<>', 'matches.workspace_id')
                    ->orWhereColumn('transactions.financial_account_id', '<>', 'matches.financial_account_id')
                    ->orWhereColumn('batches.financial_account_id', '<>', 'matches.financial_account_id')
                    ->orWhereColumn('transactions.currency', '<>', 'matches.currency')
                    ->orWhereColumn('batches.currency', '<>', 'matches.currency')
                    ->orWhereColumn('transactions.amount', '<>', 'matches.matched_amount')
                    ->orWhereColumn('batches.net_payout', '<>', 'matches.matched_amount')
                    ->orWhereColumn('transactions.transaction_date', '<', 'batches.period_start')
                    ->orWhereColumn('transactions.transaction_date', '>', 'batches.period_end')
                    ->orWhere('transactions.status', 'ignored');
            });

        if (DB::getDriverName() === 'mysql') {
            $invalidEvidenceQuery->orWhereRaw(
                'batches.payout_reference IS NOT NULL AND (transactions.external_reference IS NULL OR BINARY transactions.external_reference <> BINARY batches.payout_reference)',
            );
        } elseif (DB::getDriverName() === 'sqlite') {
            $invalidEvidenceQuery->orWhereRaw(
                'batches.payout_reference IS NOT NULL AND (transactions.external_reference IS NULL OR transactions.external_reference COLLATE BINARY <> batches.payout_reference COLLATE BINARY)',
            );
        }

        if ($invalidEvidenceQuery->exists()) {
            throw new RuntimeException(
                'Existing commerce settlement bank matches violate tenant, workspace, account, payout or provider-reference scope; reconcile evidence before installing the database guard.',
            );
        }

        $crossRepresentationExists = DB::table('financial_commerce_settlement_line_matches as refund_matches')
            ->join('financial_receivable_credit_note_refunds as refunds', function ($join): void {
                $join->on('refunds.id', '=', 'refund_matches.credit_note_refund_id')
                    ->on('refunds.tenant_id', '=', 'refund_matches.tenant_id')
                    ->on('refunds.workspace_id', '=', 'refund_matches.workspace_id');
            })
            ->join('financial_commerce_settlement_line_matches as note_matches', function ($join): void {
                $join->on('note_matches.tenant_id', '=', 'refund_matches.tenant_id')
                    ->on('note_matches.workspace_id', '=', 'refund_matches.workspace_id')
                    ->on('note_matches.credit_note_id', '=', 'refunds.credit_note_id');
            })
            ->where('refund_matches.source_type', 'credit_note_refund')
            ->where('note_matches.source_type', 'credit_note')
            ->exists();

        if ($crossRepresentationExists) {
            throw new RuntimeException(
                'A customer credit note and one of its refund records are both matched to Provider settlement evidence; reconcile the duplicate representation before installing the database guard.',
            );
        }

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER fin_commerce_settlement_bank_scope_insert
BEFORE INSERT ON financial_commerce_settlement_bank_matches
BEGIN
    SELECT RAISE(ABORT, 'commerce settlement bank match scope or payout mismatch')
    WHERE NOT EXISTS (
        SELECT 1
        FROM financial_bank_transactions AS transactions
        INNER JOIN financial_commerce_settlement_batches AS batches
            ON batches.id = NEW.batch_id
            AND batches.tenant_id = NEW.tenant_id
            AND batches.workspace_id = NEW.workspace_id
        WHERE transactions.id = NEW.bank_transaction_id
            AND transactions.tenant_id = NEW.tenant_id
            AND transactions.workspace_id = NEW.workspace_id
            AND transactions.financial_account_id = NEW.financial_account_id
            AND batches.financial_account_id = NEW.financial_account_id
            AND transactions.currency = NEW.currency
            AND batches.currency = NEW.currency
            AND transactions.amount = NEW.matched_amount
            AND batches.net_payout = NEW.matched_amount
            AND transactions.transaction_date >= batches.period_start
            AND transactions.transaction_date <= batches.period_end
            AND transactions.status <> 'ignored'
            AND (
                batches.payout_reference IS NULL
                OR transactions.external_reference COLLATE BINARY = batches.payout_reference COLLATE BINARY
            )
    );
END;
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER fin_commerce_settlement_refund_source_insert
BEFORE INSERT ON financial_commerce_settlement_line_matches
WHEN (
    NEW.source_type = 'credit_note'
    AND NEW.credit_note_id IS NOT NULL
    AND EXISTS (
        SELECT 1
        FROM financial_commerce_settlement_line_matches AS existing
        INNER JOIN financial_receivable_credit_note_refunds AS refunds
            ON refunds.id = existing.credit_note_refund_id
            AND refunds.tenant_id = existing.tenant_id
            AND refunds.workspace_id = existing.workspace_id
        WHERE existing.tenant_id = NEW.tenant_id
            AND existing.workspace_id = NEW.workspace_id
            AND existing.source_type = 'credit_note_refund'
            AND refunds.credit_note_id = NEW.credit_note_id
    )
) OR (
    NEW.source_type = 'credit_note_refund'
    AND NEW.credit_note_refund_id IS NOT NULL
    AND EXISTS (
        SELECT 1
        FROM financial_receivable_credit_note_refunds AS refunds
        INNER JOIN financial_commerce_settlement_line_matches AS existing
            ON existing.tenant_id = refunds.tenant_id
            AND existing.workspace_id = refunds.workspace_id
            AND existing.credit_note_id = refunds.credit_note_id
        WHERE refunds.id = NEW.credit_note_refund_id
            AND refunds.tenant_id = NEW.tenant_id
            AND refunds.workspace_id = NEW.workspace_id
            AND existing.source_type = 'credit_note'
    )
)
BEGIN
    SELECT RAISE(ABORT, 'commerce settlement refund source already matched');
END;
SQL);

            

            DB::unprepared(<<<'SQL'
CREATE TRIGGER fin_commerce_settlement_bank_transaction_update
BEFORE UPDATE ON financial_bank_transactions
WHEN EXISTS (
    SELECT 1
    FROM financial_commerce_settlement_bank_matches AS matches
    WHERE matches.bank_transaction_id = OLD.id
        AND matches.tenant_id = OLD.tenant_id
        AND matches.workspace_id = OLD.workspace_id
)
AND (
    NEW.tenant_id <> OLD.tenant_id
    OR NEW.workspace_id <> OLD.workspace_id
    OR NEW.financial_account_id <> OLD.financial_account_id
    OR NEW.transaction_date <> OLD.transaction_date
    OR NEW.amount <> OLD.amount
    OR NEW.currency <> OLD.currency
    OR (NEW.external_reference COLLATE BINARY) IS NOT (OLD.external_reference COLLATE BINARY)
    OR NEW.status = 'ignored'
)
BEGIN
    SELECT RAISE(ABORT, 'linked commerce settlement bank transaction is immutable');
END;
SQL);
        } elseif (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER fin_commerce_settlement_bank_scope_insert
BEFORE INSERT ON financial_commerce_settlement_bank_matches
FOR EACH ROW
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM financial_bank_transactions AS transactions
        INNER JOIN financial_commerce_settlement_batches AS batches
            ON batches.id = NEW.batch_id
            AND batches.tenant_id = NEW.tenant_id
            AND batches.workspace_id = NEW.workspace_id
        WHERE transactions.id = NEW.bank_transaction_id
            AND transactions.tenant_id = NEW.tenant_id
            AND transactions.workspace_id = NEW.workspace_id
            AND transactions.financial_account_id = NEW.financial_account_id
            AND batches.financial_account_id = NEW.financial_account_id
            AND transactions.currency = NEW.currency
            AND batches.currency = NEW.currency
            AND transactions.amount = NEW.matched_amount
            AND batches.net_payout = NEW.matched_amount
            AND transactions.transaction_date >= batches.period_start
            AND transactions.transaction_date <= batches.period_end
            AND transactions.status <> 'ignored'
            AND (
                batches.payout_reference IS NULL
                OR BINARY transactions.external_reference = BINARY batches.payout_reference
            )
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'commerce settlement bank match scope or payout mismatch';
    END IF;
END
SQL);

DB::unprepared(<<<'SQL'
CREATE TRIGGER fin_commerce_settlement_refund_source_insert
BEFORE INSERT ON financial_commerce_settlement_line_matches
FOR EACH ROW
BEGIN
    IF NEW.source_type = 'credit_note'
        AND NEW.credit_note_id IS NOT NULL
        AND EXISTS (
            SELECT 1
            FROM financial_commerce_settlement_line_matches AS existing
            INNER JOIN financial_receivable_credit_note_refunds AS refunds
                ON refunds.id = existing.credit_note_refund_id
                AND refunds.tenant_id = existing.tenant_id
                AND refunds.workspace_id = existing.workspace_id
            WHERE existing.tenant_id = NEW.tenant_id
                AND existing.workspace_id = NEW.workspace_id
                AND existing.source_type = 'credit_note_refund'
                AND refunds.credit_note_id = NEW.credit_note_id
        ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'commerce settlement refund source already matched';
    ELSEIF NEW.source_type = 'credit_note_refund'
        AND NEW.credit_note_refund_id IS NOT NULL
        AND EXISTS (
            SELECT 1
            FROM financial_receivable_credit_note_refunds AS refunds
            INNER JOIN financial_commerce_settlement_line_matches AS existing
                ON existing.tenant_id = refunds.tenant_id
                AND existing.workspace_id = refunds.workspace_id
                AND existing.credit_note_id = refunds.credit_note_id
            WHERE refunds.id = NEW.credit_note_refund_id
                AND refunds.tenant_id = NEW.tenant_id
                AND refunds.workspace_id = NEW.workspace_id
                AND existing.source_type = 'credit_note'
        ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'commerce settlement refund source already matched';
    END IF;
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER fin_commerce_settlement_bank_transaction_update
BEFORE UPDATE ON financial_bank_transactions
FOR EACH ROW
BEGIN
    IF EXISTS (
        SELECT 1
        FROM financial_commerce_settlement_bank_matches AS matches
        WHERE matches.bank_transaction_id = OLD.id
            AND matches.tenant_id = OLD.tenant_id
            AND matches.workspace_id = OLD.workspace_id
    ) AND (
        NOT (NEW.tenant_id <=> OLD.tenant_id)
        OR NOT (NEW.workspace_id <=> OLD.workspace_id)
        OR NOT (NEW.financial_account_id <=> OLD.financial_account_id)
        OR NOT (NEW.transaction_date <=> OLD.transaction_date)
        OR NOT (NEW.amount <=> OLD.amount)
        OR NOT (NEW.currency <=> OLD.currency)
        OR NOT (BINARY NEW.external_reference <=> BINARY OLD.external_reference)
        OR NEW.status = 'ignored'
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'linked commerce settlement bank transaction is immutable';
    END IF;
END
SQL);
        }
    }

    public function down(): void
    {
        foreach ([
            'financial_commerce_settlement_batches',
            'financial_commerce_settlement_lines',
            'financial_commerce_settlement_line_matches',
            'financial_commerce_settlement_bank_matches',
        ] as $tableName) {
            if (Schema::hasTable($tableName) && DB::table($tableName)->exists()) {
                throw new RuntimeException(
                    'Commerce settlement evidence and its database guards are immutable; export and retain the evidence before rollback.',
                );
            }
        }

        if (DB::getDriverName() === 'sqlite' || DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::INSERT_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::TRANSACTION_UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::REFUND_SOURCE_TRIGGER);
        }
    }
};

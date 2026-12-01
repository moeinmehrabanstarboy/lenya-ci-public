<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TRIGGERS = [
        'ledger_entries_immutable_update',
        'ledger_entries_immutable_delete',
        'ledger_lines_immutable_update',
        'ledger_lines_immutable_delete',
        'subscription_events_immutable_update',
        'subscription_events_immutable_delete',
    ];

    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            foreach (self::TRIGGERS as $trigger) {
                DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
            }

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_entries_immutable_update
                BEFORE UPDATE ON ledger_entries
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted ledger records are immutable';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_entries_immutable_delete
                BEFORE DELETE ON ledger_entries
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted ledger records are immutable';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_lines_immutable_update
                BEFORE UPDATE ON ledger_lines
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted ledger records are immutable';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_lines_immutable_delete
                BEFORE DELETE ON ledger_lines
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Posted ledger records are immutable';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER subscription_events_immutable_update
                BEFORE UPDATE ON subscription_events
                FOR EACH ROW
                BEGIN
                    IF NOT (
                        OLD.actor_user_id IS NOT NULL
                        AND NEW.actor_user_id IS NULL
                        AND NEW.tenant_id <=> OLD.tenant_id
                        AND NEW.subscription_id <=> OLD.subscription_id
                        AND NEW.event_type <=> OLD.event_type
                        AND NEW.from_plan_id <=> OLD.from_plan_id
                        AND NEW.to_plan_id <=> OLD.to_plan_id
                        AND NEW.metadata <=> OLD.metadata
                        AND NEW.occurred_at <=> OLD.occurred_at
                        AND NEW.created_at <=> OLD.created_at
                        AND NEW.updated_at <=> OLD.updated_at
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Subscription history is immutable';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER subscription_events_immutable_delete
                BEFORE DELETE ON subscription_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Subscription history is immutable';
                END
            SQL);

            return;
        }

        if ($driver === 'sqlite') {
            foreach (self::TRIGGERS as $trigger) {
                DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
            }

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_entries_immutable_update
                BEFORE UPDATE ON ledger_entries
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Posted ledger records are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_entries_immutable_delete
                BEFORE DELETE ON ledger_entries
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Posted ledger records are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_lines_immutable_update
                BEFORE UPDATE ON ledger_lines
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Posted ledger records are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER ledger_lines_immutable_delete
                BEFORE DELETE ON ledger_lines
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Posted ledger records are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER subscription_events_immutable_update
                BEFORE UPDATE ON subscription_events
                FOR EACH ROW
                WHEN NOT (
                    OLD.actor_user_id IS NOT NULL
                    AND NEW.actor_user_id IS NULL
                    AND NEW.tenant_id IS OLD.tenant_id
                    AND NEW.subscription_id IS OLD.subscription_id
                    AND NEW.event_type IS OLD.event_type
                    AND NEW.from_plan_id IS OLD.from_plan_id
                    AND NEW.to_plan_id IS OLD.to_plan_id
                    AND NEW.metadata IS OLD.metadata
                    AND NEW.occurred_at IS OLD.occurred_at
                    AND NEW.created_at IS OLD.created_at
                    AND NEW.updated_at IS OLD.updated_at
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Subscription history is immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER subscription_events_immutable_delete
                BEFORE DELETE ON subscription_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Subscription history is immutable');
                END
            SQL);
        }
    }

    public function down(): void
    {
        foreach (self::TRIGGERS as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }
    }
};

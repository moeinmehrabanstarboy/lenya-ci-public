<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TRIGGERS = [
        'subscriptions_protect_tenant_update',
        'plans_protect_active_update',
        'plans_protect_referenced_delete',
        'plan_entitlements_protect_active_insert',
        'plan_entitlements_protect_active_update',
        'plan_entitlements_protect_active_delete',
    ];

    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            foreach (self::TRIGGERS as $trigger) {
                DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
            }

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER subscriptions_protect_tenant_update
                BEFORE UPDATE ON subscriptions
                FOR EACH ROW
                BEGIN
                    IF OLD.tenant_id <> NEW.tenant_id THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Subscription ownership cannot be transferred between tenants';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER subscriptions_protect_tenant_update
                BEFORE UPDATE ON subscriptions
                FOR EACH ROW
                WHEN OLD.tenant_id IS NOT NEW.tenant_id
                BEGIN
                    SELECT RAISE(ABORT, 'Subscription ownership cannot be transferred between tenants');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plans_protect_active_update
                BEFORE UPDATE ON plans
                FOR EACH ROW
                BEGIN
                    IF EXISTS (
                        SELECT 1
                        FROM subscriptions
                        WHERE plan_id = OLD.id
                          AND status = 'active'
                          AND starts_at <= CURRENT_TIMESTAMP
                          AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                    ) AND NOT (
                        OLD.code <=> NEW.code
                        AND OLD.name <=> NEW.name
                        AND OLD.tagline <=> NEW.tagline
                        AND OLD.description <=> NEW.description
                        AND OLD.level <=> NEW.level
                        AND OLD.sort_order <=> NEW.sort_order
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Plans with active subscribers cannot be redefined';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plans_protect_referenced_delete
                BEFORE DELETE ON plans
                FOR EACH ROW
                BEGIN
                    IF EXISTS (SELECT 1 FROM subscriptions WHERE plan_id = OLD.id)
                       OR EXISTS (
                            SELECT 1 FROM subscription_events
                            WHERE from_plan_id = OLD.id OR to_plan_id = OLD.id
                       ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Plans referenced by subscription history cannot be deleted';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_entitlements_protect_active_insert
                BEFORE INSERT ON plan_entitlements
                FOR EACH ROW
                BEGIN
                    IF EXISTS (
                        SELECT 1
                        FROM subscriptions
                        WHERE plan_id = NEW.plan_id
                          AND status = 'active'
                          AND starts_at <= CURRENT_TIMESTAMP
                          AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Entitlements for plans with active subscribers cannot be changed';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_entitlements_protect_active_update
                BEFORE UPDATE ON plan_entitlements
                FOR EACH ROW
                BEGIN
                    IF EXISTS (
                        SELECT 1
                        FROM subscriptions
                        WHERE plan_id IN (OLD.plan_id, NEW.plan_id)
                          AND status = 'active'
                          AND starts_at <= CURRENT_TIMESTAMP
                          AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Entitlements for plans with active subscribers cannot be changed';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_entitlements_protect_active_delete
                BEFORE DELETE ON plan_entitlements
                FOR EACH ROW
                BEGIN
                    IF EXISTS (
                        SELECT 1
                        FROM subscriptions
                        WHERE plan_id = OLD.plan_id
                          AND status = 'active'
                          AND starts_at <= CURRENT_TIMESTAMP
                          AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Entitlements for plans with active subscribers cannot be deleted';
                    END IF;
                END
            SQL);

            return;
        }

        if ($driver === 'sqlite') {
            foreach (self::TRIGGERS as $trigger) {
                DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
            }

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plans_protect_active_update
                BEFORE UPDATE ON plans
                FOR EACH ROW
                WHEN EXISTS (
                    SELECT 1
                    FROM subscriptions
                    WHERE plan_id = OLD.id
                      AND status = 'active'
                      AND starts_at <= CURRENT_TIMESTAMP
                      AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                ) AND (
                    OLD.code IS NOT NEW.code
                    OR OLD.name IS NOT NEW.name
                    OR OLD.tagline IS NOT NEW.tagline
                    OR OLD.description IS NOT NEW.description
                    OR OLD.level IS NOT NEW.level
                    OR OLD.sort_order IS NOT NEW.sort_order
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Plans with active subscribers cannot be redefined');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plans_protect_referenced_delete
                BEFORE DELETE ON plans
                FOR EACH ROW
                WHEN EXISTS (SELECT 1 FROM subscriptions WHERE plan_id = OLD.id)
                  OR EXISTS (
                    SELECT 1 FROM subscription_events
                    WHERE from_plan_id = OLD.id OR to_plan_id = OLD.id
                  )
                BEGIN
                    SELECT RAISE(ABORT, 'Plans referenced by subscription history cannot be deleted');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_entitlements_protect_active_insert
                BEFORE INSERT ON plan_entitlements
                FOR EACH ROW
                WHEN EXISTS (
                    SELECT 1
                    FROM subscriptions
                    WHERE plan_id = NEW.plan_id
                      AND status = 'active'
                      AND starts_at <= CURRENT_TIMESTAMP
                      AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Entitlements for plans with active subscribers cannot be changed');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_entitlements_protect_active_update
                BEFORE UPDATE ON plan_entitlements
                FOR EACH ROW
                WHEN EXISTS (
                    SELECT 1
                    FROM subscriptions
                    WHERE plan_id IN (OLD.plan_id, NEW.plan_id)
                      AND status = 'active'
                      AND starts_at <= CURRENT_TIMESTAMP
                      AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Entitlements for plans with active subscribers cannot be changed');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_entitlements_protect_active_delete
                BEFORE DELETE ON plan_entitlements
                FOR EACH ROW
                WHEN EXISTS (
                    SELECT 1
                    FROM subscriptions
                    WHERE plan_id = OLD.plan_id
                      AND status = 'active'
                      AND starts_at <= CURRENT_TIMESTAMP
                      AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Entitlements for plans with active subscribers cannot be deleted');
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

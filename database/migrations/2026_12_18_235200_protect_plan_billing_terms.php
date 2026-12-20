<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TRIGGER = 'plans_protect_billing_terms_update';

    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::TRIGGER);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plans_protect_billing_terms_update
                BEFORE UPDATE ON plans
                FOR EACH ROW
                BEGIN
                    IF (
                        EXISTS (
                            SELECT 1
                            FROM subscriptions
                            WHERE plan_id = OLD.id
                              AND status = 'active'
                              AND starts_at <= CURRENT_TIMESTAMP
                              AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                        )
                        OR EXISTS (
                            SELECT 1
                            FROM payments
                            WHERE plan_id = OLD.id
                              AND status IN ('pending', 'gateway_unknown', 'refund_pending')
                        )
                    ) AND NOT (
                        OLD.price_amount <=> NEW.price_amount
                        AND OLD.yearly_price_amount <=> NEW.yearly_price_amount
                        AND OLD.price_currency <=> NEW.price_currency
                        AND OLD.billing_interval <=> NEW.billing_interval
                        AND OLD.stripe_price_id <=> NEW.stripe_price_id
                        AND OLD.stripe_yearly_price_id <=> NEW.stripe_yearly_price_id
                        AND OLD.tax_inclusive <=> NEW.tax_inclusive
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Billing terms for subscribed or unsettled plans cannot be changed';
                    END IF;
                END
            SQL);

            return;
        }

        if ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::TRIGGER);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plans_protect_billing_terms_update
                BEFORE UPDATE ON plans
                FOR EACH ROW
                WHEN (
                    EXISTS (
                        SELECT 1
                        FROM subscriptions
                        WHERE plan_id = OLD.id
                          AND status = 'active'
                          AND starts_at <= CURRENT_TIMESTAMP
                          AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                    )
                    OR EXISTS (
                        SELECT 1
                        FROM payments
                        WHERE plan_id = OLD.id
                          AND status IN ('pending', 'gateway_unknown', 'refund_pending')
                    )
                ) AND (
                    OLD.price_amount IS NOT NEW.price_amount
                    OR OLD.yearly_price_amount IS NOT NEW.yearly_price_amount
                    OR OLD.price_currency IS NOT NEW.price_currency
                    OR OLD.billing_interval IS NOT NEW.billing_interval
                    OR OLD.stripe_price_id IS NOT NEW.stripe_price_id
                    OR OLD.stripe_yearly_price_id IS NOT NEW.stripe_yearly_price_id
                    OR OLD.tax_inclusive IS NOT NEW.tax_inclusive
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Billing terms for subscribed or unsettled plans cannot be changed');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::TRIGGER);
    }
};

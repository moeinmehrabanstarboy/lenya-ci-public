<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('payment_id');
            $table->string('event_type', 80);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('provider_event_id', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(
                ['tenant_id', 'payment_id', 'created_at'],
                'payment_events_tenant_payment_created_index',
            );
            $table->index(
                ['tenant_id', 'event_type', 'created_at'],
                'payment_events_tenant_type_created_index',
            );
            $table->foreign(['tenant_id', 'payment_id'], 'payment_events_payment_tenant_fk')
                ->references(['tenant_id', 'id'])->on('payments')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared("CREATE TRIGGER payments_guard_immutable BEFORE UPDATE ON payments FOR EACH ROW BEGIN IF NOT (OLD.tenant_id <=> NEW.tenant_id) OR NOT (OLD.plan_id <=> NEW.plan_id) OR NOT (OLD.provider <=> NEW.provider) OR NOT (OLD.billing_period_key <=> NEW.billing_period_key) OR NOT (OLD.billing_attempt <=> NEW.billing_attempt) OR NOT (OLD.amount <=> NEW.amount) OR NOT (OLD.currency <=> NEW.currency) OR NOT (OLD.billing_interval <=> NEW.billing_interval) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payment financial identity is immutable'; END IF; END");
            DB::unprepared("CREATE TRIGGER payments_audit_insert AFTER INSERT ON payments FOR EACH ROW INSERT INTO payment_events (tenant_id, payment_id, event_type, from_status, to_status, metadata, created_at) VALUES (NEW.tenant_id, NEW.id, 'payment.created', NULL, NEW.status, JSON_OBJECT('provider', NEW.provider, 'amount', NEW.amount, 'currency', NEW.currency, 'billing_interval', NEW.billing_interval), CURRENT_TIMESTAMP)");
            DB::unprepared("CREATE TRIGGER payments_audit_status_update AFTER UPDATE ON payments FOR EACH ROW BEGIN IF NOT (OLD.status <=> NEW.status) THEN INSERT INTO payment_events (tenant_id, payment_id, event_type, from_status, to_status, metadata, created_at) VALUES (NEW.tenant_id, NEW.id, 'payment.status_changed', OLD.status, NEW.status, JSON_OBJECT('provider', NEW.provider, 'amount', NEW.amount, 'currency', NEW.currency, 'billing_interval', NEW.billing_interval), CURRENT_TIMESTAMP); END IF; END");
            DB::unprepared("CREATE TRIGGER payment_events_block_update BEFORE UPDATE ON payment_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payment history is append-only'");
            DB::unprepared("CREATE TRIGGER payment_events_block_delete BEFORE DELETE ON payment_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payment history is append-only'");
            DB::unprepared("CREATE TRIGGER payments_block_delete BEFORE DELETE ON payments FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payments must be reversed, not deleted'");
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER payments_guard_immutable BEFORE UPDATE ON payments WHEN OLD.tenant_id IS NOT NEW.tenant_id OR OLD.plan_id IS NOT NEW.plan_id OR OLD.provider IS NOT NEW.provider OR OLD.billing_period_key IS NOT NEW.billing_period_key OR OLD.billing_attempt IS NOT NEW.billing_attempt OR OLD.amount IS NOT NEW.amount OR OLD.currency IS NOT NEW.currency OR OLD.billing_interval IS NOT NEW.billing_interval BEGIN SELECT RAISE(ABORT, 'Payment financial identity is immutable'); END");
            DB::unprepared("CREATE TRIGGER payments_audit_insert AFTER INSERT ON payments BEGIN INSERT INTO payment_events (tenant_id, payment_id, event_type, from_status, to_status, metadata, created_at) VALUES (NEW.tenant_id, NEW.id, 'payment.created', NULL, NEW.status, json_object('provider', NEW.provider, 'amount', NEW.amount, 'currency', NEW.currency, 'billing_interval', NEW.billing_interval), CURRENT_TIMESTAMP); END");
            DB::unprepared("CREATE TRIGGER payments_audit_status_update AFTER UPDATE OF status ON payments WHEN OLD.status IS NOT NEW.status BEGIN INSERT INTO payment_events (tenant_id, payment_id, event_type, from_status, to_status, metadata, created_at) VALUES (NEW.tenant_id, NEW.id, 'payment.status_changed', OLD.status, NEW.status, json_object('provider', NEW.provider, 'amount', NEW.amount, 'currency', NEW.currency, 'billing_interval', NEW.billing_interval), CURRENT_TIMESTAMP); END");
            DB::unprepared("CREATE TRIGGER payment_events_block_update BEFORE UPDATE ON payment_events BEGIN SELECT RAISE(ABORT, 'Payment history is append-only'); END");
            DB::unprepared("CREATE TRIGGER payment_events_block_delete BEFORE DELETE ON payment_events BEGIN SELECT RAISE(ABORT, 'Payment history is append-only'); END");
            DB::unprepared("CREATE TRIGGER payments_block_delete BEFORE DELETE ON payments BEGIN SELECT RAISE(ABORT, 'Payments must be reversed, not deleted'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS payments_guard_immutable');
            DB::unprepared('DROP TRIGGER IF EXISTS payments_audit_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS payments_audit_status_update');
            DB::unprepared('DROP TRIGGER IF EXISTS payment_events_block_update');
            DB::unprepared('DROP TRIGGER IF EXISTS payment_events_block_delete');
            DB::unprepared('DROP TRIGGER IF EXISTS payments_block_delete');
        }

        Schema::dropIfExists('payment_events');
    }
};

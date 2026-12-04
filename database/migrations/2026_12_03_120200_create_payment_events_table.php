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
            DB::unprepared("CREATE TRIGGER payment_events_block_update BEFORE UPDATE ON payment_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payment history is append-only'");
            DB::unprepared("CREATE TRIGGER payment_events_block_delete BEFORE DELETE ON payment_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payment history is append-only'");
            DB::unprepared("CREATE TRIGGER payments_block_delete BEFORE DELETE ON payments FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payments must be reversed, not deleted'");
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER payment_events_block_update BEFORE UPDATE ON payment_events BEGIN SELECT RAISE(ABORT, 'Payment history is append-only'); END");
            DB::unprepared("CREATE TRIGGER payment_events_block_delete BEFORE DELETE ON payment_events BEGIN SELECT RAISE(ABORT, 'Payment history is append-only'); END");
            DB::unprepared("CREATE TRIGGER payments_block_delete BEFORE DELETE ON payments BEGIN SELECT RAISE(ABORT, 'Payments must be reversed, not deleted'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS payment_events_block_update');
            DB::unprepared('DROP TRIGGER IF EXISTS payment_events_block_delete');
            DB::unprepared('DROP TRIGGER IF EXISTS payments_block_delete');
        }

        Schema::dropIfExists('payment_events');
    }
};

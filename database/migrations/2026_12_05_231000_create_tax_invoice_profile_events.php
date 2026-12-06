<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_invoice_profile_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('profile_id');
            $table->string('event_key', 32);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('summary', 255)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'profile_id'], 'tax_profile_event_parent_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('tax_invoice_profiles')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'profile_id', 'occurred_at'], 'tax_profile_event_history_index');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_invoice_profile_events_no_update
                BEFORE UPDATE ON tax_invoice_profile_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Tax invoice profile events are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_invoice_profile_events_no_delete
                BEFORE DELETE ON tax_invoice_profile_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Tax invoice profile events are append-only';
                END
            SQL);
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_invoice_profile_events_no_update
                BEFORE UPDATE ON tax_invoice_profile_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Tax invoice profile events are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_invoice_profile_events_no_delete
                BEFORE DELETE ON tax_invoice_profile_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Tax invoice profile events are append-only');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS tax_invoice_profile_events_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS tax_invoice_profile_events_no_delete');
        Schema::dropIfExists('tax_invoice_profile_events');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const REMINDERS_DELETE_TRIGGER = 'financial_cheque_reminders_no_delete';

    private const EVENTS_UPDATE_TRIGGER = 'financial_cheque_reminder_events_no_update';

    private const EVENTS_DELETE_TRIGGER = 'financial_cheque_reminder_events_no_delete';

    public function up(): void
    {
        Schema::create('financial_cheque_reminders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('cheque_id');
            $table->date('remind_on');
            $table->string('note', 255)->nullable();
            $table->string('status', 16)->default('pending');
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'financial_cheque_reminder_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'financial_cheque_reminder_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'cheque_id'], 'financial_cheque_reminder_cheque_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_cheques')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('completed_by')->references('id')->on('users')->nullOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'financial_cheque_reminder_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'cheque_id', 'remind_on'], 'financial_cheque_reminder_date_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'remind_on', 'notified_at'], 'financial_cheque_reminder_due_index');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'remind_on'], 'financial_cheque_reminder_branch_date_index');
        });

        Schema::create('financial_cheque_reminder_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('reminder_id');
            $table->string('event_key', 32);
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->string('summary', 255)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'reminder_id'], 'financial_cheque_reminder_event_parent_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_cheque_reminders')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'reminder_id', 'occurred_at'], 'financial_cheque_reminder_event_history_index');
        });

        Schema::create('financial_cheque_reminder_inbox', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('reminder_id');
            $table->unsignedBigInteger('recipient_user_id');
            $table->string('title', 160);
            $table->string('body', 255);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign(['tenant_id', 'workspace_id', 'reminder_id'], 'financial_cheque_reminder_inbox_parent_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_cheque_reminders')->restrictOnDelete();
            $table->foreign('recipient_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'reminder_id', 'recipient_user_id'], 'financial_cheque_reminder_inbox_recipient_unique');
            $table->index(['tenant_id', 'workspace_id', 'recipient_user_id', 'read_at', 'created_at'], 'financial_cheque_reminder_inbox_user_index');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_reminders_no_delete
                BEFORE DELETE ON financial_cheque_reminders
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Cheque reminders are retained as financial history';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_reminder_events_no_update
                BEFORE UPDATE ON financial_cheque_reminder_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Cheque reminder events are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_reminder_events_no_delete
                BEFORE DELETE ON financial_cheque_reminder_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Cheque reminder events are append-only';
                END
            SQL);
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_reminders_no_delete
                BEFORE DELETE ON financial_cheque_reminders
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Cheque reminders are retained as financial history');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_reminder_events_no_update
                BEFORE UPDATE ON financial_cheque_reminder_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Cheque reminder events are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_reminder_events_no_delete
                BEFORE DELETE ON financial_cheque_reminder_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Cheque reminder events are append-only');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::REMINDERS_DELETE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::EVENTS_UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::EVENTS_DELETE_TRIGGER);
        Schema::dropIfExists('financial_cheque_reminder_inbox');
        Schema::dropIfExists('financial_cheque_reminder_events');
        Schema::dropIfExists('financial_cheque_reminders');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const EVENT_UPDATE = 'financial_working_calendar_events_no_update';

    private const EVENT_DELETE = 'financial_working_calendar_events_no_delete';

    public function up(): void
    {
        Schema::create('financial_working_calendars', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->json('working_days');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_work_calendar_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id'], 'fin_work_calendar_workspace_unique');
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_work_calendar_scope_id_unique');
        });

        Schema::create('financial_working_calendar_overrides', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('calendar_id');
            $table->date('calendar_date');
            $table->boolean('is_working_day');
            $table->string('label', 120);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'calendar_id'], 'fin_work_calendar_override_calendar_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('financial_working_calendars')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id'], 'fin_work_calendar_override_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_work_calendar_override_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'calendar_date'], 'fin_work_calendar_date_unique');
            $table->index(['tenant_id', 'workspace_id', 'calendar_date'], 'fin_work_calendar_date_index');
        });

        Schema::create('financial_working_calendar_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('calendar_id');
            $table->unsignedBigInteger('override_id')->nullable();
            $table->string('event_key', 32);
            $table->json('before_snapshot')->nullable();
            $table->json('after_snapshot')->nullable();
            $table->json('metadata')->nullable();
            $table->unsignedBigInteger('actor_user_id');
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'calendar_id'], 'fin_work_calendar_events_calendar_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('financial_working_calendars')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'override_id'], 'fin_work_calendar_events_override_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('financial_working_calendar_overrides')
                ->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_work_calendar_event_scope_id_unique');
            $table->index(
                ['tenant_id', 'workspace_id', 'calendar_id', 'occurred_at'],
                'fin_work_calendar_event_history_index',
            );
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_working_calendar_events_no_update
                BEFORE UPDATE ON financial_working_calendar_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Working calendar events are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_working_calendar_events_no_delete
                BEFORE DELETE ON financial_working_calendar_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Working calendar events are append-only';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_working_calendar_events_no_update
                BEFORE UPDATE ON financial_working_calendar_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Working calendar events are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_working_calendar_events_no_delete
                BEFORE DELETE ON financial_working_calendar_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Working calendar events are append-only');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::EVENT_UPDATE);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::EVENT_DELETE);
        Schema::dropIfExists('financial_working_calendar_events');
        Schema::dropIfExists('financial_working_calendar_overrides');
        Schema::dropIfExists('financial_working_calendars');
    }
};

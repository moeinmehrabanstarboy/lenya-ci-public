<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    private const IMMUTABLE_TRIGGERS = [
        'gaming_result_corrections_immutable_update',
        'gaming_result_corrections_immutable_delete',
    ];

    private function installImmutableTriggers(): void
    {
        $driver = DB::getDriverName();

        if (! in_array($driver, ['mysql', 'sqlite'], true)) {
            return;
        }

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER gaming_result_corrections_immutable_update
                BEFORE UPDATE ON gaming_session_result_corrections
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Gaming result corrections are append only';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER gaming_result_corrections_immutable_delete
                BEFORE DELETE ON gaming_session_result_corrections
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Gaming result corrections are append only';
                END
            SQL);

            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER gaming_result_corrections_immutable_update
            BEFORE UPDATE ON gaming_session_result_corrections
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Gaming result corrections are append only');
            END
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER gaming_result_corrections_immutable_delete
            BEFORE DELETE ON gaming_session_result_corrections
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Gaming result corrections are append only');
            END
        SQL);
    }

    private function dropImmutableTriggers(): void
    {
        foreach (self::IMMUTABLE_TRIGGERS as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }
    }

    public function up(): void
    {
        Schema::create('gaming_session_result_corrections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('session_id');
            $table->unsignedInteger('revision');
            $table->string('previous_winner_name', 120);
            $table->string('previous_loser_name', 120);
            $table->string('winner_name', 120);
            $table->string('loser_name', 120);
            $table->string('reason', 500);
            $table->unsignedBigInteger('actor_user_id');
            $table->timestamp('occurred_at');
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->timestamps();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'branch_id', 'session_id'],
                'gaming_result_corrections_result_fk',
            )->references(['tenant_id', 'workspace_id', 'branch_id', 'session_id'])
                ->on('gaming_session_results')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'branch_id', 'session_id'],
                'gaming_result_corrections_session_fk',
            )->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                ->on('gaming_sessions')
                ->restrictOnDelete();

            $table->foreign('actor_user_id')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'branch_id', 'session_id', 'revision'],
                'gaming_result_corrections_revision_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'],
                'gaming_result_corrections_idempotency_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'branch_id', 'session_id', 'occurred_at'],
                'gaming_result_corrections_timeline_index',
            );
        });

        $this->installImmutableTriggers();
    }

    public function down(): void
    {
        if (Schema::hasTable('gaming_session_result_corrections')
            && DB::table('gaming_session_result_corrections')->exists()) {
            throw new RuntimeException(
                'Gaming result correction history exists; export it before rolling back this migration.',
            );
        }

        $this->dropImmutableTriggers();
        Schema::dropIfExists('gaming_session_result_corrections');
    }
};

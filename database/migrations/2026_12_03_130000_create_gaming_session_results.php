<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const IMMUTABLE_TRIGGERS = [
        'gaming_session_results_immutable_update',
        'gaming_session_results_immutable_delete',
    ];

    private function installImmutableTriggers(): void
    {
        $driver = DB::getDriverName();

        if (! in_array($driver, ['mysql', 'sqlite'], true)) {
            return;
        }

        foreach (self::IMMUTABLE_TRIGGERS as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER gaming_session_results_immutable_update
                BEFORE UPDATE ON gaming_session_results
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Gaming session results are immutable';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER gaming_session_results_immutable_delete
                BEFORE DELETE ON gaming_session_results
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Gaming session results are immutable';
                END
            SQL);

            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER gaming_session_results_immutable_update
            BEFORE UPDATE ON gaming_session_results
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Gaming session results are immutable');
            END
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER gaming_session_results_immutable_delete
            BEFORE DELETE ON gaming_session_results
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'Gaming session results are immutable');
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
        if (! Schema::hasTable('gaming_session_results')) {
            Schema::create('gaming_session_results', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('branch_id');
                $table->unsignedBigInteger('session_id');
                $table->string('winner_name', 120);
                $table->string('loser_name', 120);
                $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
                $table->timestamp('recorded_at');
                $table->timestamps();

                $table->unique(
                    ['tenant_id', 'workspace_id', 'branch_id', 'session_id'],
                    'gaming_session_results_session_unique',
                );
                $table->foreign(
                    ['tenant_id', 'workspace_id', 'branch_id', 'session_id'],
                    'gaming_session_results_session_fk',
                )->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                    ->on('gaming_sessions')
                    ->restrictOnDelete();
                $table->index(
                    ['tenant_id', 'workspace_id', 'branch_id', 'recorded_at'],
                    'gaming_session_results_timeline_index',
                );
            });
        }

        $this->installImmutableTriggers();
    }

    public function down(): void
    {
        if (Schema::hasTable('gaming_session_results')
            && DB::table('gaming_session_results')->exists()) {
            throw new RuntimeException(
                'Gaming session results exist; export them before rolling back this migration.',
            );
        }

        $this->dropImmutableTriggers();
        Schema::dropIfExists('gaming_session_results');
    }
};

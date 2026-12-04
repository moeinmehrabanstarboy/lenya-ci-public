<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gaming_session_results')) {
            return;
        }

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

    public function down(): void
    {
        if (Schema::hasTable('gaming_session_results')
            && DB::table('gaming_session_results')->exists()) {
            throw new RuntimeException(
                'Gaming session results exist; export them before rolling back this migration.',
            );
        }

        Schema::dropIfExists('gaming_session_results');
    }
};

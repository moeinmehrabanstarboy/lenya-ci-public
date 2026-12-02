<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gaming_tariffs', function (Blueprint $table): void {
            $table->unsignedInteger('revision')->default(1);
        });

        Schema::create('gaming_configuration_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('subject_type', 24);
            $table->unsignedBigInteger('subject_id');
            $table->string('event_key', 40);
            $table->unsignedInteger('from_revision')->nullable();
            $table->unsignedInteger('to_revision');
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('actor_user_id');
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'gaming_config_events_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'gaming_config_events_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'gaming_config_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'subject_type', 'subject_id', 'occurred_at'], 'gaming_config_events_subject_index');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'occurred_at'], 'gaming_config_events_branch_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gaming_configuration_events');

        Schema::table('gaming_tariffs', function (Blueprint $table): void {
            $table->dropColumn('revision');
        });
    }
};

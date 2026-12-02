<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_key', 80);
            $table->string('subject_type', 50);
            $table->unsignedBigInteger('subject_id');
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'audit_events_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();

            $table->index(
                ['tenant_id', 'workspace_id', 'occurred_at', 'id'],
                'audit_events_workspace_timeline_idx'
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'event_key'],
                'audit_events_workspace_event_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};
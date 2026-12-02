<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('gaming_stations')) {
            Schema::create('gaming_stations', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('branch_id');
                $table->string('code', 32);
                $table->string('name', 120);
                $table->string('device_type', 40);
                $table->unsignedSmallInteger('capacity')->default(1);
                $table->string('status', 24)->default('available');
                $table->unsignedInteger('revision')->default(1);
                $table->timestamps();

                $table->unique(
                    ['tenant_id', 'workspace_id', 'branch_id', 'id'],
                    'gaming_stations_scope_id_unique',
                );
                $table->unique(
                    ['tenant_id', 'workspace_id', 'branch_id', 'code'],
                    'gaming_stations_branch_code_unique',
                );
                $table->foreign(['tenant_id', 'workspace_id'], 'gaming_stations_workspace_fk')
                    ->references(['tenant_id', 'id'])
                    ->on('workspaces')
                    ->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'gaming_stations_branch_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('branches')
                    ->restrictOnDelete();
                $table->index(
                    ['tenant_id', 'workspace_id', 'branch_id', 'status'],
                    'gaming_stations_branch_status_index',
                );
            });
        }

        if (! Schema::hasTable('gaming_sessions')) {
            Schema::create('gaming_sessions', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('branch_id');
                $table->unsignedBigInteger('station_id');
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->string('status', 20)->default('active');
                $table->unsignedInteger('revision')->default(1);
                $table->string('start_idempotency_key', 64);
                $table->char('start_payload_hash', 64);
                $table->string('end_idempotency_key', 64)->nullable();
                $table->char('end_payload_hash', 64)->nullable();
                $table->timestamp('started_at');
                $table->timestamp('ended_at')->nullable();
                $table->unsignedBigInteger('duration_seconds')->nullable();
                $table->timestamps();

                $table->unique(
                    ['tenant_id', 'workspace_id', 'branch_id', 'id'],
                    'gaming_sessions_scope_id_unique',
                );
                $table->unique(
                    ['tenant_id', 'workspace_id', 'branch_id', 'start_idempotency_key'],
                    'gaming_sessions_start_idempotency_unique',
                );
                $table->unique(
                    ['tenant_id', 'workspace_id', 'branch_id', 'end_idempotency_key'],
                    'gaming_sessions_end_idempotency_unique',
                );
                $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'station_id'], 'gaming_sessions_station_fk')
                    ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                    ->on('gaming_stations')
                    ->restrictOnDelete();
                $table->index(
                    ['tenant_id', 'workspace_id', 'branch_id', 'status', 'station_id'],
                    'gaming_sessions_active_station_index',
                );
                $table->index(
                    ['tenant_id', 'workspace_id', 'branch_id', 'started_at'],
                    'gaming_sessions_timeline_index',
                );
            });
        }

        if (! Schema::hasTable('gaming_session_events')) {
            Schema::create('gaming_session_events', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('branch_id');
                $table->unsignedBigInteger('session_id');
                $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
                $table->string('from_status', 20)->nullable();
                $table->string('to_status', 20);
                $table->string('idempotency_key', 64);
                $table->char('payload_hash', 64);
                $table->string('reason', 500)->nullable();
                $table->timestamp('occurred_at');
                $table->timestamps();

                $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'session_id'], 'gaming_session_events_session_fk')
                    ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                    ->on('gaming_sessions')
                    ->restrictOnDelete();
                $table->unique(
                    ['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'],
                    'gaming_session_events_idempotency_unique',
                );
                $table->index(
                    ['tenant_id', 'workspace_id', 'branch_id', 'session_id', 'occurred_at'],
                    'gaming_session_events_timeline_index',
                );
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gaming_session_events');
        Schema::dropIfExists('gaming_sessions');
        Schema::dropIfExists('gaming_stations');
    }
};

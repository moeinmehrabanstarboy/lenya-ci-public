<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('gaming_station_events')) {
            Schema::create('gaming_station_events', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('branch_id');
                $table->unsignedBigInteger('station_id');
                $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
                $table->string('from_status', 24);
                $table->string('to_status', 24);
                $table->string('idempotency_key', 64);
                $table->char('payload_hash', 64);
                $table->string('reason', 500);
                $table->timestamp('occurred_at');
                $table->timestamps();

                $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'station_id'], 'gaming_station_events_station_fk')
                    ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                    ->on('gaming_stations')
                    ->restrictOnDelete();
                $table->unique(
                    ['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'],
                    'gaming_station_events_idempotency_unique',
                );
                $table->index(
                    ['tenant_id', 'workspace_id', 'branch_id', 'station_id', 'occurred_at'],
                    'gaming_station_events_timeline_index',
                );
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gaming_station_events');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('gaming_sessions', 'active_station_key')) {
            Schema::table('gaming_sessions', function (Blueprint $table): void {
                $table->unsignedBigInteger('active_station_key')->nullable()->after('station_id');
            });
        }

        DB::table('gaming_sessions')
            ->where('status', 'active')
            ->update(['active_station_key' => DB::raw('station_id')]);

        $hasDuplicateActiveStations = DB::table('gaming_sessions')
            ->select('tenant_id', 'workspace_id', 'branch_id', 'active_station_key')
            ->whereNotNull('active_station_key')
            ->groupBy('tenant_id', 'workspace_id', 'branch_id', 'active_station_key')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicateActiveStations) {
            throw new RuntimeException(
                'Cannot enforce one active gaming session per station while duplicate active sessions exist.'
            );
        }

        if (! Schema::hasIndex('gaming_sessions', 'gaming_sessions_active_station_unique')) {
            Schema::table('gaming_sessions', function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'workspace_id', 'branch_id', 'active_station_key'],
                    'gaming_sessions_active_station_unique',
                );
            });
        }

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

                $table->foreign(
                    ['tenant_id', 'workspace_id', 'branch_id', 'station_id'],
                    'gaming_station_events_station_fk',
                )->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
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

        if (Schema::hasIndex('gaming_sessions', 'gaming_sessions_active_station_unique')) {
            Schema::table('gaming_sessions', function (Blueprint $table): void {
                $table->dropUnique('gaming_sessions_active_station_unique');
            });
        }

        if (Schema::hasColumn('gaming_sessions', 'active_station_key')) {
            Schema::table('gaming_sessions', function (Blueprint $table): void {
                $table->dropColumn('active_station_key');
            });
        }
    }
};

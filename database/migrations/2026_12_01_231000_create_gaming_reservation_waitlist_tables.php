<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gaming_reservations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('preferred_station_id')->nullable();
            $table->unsignedBigInteger('station_id')->nullable();
            $table->string('guest_name', 180);
            $table->string('contact', 100)->nullable();
            $table->string('device_type', 40);
            $table->unsignedSmallInteger('party_size');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 24)->default('pending');
            $table->unsignedInteger('revision')->default(1);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'gaming_reservations_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'preferred_station_id'], 'gaming_reservations_preferred_station_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_stations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'station_id'], 'gaming_reservations_station_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_stations')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'gaming_reservations_idem_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'gaming_reservations_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status', 'starts_at', 'ends_at'], 'gaming_reservations_schedule_index');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'station_id', 'status'], 'gaming_reservations_station_index');
        });

        Schema::create('gaming_reservation_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('reservation_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->unsignedBigInteger('station_id')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'reservation_id'], 'gaming_reservation_events_reservation_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_reservations')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'station_id'], 'gaming_reservation_events_station_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_stations')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'gaming_reservation_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'reservation_id', 'occurred_at'], 'gaming_reservation_events_timeline_index');
        });

        Schema::create('gaming_waitlist_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('station_id')->nullable();
            $table->string('guest_name', 180);
            $table->string('contact', 100)->nullable();
            $table->string('device_type', 40);
            $table->unsignedSmallInteger('party_size');
            $table->string('status', 24)->default('waiting');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('joined_at');
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'gaming_waitlist_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'station_id'], 'gaming_waitlist_station_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_stations')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'gaming_waitlist_entries_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'gaming_waitlist_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status', 'joined_at'], 'gaming_waitlist_queue_index');
        });

        Schema::create('gaming_waitlist_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('entry_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->unsignedBigInteger('station_id')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'entry_id'], 'gaming_waitlist_events_entry_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_waitlist_entries')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'station_id'], 'gaming_waitlist_events_station_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_stations')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'gaming_waitlist_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'entry_id', 'occurred_at'], 'gaming_waitlist_events_timeline_index');
        });

        Schema::table('gaming_sessions', function (Blueprint $table): void {
            $table->unsignedBigInteger('reservation_id')->nullable()->after('station_id');
            $table->unsignedBigInteger('waitlist_entry_id')->nullable()->after('reservation_id');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'reservation_id'], 'gaming_sessions_reservation_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_reservations')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'reservation_id'], 'gaming_sessions_reservation_unique');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'waitlist_entry_id'], 'gaming_sessions_waitlist_entry_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_waitlist_entries')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'waitlist_entry_id'], 'gaming_sessions_waitlist_entry_unique');
        });
    }

    public function down(): void
    {
        Schema::table('gaming_sessions', function (Blueprint $table): void {
            // Remove child foreign keys before the unique indexes they depend on.
            $table->dropForeign('gaming_sessions_waitlist_entry_fk');
            $table->dropUnique('gaming_sessions_waitlist_entry_unique');
            $table->dropForeign('gaming_sessions_reservation_fk');
            $table->dropUnique('gaming_sessions_reservation_unique');
            $table->dropColumn(['reservation_id', 'waitlist_entry_id']);
        });

        Schema::dropIfExists('gaming_waitlist_events');
        Schema::dropIfExists('gaming_waitlist_entries');
        Schema::dropIfExists('gaming_reservation_events');
        Schema::dropIfExists('gaming_reservations');
    }
};

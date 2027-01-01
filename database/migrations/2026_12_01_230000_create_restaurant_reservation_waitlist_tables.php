<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_reservations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('area_id')->nullable();
            $table->unsignedBigInteger('table_id')->nullable();
            $table->string('guest_name', 180);
            $table->string('contact', 100)->nullable();
            $table->unsignedSmallInteger('party_size');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 24)->default('pending');
            $table->unsignedInteger('revision')->default(1);
            $table->string('source', 24)->default('direct');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'restaurant_reservations_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'area_id'], 'restaurant_reservations_area_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('restaurant_dining_areas')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'table_id'], 'restaurant_reservations_table_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('restaurant_dining_tables')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'restaurant_reservations_idem_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'restaurant_reservations_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status', 'starts_at', 'ends_at'], 'restaurant_reservations_schedule_index');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'table_id', 'status'], 'restaurant_reservations_table_index');
        });

        Schema::create('restaurant_reservation_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('reservation_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->unsignedBigInteger('table_id')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'reservation_id'], 'restaurant_reservation_events_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('restaurant_reservations')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'restaurant_reservation_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'reservation_id', 'occurred_at'], 'restaurant_reservation_events_timeline_index');
        });

        Schema::create('restaurant_waitlist_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('area_id')->nullable();
            $table->string('guest_name', 180);
            $table->string('contact', 100)->nullable();
            $table->unsignedSmallInteger('party_size');
            $table->string('status', 20)->default('waiting');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('joined_at');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'restaurant_waitlist_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'area_id'], 'restaurant_waitlist_area_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('restaurant_dining_areas')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'restaurant_waitlist_entries_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'restaurant_waitlist_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status', 'joined_at'], 'restaurant_waitlist_queue_index');
        });

        Schema::create('restaurant_waitlist_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('entry_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reason', 500)->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'entry_id'], 'restaurant_waitlist_events_entry_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('restaurant_waitlist_entries')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'restaurant_waitlist_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'entry_id', 'occurred_at'], 'restaurant_waitlist_events_timeline_index');
        });

        Schema::table('restaurant_orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('reservation_id')->nullable()->after('table_id');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'reservation_id'], 'restaurant_orders_reservation_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('restaurant_reservations')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'reservation_id'], 'restaurant_orders_reservation_unique');
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table): void {
            // MySQL requires the supporting unique index while the composite
            // foreign key exists, so remove the FK before its backing index.
            $table->dropForeign('restaurant_orders_reservation_fk');
            $table->dropUnique('restaurant_orders_reservation_unique');
            $table->dropColumn('reservation_id');
        });

        Schema::dropIfExists('restaurant_waitlist_events');
        Schema::dropIfExists('restaurant_waitlist_entries');
        Schema::dropIfExists('restaurant_reservation_events');
        Schema::dropIfExists('restaurant_reservations');
    }
};

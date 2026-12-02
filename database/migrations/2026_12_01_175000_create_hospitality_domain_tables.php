<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hospitality_room_types', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('code', 40);
            $table->string('name', 120);
            $table->string('description', 1000)->nullable();
            $table->unsignedSmallInteger('capacity');
            $table->string('bed_configuration', 180)->nullable();
            $table->json('amenities')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'hosp_room_types_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'hosp_room_types_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'code'], 'hosp_room_types_code_unique');
            $table->index(['tenant_id', 'workspace_id', 'is_active'], 'hosp_room_types_status_index');
        });

        Schema::create('hospitality_rooms', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('room_type_id');
            $table->string('room_number', 40);
            $table->string('floor', 60)->nullable();
            $table->string('operational_status', 24)->default('ready');
            $table->unsignedInteger('revision')->default(1);
            $table->text('internal_note')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'hosp_rooms_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'hosp_rooms_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'room_type_id'], 'hosp_rooms_type_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('hospitality_room_types')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'hosp_rooms_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'room_number'], 'hosp_rooms_number_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'operational_status'], 'hosp_rooms_status_index');
        });

        Schema::create('hospitality_room_rates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('room_type_id');
            $table->string('name', 120);
            $table->decimal('nightly_rate', 20, 4);
            $table->char('currency', 3);
            $table->date('valid_from');
            $table->date('valid_until')->nullable();
            $table->unsignedSmallInteger('minimum_nights')->default(1);
            $table->unsignedSmallInteger('max_occupancy');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'hosp_rates_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'room_type_id'], 'hosp_rates_type_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('hospitality_room_types')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'hosp_rates_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'room_type_id', 'name', 'valid_from'], 'hosp_rates_name_start_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'room_type_id', 'is_active', 'valid_from'], 'hosp_rates_lookup_index');
        });

        Schema::create('hospitality_reservations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('room_type_id');
            $table->unsignedBigInteger('room_id');
            $table->unsignedBigInteger('rate_id');
            $table->string('guest_name', 180);
            $table->string('guest_email', 190)->nullable();
            $table->string('guest_phone', 40)->nullable();
            $table->unsignedSmallInteger('guest_count');
            $table->date('arrival_date');
            $table->date('departure_date');
            $table->string('status', 24)->default('confirmed');
            $table->unsignedInteger('revision')->default(1);
            $table->decimal('nightly_rate_snapshot', 20, 4);
            $table->unsignedSmallInteger('minimum_nights_snapshot');
            $table->decimal('total_amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'hosp_reservations_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'room_type_id'], 'hosp_reservations_type_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('hospitality_room_types')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'room_id'], 'hosp_reservations_room_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('hospitality_rooms')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'rate_id'], 'hosp_reservations_rate_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('hospitality_room_rates')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'hosp_reservations_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'hosp_reservations_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'room_id', 'status', 'arrival_date', 'departure_date'], 'hosp_reservations_overlap_index');
        });

        Schema::create('hospitality_reservation_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('reservation_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('reason', 500)->nullable();
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'reservation_id'], 'hosp_reservation_events_res_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('hospitality_reservations')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'hosp_reservation_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'reservation_id', 'occurred_at'], 'hosp_reservation_events_timeline_index');
        });

        Schema::create('hospitality_stays', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('reservation_id');
            $table->unsignedBigInteger('room_id');
            $table->string('guest_name', 180);
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('checked_in_at');
            $table->timestamp('checked_out_at')->nullable();
            $table->string('check_in_idempotency_key', 64);
            $table->string('check_out_idempotency_key', 64)->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'reservation_id'], 'hosp_stays_reservation_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('hospitality_reservations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'room_id'], 'hosp_stays_room_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('hospitality_rooms')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'reservation_id'], 'hosp_stays_reservation_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'hosp_stays_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'check_in_idempotency_key'], 'hosp_stays_checkin_idem_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'check_out_idempotency_key'], 'hosp_stays_checkout_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status', 'checked_in_at'], 'hosp_stays_status_index');
        });

        Schema::create('hospitality_folios', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('stay_id');
            $table->string('status', 20)->default('open');
            $table->char('currency', 3);
            $table->decimal('total_amount', 20, 4)->default(0);
            $table->decimal('paid_amount', 20, 4)->default(0);
            $table->unsignedBigInteger('ledger_entry_id')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->string('settlement_idempotency_key', 64)->nullable();
            $table->char('settlement_payload_hash', 64)->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'stay_id'], 'hosp_folios_stay_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('hospitality_stays')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'hosp_folios_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'stay_id'], 'hosp_folios_stay_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'hosp_folios_scope_id_unique');
        });

        Schema::create('hospitality_folio_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('folio_id');
            $table->string('kind', 24);
            $table->string('description', 180);
            $table->decimal('quantity', 20, 4)->default(1);
            $table->decimal('unit_amount', 20, 4);
            $table->decimal('total_amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'folio_id'], 'hosp_folio_items_folio_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('hospitality_folios')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'hosp_folio_items_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'folio_id'], 'hosp_folio_items_list_index');
        });

        Schema::create('hospitality_housekeeping_tasks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('room_id');
            $table->string('task_type', 24);
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->string('priority', 16)->default('normal');
            $table->string('status', 24)->default('pending');
            $table->unsignedBigInteger('assignee_user_id')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'room_id'], 'hosp_tasks_room_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('hospitality_rooms')->restrictOnDelete();
            $table->foreign('assignee_user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('completed_by')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'hosp_tasks_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'hosp_tasks_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status', 'priority'], 'hosp_tasks_queue_index');
        });

        Schema::create('hospitality_housekeeping_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('task_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('reason', 500)->nullable();
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'task_id'], 'hosp_task_events_task_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('hospitality_housekeeping_tasks')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'hosp_task_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'task_id', 'occurred_at'], 'hosp_task_events_timeline_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hospitality_housekeeping_events');
        Schema::dropIfExists('hospitality_housekeeping_tasks');
        Schema::dropIfExists('hospitality_folio_items');
        Schema::dropIfExists('hospitality_folios');
        Schema::dropIfExists('hospitality_stays');
        Schema::dropIfExists('hospitality_reservation_events');
        Schema::dropIfExists('hospitality_reservations');
        Schema::dropIfExists('hospitality_room_rates');
        Schema::dropIfExists('hospitality_rooms');
        Schema::dropIfExists('hospitality_room_types');
    }
};

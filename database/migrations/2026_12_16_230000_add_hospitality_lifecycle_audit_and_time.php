<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hospitality_reservations', function (Blueprint $table): void {
            $table->time('arrival_time')->nullable()->after('arrival_date');
            $table->time('departure_time')->nullable()->after('departure_date');
        });

        Schema::table('hospitality_stays', function (Blueprint $table): void {
            $table->unsignedBigInteger('checked_in_by')->nullable()->after('checked_in_at');
            $table->unsignedBigInteger('checked_out_by')->nullable()->after('checked_out_at');
            $table->foreign('checked_in_by', 'hosp_stays_checked_in_by_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->foreign('checked_out_by', 'hosp_stays_checked_out_by_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status', 'checked_out_at'], 'hosp_stays_checkout_queue_index');
        });

        // Recover the check-in actor from immutable reservation history where possible.
        DB::table('hospitality_stays')
            ->whereNull('checked_in_by')
            ->orderBy('id')
            ->chunkById(100, function ($stays): void {
                foreach ($stays as $stay) {
                    $actorId = DB::table('hospitality_reservation_events')
                        ->where('tenant_id', $stay->tenant_id)
                        ->where('workspace_id', $stay->workspace_id)
                        ->where('branch_id', $stay->branch_id)
                        ->where('reservation_id', $stay->reservation_id)
                        ->where('to_status', 'checked_in')
                        ->whereNotNull('actor_user_id')
                        ->orderBy('occurred_at')
                        ->value('actor_user_id');

                    if ($actorId !== null) {
                        DB::table('hospitality_stays')
                            ->where('id', $stay->id)
                            ->update(['checked_in_by' => $actorId]);
                    }
                }
            });

        Schema::create('hospitality_stay_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('stay_id');
            $table->string('event_key', 40);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'stay_id'], 'hosp_stay_events_stay_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                ->on('hospitality_stays')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'],
                'hosp_stay_events_idempotency_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'branch_id', 'stay_id', 'occurred_at'],
                'hosp_stay_events_history_index',
            );
        });

        Schema::create('hospitality_stay_extensions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('stay_id');
            $table->unsignedBigInteger('reservation_id');
            $table->date('previous_departure_date');
            $table->time('previous_departure_time')->nullable();
            $table->date('new_departure_date');
            $table->time('new_departure_time')->nullable();
            $table->unsignedSmallInteger('previous_nights');
            $table->unsignedSmallInteger('new_nights');
            $table->decimal('nightly_rate_snapshot', 20, 4);
            $table->decimal('previous_accommodation_total', 20, 4);
            $table->decimal('new_accommodation_total', 20, 4);
            $table->decimal('extension_amount', 20, 4);
            $table->char('currency', 3);
            $table->string('reason', 500)->nullable();
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('extended_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'stay_id'], 'hosp_stay_extensions_stay_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                ->on('hospitality_stays')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'reservation_id'], 'hosp_stay_extensions_reservation_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])
                ->on('hospitality_reservations')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'],
                'hosp_stay_extensions_idempotency_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'branch_id', 'stay_id', 'extended_at'],
                'hosp_stay_extensions_history_index',
            );
        });
    }

    public function down(): void
    {
        $hasRecordedExtensionHistory = Schema::hasTable('hospitality_stay_extensions')
            && DB::table('hospitality_stay_extensions')->exists();
        $hasStayEvents = Schema::hasTable('hospitality_stay_events')
            && DB::table('hospitality_stay_events')->exists();
        $hasStayActorHistory = DB::table('hospitality_stays')
            ->where(function ($query): void {
                $query->whereNotNull('checked_in_by')->orWhereNotNull('checked_out_by');
            })
            ->exists();
        $hasReservationTimePolicy = DB::table('hospitality_reservations')
            ->where(function ($query): void {
                $query->whereNotNull('arrival_time')->orWhereNotNull('departure_time');
            })
            ->exists();

        if ($hasRecordedExtensionHistory || $hasStayEvents || $hasStayActorHistory || $hasReservationTimePolicy) {
            throw new RuntimeException(
                'Hospitality stay actors, event or extension history, or time data exists; export and reconcile it before rollback.',
            );
        }

        Schema::dropIfExists('hospitality_stay_extensions');
        Schema::dropIfExists('hospitality_stay_events');

        $driver = DB::getDriverName();
        Schema::table('hospitality_stays', function (Blueprint $table) use ($driver): void {
            $table->dropIndex('hosp_stays_checkout_queue_index');
            if ($driver === 'sqlite') {
                $table->dropForeign(['checked_in_by']);
                $table->dropForeign(['checked_out_by']);
            } else {
                $table->dropForeign('hosp_stays_checked_in_by_fk');
                $table->dropForeign('hosp_stays_checked_out_by_fk');
            }
            $table->dropColumn(['checked_in_by', 'checked_out_by']);
        });

        Schema::table('hospitality_reservations', function (Blueprint $table): void {
            $table->dropColumn(['arrival_time', 'departure_time']);
        });
    }
};

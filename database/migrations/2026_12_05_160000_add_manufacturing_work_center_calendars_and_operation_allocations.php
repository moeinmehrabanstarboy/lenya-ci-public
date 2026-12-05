<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manufacturing_work_centers', function (Blueprint $table): void {
            $table->timestamp('calendar_configured_at')->nullable();
        });

        Schema::table('manufacturing_production_orders', function (Blueprint $table): void {
            $table->unsignedInteger('schedule_revision')->default(0);
            $table->timestamp('schedule_planned_at')->nullable();
            $table->string('schedule_idempotency_key', 100)->nullable();
            $table->char('schedule_payload_hash', 64)->nullable();
        });

        Schema::create('manufacturing_work_center_weekly_calendars', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('work_center_id');
            $table->unsignedTinyInteger('weekday');
            $table->boolean('is_working_day')->default(true);
            $table->unsignedInteger('capacity_minutes')->default(480);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'work_center_id'], 'mfg_weekly_calendar_center_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('manufacturing_work_centers')
                ->cascadeOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'work_center_id', 'weekday'], 'mfg_weekly_calendar_day_unique');
            $table->index(['tenant_id', 'workspace_id', 'weekday', 'is_working_day'], 'mfg_weekly_calendar_lookup_index');
        });

        Schema::create('manufacturing_work_center_date_overrides', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('work_center_id');
            $table->date('calendar_date');
            $table->boolean('is_working_day')->default(true);
            $table->unsignedInteger('capacity_minutes')->default(480);
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'work_center_id'], 'mfg_date_override_center_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('manufacturing_work_centers')
                ->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'work_center_id', 'calendar_date'], 'mfg_date_override_unique');
            $table->index(['tenant_id', 'workspace_id', 'calendar_date'], 'mfg_date_override_lookup_index');
        });

        Schema::create('manufacturing_operation_capacity_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('production_order_id');
            $table->unsignedBigInteger('operation_id');
            $table->unsignedBigInteger('work_center_id');
            $table->unsignedInteger('schedule_revision');
            $table->date('allocation_date');
            $table->decimal('planned_minutes', 12, 4);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->string('request_idempotency_key', 100);
            $table->char('request_payload_hash', 64);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'production_order_id'], 'mfg_capacity_alloc_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('manufacturing_production_orders')
                ->cascadeOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'operation_id'], 'mfg_capacity_alloc_operation_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('manufacturing_production_order_operations')
                ->cascadeOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'work_center_id'], 'mfg_capacity_alloc_center_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('manufacturing_work_centers')
                ->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'operation_id', 'schedule_revision', 'allocation_date'],
                'mfg_capacity_alloc_operation_day_unique',
            );
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_capacity_alloc_idem_unique');
            $table->index(
                ['tenant_id', 'workspace_id', 'production_order_id', 'request_idempotency_key'],
                'mfg_capacity_alloc_request_key_index',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'work_center_id', 'allocation_date', 'schedule_revision'],
                'mfg_capacity_alloc_center_day_index',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'production_order_id', 'schedule_revision'],
                'mfg_capacity_alloc_order_revision_index',
            );
        });

        DB::table('manufacturing_work_centers')
            ->orderBy('id')
            ->chunk(200, function ($centers): void {
                $now = now();
                $rows = [];
                foreach ($centers as $center) {
                    $capacity = (int) $center->minutes_per_shift * (int) $center->shifts_per_day;
                    for ($weekday = 1; $weekday <= 7; $weekday++) {
                        $rows[] = [
                            'tenant_id' => $center->tenant_id,
                            'workspace_id' => $center->workspace_id,
                            'work_center_id' => $center->id,
                            'weekday' => $weekday,
                            'is_working_day' => true,
                            'capacity_minutes' => $capacity,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
                if ($rows !== []) {
                    DB::table('manufacturing_work_center_weekly_calendars')->insert($rows);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_operation_capacity_allocations');
        Schema::dropIfExists('manufacturing_work_center_date_overrides');
        Schema::dropIfExists('manufacturing_work_center_weekly_calendars');

        Schema::table('manufacturing_production_orders', function (Blueprint $table): void {
            $table->dropColumn([
                'schedule_revision',
                'schedule_planned_at',
                'schedule_idempotency_key',
                'schedule_payload_hash',
            ]);
        });

        Schema::table('manufacturing_work_centers', function (Blueprint $table): void {
            $table->dropColumn('calendar_configured_at');
        });
    }
};

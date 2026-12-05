<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_production_order_schedule_revisions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('production_order_id');
            $table->unsignedInteger('revision_number');
            $table->string('action', 16);
            $table->date('planned_start_on')->nullable();
            $table->date('planned_finish_on')->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'production_order_id'], 'mfg_schedule_revisions_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('manufacturing_production_orders')
                ->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'production_order_id', 'revision_number'],
                'mfg_schedule_revisions_number_unique',
            );
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_schedule_revisions_idem_unique');
            $table->index(
                ['tenant_id', 'workspace_id', 'production_order_id', 'revision_number'],
                'mfg_schedule_revisions_order_index',
            );
        });

        // Preserve the currently active schedule as a history row when this table is first introduced.
        DB::table('manufacturing_production_orders')
            ->where('schedule_revision', '>', 0)
            ->whereNotNull('schedule_idempotency_key')
            ->orderBy('id')
            ->chunk(100, function ($orders): void {
                foreach ($orders as $order) {
                    $allocations = DB::table('manufacturing_operation_capacity_allocations')
                        ->where('tenant_id', $order->tenant_id)
                        ->where('workspace_id', $order->workspace_id)
                        ->where('production_order_id', $order->id)
                        ->where('schedule_revision', $order->schedule_revision)
                        ->orderBy('id')
                        ->get();

                    if ($allocations->isEmpty()) {
                        continue;
                    }

                    $firstAllocation = $allocations->first();
                    DB::table('manufacturing_production_order_schedule_revisions')->insertOrIgnore([
                        'tenant_id' => $order->tenant_id,
                        'workspace_id' => $order->workspace_id,
                        'production_order_id' => $order->id,
                        'revision_number' => $order->schedule_revision,
                        'action' => 'planned',
                        'planned_start_on' => $order->planned_start_on ?? $allocations->min('allocation_date'),
                        'planned_finish_on' => $order->planned_finish_on ?? $allocations->max('allocation_date'),
                        'idempotency_key' => $order->schedule_idempotency_key,
                        'payload_hash' => $order->schedule_payload_hash ?? $firstAllocation->request_payload_hash,
                        'created_by' => $order->created_by,
                        'created_at' => $order->schedule_planned_at ?? $order->updated_at,
                        'updated_at' => $order->schedule_planned_at ?? $order->updated_at,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_production_order_schedule_revisions');
    }
};

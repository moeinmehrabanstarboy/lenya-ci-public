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
            $table->foreign('created_by', 'mfg_schedule_revisions_created_by_fk')->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'production_order_id', 'revision_number'],
                'mfg_schedule_revisions_number_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'production_order_id', 'idempotency_key'],
                'mfg_schedule_revisions_idem_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'production_order_id', 'revision_number'],
                'mfg_schedule_revisions_order_index',
            );
        });

        // Preserve every existing schedule revision, not only the active one.
        DB::table('manufacturing_production_orders')
            ->where('schedule_revision', '>', 0)
            ->orderBy('id')
            ->chunk(100, function ($orders): void {
                foreach ($orders as $order) {
                    $revisions = DB::table('manufacturing_operation_capacity_allocations')
                        ->select('schedule_revision', 'request_idempotency_key', 'request_payload_hash')
                        ->selectRaw('MIN(allocation_date) as first_allocation_date')
                        ->selectRaw('MAX(allocation_date) as last_allocation_date')
                        ->selectRaw('MIN(created_at) as first_created_at')
                        ->where('tenant_id', $order->tenant_id)
                        ->where('workspace_id', $order->workspace_id)
                        ->where('production_order_id', $order->id)
                        ->groupBy('schedule_revision', 'request_idempotency_key', 'request_payload_hash')
                        ->orderBy('schedule_revision')
                        ->get();

                    foreach ($revisions as $revision) {
                        if (blank($revision->request_idempotency_key) || blank($revision->request_payload_hash)) {
                            continue;
                        }

                        $isCurrent = (int) $revision->schedule_revision === (int) $order->schedule_revision;
                        $createdAt = $isCurrent
                            ? ($order->schedule_planned_at ?? $revision->first_created_at)
                            : $revision->first_created_at;

                        DB::table('manufacturing_production_order_schedule_revisions')->insertOrIgnore([
                            'tenant_id' => $order->tenant_id,
                            'workspace_id' => $order->workspace_id,
                            'production_order_id' => $order->id,
                            'revision_number' => $revision->schedule_revision,
                            'action' => 'planned',
                            'planned_start_on' => $isCurrent
                                ? ($order->planned_start_on ?? $revision->first_allocation_date)
                                : $revision->first_allocation_date,
                            'planned_finish_on' => $isCurrent
                                ? ($order->planned_finish_on ?? $revision->last_allocation_date)
                                : $revision->last_allocation_date,
                            'idempotency_key' => $revision->request_idempotency_key,
                            'payload_hash' => $revision->request_payload_hash,
                            'created_by' => $order->created_by,
                            'created_at' => $createdAt,
                            'updated_at' => $createdAt,
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_production_order_schedule_revisions');
    }
};

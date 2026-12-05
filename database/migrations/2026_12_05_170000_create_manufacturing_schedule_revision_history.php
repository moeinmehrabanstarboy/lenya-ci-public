<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_production_order_schedule_revisions');
    }
};

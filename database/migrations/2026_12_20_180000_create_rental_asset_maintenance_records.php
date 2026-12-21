<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_maintenance_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('rental_asset_id');
            $table->unsignedBigInteger('created_by');
            $table->string('maintenance_type', 24);
            $table->string('title', 160);
            $table->string('status', 20)->default('scheduled');
            $table->string('priority', 16)->default('normal');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('condition_before', 24);
            $table->string('condition_after', 24)->nullable();
            $table->string('asset_status_before', 20)->nullable();
            $table->string('external_reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->date('completed_on')->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'rental_maint_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'rental_maint_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'rental_asset_id'], 'rental_maint_asset_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('rental_assets')->restrictOnDelete();
            $table->foreign('created_by', 'rental_maint_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'rental_maint_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'rental_maint_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status', 'starts_on'], 'rental_maint_branch_status_index');
            $table->index(['tenant_id', 'workspace_id', 'rental_asset_id', 'status', 'starts_on', 'ends_on'], 'rental_maint_asset_window_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_maintenance_records');
    }
};

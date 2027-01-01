<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_channel_operations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('provider', 40);
            $table->string('operation_type', 40);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->longText('payload_ciphertext');
            $table->string('status', 24)->default('queued');
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->timestamp('processing_at')->nullable();
            $table->string('processing_token', 64)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->string('external_reference', 160)->nullable();
            $table->longText('next_cursor_ciphertext')->nullable();
            $table->string('error_code', 80)->nullable();
            $table->unsignedInteger('retry_after_seconds')->nullable();
            $table->unsignedBigInteger('requested_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'reservation_ops_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'reservation_ops_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('requested_by', 'reservation_ops_requester_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'provider', 'idempotency_key'],
                'reservation_ops_idempotency_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'branch_id', 'status', 'available_at'],
                'reservation_ops_branch_status_due_index',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'provider', 'status', 'updated_at'],
                'reservation_ops_provider_status_updated_index',
            );
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('reservation_channel_operations')
            && DB::table('reservation_channel_operations')->exists()) {
            throw new \RuntimeException(
                'Reservation channel operation history must be retained or exported before rollback.',
            );
        }

        Schema::dropIfExists('reservation_channel_operations');
    }
};

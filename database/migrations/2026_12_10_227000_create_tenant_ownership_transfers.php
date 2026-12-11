<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_ownership_transfers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('from_user_id');
            $table->unsignedBigInteger('to_user_id');
            $table->string('status', 20)->default('pending');
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->unsignedBigInteger('accepted_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('from_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('to_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('accepted_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('cancelled_by')->references('id')->on('users')->nullOnDelete();

            $table->unique(['tenant_id', 'id'], 'tenant_ownership_transfer_scope_id_unique');
            $table->unique(['tenant_id', 'idempotency_key'], 'tenant_ownership_transfer_idempotency_unique');
            $table->index(['tenant_id', 'status', 'expires_at'], 'tenant_ownership_transfer_pending_index');
            $table->index(['tenant_id', 'from_user_id', 'created_at'], 'tenant_ownership_transfer_from_index');
            $table->index(['tenant_id', 'to_user_id', 'created_at'], 'tenant_ownership_transfer_to_index');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('tenant_ownership_transfers')
            && DB::table('tenant_ownership_transfers')->where('status', 'accepted')->exists()) {
            throw new RuntimeException(
                'Accepted tenant ownership transfers are permanent audit history and cannot be rolled back destructively.',
            );
        }

        Schema::dropIfExists('tenant_ownership_transfers');
    }
};

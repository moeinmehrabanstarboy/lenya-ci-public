<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_retention_status', function (Blueprint $table): void {
            $table->id();
            $table->string('job_key', 80)->unique();
            $table->string('last_run_status', 20)->nullable();
            $table->string('last_run_mode', 20)->nullable();
            $table->unsignedSmallInteger('retention_days')->nullable();
            $table->unsignedInteger('batch_limit')->nullable();
            $table->timestamp('last_run_started_at')->nullable();
            $table->timestamp('last_run_finished_at')->nullable();
            $table->unsignedBigInteger('last_run_selected_count')->default(0);
            $table->unsignedBigInteger('last_run_eligible_count')->default(0);
            $table->unsignedBigInteger('last_run_affected_count')->default(0);
            $table->string('last_run_failure_type', 190)->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->unsignedBigInteger('last_success_selected_count')->nullable();
            $table->unsignedBigInteger('last_success_eligible_count')->nullable();
            $table->unsignedBigInteger('last_success_affected_count')->nullable();
            $table->timestamp('last_failure_at')->nullable();
            $table->string('last_failure_type', 190)->nullable();
            $table->timestamps();

            $table->index(['last_run_status', 'last_run_finished_at'], 'platform_retention_status_latest_run_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_retention_status');
    }
};

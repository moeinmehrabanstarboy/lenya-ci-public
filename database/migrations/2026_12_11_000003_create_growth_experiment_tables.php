<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('growth_experiments', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 180);
            $table->string('slug', 180)->unique();
            $table->foreignId('landing_page_id')->nullable()->constrained('growth_landing_pages')->nullOnDelete();
            $table->string('goal_event', 100);
            $table->string('status', 24)->default('draft')->index();
            $table->unsignedSmallInteger('traffic_allocation')->default(10000);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('growth_experiment_variants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('experiment_id')->constrained('growth_experiments')->cascadeOnDelete();
            $table->string('variant_key', 40);
            $table->string('name', 120);
            $table->json('content');
            $table->unsignedSmallInteger('allocation_basis_points');
            $table->timestamps();
            $table->unique(['experiment_id', 'variant_key']);
            $table->index(['experiment_id', 'allocation_basis_points'], 'growth_exp_variants_exp_alloc_idx');
        });

        Schema::create('growth_experiment_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('experiment_id')->constrained('growth_experiments')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('growth_experiment_variants')->cascadeOnDelete();
            $table->char('visitor_key', 64);
            $table->timestamp('assigned_at');
            $table->timestamps();
            $table->unique(['experiment_id', 'visitor_key']);
            $table->index(['variant_id', 'assigned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('growth_experiment_assignments');
        Schema::dropIfExists('growth_experiment_variants');
        Schema::dropIfExists('growth_experiments');
    }
};

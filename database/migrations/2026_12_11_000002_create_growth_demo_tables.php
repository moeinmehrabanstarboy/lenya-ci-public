<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('growth_demo_sessions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('session_uuid')->unique();
            $table->foreignId('industry_id')->nullable()->constrained('growth_industries')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('scenario_key', 100)->index();
            $table->string('status', 24)->default('completed')->index();
            $table->json('input_payload');
            $table->json('output_payload')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['scenario_key', 'created_at']);
        });

        Schema::create('growth_demo_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('session_id')->constrained('growth_demo_sessions')->cascadeOnDelete();
            $table->string('event_name', 100);
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at');
            $table->index(['session_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('growth_demo_events');
        Schema::dropIfExists('growth_demo_sessions');
    }
};

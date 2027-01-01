<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('platform_mission_activity_days')) {
            return;
        }

        Schema::create('platform_mission_activity_days', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('source_type', 24);
            $table->unsignedBigInteger('source_id');
            $table->date('activity_date');
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->unique(['user_id', 'source_type', 'source_id'], 'platform_mission_activity_source_unique');
            $table->index(['user_id', 'activity_date'], 'platform_mission_activity_days_user_date_index');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('platform_mission_activity_days')
            && DB::table('platform_mission_activity_days')->exists()) {
            throw new RuntimeException(
                'Cannot drop meaningful activity evidence while campaign progress may depend on it.'
            );
        }

        Schema::dropIfExists('platform_mission_activity_days');
    }
};

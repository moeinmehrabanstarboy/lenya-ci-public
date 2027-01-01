<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lenya_club_flame_usage', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('usage_date');
            $table->uuid('request_key');
            $table->timestamp('reserved_at');
            $table->timestamps();

            $table->unique(['user_id', 'request_key'], 'lenya_club_flame_user_request_unique');
            $table->index(['user_id', 'usage_date'], 'lenya_club_flame_user_day_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lenya_club_flame_usage');
    }
};
